<?php

namespace App\Filament\Marketing\Resources\CampaignLeads\Pages;

use App\Filament\Marketing\Actions\ExportLeadsAction;
use App\Filament\Marketing\Resources\CampaignLeads\CampaignLeadResource;
use Filament\Resources\Pages\ListRecords;

class ListCampaignLeads extends ListRecords
{
    protected static string $resource = CampaignLeadResource::class;

    public function getSubheading(): ?string
    {
        return __('Follow-up is done by the sales team. Contact details are hidden here.');
    }

    protected function getHeaderActions(): array
    {
        return [ExportLeadsAction::make()];
    }
}
