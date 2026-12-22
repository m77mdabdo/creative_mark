<?php

namespace Tests\Feature;

use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pages that open with a hero get its photo painted by the server, so the first screen does not wait for the scripts. */
class HeroShellTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
    }

    public function test_home_page_paints_its_first_hero_photo_before_the_scripts(): void
    {
        $html = $this->get('/en')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'id="cm-hero-shell"'));
        $this->assertMatchesRegularExpression('#<div id="cm-hero-shell"[^>]* aria-hidden="true">#', $html);
        $this->assertMatchesRegularExpression(
            '#<img src="/media/hero/hero-riyadh-kingdom-dusk-\d+\.webp"\s+srcset="[^"]*hero-riyadh-kingdom-dusk-1280\.webp 1280w[^"]*" sizes="100vw"\s+alt="" fetchpriority="high"#',
            $html,
        );
        $this->assertLessThan(strpos($html, 'data-page="app"'), strpos($html, 'id="cm-hero-shell"'));
    }

    public function test_pages_without_an_opening_hero_have_no_painted_photo(): void
    {
        $html = $this->get('/en/consultation')->assertOk()->getContent();

        $this->assertStringNotContainsString('cm-hero-shell', $html);
    }
}
