<?php

namespace App\Support;

/**
 * The hero a page opens with, read from the Inertia page props: what the server needs to paint the first screen
 * before React has loaded. Mirrors Hero.tsx: the first slide's photo, or the section's own photo without slides.
 */
final class OpeningHero
{
    /** Same heights as HEIGHTS in Hero.tsx. */
    private const HEIGHTS = [
        'lg' => 'min-h-[88svh] lg:min-h-[100svh]',
        'md' => 'min-h-[72svh] lg:min-h-[78svh]',
        'sm' => 'min-h-[52svh]',
    ];

    /**
     * @param  array<string, mixed>  $page  Inertia page object (component, props, ...)
     * @return array{src: string, srcset: ?string, height: string, scrim: string}|null
     */
    public static function from(array $page): ?array
    {
        $props = $page['props'] ?? [];
        $section = $props['sections'][0] ?? null;
        if (! is_array($section) || ($section['type'] ?? null) !== 'hero') {
            return null;
        }

        $key = ($section['slides'][0]['media'] ?? null) ?: ($section['media'] ?? null);
        $image = is_string($key) ? ($props['media'][$key] ?? null) : null;
        if (! is_array($image) || empty($image['src'])) {
            return null;
        }

        $overlay = (float) ($section['style']['overlay'] ?? 40);

        return [
            'src' => (string) $image['src'],
            'srcset' => isset($image['srcset']) ? (string) $image['srcset'] : null,
            'height' => self::HEIGHTS[$section['style']['padding'] ?? 'lg'] ?? self::HEIGHTS['lg'],
            // Same gradient as the scrim in Hero.tsx.
            'scrim' => sprintf(
                'linear-gradient(180deg, rgba(8,8,9,%s) 0%%, rgba(8,8,9,%s) 45%%, rgba(8,8,9,.95) 100%%)',
                round(min(0.9, $overlay / 140), 4),
                round($overlay / 100, 4),
            ),
        ];
    }
}
