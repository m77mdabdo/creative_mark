<?php

namespace App\Models\Concerns;

use App\Models\LeadAttribution;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/** A lead that records which campaign brought it (App\Marketing\Attribution). */
trait HasAttribution
{
    public function attribution(): MorphOne
    {
        return $this->morphOne(LeadAttribution::class, 'lead');
    }
}
