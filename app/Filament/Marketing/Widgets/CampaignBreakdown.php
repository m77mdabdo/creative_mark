<?php

namespace App\Filament\Marketing\Widgets;

use App\Filament\Marketing\Actions\ExportLeadsAction;
use App\Marketing\Reports;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Widgets\Widget;

/** Which sources, campaigns and landing pages bring leads (switchable period). */
class CampaignBreakdown extends Widget implements HasActions, HasSchemas
{
    use InteractsWithActions, InteractsWithSchemas;

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.marketing.campaign-breakdown';

    public int $days = 30;

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('marketing.access');
    }

    public function setDays(int $days): void
    {
        $this->days = in_array($days, [7, 30, 90], true) ? $days : 30;
    }

    public function exportAction(): Action
    {
        return ExportLeadsAction::make()->name('export');
    }

    protected function getViewData(): array
    {
        return [
            'sources' => Reports::bySource($this->days),
            'campaigns' => Reports::byCampaign($this->days),
            'pages' => Reports::byLandingPage($this->days),
        ];
    }
}
