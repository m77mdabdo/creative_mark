<?php

namespace App\Filament\Marketing\Pages;

use Filament\Pages\Dashboard as BaseDashboard;

/** Home of the marketing dashboard: campaign results at a glance (widgets in app/Filament/Marketing/Widgets). */
class Dashboard extends BaseDashboard
{
    public function getTitle(): string
    {
        return __('Campaign results');
    }

    public static function getNavigationLabel(): string
    {
        return __('Campaign results');
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'md' => 2, 'lg' => 4];
    }
}
