<?php

namespace App\Filament\Support;

use App\Models\CampaignLead;
use App\Models\LandingPage;
use App\Models\LeadAttribution;
use App\Policies\CampaignLeadPolicy;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Table, details and follow-up form of landing-page leads, shared by the staff dashboard (sales: full contact
 * details, status and notes) and the marketing dashboard (read-only, contact details masked).
 */
final class CampaignLeadSchemas
{
    private static function contact(?string $value): ?string
    {
        return CampaignLeadPolicy::seesContactDetails(auth()->user()) ? $value : CampaignLead::mask($value);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['attribution', 'landingPage:id,title,slug,locale']))
            ->defaultSort('created_at', 'desc')
            ->poll('60s')
            ->columns([
                TextColumn::make('reference')->label(__('Reference'))->searchable()->fontFamily('mono')->copyable(),
                TextColumn::make('name')->label(__('Client'))->searchable(isIndividual: false, isGlobal: false)
                    ->formatStateUsing(fn (?string $state) => CampaignLeadPolicy::seesContactDetails(auth()->user()) ? $state : mb_substr((string) $state, 0, 1).'•••')
                    ->description(fn (CampaignLead $r) => self::contact($r->phone)),
                TextColumn::make('landingPage.title')->label(__('Landing page'))->placeholder('—')->limit(40),
                TextColumn::make('attribution.utm_source')->label(__('Source'))->badge()->color('warning')->placeholder(__('Direct'))
                    ->description(fn (CampaignLead $r) => $r->attribution?->utm_campaign),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn ($state) => CampaignLead::statusOptions()[$state] ?? $state)->color(fn ($state) => CampaignLead::statusColor($state)),
                TextColumn::make('created_at')->label(__('Received'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options(fn () => CampaignLead::statusOptions()),
                SelectFilter::make('landing_page_id')->label(__('Landing page'))
                    ->options(fn () => LandingPage::query()->orderBy('title')->pluck('title', 'id')->all()),
                SelectFilter::make('source')->label(__('Source'))
                    ->options(fn () => LeadAttribution::query()->whereNotNull('utm_source')->distinct()->orderBy('utm_source')->limit(100)->pluck('utm_source', 'utm_source')->all())
                    ->query(fn ($query, array $data) => filled($data['value'] ?? null) ? $query->whereHas('attribution', fn ($q) => $q->where('utm_source', $data['value'])) : $query),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $ltr = ['dir' => 'ltr'];

        return $schema->columns(3)->components([
            Grid::make(1)->columnSpan(['default' => 3, 'lg' => 2])->schema([
                Section::make(__('Lead details'))->columns(2)->schema([
                    TextEntry::make('reference')->label(__('Reference'))->copyable()->fontFamily('mono'),
                    TextEntry::make('status')->label(__('Status'))->badge()
                        ->formatStateUsing(fn ($state) => CampaignLead::statusOptions()[$state] ?? $state)->color(fn ($state) => CampaignLead::statusColor($state)),
                    TextEntry::make('landingPage.title')->label(__('Landing page'))->placeholder('—'),
                    TextEntry::make('created_at')->label(__('Received'))->dateTime(),
                    TextEntry::make('message')->label(__('Message'))->placeholder('—')->columnSpanFull()
                        ->visible(fn () => CampaignLeadPolicy::seesContactDetails(auth()->user())),
                    TextEntry::make('notes')->label(__('Internal notes'))->placeholder('—')->columnSpanFull()
                        ->visible(fn () => CampaignLeadPolicy::seesContactDetails(auth()->user())),
                ]),
                AttributionSection::make()->columns(2),
            ]),
            Grid::make(1)->columnSpan(['default' => 3, 'lg' => 1])->schema([
                Section::make(__('Client'))->schema([
                    TextEntry::make('name')->label(__('Name'))->formatStateUsing(fn ($state) => CampaignLeadPolicy::seesContactDetails(auth()->user()) ? $state : mb_substr((string) $state, 0, 1).'•••'),
                    TextEntry::make('phone')->label(__('Phone'))->extraAttributes($ltr)->formatStateUsing(fn ($state) => self::contact($state))
                        ->url(fn (CampaignLead $r) => CampaignLeadPolicy::seesContactDetails(auth()->user()) ? 'tel:'.preg_replace('/[^0-9+]/', '', $r->phone) : null),
                    TextEntry::make('email')->label(__('Email'))->extraAttributes($ltr)->placeholder('—')->formatStateUsing(fn ($state) => self::contact($state)),
                    TextEntry::make('company')->label(__('Company'))->placeholder('—'),
                    TextEntry::make('country')->label(__('Based in'))->placeholder('—')->formatStateUsing(fn ($state) => $state === 'xx' ? __('Other') : strtoupper((string) $state)),
                ]),
                Section::make(__('Delivery'))->schema([
                    TextEntry::make('notified_at')->label(__('Team emailed'))->dateTime()->placeholder(__('Not sent')),
                    TextEntry::make('marketing_consent')->label(__('Accepted advertising cookies'))->formatStateUsing(fn ($state) => $state ? __('Yes') : __('No')),
                    TextEntry::make('server_event_at')->label(__('Sent to Meta (server)'))->dateTime()->placeholder('—'),
                    TextEntry::make('consent_at')->label(__('Consent given'))->dateTime(),
                ]),
            ]),
        ]);
    }

    /** Sales edit only the follow-up fields; what the client sent is never changed. */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Follow-up'))->schema([
                Select::make('status')->label(__('Status'))->required()->native(false)->options(fn () => CampaignLead::statusOptions()),
                Textarea::make('notes')->label(__('Internal notes'))->rows(5)->maxLength(5000)
                    ->helperText(__('Visible to the team only. Never sent to the client.')),
            ]),
        ]);
    }
}
