<?php

namespace Tests\Feature;

use App\Models\LandingPage;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Search engines and link previews read the first HTML response, so the head tags must be in it. */
class SeoHeadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
        config(['app.url' => 'https://www.creativemaark.com']);
    }

    public function test_public_pages_carry_title_description_canonical_and_share_tags(): void
    {
        $html = $this->get('/en/about')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<title>[^<]+</title>#', $html);
        $this->assertStringContainsString('<meta name="description" content="', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://www.creativemaark.com/en/about">', $html);
        $this->assertStringContainsString('hreflang="ar" href="https://www.creativemaark.com/ar/about"', $html);
        $this->assertStringContainsString('hreflang="x-default" href="https://www.creativemaark.com/en/about"', $html);
        $this->assertStringContainsString('<meta property="og:image" content="https://www.creativemaark.com/media/og/creative-mark-og.jpg">', $html);
        $this->assertStringContainsString('"@type":"Organization"', $html);
        $this->assertStringNotContainsString('name="robots"', $html);
        $this->assertFileExists(public_path('media/og/creative-mark-og.jpg'));
    }

    public function test_campaign_landing_pages_stay_out_of_search(): void
    {
        LandingPage::create(['slug' => 'riyadh', 'locale' => 'ar', 'title' => 'ابدأ في الرياض', 'meta_description' => 'خطة تأسيس', 'status' => 'published',
            'blocks' => [['type' => 'hero', 'data' => ['headline' => 'Start in Riyadh']]]]);

        $html = $this->get('/ar/lp/riyadh')->assertOk()->getContent();

        $this->assertStringContainsString('<title>ابدأ في الرياض</title>', $html);
        $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow"', $html);
        $this->assertStringNotContainsString('hreflang=', $html);
        $this->assertStringNotContainsString('application/ld+json', $html);
    }

    public function test_page_text_is_escaped_in_the_head(): void
    {
        LandingPage::create(['slug' => 'x', 'locale' => 'en', 'title' => '"><script>alert(1)</script>', 'status' => 'published', 'blocks' => []]);

        $html = $this->get('/en/lp/x')->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }
}
