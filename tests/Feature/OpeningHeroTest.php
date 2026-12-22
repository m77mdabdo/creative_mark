<?php

namespace Tests\Feature;

use App\Support\OpeningHero;
use PHPUnit\Framework\TestCase;

class OpeningHeroTest extends TestCase
{
    private const MEDIA = ['photo' => ['src' => '/media/a-1920.webp', 'srcset' => '/media/a-1280.webp 1280w']];

    public function test_first_slide_photo_wins_over_the_section_photo(): void
    {
        $hero = OpeningHero::from(['props' => [
            'sections' => [['type' => 'hero', 'media' => 'other', 'slides' => [['media' => 'photo']], 'style' => ['overlay' => 70, 'padding' => 'md']]],
            'media' => self::MEDIA + ['other' => ['src' => '/media/b.webp']],
        ]]);

        $this->assertSame('/media/a-1920.webp', $hero['src']);
        $this->assertSame('/media/a-1280.webp 1280w', $hero['srcset']);
        $this->assertSame('min-h-[72svh] lg:min-h-[78svh]', $hero['height']);
        $this->assertSame('linear-gradient(180deg, rgba(8,8,9,0.5) 0%, rgba(8,8,9,0.7) 45%, rgba(8,8,9,.95) 100%)', $hero['scrim']);
    }

    public function test_section_photo_is_used_without_slides(): void
    {
        $hero = OpeningHero::from(['props' => ['sections' => [['type' => 'hero', 'media' => 'photo', 'slides' => []]], 'media' => self::MEDIA]]);

        $this->assertSame('/media/a-1920.webp', $hero['src']);
        $this->assertSame('min-h-[88svh] lg:min-h-[100svh]', $hero['height']);
    }

    public function test_nothing_is_painted_when_the_page_does_not_open_with_a_hero_photo(): void
    {
        $this->assertNull(OpeningHero::from(['props' => []]));
        $this->assertNull(OpeningHero::from(['props' => ['sections' => [['type' => 'faq']], 'media' => self::MEDIA]]));
        $this->assertNull(OpeningHero::from(['props' => ['sections' => [['type' => 'hero', 'media' => 'missing']], 'media' => self::MEDIA]]));
    }
}
