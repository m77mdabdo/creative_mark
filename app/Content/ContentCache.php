<?php

namespace App\Content;

use App\Http\Middleware\MarkPublicCacheable;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Public page data kept ready in the cache, so a visitor's page view needs no database connection (shared hosting
 * allows only a few at the same moment). Only visitors' page views use it (App\Http\Middleware\MarkPublicCacheable);
 * staff, previews and every write read the database. Every content write moves the cache to a new version once the
 * write is committed, and entries also expire on their own.
 */
final class ContentCache
{
    private const VERSION_KEY = 'content.version';

    private const MINUTES = 10;

    public static function remember(string $key, Closure $build): mixed
    {
        if (! config('cache.content', true) || ! request()->attributes->get(MarkPublicCacheable::ATTRIBUTE)) {
            return $build();
        }

        return Cache::remember('content.'.self::version().'.'.$key, now()->addMinutes(self::MINUTES), $build);
    }

    public static function version(): string
    {
        return app('request.memo')[self::VERSION_KEY] ??= (string) Cache::get(self::VERSION_KEY, '0');
    }

    /** Starts a new version once the current transaction commits (at once outside one; never for a rolled back preview). */
    public static function flush(): void
    {
        DB::afterCommit(function (): void {
            Cache::forever(self::VERSION_KEY, (string) hrtime(true));
            app('request.memo')->exchangeArray([]);
        });
    }
}
