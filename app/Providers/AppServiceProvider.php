<?php

namespace App\Providers;

use App\Audit\Audit;
use App\Content\ContentCache;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\CampaignLead;
use App\Models\CaseStudy;
use App\Models\ConsultationReply;
use App\Models\ConsultationRequest;
use App\Models\Country;
use App\Models\Faq;
use App\Models\LandingPage;
use App\Models\LandingPageStat;
use App\Models\LeadAttribution;
use App\Models\NewsArticle;
use App\Models\NotificationRecipient;
use App\Models\Region;
use App\Models\Service;
use App\Models\Stat;
use App\Models\Testimonial;
use App\Models\User;
use App\Policies\CampaignLeadPolicy;
use App\Policies\CataloguePolicy;
use App\Policies\ConsultationPolicy;
use App\Policies\LandingPagePolicy;
use App\Policies\NotificationRecipientPolicy;
use App\Policies\UserPolicy;
use App\Support\CanonicalUrl;
use App\Translation\Drivers\LibreTranslateDriver;
use App\Translation\Drivers\MyMemoryDriver;
use App\Translation\TranslationMemory;
use App\Translation\Translator;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Data read once per request and shared (settings groups, the live services list); scoped, so a new request starts empty.
        $this->app->scoped('request.memo', fn () => new \ArrayObject);
        $this->app->terminating(fn () => $this->app->make('request.memo')->exchangeArray([]));
        $this->app->singleton(Translator::class, function () {
            $drivers = array_map(fn (string $name) => match ($name) {
                'libretranslate' => new LibreTranslateDriver(config('translation.libretranslate')),
                'mymemory' => new MyMemoryDriver(config('translation.mymemory')),
            }, config('translation.drivers'));

            return new Translator(
                $drivers,
                config('translation.glossary'),
                config('translation.cache_ttl'),
                config('translation.phrasebook'),
                new TranslationMemory(config('translation.memory_path')),
            );
        });
    }

    public function boot(): void
    {
        // Silent bugs become loud ones in development: lazy loading, unknown attributes, discarded fills.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Stable names for the leads a campaign source can belong to (lead_attributions.lead_type).
        Relation::morphMap(['consultation_request' => ConsultationRequest::class, 'campaign_lead' => CampaignLead::class]);

        // Any content write starts a new version of the cached public pages (App\Content\ContentCache). Leads, logs,
        // counters and accounts never change what visitors see, so they leave the cache alone.
        Event::listen(['eloquent.saved: *', 'eloquent.deleted: *'], function (string $event, array $payload): void {
            if (! $payload[0] instanceof ActivityLog && ! $payload[0] instanceof CampaignLead && ! $payload[0] instanceof ConsultationRequest
                && ! $payload[0] instanceof ConsultationReply && ! $payload[0] instanceof LandingPageStat && ! $payload[0] instanceof LeadAttribution
                && ! $payload[0] instanceof NotificationRecipient && ! $payload[0] instanceof User) {
                ContentCache::flush();
            }
        });

        // Data is stored in UTC; the dashboards show and pick dates in Saudi time, where the team works.
        FilamentTimezone::set('Asia/Riyadh');

        // Links in emails always point at APP_URL, whatever Host header a request carried.
        CanonicalUrl::apply($this->app);

        // Super Admin passes every gate (Phase E/F §8 rule 1); every other role is deny-by-default.
        Gate::before(fn (User $user) => $user->is_active && $user->hasRole(Role::SuperAdmin->value) ? true : null);

        foreach ([Service::class, Region::class, Faq::class, Stat::class, Testimonial::class, Country::class, NewsArticle::class, CaseStudy::class] as $model) {
            Gate::policy($model, CataloguePolicy::class);
        }

        Gate::policy(ConsultationRequest::class, ConsultationPolicy::class);
        Gate::policy(NotificationRecipient::class, NotificationRecipientPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(CampaignLead::class, CampaignLeadPolicy::class);
        Gate::policy(LandingPage::class, LandingPagePolicy::class);

        // Activity log: staff changes to any content model, and sign-ins.
        foreach (['created', 'updated', 'deleted'] as $event) {
            Event::listen("eloquent.{$event}: App\\Models\\*", fn (string $name, array $data) => Audit::modelEvent($event, $data[0]));
        }
        Event::listen(Login::class, function (Login $e) {
            if ($e->user instanceof User) {
                $e->user->forceFill(['last_login_at' => now()])->saveQuietly();
                Audit::record('login', $e->user, user: $e->user);
            }
        });
        Event::listen(Logout::class, fn (Logout $e) => $e->user instanceof User ? Audit::record('logout', $e->user, user: $e->user) : null);
        Event::listen(Failed::class, fn (Failed $e) => Audit::record('login_failed', null, (string) ($e->credentials['email'] ?? ''), type: 'User'));

        Password::defaults(fn () => Password::min(12)->mixedCase()->numbers()->uncompromised());
    }
}
