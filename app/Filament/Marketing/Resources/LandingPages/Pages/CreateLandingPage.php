<?php

namespace App\Filament\Marketing\Resources\LandingPages\Pages;

use App\Filament\Marketing\Resources\LandingPages\LandingPageResource;
use Filament\Resources\Pages\CreateRecord;

class CreateLandingPage extends CreateRecord
{
    protected static string $resource = LandingPageResource::class;

    protected function afterCreate(): void
    {
        $this->getRecord()->forceFill(['created_by' => auth()->id()])->save();
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
