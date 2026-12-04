<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The marketing dashboard speaks the staff member's own language (Arabic or English), like the staff dashboard. */
class SetMarketingLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->admin_locale;
        app()->setLocale(in_array($locale, ['ar', 'en'], true) ? $locale : 'ar');
        Filament::getCurrentPanel()?->navigationGroups([__('Campaigns'), __('Leads'), __('Tracking')]);

        return $next($request);
    }
}
