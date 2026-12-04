<?php

namespace App\Filament\Marketing\Resources\CampaignLeads\Pages;

use App\Filament\Marketing\Resources\CampaignLeads\CampaignLeadResource;
use Filament\Resources\Pages\EditRecord;

class EditCampaignLead extends EditRecord
{
    protected static string $resource = CampaignLeadResource::class;

    /** Only the follow-up fields can change. */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return array_intersect_key($data, array_flip(['status', 'notes']));
    }

    protected function getRedirectUrl(): string
    {
        return CampaignLeadResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
