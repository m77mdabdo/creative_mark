<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Support\Locales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "/" only redirects: saved preference, then Accept-Language, then Arabic (ADR-0005). The query string is kept, so
 * campaign links to the bare domain (?utm_source=…) keep their parameters.
 */
class LocaleRedirectController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $saved = $request->cookie(SetLocale::COOKIE);
        $locale = Locales::isSupported($saved) ? $saved
            : (Locales::fromAcceptLanguage($request->header('Accept-Language')) ?? Locales::DEFAULT);

        $query = $request->getQueryString();

        return redirect('/'.$locale.($query ? '?'.$query : ''), 302)->header('Vary', 'Accept-Language, Cookie');
    }
}
