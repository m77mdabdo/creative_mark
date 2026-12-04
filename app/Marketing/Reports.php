<?php

namespace App\Marketing;

use App\Models\CampaignLead;
use App\Models\ConsultationRequest;
use App\Models\LandingPage;
use App\Models\LandingPageStat;
use App\Models\LeadAttribution;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Campaign figures for the marketing dashboard. Every number is one grouped SQL query over indexed columns
 * (lead_attributions.utm_source/utm_campaign + created_at, landing_page_stats per day), never a query per row.
 * Leads = consultation bookings + landing-page leads.
 */
final class Reports
{
    public static function since(int $days): CarbonInterface
    {
        return now(config('consultation.timezone'))->subDays($days - 1)->startOfDay()->utc();
    }

    /** @return array{leads: int, bookings: int, landing: int, attributed: int, paid: int, views: int, landingLeads: int} */
    public static function summary(int $days): array
    {
        $since = self::since($days);
        $bookings = ConsultationRequest::query()->where('created_at', '>=', $since)->count();
        $landing = CampaignLead::query()->where('created_at', '>=', $since)->count();
        $attributed = LeadAttribution::query()->where('created_at', '>=', $since);
        $stats = LandingPageStat::query()->where('date', '>=', now(config('consultation.timezone'))->subDays($days - 1)->toDateString())
            ->selectRaw('COALESCE(SUM(views), 0) as views, COALESCE(SUM(leads), 0) as leads')->first();

        return [
            'leads' => $bookings + $landing,
            'bookings' => $bookings,
            'landing' => $landing,
            'attributed' => (clone $attributed)->count(),
            'paid' => (clone $attributed)->where(fn ($q) => $q->whereNotNull('gclid')->orWhereNotNull('fbclid')->orWhereNotNull('ttclid')->orWhereNotNull('sccid')
                ->orWhereIn('utm_medium', ['cpc', 'ppc', 'paid', 'paid_social', 'paidsocial', 'social_paid', 'display', 'ads']))->count(),
            'views' => (int) ($stats->views ?? 0),
            'landingLeads' => (int) ($stats->leads ?? 0),
        ];
    }

    /** @return list<array{source: string, leads: int}> leads per source, "direct" for leads without a campaign */
    public static function bySource(int $days): array
    {
        $since = self::since($days);
        $rows = LeadAttribution::query()->where('created_at', '>=', $since)
            ->select('utm_source', DB::raw('COUNT(*) as leads'))->groupBy('utm_source')->orderByDesc('leads')->limit(12)->get()
            ->map(fn ($r) => ['source' => (string) ($r->utm_source ?? '—'), 'leads' => (int) $r->leads])->all();
        $summary = self::summary($days);
        $direct = $summary['leads'] - $summary['attributed'];
        if ($direct > 0) {
            $rows[] = ['source' => 'direct', 'leads' => $direct];
        }
        usort($rows, fn ($a, $b) => $b['leads'] <=> $a['leads']);

        return $rows;
    }

    /** @return list<array{source: ?string, medium: ?string, campaign: string, leads: int, bookings: int, landing: int}> */
    public static function byCampaign(int $days, int $limit = 10): array
    {
        return LeadAttribution::query()->where('created_at', '>=', self::since($days))->whereNotNull('utm_campaign')
            ->select('utm_source', 'utm_medium', 'utm_campaign',
                DB::raw('COUNT(*) as leads'),
                DB::raw("SUM(CASE WHEN lead_type = 'consultation_request' THEN 1 ELSE 0 END) as bookings"),
                DB::raw("SUM(CASE WHEN lead_type = 'campaign_lead' THEN 1 ELSE 0 END) as landing"))
            ->groupBy('utm_source', 'utm_medium', 'utm_campaign')->orderByDesc('leads')->limit($limit)->get()
            ->map(fn ($r) => ['source' => $r->utm_source, 'medium' => $r->utm_medium, 'campaign' => (string) $r->utm_campaign,
                'leads' => (int) $r->leads, 'bookings' => (int) $r->bookings, 'landing' => (int) $r->landing])->all();
    }

    /** @return list<array{id: int, title: string, path: string, views: int, leads: int, rate: ?float}> */
    public static function byLandingPage(int $days): array
    {
        $from = now(config('consultation.timezone'))->subDays($days - 1)->toDateString();

        return LandingPage::query()
            ->withSum(['stats as views_sum' => fn ($q) => $q->where('date', '>=', $from)], 'views')
            ->withSum(['stats as leads_sum' => fn ($q) => $q->where('date', '>=', $from)], 'leads')
            ->orderByDesc('leads_sum')->limit(10)->get()
            ->map(fn (LandingPage $p) => [
                'id' => $p->id, 'title' => $p->title, 'path' => $p->path(),
                'views' => (int) $p->views_sum, 'leads' => (int) $p->leads_sum,
                'rate' => $p->views_sum > 0 ? round(100 * $p->leads_sum / $p->views_sum, 1) : null,
            ])->all();
    }

    /** @return array{labels: list<string>, paid: list<int>, other: list<int>} leads per day, split by paid / other */
    public static function trend(int $days): array
    {
        $tz = config('consultation.timezone');
        $dates = collect(range($days - 1, 0))->map(fn ($d) => now($tz)->subDays($d));
        $since = self::since($days);
        $all = ConsultationRequest::query()->where('created_at', '>=', $since)->pluck('created_at')
            ->merge(CampaignLead::query()->where('created_at', '>=', $since)->pluck('created_at'))
            ->countBy(fn ($at) => $at->timezone($tz)->toDateString());
        $paid = LeadAttribution::query()->where('created_at', '>=', $since)
            ->where(fn ($q) => $q->whereNotNull('gclid')->orWhereNotNull('fbclid')->orWhereNotNull('ttclid')->orWhereNotNull('sccid')->orWhereIn('utm_medium', ['cpc', 'ppc', 'paid', 'paid_social', 'paidsocial', 'social_paid', 'display', 'ads']))
            ->pluck('created_at')->countBy(fn ($at) => $at->timezone($tz)->toDateString());

        return [
            'labels' => $dates->map(fn ($d) => $d->locale(app()->getLocale())->translatedFormat('j M'))->all(),
            'paid' => $dates->map(fn ($d) => (int) ($paid[$d->toDateString()] ?? 0))->all(),
            'other' => $dates->map(fn ($d) => max(0, (int) ($all[$d->toDateString()] ?? 0) - (int) ($paid[$d->toDateString()] ?? 0)))->all(),
        ];
    }
}
