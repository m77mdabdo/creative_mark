{{--
    The page opens with a hero photo that React only requests once the JavaScript has run. Preloading it here lets the
    browser fetch it alongside the scripts, so the photo is ready when the page first paints (LCP).
    Mirrors Hero.tsx: the first slide's photo, or the section's own photo when it has no slides.
--}}
@php
    $props = $page['props'] ?? [];
    $first = $props['sections'][0] ?? null;
    $key = ($first['type'] ?? null) === 'hero' ? (($first['slides'][0]['media'] ?? null) ?: ($first['media'] ?? null)) : null;
    $image = is_string($key) ? ($props['media'][$key] ?? null) : null;
@endphp
@if (! empty($image['src']))
    <link rel="preload" as="image" href="{{ $image['src'] }}" @if (! empty($image['srcset'])) imagesrcset="{{ $image['srcset'] }}" imagesizes="100vw" @endif fetchpriority="high">
@endif
