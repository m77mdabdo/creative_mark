<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A campaign landing page built in the marketing dashboard: one language, a list of typed blocks (hero, benefits,
 * steps, image and text, figures, questions, call to action) and a short lead form. Served at /{locale}/lp/{slug},
 * never indexed by search engines.
 */
class LandingPage extends Model
{
    public const BLOCKS = ['hero', 'benefits', 'steps', 'imageText', 'figures', 'faq', 'cta'];

    /** Optional form fields; name and phone are always asked. */
    public const OPTIONAL_FIELDS = ['email', 'company', 'country', 'message'];

    protected $fillable = ['slug', 'locale', 'status', 'title', 'meta_description', 'service', 'blocks', 'form', 'show_whatsapp', 'published_at'];

    protected $attributes = ['status' => 'draft', 'show_whatsapp' => true];

    protected function casts(): array
    {
        return ['blocks' => 'array', 'form' => 'array', 'show_whatsapp' => 'boolean', 'published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (LandingPage $page) {
            if ($page->status === 'published' && $page->published_at === null) {
                $page->published_at = now();
            }
        });
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(CampaignLead::class);
    }

    public function stats(): HasMany
    {
        return $this->hasMany(LandingPageStat::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function path(): string
    {
        return "/{$this->locale}/lp/{$this->slug}";
    }

    public function url(): string
    {
        return rtrim((string) config('app.url'), '/').$this->path();
    }

    /** @return list<string> optional fields shown on the form */
    public function fields(): array
    {
        return array_values(array_intersect(self::OPTIONAL_FIELDS, (array) ($this->form['fields'] ?? [])));
    }

    /** @return list<string> optional fields the visitor must fill */
    public function requiredFields(): array
    {
        return array_values(array_intersect($this->fields(), (array) ($this->form['required'] ?? [])));
    }

    /** @return list<string> media library keys the page shows */
    public function mediaKeys(): array
    {
        return collect($this->blocks ?? [])->map(fn ($b) => $b['data']['media'] ?? null)->filter(fn ($k) => is_string($k))->values()->all();
    }
}
