<?php

namespace App\Marketing;

use App\Models\LeadAttribution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Remembers which campaign brought a visitor, so the lead they send later carries its source.
 *
 * Rules (docs/media-buying/ARCHITECTURE.md §3):
 *  - a visit with campaign parameters or an ad click ID is a "touch" and replaces any earlier one (last touch);
 *  - a visit from another website without parameters is kept only when nothing is remembered yet (referral);
 *  - direct visits never replace a touch.
 * The touch lives in an encrypted first-party cookie and is copied onto the lead when it is created.
 */
final class Attribution
{
    public const COOKIE = 'cm_attr';

    /** Query parameter => stored field. */
    public const PARAMS = [
        'utm_source' => 'utm_source', 'utm_medium' => 'utm_medium', 'utm_campaign' => 'utm_campaign',
        'utm_term' => 'utm_term', 'utm_content' => 'utm_content',
        'gclid' => 'gclid', 'fbclid' => 'fbclid', 'ttclid' => 'ttclid', 'ScCid' => 'sccid',
    ];

    private const CLICK_IDS = ['gclid', 'fbclid', 'ttclid', 'sccid'];

    /** When the link has a click ID but no utm_source, the network is known from the ID. */
    private const NETWORK_BY_CLICK_ID = ['gclid' => 'google', 'fbclid' => 'facebook', 'ttclid' => 'tiktok', 'sccid' => 'snapchat'];

    /** @return array<string, string|null>|null the touch this request brings, if any */
    public static function fromRequest(Request $request): ?array
    {
        $touch = [];
        foreach (self::PARAMS as $param => $field) {
            $value = $request->query($param);
            if (is_string($value) && ($clean = self::clean($value, in_array($field, self::CLICK_IDS, true) ? 255 : 150)) !== null) {
                $touch[$field] = $clean;
            }
        }
        if ($touch !== []) {
            if (! isset($touch['utm_source'])) {
                foreach (self::NETWORK_BY_CLICK_ID as $field => $network) {
                    if (isset($touch[$field])) {
                        $touch['utm_source'] = $network;
                        $touch['utm_medium'] ??= 'paid';
                        break;
                    }
                }
            }

            return [...$touch, ...self::context($request)];
        }

        $referrer = self::referrerHost($request);
        if ($referrer !== null) {
            return ['utm_source' => $referrer, 'utm_medium' => 'referral', ...self::context($request)];
        }

        return null;
    }

    /** True when this touch should replace what the visitor already has. */
    public static function replaces(array $touch, ?array $current): bool
    {
        return $current === null || ($touch['utm_medium'] ?? null) !== 'referral';
    }

    /** @return array<string, string|null>|null the remembered touch, re-checked (the cookie is never trusted as is) */
    public static function current(Request $request): ?array
    {
        $raw = $request->cookie(self::COOKIE);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (! is_array($data)) {
            return null;
        }
        $clean = [];
        foreach ([...array_values(self::PARAMS), 'landing_path', 'referrer_host', 'touched_at'] as $field) {
            $value = $data[$field] ?? null;
            if (is_string($value) && ($v = self::clean($value, $field === 'landing_path' ? 300 : 255)) !== null) {
                $clean[$field] = $v;
            }
        }

        return $clean === [] ? null : $clean;
    }

    public static function cookie(array $touch): Cookie
    {
        return cookie(self::COOKIE, json_encode($touch, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 60 * 24 * (int) config('marketing.attribution_days'), httpOnly: true, sameSite: 'lax');
    }

    /** Copies the visitor's remembered touch onto a new lead. Nothing is written for direct visitors. */
    public static function attach(Model $lead, Request $request): ?LeadAttribution
    {
        $touch = self::current($request);
        if ($touch === null || ! method_exists($lead, 'attribution')) {
            return null;
        }
        $touchedAt = isset($touch['touched_at']) && ctype_digit($touch['touched_at']) ? now()->setTimestamp((int) $touch['touched_at']) : null;

        return $lead->attribution()->create([
            ...array_intersect_key($touch, array_flip([...array_values(self::PARAMS), 'landing_path', 'referrer_host'])),
            'touched_at' => $touchedAt,
        ]);
    }

    /**
     * Plain text only: tags, control characters and anything outside letters, numbers and common URL punctuation
     * are removed, and the length is capped.
     */
    public static function clean(string $value, int $max = 150): ?string
    {
        $value = strip_tags(rawurldecode($value));
        $value = preg_replace('/[^\p{L}\p{N}\s._\-+:\/|%@=~,()]/u', '', $value) ?? '';
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        return $value === '' ? null : Str::limit($value, $max, '');
    }

    /** @return array{landing_path: ?string, referrer_host: ?string, touched_at: string} */
    private static function context(Request $request): array
    {
        return [
            'landing_path' => self::clean('/'.ltrim($request->path(), '/'), 300),
            'referrer_host' => self::referrerHost($request),
            'touched_at' => (string) now()->getTimestamp(),
        ];
    }

    /** Host of the page that linked here, when it is another website. */
    private static function referrerHost(Request $request): ?string
    {
        $host = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return null;
        }
        $host = strtolower(preg_replace('/^www\./', '', $host));
        $own = strtolower(preg_replace('/^www\./', '', (string) parse_url((string) config('app.url'), PHP_URL_HOST)));
        if ($host === $own || $host === $request->getHost() || str_ends_with($host, '.'.$own)) {
            return null;
        }

        return self::clean($host, 190);
    }
}
