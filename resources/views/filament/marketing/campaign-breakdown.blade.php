@php
    $th = 'px-3 py-2 text-start text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400';
    $td = 'px-3 py-2.5 text-sm text-gray-700 dark:text-gray-200';
    $max = max(1, collect($sources)->max('leads'));
@endphp
<x-filament-widgets::widget>
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4">
        <div class="inline-flex rounded-lg border border-gray-200 p-0.5 dark:border-white/10" role="group" aria-label="{{ __('Period') }}">
            @foreach ([7, 30, 90] as $d)
                <button type="button" wire:click="setDays({{ $d }})" @class(['rounded-md px-3 py-1.5 text-sm font-medium transition', 'bg-primary-500 text-gray-950' => $days === $d, 'text-gray-600 hover:text-gray-950 dark:text-gray-300' => $days !== $d]) aria-pressed="{{ $days === $d ? 'true' : 'false' }}">
                    {{ trans_choice(':days days', $d, ['days' => $d]) }}
                </button>
            @endforeach
        </div>
        {{ $this->exportAction }}
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <x-filament::section :heading="__('Leads by source')">
            @forelse ($sources as $row)
                <div class="mb-3">
                    <div class="flex justify-between text-sm"><span dir="ltr" class="font-medium text-gray-800 dark:text-gray-100">{{ $row['source'] === 'direct' ? __('Direct') : $row['source'] }}</span><span class="tabular-nums text-gray-500">{{ $row['leads'] }}</span></div>
                    <div class="mt-1 h-1.5 rounded-full bg-gray-100 dark:bg-white/5"><div class="h-1.5 rounded-full bg-primary-500" style="width: {{ (int) round(100 * $row['leads'] / $max) }}%"></div></div>
                </div>
            @empty
                <p class="text-sm text-gray-500">{{ __('No leads in this period yet.') }}</p>
            @endforelse
        </x-filament::section>

        <x-filament::section :heading="__('Top campaigns')" class="lg:col-span-2">
            @if ($campaigns)
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead><tr><th class="{{ $th }}">{{ __('Campaign') }}</th><th class="{{ $th }}">{{ __('Source') }}</th><th class="{{ $th }}">{{ __('Leads') }}</th><th class="{{ $th }}">{{ __('Bookings') }}</th><th class="{{ $th }}">{{ __('Landing page') }}</th></tr></thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                            @foreach ($campaigns as $c)
                                <tr><td class="{{ $td }} font-medium" dir="ltr">{{ $c['campaign'] }}</td><td class="{{ $td }}" dir="ltr">{{ trim(($c['source'] ?? '').' / '.($c['medium'] ?? ''), ' /') }}</td><td class="{{ $td }} tabular-nums">{{ $c['leads'] }}</td><td class="{{ $td }} tabular-nums">{{ $c['bookings'] }}</td><td class="{{ $td }} tabular-nums">{{ $c['landing'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-sm text-gray-500">{{ __('No campaign leads yet. Use the campaign link builder so every ad carries utm_campaign.') }}</p>
            @endif
        </x-filament::section>

        <x-filament::section :heading="__('Landing pages')" class="lg:col-span-3">
            @if ($pages)
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead><tr><th class="{{ $th }}">{{ __('Page') }}</th><th class="{{ $th }}">{{ __('Views') }}</th><th class="{{ $th }}">{{ __('Leads') }}</th><th class="{{ $th }}">{{ __('Conversion rate') }}</th></tr></thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                            @foreach ($pages as $p)
                                <tr><td class="{{ $td }}"><span class="font-medium">{{ $p['title'] }}</span> <span class="text-xs text-gray-400" dir="ltr">{{ $p['path'] }}</span></td><td class="{{ $td }} tabular-nums">{{ number_format($p['views']) }}</td><td class="{{ $td }} tabular-nums">{{ $p['leads'] }}</td><td class="{{ $td }} tabular-nums">{{ $p['rate'] === null ? '—' : $p['rate'].'%' }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-sm text-gray-500">{{ __('No landing pages yet.') }}</p>
            @endif
        </x-filament::section>
    </div>
    <x-filament-actions::modals />
</x-filament-widgets::widget>
