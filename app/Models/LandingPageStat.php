<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/** Views and leads of one landing page on one day (Riyadh calendar), for the conversion rate. */
class LandingPageStat extends Model
{
    public $timestamps = false;

    protected $fillable = ['landing_page_id', 'date', 'views', 'leads'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function landingPage(): BelongsTo
    {
        return $this->belongsTo(LandingPage::class);
    }

    /** Adds one view or one lead to today's row (a single upsert, safe under concurrent visits). */
    public static function bump(LandingPage $page, string $column): void
    {
        $date = now(config('consultation.timezone', 'Asia/Riyadh'))->toDateString();
        static::query()->upsert(
            [['landing_page_id' => $page->id, 'date' => $date, 'views' => $column === 'views' ? 1 : 0, 'leads' => $column === 'leads' ? 1 : 0]],
            ['landing_page_id', 'date'],
            [$column => DB::raw("{$column} + 1")],
        );
    }
}
