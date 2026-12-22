<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser protections on every page of the site and the dashboard: no framing by other sites (clickjacking), no
 * content-type guessing, no full addresses sent to other sites, no camera, microphone or location access, and
 * HTTPS only once the site is served over HTTPS, and no PHP version announced. In production the public website
 * enforces the Content-Security-Policy (checked on every public page in a browser on 2026-12-22 with no violation);
 * the dashboards still send it in report-only mode until they have been checked the same way.
 */
class SecurityHeaders
{
    /**
     * Everything the site and dashboard load is served from this origin (fonts and images included), plus the
     * advertising platforms the marketing dashboard can switch on (Google, Meta, TikTok, Snapchat).
     */
    public const AD_HOSTS = 'https://www.googletagmanager.com https://*.google-analytics.com https://*.analytics.google.com '
        .'https://www.google.com https://*.doubleclick.net https://www.googleadservices.com https://connect.facebook.net '
        .'https://www.facebook.com https://*.tiktok.com https://*.tiktokw.us https://sc-static.net https://*.snapchat.com';

    public const POLICY = "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval' ".self::AD_HOSTS.'; '
        ."style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: ".self::AD_HOSTS."; font-src 'self' data:; "
        ."connect-src 'self' ".self::AD_HOSTS.'; frame-src '.self::AD_HOSTS."; media-src 'self' blob:; "
        ."object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'";

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        if (app()->isProduction()) {
            $headers->set($this->isDashboard($request) ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy', self::POLICY);
        }
        // PHP adds this header itself (expose_php); it tells attackers which version to target.
        $headers->remove('X-Powered-By');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    /** The admin and marketing dashboards and the Livewire requests they make (livewire/... or livewire-{hash}/...). */
    private function isDashboard(Request $request): bool
    {
        $first = explode('/', $request->path())[0];

        return in_array($first, [config('admin.path'), config('marketing.path'), 'livewire'], true)
            || str_starts_with($first, 'livewire-');
    }
}
