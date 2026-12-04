<?php

namespace App\Filament\Marketing\Actions;

use App\Audit\Audit;
use App\Marketing\LeadExport;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;

/** Download of campaign results as CSV (App\Marketing\LeadExport): sources and click IDs, no contact details. */
final class ExportLeadsAction
{
    public static function make(): Action
    {
        return Action::make('exportLeads')->label(__('Export CSV'))->icon('heroicon-o-arrow-down-tray')->color('gray')
            ->visible(fn () => (bool) auth()->user()?->can('marketing.export'))
            ->modalHeading(__('Export campaign results'))
            ->modalDescription(__('One row per lead with its source and ad click IDs (for offline conversion uploads). No names, phones or emails.'))
            ->modalSubmitActionLabel(__('Download'))
            ->schema([
                DatePicker::make('from')->label(__('Received from'))->required()->default(now()->subDays(30)->toDateString()),
                DatePicker::make('until')->label(__('Received until'))->required()->afterOrEqual('from')->default(now()->toDateString()),
            ])
            ->action(function (array $data) {
                abort_unless(auth()->user()?->can('marketing.export'), 403);
                $tz = config('consultation.timezone');
                [$path, $count] = LeadExport::toFile(now($tz)->parse($data['from'], $tz)->startOfDay()->utc(), now($tz)->parse($data['until'], $tz)->endOfDay()->utc());
                if ($count === 0) {
                    @unlink($path);
                    Notification::make()->warning()->title(__('No campaign leads in these dates.'))->send();

                    return null;
                }
                Audit::record('exported', null, __(':count campaign leads', ['count' => $count]), type: 'LeadAttribution');

                return response()->download($path, 'creative-mark-campaign-leads-'.now($tz)->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8'])->deleteFileAfterSend();
            });
    }
}
