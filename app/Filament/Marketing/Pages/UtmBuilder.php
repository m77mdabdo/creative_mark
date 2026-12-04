<?php

namespace App\Filament\Marketing\Pages;

use App\Marketing\CampaignLink;
use App\Models\LandingPage;
use App\Support\Locales;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Campaign link builder: pick a landing page (or any page of the site), the network and the campaign name, and
 * copy a link whose utm_* parameters every lead will carry (App\Marketing\Attribution).
 */
class UtmBuilder extends Page
{
    protected static ?string $slug = 'campaign-links';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament-panels::pages.page';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('marketing.access');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Campaigns');
    }

    public static function getNavigationLabel(): string
    {
        return __('Campaign links');
    }

    public function getTitle(): string
    {
        return __('Campaign links');
    }

    public function getSubheading(): ?string
    {
        return __('Every ad should point to a link made here, so each lead shows the network and campaign that brought it.');
    }

    public function mount(): void
    {
        $page = LandingPage::query()->find(request()->integer('page'));
        $this->form->fill(['target' => $page ? 'lp:'.$page->id : 'path:/ar', 'network' => 'meta', 'source' => 'facebook', 'medium' => 'paid_social']);
        $this->refreshLink();
    }

    /** @return array<string, string> */
    private static function targets(): array
    {
        $pages = LandingPage::query()->orderByDesc('updated_at')->limit(100)->get(['id', 'title', 'locale', 'slug', 'status'])
            ->mapWithKeys(fn (LandingPage $p) => ['lp:'.$p->id => $p->title.' · '.$p->path().($p->status === 'published' ? '' : ' ('.__('Draft').')')])->all();
        $site = collect(Locales::ALL)->mapWithKeys(fn ($l, $code) => ['path:/'.$code => __('Home page').' · '.$l['native']])
            ->merge(collect(Locales::ALL)->mapWithKeys(fn ($l, $code) => ['path:/'.$code.'/consultation' => __('Consultation booking').' · '.$l['native']]))->all();

        return [__('Landing pages') => $pages, __('Website') => $site];
    }

    public function refreshLink(): void
    {
        $state = $this->data ?? [];
        $target = (string) ($state['target'] ?? '');
        $path = null;
        if (str_starts_with($target, 'lp:')) {
            $path = LandingPage::query()->find((int) substr($target, 3))?->path();
        } elseif (str_starts_with($target, 'path:')) {
            $path = substr($target, 5);
        }
        $this->data['link'] = $path ? CampaignLink::build($path, $state) : null;
    }

    public function form(Schema $schema): Schema
    {
        $update = fn () => $this->refreshLink();

        return $schema->statePath('data')->components([
            Section::make(__('Where the ad leads'))->columns(['default' => 1, 'md' => 2])->schema([
                Select::make('target')->label(__('Page'))->native(false)->searchable()->required()->options(fn () => self::targets())->live()->afterStateUpdated($update),
                Select::make('network')->label(__('Network'))->native(false)->live()
                    ->options(['google' => 'Google Ads', 'meta' => 'Facebook (Meta)', 'instagram' => 'Instagram (Meta)', 'tiktok' => 'TikTok', 'snapchat' => 'Snapchat', 'x' => 'X', 'linkedin' => 'LinkedIn', 'email' => __('Email'), 'whatsapp' => 'WhatsApp', 'other' => __('Other')])
                    ->afterStateUpdated(function (?string $state, Set $set) {
                        if ($preset = CampaignLink::PRESETS[$state] ?? null) {
                            $set('source', $preset[0]);
                            $set('medium', $preset[1]);
                        }
                        $this->refreshLink();
                    }),
            ]),
            Section::make(__('Campaign'))->columns(['default' => 1, 'md' => 3])->schema([
                TextInput::make('source')->label('utm_source')->required()->maxLength(100)->live(onBlur: true)->afterStateUpdated($update)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('medium')->label('utm_medium')->required()->maxLength(100)->live(onBlur: true)->afterStateUpdated($update)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('campaign')->label('utm_campaign')->required()->maxLength(100)->live(onBlur: true)->afterStateUpdated($update)->extraInputAttributes(['dir' => 'ltr'])
                    ->placeholder('riyadh-formation-q1')->helperText(__('Short, lowercase, no spaces. Or the platform placeholder, e.g. {{campaign.name}} on Meta, __CAMPAIGN_NAME__ on TikTok.')),
                TextInput::make('content')->label('utm_content')->maxLength(100)->live(onBlur: true)->afterStateUpdated($update)->extraInputAttributes(['dir' => 'ltr'])
                    ->helperText(__('Optional: which ad or creative, e.g. {{ad.name}} on Meta.')),
                TextInput::make('term')->label('utm_term')->maxLength(100)->live(onBlur: true)->afterStateUpdated($update)->extraInputAttributes(['dir' => 'ltr'])
                    ->helperText(__('Optional: keyword, e.g. {keyword} on Google Ads.')),
            ]),
            Section::make(__('Your link'))->schema([
                TextInput::make('link')->hiddenLabel()->readOnly()->copyable(copyMessage: __('Copied'))->extraInputAttributes(['dir' => 'ltr'])
                    ->placeholder(__('Choose a page and fill in the campaign.'))
                    ->helperText(__('Google Ads adds gclid by itself when auto-tagging is on; Meta adds fbclid, TikTok ttclid and Snapchat ScCid. The site records them too.')),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Form::make([EmbeddedSchema::make('form')])->id('form')]);
    }
}
