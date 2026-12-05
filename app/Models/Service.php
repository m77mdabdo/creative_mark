<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\PublishedByStatus;
use App\Models\Contracts\Publishable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Service extends Model implements Publishable
{
    use HasTranslations, PublishedByStatus;

    protected $fillable = ['slug', 'icon', 'media', 'sort_order', 'status', 'needs_review', 'group', 'related'];

    protected function casts(): array
    {
        return ['needs_review' => 'boolean', 'related' => 'array'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Setting::flushGroups());
        static::deleted(fn () => Setting::flushGroups());
    }

    /**
     * Live services in menu order with one language, read once per request: the menu and the page catalogue
     * both need them.
     *
     * @return Collection<int, self>
     */
    public static function liveFor(string $locale): Collection
    {
        $memo = app('request.memo');

        return $memo["services.live.{$locale}"] ??= static::query()->live()->orderBy('sort_order')->withLocale($locale)->get();
    }

    protected function translationModel(): string
    {
        return ServiceTranslation::class;
    }

    public function faqs(): BelongsToMany
    {
        return $this->belongsToMany(Faq::class);
    }

    public function sitePath(): string
    {
        return '/services/'.$this->slug;
    }
}
