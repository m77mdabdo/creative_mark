<?php

namespace App\Filament\Marketing\Resources\LandingPages\Pages;

use App\Filament\Marketing\Resources\LandingPages\LandingPageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLandingPages extends ListRecords
{
    protected static string $resource = LandingPageResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('New landing page'))];
    }
}
