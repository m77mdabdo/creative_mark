<?php

namespace App\Marketing;

use App\Audit\Audit;
use App\Drafts\PreviewMode;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Advertising tags the media buyer sets in the marketing dashboard (Tracking settings). IDs are stored in the
 * settings table (group "tracking"), validated against strict patterns, and handed to the browser as JSON only, so
 * nothing typed in the dashboard can become script. The Meta Conversions API token is stored encrypted, never sent
 * to the browser and never shown again after saving.
 */
final class TrackingSettings
{
    public const GROUP = 'tracking';

    private const CACHE_KEY = 'cm-tracking-settings';

    /** Accepted format of each ID (what each platform shows in its own dashboard). */
    public const PATTERNS = [
        'gtm_id' => '/^GTM-[A-Z0-9]{4,12}$/',
        'ga4_id' => '/^G-[A-Z0-9]{4,16}$/',
        'google_ads_id' => '/^AW-[0-9]{6,15}$/',
        'google_ads_lead_label' => '/^[A-Za-z0-9_-]{4,64}$/',
        'meta_pixel_id' => '/^[0-9]{8,20}$/',
        'tiktok_pixel_id' => '/^[A-Z0-9]{10,30}$/',
        'snap_pixel_id' => '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/',
        'meta_test_event_code' => '/^[A-Z0-9]{4,20}$/',
    ];

    /** IDs kept as typed; the rest are upper-cased, except Snap's UUID which is lower-case. */
    private const CASE = ['google_ads_lead_label' => 'keep', 'meta_pixel_id' => 'keep', 'snap_pixel_id' => 'lower'];

    public const FLAGS = ['consent_required', 'meta_capi_enabled'];

    /** Trims an ID and puts it in the case its platform uses, so a pasted "gtm-abc1234" is accepted. */
    public static function normalise(string $key, mixed $value): ?string
    {
        if (! filled($value)) {
            return null;
        }
        $value = trim((string) $value);

        return match (self::CASE[$key] ?? 'upper') {
            'lower' => strtolower($value),
            'keep' => $value,
            default => strtoupper($value),
        };
    }

    /** @return array<string, mixed> every stored value except the token */
    public static function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function () {
            $stored = Setting::group(self::GROUP);
            $values = [];
            foreach (array_keys(self::PATTERNS) as $key) {
                $value = $stored[$key] ?? null;
                $values[$key] = is_string($value) && preg_match(self::PATTERNS[$key], $value) ? $value : null;
            }
            // Marketing tags wait for the visitor's consent unless the owner switches this off.
            $values['consent_required'] = (bool) ($stored['consent_required'] ?? true);
            $values['meta_capi_enabled'] = (bool) ($stored['meta_capi_enabled'] ?? false);

            return $values;
        });
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key] ?? null;
    }

    /**
     * What the public page needs to load the tags. Null when nothing is set, on staff previews, and for requests
     * the site never tracks.
     *
     * @return array<string, mixed>|null
     */
    public static function forBrowser(Request $request): ?array
    {
        if (app(PreviewMode::class)->active($request)) {
            return null;
        }
        $all = self::all();
        $ids = [
            'gtm' => $all['gtm_id'], 'ga4' => $all['ga4_id'], 'googleAds' => $all['google_ads_id'],
            'googleAdsLeadLabel' => $all['google_ads_id'] ? $all['google_ads_lead_label'] : null,
            'meta' => $all['meta_pixel_id'], 'tiktok' => $all['tiktok_pixel_id'], 'snap' => $all['snap_pixel_id'],
        ];
        if (array_filter($ids) === []) {
            return null;
        }

        return [...$ids, 'consentRequired' => $all['consent_required']];
    }

    /** @param array<string, mixed> $values validated form state */
    public static function save(array $values): void
    {
        $changed = [];
        $before = self::all();
        foreach (array_keys(self::PATTERNS) as $key) {
            $value = self::normalise($key, $values[$key] ?? null);
            if ($value !== null && ! preg_match(self::PATTERNS[$key], $value)) {
                throw new \InvalidArgumentException("Invalid {$key}");
            }
            self::write($key, $value);
            if ($value !== $before[$key]) {
                $changed[] = $key;
            }
        }
        foreach (self::FLAGS as $flag) {
            $value = (bool) ($values[$flag] ?? false);
            self::write($flag, $value);
            if ($value !== $before[$flag]) {
                $changed[] = $flag;
            }
        }
        if (array_key_exists('meta_capi_token', $values) && filled($values['meta_capi_token'])) {
            self::setMetaToken((string) $values['meta_capi_token']);
            $changed[] = 'meta_capi_token';
        }
        Cache::forget(self::CACHE_KEY);
        if ($changed) {
            Audit::record('updated', null, 'Tracking settings', $changed, type: 'TrackingSettings');
        }
    }

    public static function hasMetaToken(): bool
    {
        return self::metaToken() !== null;
    }

    public static function metaToken(): ?string
    {
        $row = Setting::query()->where('group', self::GROUP)->where('key', 'meta_capi_token')->first();
        if (! $row || ! is_string($row->value) || $row->value === '') {
            return null;
        }
        try {
            return Crypt::decryptString($row->value);
        } catch (Throwable) {
            return null;
        }
    }

    public static function setMetaToken(?string $token): void
    {
        // One activity-log line per save (written by save()), not one per settings row.
        Setting::withoutEvents(fn () => Setting::query()->updateOrCreate(
            ['group' => self::GROUP, 'key' => 'meta_capi_token'],
            ['value' => $token ? Crypt::encryptString(trim($token)) : null, 'is_sensitive' => true],
        ));
    }

    public static function forgetMetaToken(): void
    {
        self::setMetaToken(null);
        Audit::record('updated', null, 'Tracking settings', ['meta_capi_token'], type: 'TrackingSettings');
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private static function write(string $key, mixed $value): void
    {
        Setting::withoutEvents(fn () => Setting::query()->updateOrCreate(['group' => self::GROUP, 'key' => $key], ['value' => $value, 'is_sensitive' => false]));
        Setting::flushGroups();
    }
}
