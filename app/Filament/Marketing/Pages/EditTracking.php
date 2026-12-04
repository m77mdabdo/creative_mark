<?php

namespace App\Filament\Marketing\Pages;

use App\Marketing\TrackingSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Advertising tags without code: Google Tag Manager, GA4, Google Ads, Meta, TikTok and Snapchat IDs, the Meta
 * Conversions API token and the consent switch. Changes go live on the next page load (no draft step: these are
 * IDs, not visible content).
 */
class EditTracking extends Page
{
    protected static ?string $slug = 'tracking';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament-panels::pages.page';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('marketing.tracking');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Tracking');
    }

    public static function getNavigationLabel(): string
    {
        return __('Pixels and tags');
    }

    public function getTitle(): string
    {
        return __('Pixels and tags');
    }

    public function getSubheading(): ?string
    {
        return __('Paste the ID from each platform. Tags load on every public page and landing page; never on the dashboards or in preview.');
    }

    public function mount(): void
    {
        $this->form->fill([...TrackingSettings::all(), 'meta_capi_token' => null]);
    }

    /** One ID field: trimmed, normalised to the case the platform uses ($case: upper, lower or keep), then checked. */
    private static function idField(string $key, string $label, string $placeholder, string $help, string $case = 'upper'): TextInput
    {
        $normalise = fn (mixed $v): ?string => filled($v) ? match ($case) {
            'upper' => strtoupper(trim((string) $v)), 'lower' => strtolower(trim((string) $v)), default => trim((string) $v),
        } : null;

        return TextInput::make($key)->label($label)->maxLength(64)->placeholder($placeholder)->helperText($help)
            ->extraInputAttributes(['dir' => 'ltr', 'spellcheck' => 'false', 'autocomplete' => 'off'])
            ->dehydrateStateUsing($normalise)
            ->rules([fn () => function (string $attribute, mixed $value, \Closure $fail) use ($key, $normalise) {
                $value = $normalise($value);
                if ($value !== null && ! preg_match(TrackingSettings::PATTERNS[$key], $value)) {
                    $fail(__('This ID does not look right. Copy it again from the platform.'));
                }
            }]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Google')->description(__('Use Google Tag Manager if your team manages tags there; the IDs below it are for direct tags without Tag Manager.'))
                ->columns(['default' => 1, 'md' => 2])->schema([
                    self::idField('gtm_id', 'Google Tag Manager', 'GTM-XXXXXXX', __('Container ID. Events are pushed to the dataLayer: cm_page_view, generate_lead, contact.')),
                    self::idField('ga4_id', 'Google Analytics 4', 'G-XXXXXXXXXX', __('Measurement ID from GA4 › Admin › Data streams.')),
                    self::idField('google_ads_id', 'Google Ads', 'AW-123456789', __('Conversion ID from Google Ads › Goals › Conversions › Tag setup.')),
                    self::idField('google_ads_lead_label', __('Google Ads lead conversion label'), 'AbC-D_efG123', __('The label after the slash in send_to (AW-123456789/label).'), 'keep'),
                ]),
            Section::make('Meta (Facebook · Instagram)')->columns(['default' => 1, 'md' => 2])->schema([
                self::idField('meta_pixel_id', 'Meta Pixel ID', '123456789012345', __('Events Manager › Data sources › your pixel.')),
                self::idField('meta_test_event_code', __('Test event code (optional)'), 'TEST12345', __('Only while testing in Events Manager › Test events. Clear it when done.')),
                Toggle::make('meta_capi_enabled')->label(__('Send leads from the server too (Conversions API)'))
                    ->helperText(__('Recovers leads hidden by ad blockers. Sent only for visitors who accepted marketing cookies.'))->inline(false),
                TextInput::make('meta_capi_token')->label(__('Conversions API access token'))->password()->revealable(false)->maxLength(500)
                    ->extraInputAttributes(['dir' => 'ltr', 'autocomplete' => 'new-password'])
                    ->placeholder(fn () => TrackingSettings::hasMetaToken() ? '••••••••••••  '.__('(saved)') : null)
                    ->helperText(__('Stored encrypted and never shown again. Leave empty to keep the saved token.'))
                    ->rules(['nullable', 'string', 'min:20', 'regex:/^[A-Za-z0-9_\-]+$/']),
            ]),
            Section::make('TikTok')->columns(['default' => 1, 'md' => 2])->schema([
                self::idField('tiktok_pixel_id', 'TikTok Pixel ID', 'C1A2B3C4D5E6F7G8H9I0', __('TikTok Ads Manager › Tools › Events › Web events.')),
            ]),
            Section::make('Snapchat')->columns(['default' => 1, 'md' => 2])->schema([
                self::idField('snap_pixel_id', 'Snap Pixel ID', 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx', __('Snapchat Ads Manager › Events Manager.'), 'lower'),
            ]),
            Section::make(__('Visitor consent'))->schema([
                Toggle::make('consent_required')->label(__('Load advertising tags only after the visitor accepts cookies'))
                    ->helperText(__('Recommended. Saudi PDPL treats consent as the basis for this kind of tracking; check the wording with your legal adviser before switching it off.'))->inline(false),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        TrackingSettings::save($this->form->getState());
        $this->form->fill([...TrackingSettings::all(), 'meta_capi_token' => null]);
        Notification::make()->success()->title(__('Saved. The tags are live on the website.'))->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')->label(__('Save'))->icon('heroicon-o-check')->keyBindings(['mod+s'])->action(fn () => $this->save()),
            Action::make('forgetToken')->label(__('Remove Conversions API token'))->icon('heroicon-o-trash')->color('danger')
                ->visible(fn () => TrackingSettings::hasMetaToken())->requiresConfirmation()
                ->action(function () {
                    TrackingSettings::forgetMetaToken();
                    Notification::make()->success()->title(__('Token removed'))->send();
                }),
        ];
    }
}
