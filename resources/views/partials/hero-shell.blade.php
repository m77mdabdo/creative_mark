{{--
    First screen painted by the server: the opening hero photo with the same layers as Hero.tsx, shown while the
    JavaScript loads. resources/js/app.tsx fades it out once React's hero has its photo, so the swap is invisible;
    the hero's own text then rises in as designed. Decorative only: the real content is rendered by React.
--}}
@php($hero = \App\Support\OpeningHero::from($page))
@if ($hero)
    <div id="cm-hero-shell" class="th-dark pointer-events-none absolute inset-x-0 top-0 z-40 overflow-hidden bg-ink {{ $hero['height'] }}" aria-hidden="true">
        <img src="{{ $hero['src'] }}" @if ($hero['srcset']) srcset="{{ $hero['srcset'] }}" sizes="100vw" @endif alt="" fetchpriority="high" decoding="async" class="absolute inset-0 h-full w-full scale-[1.28] object-cover">
        <div class="hero-light absolute inset-0"></div>
        <div class="absolute inset-0" style="background: {{ $hero['scrim'] }}"></div>
        <div class="hero-vignette absolute inset-0"></div>
        <div class="hero-grain absolute"></div>
    </div>
@endif
