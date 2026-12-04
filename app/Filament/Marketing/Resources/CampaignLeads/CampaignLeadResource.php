<?php

namespace App\Filament\Marketing\Resources\CampaignLeads;

use App\Filament\Marketing\Resources\CampaignLeads\Pages\EditCampaignLead;
use App\Filament\Marketing\Resources\CampaignLeads\Pages\ListCampaignLeads;
use App\Filament\Marketing\Resources\CampaignLeads\Pages\ViewCampaignLead;
use App\Filament\Support\CampaignLeadSchemas;
use App\Models\CampaignLead;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/** Leads from campaign landing pages (App\Filament\Support\CampaignLeadSchemas, App\Policies\CampaignLeadPolicy). */
class CampaignLeadResource extends Resource
{
    protected static ?string $model = CampaignLead::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'reference';

    public static function getNavigationGroup(): ?string
    {
        return __('Leads');
    }

    public static function getModelLabel(): string
    {
        return __('Campaign lead');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Campaign leads');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = auth()->user() ? CampaignLead::query()->where('status', 'new')->count() : 0;

        return $count ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return CampaignLeadSchemas::form($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CampaignLeadSchemas::infolist($schema);
    }

    public static function table(Table $table): Table
    {
        return CampaignLeadSchemas::table($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCampaignLeads::route('/'),
            'view' => ViewCampaignLead::route('/{record}'),
            'edit' => EditCampaignLead::route('/{record}/edit'),
        ];
    }
}
