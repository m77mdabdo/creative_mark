<?php

namespace Tests\Feature\Marketing;

use App\Consultation\Calendar;
use App\Enums\Role;
use App\Marketing\Attribution;
use App\Models\ConsultationRequest;
use App\Models\LeadAttribution;
use App\Models\User;
use Database\Seeders\ContentSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** MB-03: the campaign a visitor came from is remembered and saved on the lead. */
class AttributionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, ContentSeeder::class]);
        Mail::fake();
    }

    private function booking(): array
    {
        return [
            'service' => 'company-formation', 'region' => 'riyadh', 'stage' => 'ready', 'name' => 'Sara Ahmed', 'email' => 'sara@example.org',
            'phone' => '+966 55 123 4567', 'country' => 'eg', 'meeting_mode' => 'video', 'preferred_date' => app(Calendar::class)->dates()[0],
            'preferred_slot' => '10:00', 'consent' => true, 'website' => '', 'form_token' => encrypt((string) (time() - 30)),
        ];
    }

    public function test_campaign_parameters_are_remembered_in_an_encrypted_cookie(): void
    {
        $response = $this->get('/en?utm_source=snapchat&utm_medium=paid_social&utm_campaign=riyadh-q1&ScCid=abc-123')->assertOk();
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === Attribution::COOKIE);

        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertStringNotContainsString('snapchat', $cookie->getValue());
        $this->assertGreaterThan(now()->addDays(80)->getTimestamp(), $cookie->getExpiresTime());
    }

    public function test_a_booking_carries_its_campaign(): void
    {
        $touch = ['utm_source' => 'snapchat', 'utm_medium' => 'paid_social', 'utm_campaign' => 'riyadh-q1', 'sccid' => 'abc-123', 'landing_path' => '/en', 'touched_at' => (string) now()->getTimestamp()];

        $this->withCookie(Attribution::COOKIE, json_encode($touch))->post('/en/consultation', $this->booking())->assertRedirect('/en/consultation/thank-you');

        $booking = ConsultationRequest::with('attribution')->sole();
        $this->assertSame('snapchat', $booking->attribution->utm_source);
        $this->assertSame('riyadh-q1', $booking->attribution->utm_campaign);
        $this->assertSame('abc-123', $booking->attribution->sccid);
        $this->assertSame('consultation_request', $booking->attribution->lead_type);
    }

    public function test_direct_visitors_get_no_source_row(): void
    {
        $this->post('/en/consultation', $this->booking())->assertRedirect();
        $this->assertSame(0, LeadAttribution::count());
    }

    public function test_click_ids_name_the_network_when_utm_source_is_missing(): void
    {
        $touch = Attribution::fromRequest(request()->create('/en?gclid=Cj0KCQ'));
        $this->assertSame('google', $touch['utm_source']);
        $this->assertSame('paid', $touch['utm_medium']);
        $this->assertSame('Cj0KCQ', $touch['gclid']);

        $this->assertSame('tiktok', Attribution::fromRequest(request()->create('/en?ttclid=E.C.P'))['utm_source']);
    }

    public function test_values_are_cleaned_and_capped(): void
    {
        $touch = Attribution::fromRequest(request()->create('/en', 'GET', [
            'utm_source' => '<script>alert(1)</script>meta', 'utm_campaign' => str_repeat('a', 400), 'utm_content' => "ad\x00\x07one",
        ]));

        $this->assertSame('alert(1)meta', $touch['utm_source']);
        $this->assertSame(150, mb_strlen($touch['utm_campaign']));
        $this->assertSame('adone', $touch['utm_content']);
        $this->assertNull(Attribution::clean('<>""'));
    }

    public function test_a_referral_never_replaces_a_campaign(): void
    {
        $campaign = ['utm_source' => 'meta', 'utm_medium' => 'paid_social'];
        $referral = Attribution::fromRequest(request()->create('/en', 'GET', [], [], [], ['HTTP_REFERER' => 'https://www.google.com/search?q=x']));

        $this->assertSame(['google.com', 'referral'], [$referral['utm_source'], $referral['utm_medium']]);
        $this->assertFalse(Attribution::replaces($referral, $campaign));
        $this->assertTrue(Attribution::replaces($referral, null));
        $this->assertTrue(Attribution::replaces(['utm_source' => 'tiktok', 'utm_medium' => 'paid_social'], $campaign));
    }

    public function test_the_bare_domain_keeps_campaign_parameters_when_redirecting(): void
    {
        // Laravel normalises the query string (sorted keys); every parameter is kept.
        $this->withHeader('Accept-Language', 'ar')->get('/?utm_source=google&utm_campaign=brand')
            ->assertRedirect('/ar?utm_campaign=brand&utm_source=google');
    }

    public function test_a_tampered_cookie_is_ignored(): void
    {
        $this->withCookie(Attribution::COOKIE, 'not json')->post('/en/consultation', $this->booking())->assertRedirect();
        $this->assertSame(0, LeadAttribution::count());
    }

    public function test_the_admin_shows_the_source_of_a_booking(): void
    {
        $touch = ['utm_source' => 'tiktok', 'utm_medium' => 'paid_social', 'utm_campaign' => 'cairo-investors'];
        $this->withCookie(Attribution::COOKIE, json_encode($touch))->post('/en/consultation', $this->booking());
        $booking = ConsultationRequest::sole();
        $admin = User::factory()->withRole(Role::SuperAdmin)->create();

        $this->actingAs($admin)->get('/admin/consultation-requests')->assertOk()->assertSee('tiktok');
        $this->actingAs($admin)->get("/admin/consultation-requests/{$booking->id}")->assertOk()->assertSee('cairo-investors');
    }
}
