<?php

namespace Tests\Feature;

use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The opening hero photo is the largest thing on screen, so the first HTML response asks the browser to fetch it early. */
class HeroPreloadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
    }

    public function test_home_page_preloads_its_first_hero_photo(): void
    {
        $html = $this->get('/en')->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '#<link rel="preload" as="image" href="/media/hero/hero-riyadh-kingdom-dusk-\d+\.webp"[^>]* imagesrcset="[^"]*hero-riyadh-kingdom-dusk-1280\.webp 1280w[^"]*" imagesizes="100vw"[^>]* fetchpriority="high">#',
            $html,
        );
        $this->assertSame(1, substr_count($html, 'as="image"'));
    }

    public function test_pages_without_an_opening_hero_preload_no_image(): void
    {
        $html = $this->get('/en/consultation')->assertOk()->getContent();

        $this->assertStringNotContainsString('as="image"', $html);
    }
}
