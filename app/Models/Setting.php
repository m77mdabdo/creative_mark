<?php

namespace App\Models;

use App\Content\ContentCache;
use Illuminate\Database\Eloquent\Model;

/** Key-value site settings grouped by area (contact, social, offices, flags). */
class Setting extends Model
{
    protected $fillable = ['group', 'key', 'value', 'is_sensitive'];

    protected function casts(): array
    {
        return ['value' => 'array', 'is_sensitive' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => static::flushGroups());
        static::deleted(fn () => static::flushGroups());
    }

    /**
     * @return array<string, mixed> key => value for one group, never sensitive entries. Read once per request: a
     * public page asks for the same groups many times (menu, footer, contact, tracking).
     */
    public static function group(string $group): array
    {
        $memo = app('request.memo');

        return $memo["settings.{$group}"] ??= ContentCache::remember("settings.{$group}", fn () => static::query()
            ->where('group', $group)->where('is_sensitive', false)->get()->mapWithKeys(fn (self $s) => [$s->key => $s->value])->all());
    }

    /** Forgets what this request has read; called on every write (also writes made without model events). */
    public static function flushGroups(): void
    {
        app('request.memo')->exchangeArray([]);
        ContentCache::flush();
    }
}
