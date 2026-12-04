<?php

namespace App\Marketing;

use App\Models\CampaignLead;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Meta Conversions API: sends the Lead event from the server as well as from the browser pixel, with the same
 * event ID (the lead's reference) so Meta counts it once. Runs only when it is switched on in Pixels and tags, a
 * pixel ID and token are saved, and the visitor accepted marketing cookies. Email and phone are sent only as
 * SHA-256 hashes, as Meta requires. Failures are logged without personal data and never affect the lead.
 */
final class MetaConversions
{
    /** What the request knew about the visitor's browser, captured before the response (nothing here is stored). */
    public static function client(Request $request): array
    {
        $fbclid = Attribution::current($request)['fbclid'] ?? null;
        $fbc = $request->cookie('_fbc');

        return [
            'consented' => $request->cookie('cm_consent') === 'granted',
            'ip' => $request->ip(),
            'ua' => $request->userAgent(),
            'fbp' => is_string($p = $request->cookie('_fbp')) && preg_match('/^fb\.\d\.\d+\.\d+$/', $p) ? $p : null,
            'fbc' => is_string($fbc) && preg_match('/^fb\.\d\.\d+\.[A-Za-z0-9_\-]+$/', $fbc) ? $fbc
                : ($fbclid ? 'fb.1.'.(now()->getTimestamp() * 1000).'.'.$fbclid : null),
        ];
    }

    public function enabled(): bool
    {
        return (bool) TrackingSettings::get('meta_capi_enabled') && TrackingSettings::get('meta_pixel_id') && TrackingSettings::hasMetaToken();
    }

    /** @param array{consented: bool, ip: ?string, ua: ?string, fbp: ?string, fbc: ?string} $client */
    public function sendLead(Model $lead, string $eventUrl, array $client): bool
    {
        if (! $client['consented'] || ! $this->enabled()) {
            return false;
        }
        $pixel = TrackingSettings::get('meta_pixel_id');
        $payload = ['data' => [$this->event($lead, $eventUrl, $client)]];
        if ($code = TrackingSettings::get('meta_test_event_code')) {
            $payload['test_event_code'] = $code;
        }

        try {
            $response = Http::timeout(8)->acceptJson()
                ->post('https://graph.facebook.com/'.config('marketing.meta_graph_version')."/{$pixel}/events?access_token=".urlencode((string) TrackingSettings::metaToken()), $payload);
            if (! $response->successful()) {
                Log::warning("Meta Conversions API: {$lead->reference}: HTTP {$response->status()} ".mb_strimwidth((string) ($response->json('error.message') ?? ''), 0, 160, '…'));

                return false;
            }
            if ($lead instanceof CampaignLead) {
                $lead->forceFill(['server_event_at' => now()])->save();
            }

            return true;
        } catch (Throwable $e) {
            Log::warning("Meta Conversions API: {$lead->reference}: ".class_basename($e));

            return false;
        }
    }

    /** @return array<string, mixed> one server event (Meta "Using the API" format) */
    public function event(Model $lead, string $eventUrl, array $client): array
    {
        $userData = array_filter([
            'em' => $lead->email ? [self::hash(mb_strtolower(trim($lead->email)))] : null,
            'ph' => $lead->phone ? [self::hash(self::phone($lead->phone))] : null,
            'country' => $lead->country && $lead->country !== 'xx' ? [self::hash(strtolower($lead->country))] : null,
            'client_ip_address' => $client['ip'] ?? null,
            'client_user_agent' => $client['ua'] ?? null,
            'fbp' => $client['fbp'] ?? null,
            'fbc' => $client['fbc'] ?? null,
        ]);

        return [
            'event_name' => 'Lead',
            'event_time' => $lead->created_at?->getTimestamp() ?? now()->getTimestamp(),
            'event_id' => $lead->reference,
            'action_source' => 'website',
            'event_source_url' => $eventUrl,
            'user_data' => $userData,
            'custom_data' => ['content_category' => $lead instanceof CampaignLead ? 'landing' : 'booking'],
        ];
    }

    public static function hash(string $value): string
    {
        return hash('sha256', $value);
    }

    /** Digits only with the country code and no leading zeros or plus sign (Meta's phone format). */
    public static function phone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '05') && strlen($digits) === 10) {
            $digits = '966'.substr($digits, 1); // Saudi mobile typed without the country code
        }

        return ltrim($digits, '0');
    }
}
