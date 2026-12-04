<?php

namespace App\Filament\Marketing\Widgets;

use App\Marketing\Reports;
use Filament\Widgets\ChartWidget;

/** Leads per day over 30 days, paid ads stacked on everything else. */
class LeadsTrendChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '280px';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('marketing.access');
    }

    public function getHeading(): string
    {
        return __('Leads in the last 30 days');
    }

    protected function getData(): array
    {
        $t = Reports::trend(30);

        return [
            'datasets' => [
                ['label' => __('From paid ads'), 'data' => $t['paid'], 'backgroundColor' => '#d4a24c', 'borderRadius' => 4, 'stack' => 'leads'],
                ['label' => __('Other'), 'data' => $t['other'], 'backgroundColor' => 'rgba(161, 161, 170, .45)', 'borderRadius' => 4, 'stack' => 'leads'],
            ],
            'labels' => $t['labels'],
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return ['scales' => ['x' => ['stacked' => true], 'y' => ['stacked' => true, 'beginAtZero' => true, 'ticks' => ['precision' => 0]]]];
    }
}
