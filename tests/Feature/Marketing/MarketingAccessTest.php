<?php

namespace Tests\Feature\Marketing;

use App\Enums\Role;
use App\Models\CampaignLead;
use App\Models\LandingPage;
use App\Models\User;
use Database\Seeders\ContentSeeder;
use Database\Seeders\RbacSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** MB-01: the marketing dashboard is separate from the staff dashboard, in both directions. */
class MarketingAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
    }

    public function test_guests_are_sent_to_the_marketing_login(): void
    {
        $this->get('/marketing')->assertRedirect('/marketing/login');
        $this->get('/marketing/login')->assertOk();
    }

    public function test_a_media_buyer_works_only_in_the_marketing_dashboard(): void
    {
        $buyer = User::factory()->withRole(Role::MediaBuyer)->create();

        $this->actingAs($buyer)->get('/marketing')->assertOk();
        $this->actingAs($buyer)->get('/admin')->assertForbidden();
        $this->actingAs($buyer)->get('/admin/consultation-requests')->assertForbidden();
    }

    public function test_staff_roles_cannot_enter_the_marketing_dashboard(): void
    {
        foreach ([Role::ContentManager, Role::Editor, Role::SalesManager, Role::SalesAgent, Role::Viewer] as $role) {
            $this->actingAs(User::factory()->withRole($role)->create())->get('/marketing')->assertForbidden();
        }
    }

    public function test_a_deactivated_media_buyer_cannot_enter(): void
    {
        $buyer = User::factory()->withRole(Role::MediaBuyer)->inactive()->create();
        $this->actingAs($buyer->fresh())->get('/marketing')->assertForbidden();
    }

    public function test_super_admin_reaches_both_dashboards(): void
    {
        $admin = User::factory()->withRole(Role::SuperAdmin)->create();
        $this->actingAs($admin)->get('/marketing')->assertOk();
        $this->actingAs($admin)->get('/admin')->assertOk();
    }

    public function test_every_marketing_screen_opens_for_a_media_buyer(): void
    {
        $this->seed(ContentSeeder::class);
        $buyer = User::factory()->withRole(Role::MediaBuyer)->create();
        $page = LandingPage::create(['slug' => 'riyadh', 'locale' => 'ar', 'title' => 'Riyadh', 'status' => 'published',
            'blocks' => [['type' => 'hero', 'data' => ['headline' => 'Start in Riyadh']]]]);
        $lead = CampaignLead::create(['reference' => 'LP-261204-ABCD', 'landing_page_id' => $page->id, 'name' => 'Sara', 'phone' => '+966551234567', 'locale' => 'ar', 'consent_at' => now()]);

        foreach (['/marketing', '/marketing/tracking', '/marketing/campaign-links', '/marketing/landing-pages', '/marketing/landing-pages/create',
            "/marketing/landing-pages/{$page->id}/edit", '/marketing/campaign-leads', "/marketing/campaign-leads/{$lead->id}"] as $url) {
            $this->actingAs($buyer)->get($url)->assertOk();
        }
    }

    public function test_media_buyers_cannot_change_leads_and_sales_cannot_build_pages(): void
    {
        $buyer = User::factory()->withRole(Role::MediaBuyer)->create();
        $sales = User::factory()->withRole(Role::SalesManager)->create();
        $lead = CampaignLead::create(['reference' => 'LP-261204-ABCE', 'name' => 'Sara', 'phone' => '+966551234567', 'locale' => 'ar', 'consent_at' => now()]);

        $this->assertTrue($buyer->can('view', $lead));
        $this->assertFalse($buyer->can('update', $lead));
        $this->assertTrue($sales->can('update', $lead));
        $this->assertFalse($sales->can('create', LandingPage::class));
        $this->actingAs($buyer)->get("/marketing/campaign-leads/{$lead->id}/edit")->assertForbidden();
        $this->actingAs($sales)->get("/admin/campaign-leads/{$lead->id}/edit")->assertOk();
    }

    public function test_arabic_marketing_dashboard_has_no_untranslated_interface_text(): void
    {
        $this->seed(ContentSeeder::class);
        $admin = User::factory()->withRole(Role::SuperAdmin)->create();
        $admin->forceFill(['admin_locale' => 'ar'])->save();
        $page = LandingPage::create(['slug' => 'jeddah', 'locale' => 'ar', 'title' => 'جدة', 'status' => 'draft', 'blocks' => [['type' => 'hero', 'data' => ['headline' => 'ابدأ']]]]);
        $lead = CampaignLead::create(['reference' => 'LP-261204-ABCF', 'landing_page_id' => $page->id, 'name' => 'سارة', 'phone' => '+966551234567', 'locale' => 'ar', 'consent_at' => now()]);
        $lead->attribution()->create(['utm_source' => 'snapchat', 'utm_medium' => 'paid_social', 'utm_campaign' => 'q1']);

        $missing = [];
        app('translator')->handleMissingKeysUsing(function (string $key, array $replace, ?string $locale) use (&$missing) {
            if ($locale === 'ar' && ! str_contains($key, '::') && ! preg_match('/[^\x00-\x7F]/u', $key) && $key !== 'English') {
                $missing[$key] = true;
            }

            return $key;
        });
        $urls = ['/marketing', '/marketing/tracking', '/marketing/campaign-links', '/marketing/landing-pages', '/marketing/landing-pages/create',
            "/marketing/landing-pages/{$page->id}/edit", '/marketing/campaign-leads', "/marketing/campaign-leads/{$lead->id}",
            '/admin/campaign-leads', "/admin/campaign-leads/{$lead->id}"];
        foreach ($urls as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
        ksort($missing);
        $this->assertSame([], array_keys($missing), 'Untranslated dashboard strings (add them to lang/ar.json)');
        $this->assertNotNull(Filament::getPanel('marketing'));
    }
}
