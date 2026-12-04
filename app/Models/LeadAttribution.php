<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Campaign source of one lead (App\Marketing\Attribution). Written once when the lead is created, never edited. */
class LeadAttribution extends Model
{
    protected $fillable = [
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content',
        'gclid', 'fbclid', 'ttclid', 'sccid', 'landing_path', 'referrer_host', 'touched_at',
    ];

    protected function casts(): array
    {
        return ['touched_at' => 'datetime'];
    }

    public function lead(): MorphTo
    {
        return $this->morphTo();
    }

    /** Which ad network the click came from, from the click ID when the link had no utm_source. */
    public function network(): ?string
    {
        return match (true) {
            $this->gclid !== null => 'google',
            $this->fbclid !== null => 'meta',
            $this->ttclid !== null => 'tiktok',
            $this->sccid !== null => 'snapchat',
            default => null,
        };
    }
}
