<?php

namespace Tests\Feature\Marketing;

use App\Marketing\CampaignLink;
use App\Marketing\LeadExport;
use App\Marketing\MetaConversions;
use App\Marketing\Reports;
use App\Marketing\TrackingSettings;
use App\Models\CampaignLead;
use App\Models\ConsultationRequest;
use App\Models\LandingPage;
use App\Models\LandingPageStat;
use Database\Seeders\ContentSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** MB-06 reports, link builder and export; MB-07 Meta Conversions API. */
class ReportsAndConversionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, ContentSeeder::class]);
    }

    private function campaignLead(string $ref, ?array $source = null, array $extra = []): CampaignLead
    {
        $lead = CampaignLead::create(['reference' => $ref, 'name' => 'Sara', 'phone' => '+966551234567', 'email' => 'Sara@Example.org ', 'country' => 'sa', 'locale' => 'en', 'consent_at' => now(), ...$extra]);
        if ($source) {
            $lead->attribution()->create($source);
        }

        return $lead;
    }

    private function booking(string $ref, ?array $source = null): ConsultationRequest
    {
        $booking = ConsultationRequest::create(['reference' => $ref, 'name' => 'Omar', 'email' => 'o@example.org', 'phone' => '+201001234567',
            'meeting_mode' => 'video', 'preferred_date' => now()->addDays(3)->toDateString(), 'preferred_slot' => '10:00', 'locale' => 'en', 'consent_at' => now(), 'stage' => 'ready']);
        if ($source) {
            $booking->attribution()->create($source);
        }

        return $booking;
    }

    public function test_reports_group_leads_by_source_campaign_and_page(): void
    {
        $page = LandingPage::create(['slug' => 'a', 'locale' => 'en', 'title' => 'Page A', 'status' => 'published', 'blocks' => []]);
        $this->campaignLead('LP-1', ['utm_source' => 'snapchat', 'utm_medium' => 'paid_social', 'utm_campaign' => 'q1', 'sccid' => 'x'], ['landing_page_id' => $page->id]);
        $this->campaignLead('LP-2', ['utm_source' => 'snapchat', 'utm_medium' => 'paid_social', 'utm_campaign' => 'q1']);
        $this->booking('CM-1', ['utm_source' => 'google', 'utm_medium' => 'organic', 'utm_campaign' => 'brand']);
        $this->booking('CM-2');
        $this->booking('CM-OLD')->forceFill(['created_at' => now()->subDays(60)])->save();
        LandingPageStat::bump($page->id, 'views');
        LandingPageStat::bump($page->id, 'views');
        LandingPageStat::bump($page->id, 'views');
        LandingPageStat::bump($page->id, 'views');
        LandingPageStat::bump($page->id, 'leads');

        $s = Reports::summary(30);
        $this->assertSame(['leads' => 4, 'bookings' => 2, 'landing' => 2, 'attributed' => 3, 'paid' => 2, 'views' => 4, 'landingLeads' => 1], $s);
        $this->assertSame([['source' => 'snapchat', 'leads' => 2], ['source' => 'google', 'leads' => 1], ['source' => 'direct', 'leads' => 1]], Reports::bySource(30));
        $this->assertSame(['source' => 'snapchat', 'medium' => 'paid_social', 'campaign' => 'q1', 'leads' => 2, 'bookings' => 0, 'landing' => 2], Reports::byCampaign(30)[0]);
        $this->assertSame(25.0, Reports::byLandingPage(30)[0]['rate']);
        $this->assertSame(1, LandingPageStat::count(), 'one row per page per day');
    }

    public function test_export_has_click_ids_but_no_personal_data_and_no_formulas(): void
    {
        $this->campaignLead('LP-3', ['utm_source' => '=HYPERLINK("http://x")', 'utm_campaign' => 'q1', 'gclid' => 'Cj0KCQ']);
        [$path, $count] = LeadExport::toFile(now()->subDay(), now()->addDay());
        $csv = file_get_contents($path);
        @unlink($path);

        $this->assertSame(1, $count);
        $this->assertStringStartsWith("\xEF\xBB\xBF".'reference,type,created_at', $csv);
        $this->assertStringContainsString('Cj0KCQ', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('Sara', $csv);
        $this->assertStringNotContainsString('966551234567', $csv);
    }

    public function test_campaign_links_stay_on_this_site_and_keep_platform_placeholders(): void
    {
        config(['app.url' => 'https://www.creativemaark.com']);
        $this->assertSame('https://www.creativemaark.com/ar/lp/riyadh?utm_source=snapchat&utm_medium=paid_social&utm_campaign=riyadh-q1',
            CampaignLink::build('/ar/lp/riyadh', ['source' => 'Snapchat', 'medium' => 'paid_social', 'campaign' => 'Riyadh Q1']));
        $this->assertStringContainsString('utm_campaign={{campaign.name}}', CampaignLink::build('/en', ['campaign' => '{{campaign.name}}']));
        $this->assertStringContainsString('utm_campaign=__CAMPAIGN_NAME__', CampaignLink::build('/en', ['campaign' => '__CAMPAIGN_NAME__']));
        $this->assertNull(CampaignLink::build('https://evil.example/', []));
        $this->assertNull(CampaignLink::build('//evil.example', []));
    }

    private function enableMeta(): void
    {
        TrackingSettings::save(['meta_pixel_id' => '123456789012345', 'meta_capi_enabled' => true, 'meta_capi_token' => 'EAAG'.str_repeat('a1', 20), 'consent_required' => true]);
    }

    public function test_meta_gets_a_hashed_lead_with_the_same_event_id(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);
        $this->enableMeta();
        $lead = $this->campaignLead('LP-261204-ABCD');

        $sent = app(MetaConversions::class)->sendLead($lead, 'https://www.creativemaark.com/en/lp/a', ['consented' => true, 'ip' => '10.0.0.1', 'ua' => 'Safari', 'fbp' => null, 'fbc' => 'fb.1.1700000000000.IwAR1']);

        $this->assertTrue($sent);
        Http::assertSent(function (Request $r) {
            $event = $r['data'][0];

            return str_starts_with($r->url(), 'https://graph.facebook.com/'.config('marketing.meta_graph_version').'/123456789012345/events?access_token=')
                && $event['event_name'] === 'Lead' && $event['event_id'] === 'LP-261204-ABCD' && $event['action_source'] === 'website'
                && $event['user_data']['em'] === [hash('sha256', 'sara@example.org')]
                && $event['user_data']['ph'] === [hash('sha256', '966551234567')]
                && $event['user_data']['fbc'] === 'fb.1.1700000000000.IwAR1'
                && ! str_contains(json_encode($r->data()), 'Sara');
        });
        $this->assertNotNull($lead->fresh()->server_event_at);
    }

    public function test_meta_gets_nothing_without_consent_or_when_switched_off(): void
    {
        Http::fake();
        $lead = $this->campaignLead('LP-261204-ABCE');
        $client = ['consented' => true, 'ip' => null, 'ua' => null, 'fbp' => null, 'fbc' => null];

        $this->assertFalse(app(MetaConversions::class)->sendLead($lead, 'https://x', $client));
        $this->enableMeta();
        $this->assertFalse(app(MetaConversions::class)->sendLead($lead, 'https://x', [...$client, 'consented' => false]));
        Http::assertNothingSent();
    }

    public function test_meta_failures_are_logged_without_breaking_anything(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid token']], 400)]);
        $this->enableMeta();
        $lead = $this->campaignLead('LP-261204-ABCF');

        $this->assertFalse(app(MetaConversions::class)->sendLead($lead, 'https://x', ['consented' => true, 'ip' => null, 'ua' => null, 'fbp' => null, 'fbc' => null]));
        $this->assertNull($lead->fresh()->server_event_at);
    }

    public function test_phone_numbers_are_normalised_for_meta(): void
    {
        $this->assertSame('966551234567', MetaConversions::phone('+966 55 123 4567'));
        $this->assertSame('966551234567', MetaConversions::phone('00966551234567'));
        $this->assertSame('966551234567', MetaConversions::phone('0551234567'));
        $this->assertSame('201001234567', MetaConversions::phone('+20 100 123 4567'));
    }
}
