<?php

namespace App\Http\Controllers;

use App\Content\ContentCache;
use App\Content\MediaLibrary;
use App\Http\Requests\LandingLeadRequest;
use App\Marketing\Attribution;
use App\Marketing\LeadNotifier;
use App\Marketing\MetaConversions;
use App\Models\CampaignLead;
use App\Models\Country;
use App\Models\LandingPage;
use App\Models\LandingPageStat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Campaign landing pages (/{locale}/lp/{slug}) and their lead form. Drafts are visible only to staff with the
 * landing-page right (preview). Views are counted once per visitor session, never for staff or bots.
 */
class LandingPageController
{
    private const BOTS = '/bot|crawl|spider|slurp|facebookexternalhit|preview|headless|lighthouse|pingdom|monitor/i';

    public function show(Request $request, string $slug): Response
    {
        // Visitors get the page from the cache (no database connection); staff always see the stored page.
        $data = ContentCache::remember('lp.'.app()->getLocale().'.'.$slug, fn () => $this->pageData($this->find($slug, $request)));
        $staff = (bool) $request->user()?->can('marketing.landing');

        if ($data['status'] === 'published' && ! $staff && ! preg_match(self::BOTS, (string) $request->userAgent())
            && $request->hasSession() && ! $request->session()->has("lp-seen.{$data['id']}")) {
            $request->session()->put("lp-seen.{$data['id']}", true);
            rescue(fn () => LandingPageStat::bump($data['id'], 'views'));
        }

        $submitted = $request->session()->get('landing_lead');

        return Inertia::render('LandingPage', [
            ...$data['props'],
            'formToken' => encrypt((string) time()),
            'submitted' => is_array($submitted) && ($submitted['page'] ?? null) === $data['id']
                ? ['reference' => $submitted['reference'], 'countLead' => (bool) $submitted['count']] : null,
        ]);
    }

    /**
     * Everything on the page that is the same for every visitor.
     *
     * @return array{id: int, status: string, props: array<string, mixed>}
     */
    private function pageData(LandingPage $page): array
    {
        $locale = $page->locale;

        return ['id' => $page->id, 'status' => $page->status, 'props' => [
            'pageKey' => 'landing',
            'page' => [
                'slug' => $page->slug, 'title' => $page->title, 'description' => $page->meta_description,
                'blocks' => self::blocks($page), 'showWhatsapp' => $page->show_whatsapp,
                'form' => [
                    'fields' => $page->fields(), 'required' => $page->requiredFields(),
                    'title' => Str::limit((string) ($page->form['title'] ?? ''), 160, ''),
                    'submit' => Str::limit((string) ($page->form['submit'] ?? ''), 60, ''),
                    'thanksTitle' => Str::limit((string) ($page->form['thanks_title'] ?? ''), 160, ''),
                    'thanksBody' => Str::limit((string) ($page->form['thanks_body'] ?? ''), 600, ''),
                ],
            ],
            'draft' => $page->status !== 'published',
            'countries' => in_array('country', $page->fields(), true)
                ? Country::query()->live()->orderBy('sort_order')->withLocale($locale)->get()->map(fn ($c) => ['code' => $c->code, 'name' => $c->t('name', $locale)])->all()
                : [],
            'media' => MediaLibrary::responsive($page->mediaKeys(), $locale),
        ]];
    }

    public function store(LandingLeadRequest $request, string $slug): RedirectResponse
    {
        $page = $request->page();
        $locale = $page->locale;
        $back = redirect()->to($page->path().'#lead-form');

        // Honeypot: bots see the normal thank-you state; nothing is stored or counted.
        if (filled($request->input('website'))) {
            return $back->with('landing_lead', ['page' => $page->id, 'reference' => 'LP-'.now()->format('ymd').'-0000', 'count' => false]);
        }
        $this->throttle($request);

        $lead = CampaignLead::create([
            ...$request->lead(),
            'reference' => $this->reference(),
            'landing_page_id' => $page->id,
            'service' => $page->service,
            'locale' => $locale,
            'consent_at' => now(),
            'marketing_consent' => $request->cookie('cm_consent') === 'granted',
            'ip_hash' => ($ip = $request->ip()) ? hash_hmac('sha256', $ip, (string) config('app.key')) : null,
            'user_agent' => ($ua = $request->userAgent()) ? Str::limit($ua, 250, '') : null,
        ]);
        rescue(fn () => Attribution::attach($lead, $request));
        if ($page->status === 'published') {
            rescue(fn () => LandingPageStat::bump($page->id, 'leads'));
        }
        $eventUrl = $page->url();
        $client = MetaConversions::client($request);
        // Emails and the server-side conversion go out after the response, so the visitor is not kept waiting.
        dispatch(function () use ($lead, $eventUrl, $client) {
            app(LeadNotifier::class)->leadCreated($lead->fresh());
            if ($lead->landingPage?->status === 'published') {
                app(MetaConversions::class)->sendLead($lead->fresh(), $eventUrl, $client);
            }
        })->afterResponse();

        return $back->with('landing_lead', ['page' => $page->id, 'reference' => $lead->reference, 'count' => $page->status === 'published']);
    }

