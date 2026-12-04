<?php

namespace App\Marketing;

use App\Models\LeadAttribution;
use Carbon\CarbonInterface;

/**
 * CSV of campaign results for the media buyer: one row per lead (bookings and landing-page leads) with its source
 * and ad click IDs, ready for offline conversion uploads. No names, phones or emails. Cells that a spreadsheet
 * would run as a formula are prefixed with an apostrophe.
 */
final class LeadExport
{
    public const HEADERS = ['reference', 'type', 'created_at', 'status', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'gclid', 'fbclid', 'ttclid', 'sccid', 'landing_path', 'conversion_time'];

    /** @return array{0: string, 1: int} path of a temporary file and the number of rows */
    public static function toFile(CarbonInterface $from, CarbonInterface $until): array
    {
        $path = tempnam(sys_get_temp_dir(), 'cm-leads-');
        $out = fopen($path, 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, self::HEADERS, escape: '');
        $count = 0;
        LeadAttribution::query()->with('lead')->whereBetween('created_at', [$from, $until])->orderBy('id')
            ->chunk(500, function ($rows) use ($out, &$count) {
                foreach ($rows as $a) {
                    $lead = $a->lead;
                    if (! $lead) {
                        continue;
                    }
                    $status = $lead->status;
                    fputcsv($out, array_map(self::cell(...), [
                        $lead->reference, $a->lead_type === 'campaign_lead' ? 'landing' : 'booking', $a->created_at?->toIso8601String(),
                        is_object($status) ? $status->value : $status,
                        $a->utm_source, $a->utm_medium, $a->utm_campaign, $a->utm_content, $a->utm_term,
                        $a->gclid, $a->fbclid, $a->ttclid, $a->sccid, $a->landing_path,
                        // Google Ads offline conversions format
                        $a->created_at?->format('Y-m-d H:i:sP'),
                    ]), escape: '');
                    $count++;
                }
            });
        fclose($out);

        return [$path, $count];
    }

    public static function cell(mixed $value): string
    {
        $value = (string) ($value ?? '');

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
