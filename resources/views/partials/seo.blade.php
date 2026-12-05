@php
    // Head tags in the first HTML response, for search engines and link previews (WhatsApp, X, LinkedIn) that
    // do not run JavaScript. React's <Head> takes over title and description after the page loads.
    $props = $page['props'] ?? [];
    $isLanding = ($page['component'] ?? null) === 'LandingPage';
    $seoTitle = $isLanding ? ($props['page']['title'] ?? null) : ($props['seo']['title'] ?? $props['title'] ?? null);
    $seoTitle = filled($seoTitle) ? $seoTitle : 'Creative Mark';
    $seoDescription = $isLanding ? ($props['page']['description'] ?? null) : ($props['seo']['description'] ?? null);
    $base = rtrim(config('app.url'), '/');
    $locale = app()->getLocale();
    $segments = request()->segments();
    $localized = isset($segments[0]) && \App\Support\Locales::isSupported($segments[0]);
    $rest = $localized ? implode('/', array_slice($segments, 1)) : null;
    $canonical = $base.'/'.implode('/', $segments);
    $indexable = ! $isLanding && $localized && ($page['component'] ?? null) !== 'ErrorPage';
    $ogImage = $base.'/media/og/creative-mark-og.jpg';
@endphp
<title>{{ $seoTitle }}</title>
@if (filled($seoDescription))
    <meta name="description" content="{{ \Illuminate\Support\Str::limit(strip_tags($seoDescription), 300) }}" data-inertia>
@endif
@unless ($indexable)
    <meta name="robots" content="noindex, nofollow" data-inertia>
@endunless
<link rel="canonical" href="{{ $canonical }}">
@if ($indexable)
    @foreach (\App\Support\Locales::codes() as $code)
        <link rel="alternate" hreflang="{{ \App\Support\Locales::tag($code) }}" href="{{ $base.'/'.$code.($rest !== '' ? '/'.$rest : '') }}">
    @endforeach
    <link rel="alternate" hreflang="x-default" href="{{ $base.'/'.\App\Support\Locales::FALLBACK.($rest !== '' ? '/'.$rest : '') }}">
@endif
<meta property="og:site_name" content="Creative Mark">
<meta property="og:type" content="{{ ($page['component'] ?? null) === 'NewsArticlePage' ? 'article' : 'website' }}">
<meta property="og:locale" content="{{ str_replace('-', '_', \App\Support\Locales::tag($locale)) }}">
<meta property="og:url" content="{{ $canonical }}">
<meta property="og:title" content="{{ $seoTitle }}" data-inertia>
@if (filled($seoDescription))
    <meta property="og:description" content="{{ \Illuminate\Support\Str::limit(strip_tags($seoDescription), 300) }}" data-inertia>
@endif
<meta property="og:image" content="{{ $ogImage }}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:image" content="{{ $ogImage }}">
@if ($indexable)
    @php
        $contact = \App\Models\Setting::group('contact');
        $organization = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => 'Creative Mark',
            'url' => $base,
            'logo' => $base.'/brand/lockup-gold.png',
            'telephone' => $contact['phone'] ?? null,
            'sameAs' => array_values(array_filter((array) (\App\Models\Setting::group('social')['links'] ?? []))) ?: null,
        ]);
    @endphp
    <script type="application/ld+json">@json($organization, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)</script>
@endif
