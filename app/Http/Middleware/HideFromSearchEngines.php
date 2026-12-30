<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Google may list the sign-in page only: every other page is private, or of no use in a search. */
class HideFromSearchEngines
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Redirects are left alone, so "/" still leads Google to the sign-in page.
        if (! $request->is('login') && ! $response->isRedirection()) {
            $response->headers->set('X-Robots-Tag', 'noindex');
        }

        return $response;
    }
}
