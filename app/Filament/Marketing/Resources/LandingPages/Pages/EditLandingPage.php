<?php

namespace App\Filament\Marketing\Resources\LandingPages\Pages;

use App\Filament\Marketing\Pages\UtmBuilder;
use App\Filament\Marketing\Resources\LandingPages\LandingPageResource;
use App\Models\LandingPage;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditLandingPage extends EditRecord
{
    protected static string $resource = LandingPageResource::class;

    protected function getHeaderActions(): array
    {
        /** @var LandingPage $page */
        $page = $this->getRecord();

        return [
            Action::make('open')->label(fn () => $page->status === 'published' ? __('Open page') : __('Preview'))
                ->icon('heroicon-o-eye')->color('gray')->url(fn () => $page->path(), shouldOpenInNewTab: true),
            Action::make('link')->label(__('Make a campaign link'))->icon('heroicon-o-link')->color('gray')
                ->url(fn () => UtmBuilder::getUrl(['page' => $page->id])),
            DeleteAction::make()->modalDescription(__('Deleting a page also deletes its visit and lead counts in the reports. Its leads are kept. To take a page offline and keep its numbers, set it to draft.')),
        ];
    }
}
