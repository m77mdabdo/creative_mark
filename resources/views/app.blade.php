<!DOCTYPE html>
<html lang="{{ \App\Support\Locales::tag(app()->getLocale()) }}" dir="{{ \App\Support\Locales::dir(app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0B0B0C">
    <link rel="icon" type="image/png" href="/brand/wordmark-gold.png">
    @include('partials.seo')
    @php($tracking = \App\Marketing\TrackingSettings::forBrowser(request()))
    @if ($tracking)
        {{-- Advertising tag IDs (Marketing › Pixels and tags), loaded by resources/js/tracking after consent. --}}
        <script>window.cmTracking = @json($tracking);</script>
    @endif
    @include('partials.hero-preload')
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.tsx'])
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
