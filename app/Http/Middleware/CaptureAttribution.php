<?php

namespace App\Http\Middleware;

use App\Marketing\Attribution;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Remembers the campaign a visitor arrived from (App\Marketing\Attribution) on every public page visit. */
class CaptureAttribution
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('GET') && ($touch = Attribution::fromRequest($request)) !== null
            && Attribution::replaces($touch, Attribution::current($request))) {
            $response->headers->setCookie(Attribution::cookie($touch));
        }

        return $response;
    }
}
