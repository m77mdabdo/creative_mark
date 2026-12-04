<?php

namespace Tests\Feature\Marketing;

use App\Enums\Role;
use App\Filament\Marketing\Pages\EditTracking;
use App\Http\Middleware\SecurityHeaders;
use App\Marketing\TrackingSettings;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\ContentSeeder;
use Database\Seeders\RbacSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** MB-02: advertising tags are set from the marketing dashboard and reach public pages as JSON only. */
class TrackingSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const VALID = [
        'gtm_id' => 'gtm-abc1234', 'ga4_id' => 'G-ABCDEF1234', 'google_ads_id' => 'AW-123456789', 'google_ads_lead_label' => 'AbC-D_efG123',
        'meta_pixel_id' => '123456789012345', 'tiktok_pixel_id' => 'c1a2b3c4d5e6f7g8h9i0', 'snap_pixel_id' => 'A1B2C3D4-1111-2222-3333-ABCDEFABCDEF',
        'consent_required' => true,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, ContentSeeder::class]);
        Filament::setCurrentPanel(Filament::getPanel('marketing'));
    }

    public function test_a_media_buyer_saves_ids_and_they_are_normalised(): void
    {
        $buyer = User::factory()->withRole(Role::MediaBuyer)->create();

        Livewire::actingAs($buyer)->test(EditTracking::class)->fillForm(self::VALID)->call('save')->assertHasNoFormErrors();

        $all = TrackingSettings::all();
        $this->assertSame('GTM-ABC1234', $all['gtm_id']);
        $this->assertSame('C1A2B3C4D5E6F7G8H9I0', $all['tiktok_pixel_id']);
        $this->assertSame('a1b2c3d4-1111-2222-3333-abcdefabcdef', $all['snap_pixel_id']);
        $this->assertSame('AbC-D_efG123', $all['google_ads_lead_label']);
        $this->assertTrue(ActivityLog::query()->where('subject_type', 'TrackingSettings')->exists());
    }

    public function test_invalid_or_injected_ids_are_rejected(): void
    {
        $buyer = User::factory()->withRole(Role::MediaBuyer)->create();

        Livewire::actingAs($buyer)->test(EditTracking::class)
            ->fillForm(['gtm_id' => 'GTM-1"></script><script>alert(1)</script>', 'meta_pixel_id' => 'abc', 'snap_pixel_id' => 'not-a-uuid'])
            ->call('save')->assertHasFormErrors(['gtm_id', 'meta_pixel_id', 'snap_pixel_id']);

        $this->assertNull(TrackingSettings::get('gtm_id'));
        $this->expectException(\InvalidArgumentException::class);
        TrackingSettings::save(['gtm_id' => '<script>']);
    }

    public function test_only_marketing_roles_open_the_screen(): void
    {
        $this->actingAs(User::factory()->withRole(Role::MediaBuyer)->create())->get('/marketing/tracking')->assertOk();
        $this->actingAs(User::factory()->withRole(Role::ContentManager)->create())->get('/marketing/tracking')->assertForbidden();
    }

    public function test_public_pages_get_the_ids_as_json_and_dashboards_never_do(): void
    {
        $this->get('/en')->assertOk()->assertDontSee('window.cmTracking', false);

        TrackingSettings::save(self::VALID);
        $this->get('/en')->assertOk()
            ->assertSee('window.cmTracking = {"gtm":"GTM-ABC1234"', false)
            ->assertSee('"meta":"123456789012345"', false)
            ->assertSee('"consentRequired":true', false);

        $admin = User::factory()->withRole(Role::SuperAdmin)->create();
        $this->actingAs($admin)->get('/admin')->assertOk()->assertDontSee('cmTracking', false);
        $this->actingAs($admin)->get('/marketing')->assertOk()->assertDontSee('cmTracking', false);
    }

    public function test_staff_previews_load_no_tags(): void
    {
        TrackingSettings::save(self::VALID);
        $manager = User::factory()->withRole(Role::ContentManager)->create();
        $this->actingAs($manager)->get('/preview?path=/&locale=en');
        $this->actingAs($manager)->get('/en')->assertOk()->assertDontSee('window.cmTracking', false);
    }

    public function test_the_conversions_token_is_encrypted_and_never_rendered(): void
    {
        $buyer = User::factory()->withRole(Role::MediaBuyer)->create();
        $token = 'EAAG'.str_repeat('x1Y2z3', 10);

        Livewire::actingAs($buyer)->test(EditTracking::class)
            ->fillForm([...self::VALID, 'meta_capi_enabled' => true, 'meta_capi_token' => $token])->call('save')->assertHasNoFormErrors()
            ->assertSet('data.meta_capi_token', null);

        $stored = Setting::query()->where('group', 'tracking')->where('key', 'meta_capi_token')->sole();
        $this->assertTrue($stored->is_sensitive);
        $this->assertStringNotContainsString($token, json_encode($stored->value));
        $this->assertSame($token, TrackingSettings::metaToken());
        $this->actingAs($buyer)->get('/marketing/tracking')->assertOk()->assertDontSee($token);
        $this->get('/en')->assertDontSee($token);

        // Saving again with the field empty keeps the token.
        Livewire::actingAs($buyer)->test(EditTracking::class)->fillForm(self::VALID)->call('save');
        $this->assertSame($token, TrackingSettings::metaToken());
    }

    public function test_csp_report_only_lists_the_ad_platforms(): void
    {
        foreach (['https://www.googletagmanager.com', 'https://connect.facebook.net', 'https://*.tiktok.com', 'https://sc-static.net'] as $host) {
            $this->assertStringContainsString($host, SecurityHeaders::POLICY);
        }
        $this->assertStringContainsString("object-src 'none'", SecurityHeaders::POLICY);
    }
}
