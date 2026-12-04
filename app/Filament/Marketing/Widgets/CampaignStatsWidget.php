<?php

namespace App\Filament\Marketing\Widgets;

use App\Marketing\Reports;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Headline campaign figures for the last 30 days. */
class CampaignStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '120s';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('marketing.access');
    }

    protected function getColumns(): int|array
    {
        return ['default' => 2, 'lg' => 4];
    }

    protected function getStats(): array
    {
        $s = Reports::summary(30);
        $trend = Reports::trend(14);

        return [
            Stat::make(__('Leads (30 days)'), $s['leads'])
                ->description(__(':bookings bookings · :landing landing page', ['bookings' => $s['bookings'], 'landing' => $s['landing']]))
                ->chart(array_map(fn ($a, $b) => $a + $b, $trend['paid'], $trend['other']))->color('warning'),
            Stat::make(__('From paid ads'), $s['paid'])
                ->description($s['leads'] ? __(':percent% of all leads', ['percent' => round(100 * $s['paid'] / $s['leads'])]) : '—')
                ->chart($trend['paid'])->color('success'),
            Stat::make(__('Landing page views'), number_format($s['views']))->description(__('Last 30 days'))->color('info'),
            Stat::make(__('Landing page conversion'), $s['views'] ? round(100 * $s['landingLeads'] / $s['views'], 1).'%' : '—')
                ->description(__('Leads ÷ views'))->color('primary'),
        ];
    }
}
