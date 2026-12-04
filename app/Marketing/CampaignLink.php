<?php

namespace App\Marketing;

use App\Support\Locales;

/** Builds campaign links: a page of this site plus utm_* parameters, encoded and validated. */
final class CampaignLink
{
    /** Ready-made source / medium pairs for the networks used in the Saudi market. */
    public const PRESETS = [
        'google' => ['google', 'cpc'],
        'meta' => ['facebook', 'paid_social'],
        'instagram' => ['instagram', 'paid_social'],
        'tiktok' => ['tiktok', 'paid_social'],
        'snapchat' => ['snapchat', 'paid_social'],
        'x' => ['x', 'paid_social'],
        'linkedin' => ['linkedin', 'paid_social'],
        'email' => ['newsletter', 'email'],
        'whatsapp' => ['whatsapp', 'message'],
    ];

    /**
     * A safe utm value: lowercase, spaces to dashes, only letters, numbers, dashes, underscores and dots. Platform
     * placeholders ({{campaign.name}}, __CAMPAIGN_NAME__, {keyword}) keep their exact spelling.
     */
    public static function slug(?string $value): ?string
    {
        $value = trim((string) $value);
        if (! str_contains($value, '{') && ! str_contains($value, '__')) {
            $value = mb_strtolower($value);
        }
        $value = preg_replace('/\s+/u', '-', $value) ?? '';
        $value = preg_replace('/[^\p{L}\p{N}._\-{}]/u', '', $value) ?? '';

        return $value === '' ? null : mb_substr($value, 0, 100);
    }

    /** Internal path only (starts with a locale prefix), so the builder can never produce a link to another site. */
    public static function build(string $path, array $utm): ?string
    {
        if (! preg_match('#^/('.implode('|', Locales::codes()).')(/[a-z0-9\-/]*)?$#', $path)) {
            return null;
        }
        $params = [];
        foreach (['source', 'medium', 'campaign', 'content', 'term'] as $key) {
            if ($v = self::slug($utm[$key] ?? null)) {
                $params["utm_{$key}"] = $v;
            }
        }
        // Platform placeholders ({{campaign.name}}, __CAMPAIGN_NAME__, {campaignid}) must stay readable.
        $query = str_replace(['%7B', '%7D'], ['{', '}'], http_build_query($params, '', '&', PHP_QUERY_RFC3986));

        return rtrim((string) config('app.url'), '/').$path.($query !== '' ? '?'.$query : '');
    }
}
