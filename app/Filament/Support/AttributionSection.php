<?php

namespace App\Filament\Support;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;

/** "Source" box on a lead: the campaign and ad click that brought it (App\Marketing\Attribution). */
final class AttributionSection
{
    public static function make(): Section
    {
        $entry = fn (string $field, string $label) => TextEntry::make("attribution.{$field}")->label($label)->placeholder('—')
            ->extraAttributes(['dir' => 'ltr'])->limit(60)->tooltip(fn ($state) => is_string($state) && mb_strlen($state) > 60 ? $state : null);

        return Section::make(__('Source'))
            ->description(fn ($record) => $record?->attribution ? null : __('Direct visit or no campaign recorded.'))
            ->schema([
                $entry('utm_source', __('Source')),
                $entry('utm_medium', __('Channel type')),
                $entry('utm_campaign', __('Campaign')),
                $entry('utm_content', __('Ad')),
                $entry('utm_term', __('Keyword')),
                TextEntry::make('attribution.click')->label(__('Ad click ID'))->placeholder('—')->extraAttributes(['dir' => 'ltr'])
                    ->state(fn ($record) => ($a = $record?->attribution) ? collect(['gclid', 'fbclid', 'ttclid', 'sccid'])->filter(fn ($k) => $a->{$k})->map(fn ($k) => "{$k}: ".str($a->{$k})->limit(24))->implode(' · ') ?: null : null),
                $entry('landing_path', __('First page')),
                $entry('referrer_host', __('Referring site')),
                TextEntry::make('attribution.touched_at')->label(__('Ad clicked'))->dateTime()->placeholder('—'),
            ]);
    }
}