    private function find(string $slug, Request $request): LandingPage
    {
        $query = LandingPage::query()->where('locale', app()->getLocale())->where('slug', $slug);
        if (! $request->user()?->can('marketing.landing')) {
            $query->published();
        }

        return $query->firstOrFail();
    }

    /**
     * The blocks the page shows, each reduced to its known fields (plain text only; React escapes everything).
     *
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function blocks(LandingPage $page): array
    {
        $text = fn ($v, int $max = 600) => is_string($v) ? Str::limit(trim($v), $max, '') : '';
        $list = fn ($items, array $keys) => collect(is_array($items) ? $items : [])->take(12)
            ->map(fn ($i) => collect($keys)->mapWithKeys(fn ($max, $k) => [$k => $text($i[$k] ?? null, $max)])->all())->values()->all();

        return collect($page->blocks ?? [])->filter(fn ($b) => in_array($b['type'] ?? null, LandingPage::BLOCKS, true))
            ->map(function ($b) use ($text, $list) {
                $d = $b['data'] ?? [];
                $data = match ($b['type']) {
                    'hero' => ['eyebrow' => $text($d['eyebrow'] ?? null, 80), 'headline' => $text($d['headline'] ?? null, 160), 'subheadline' => $text($d['subheadline'] ?? null, 400),
                        'media' => $text($d['media'] ?? null, 120),
                        'points' => collect(is_array($d['points'] ?? null) ? $d['points'] : [])->filter(fn ($p) => is_string($p) && trim($p) !== '')->take(4)->map(fn ($p) => $text($p, 120))->values()->all()],
                    'benefits' => ['title' => $text($d['title'] ?? null, 160), 'intro' => $text($d['intro'] ?? null, 400), 'items' => $list($d['items'] ?? [], ['icon' => 40, 'title' => 120, 'text' => 400])],
                    'steps' => ['title' => $text($d['title'] ?? null, 160), 'items' => $list($d['items'] ?? [], ['title' => 120, 'text' => 400])],
                    'imageText' => ['title' => $text($d['title'] ?? null, 160), 'text' => $text($d['text'] ?? null, 1500), 'media' => $text($d['media'] ?? null, 120), 'imageSide' => ($d['imageSide'] ?? 'start') === 'end' ? 'end' : 'start'],
                    'figures' => ['title' => $text($d['title'] ?? null, 160), 'items' => $list($d['items'] ?? [], ['value' => 24, 'label' => 120])],
                    'faq' => ['title' => $text($d['title'] ?? null, 160), 'items' => $list($d['items'] ?? [], ['question' => 200, 'answer' => 1200])],
                    'cta' => ['title' => $text($d['title'] ?? null, 160), 'text' => $text($d['text'] ?? null, 400), 'button' => $text($d['button'] ?? null, 60)],
                };

                return ['type' => $b['type'], 'data' => $data];
            })->values()->all();
    }

    /** LP-YYMMDD-XXXX with unambiguous characters (never a zero, so -0000 marks a honeypot submission). */
    private function reference(): string
    {
        do {
            $code = 'LP-'.now(config('consultation.timezone'))->format('ymd').'-'.collect(range(1, 4))
                ->map(fn () => '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'[random_int(0, 31)])->implode('');
        } while (CampaignLead::where('reference', $code)->exists());

        return $code;
    }

    /** Per IP (hourly and daily) and per phone number (daily) limits. */
    private function throttle(LandingLeadRequest $request): void
    {
        $ip = hash('sha256', (string) $request->ip());
        $keys = [
            ['landing-ip:'.$ip, config('consultation.per_ip_per_hour'), 3600],
            ['landing-ip-day:'.$ip, config('consultation.per_ip_per_day') + 2, 86400],
            ['landing-phone:'.hash('sha256', preg_replace('/\D/', '', (string) $request->input('phone'))), 2, 86400],
        ];
        foreach ($keys as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, (int) $max)) {
                throw ValidationException::withMessages(['form' => 'too_many']);
            }
        }
        foreach ($keys as [$key, , $decay]) {
            RateLimiter::hit($key, $decay);
        }
    }
}
