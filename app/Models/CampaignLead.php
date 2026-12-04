<?php

namespace App\Models;

use App\Models\Concerns\HasAttribution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A lead sent from a landing page form. Sales follow it up in /admin; media buyers see it (masked) in /marketing. */
class CampaignLead extends Model
{
    use HasAttribution;

    public const STATUSES = ['new', 'contacted', 'qualified', 'won', 'lost'];

    protected $fillable = [
        'reference', 'landing_page_id', 'status', 'name', 'phone', 'email', 'company', 'country', 'message', 'service',
        'locale', 'notes', 'consent_at', 'marketing_consent', 'ip_hash', 'user_agent', 'notified_at', 'server_event_at',
    ];

    protected $attributes = ['status' => 'new', 'marketing_consent' => false];

    protected $hidden = ['ip_hash', 'user_agent'];

    protected function casts(): array
    {
        return ['consent_at' => 'datetime', 'marketing_consent' => 'boolean', 'notified_at' => 'datetime', 'server_event_at' => 'datetime'];
    }

    public function landingPage(): BelongsTo
    {
        return $this->belongsTo(LandingPage::class);
    }

    /** @return array<string, string> */
    public static function statusOptions(): array
    {
        return ['new' => __('New'), 'contacted' => __('Contacted'), 'qualified' => __('Qualified'), 'won' => __('Became a client'), 'lost' => __('Not interested')];
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'new' => 'warning', 'contacted' => 'info', 'qualified' => 'primary', 'won' => 'success', default => 'gray',
        };
    }

    /** For people without the leads.view right: enough to recognise a lead, not to contact it. */
    public static function mask(?string $value, int $keep = 3): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }
        if (str_contains($value, '@')) {
            [$user, $domain] = explode('@', $value, 2);

            return mb_substr($user, 0, 1).'•••@'.$domain;
        }

        return str_repeat('•', max(0, mb_strlen($value) - $keep)).mb_substr($value, -$keep);
    }
}
