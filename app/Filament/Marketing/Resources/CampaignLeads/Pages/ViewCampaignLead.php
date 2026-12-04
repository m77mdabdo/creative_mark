<?php

namespace App\Filament\Marketing\Resources\CampaignLeads\Pages;

use App\Filament\Marketing\Resources\CampaignLeads\CampaignLeadResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Database\Eloquent\Model;

class ViewCampaignLead extends ViewRecord
{
    protected static string $resource = CampaignLeadResource::class;

    protected function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord($key)->load(['attribution', 'landingPage']);
    }

    protected function getHeaderActions(): array
    {
        return [EditAction::make()];
    }
}
