<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a visitor's page view use the cached page data (App\Content\ContentCache). Signed-in staff, previews, forms
 * and dashboard requests always read the database.
 */
class MarkPublicCacheable
{
    public const ATTRIBUTE = 'content.cacheable';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe() && $request->user() === null) {
            $request->attributes->set(self::ATTRIBUTE, true);
        }

        return $next($request);
    }
}
