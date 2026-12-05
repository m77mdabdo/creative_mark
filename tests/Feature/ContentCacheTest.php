<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\LandingPage;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\ContentSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Shared hosting allows only a few database connections at once, so a repeat page view must not need one. */
class ContentCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
    }

    private function queriesFor(string $url): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    public function test_a_repeat_visit_to_a_public_page_needs_no_database_query(): void
    {
        foreach (['/ar', '/en/about', '/ar/services/company-formation', '/ar/regions/riyadh', '/en/faq'] as $url) {
            $this->assertGreaterThan(0, $this->queriesFor($url), $url);
            $this->assertSame(0, $this->queriesFor($url), $url);
        }
    }

    public function test_a_published_change_shows_on_the_next_visit(): void
    {
        $this->get('/en')->assertInertia(fn (Assert $p) => $p->where('site.whatsapp', '+966 57 527 0141'));

        Setting::query()->where('group', 'contact')->where('key', 'whatsapp')->first()->update(['value' => '+966 55 000 1111']);

        $this->get('/en')->assertInertia(fn (Assert $p) => $p->where('site.whatsapp', '+966 55 000 1111'));
    }

    public function test_staff_always_read_the_database(): void
    {
        $this->seed(RbacSeeder::class);
        $this->get('/ar')->assertOk();
        $this->actingAs(User::factory()->withRole(Role::SuperAdmin)->create());

        $this->assertGreaterThan(0, $this->queriesFor('/ar'));
    }

    public function test_a_campaign_landing_page_is_served_from_the_cache_and_still_counts_the_visit(): void
    {
        $page = LandingPage::create(['slug' => 'riyadh', 'locale' => 'ar', 'title' => 'ابدأ في الرياض', 'status' => 'published',
            'blocks' => [['type' => 'hero', 'data' => ['headline' => 'ابدأ']]]]);

        $this->get('/ar/lp/riyadh')->assertOk();
        $this->assertSame(1, (int) DB::table('landing_page_stats')->where('landing_page_id', $page->id)->value('views'));

        // Same visitor again: no query at all.
        $this->assertSame(0, $this->queriesFor('/ar/lp/riyadh'));

        $page->update(['title' => 'ابدأ في جدة']);
        $this->get('/ar/lp/riyadh')->assertInertia(fn (Assert $p) => $p->where('page.title', 'ابدأ في جدة'));

        $page->update(['status' => 'draft']);
        $this->get('/ar/lp/riyadh')->assertNotFound();
    }
}
