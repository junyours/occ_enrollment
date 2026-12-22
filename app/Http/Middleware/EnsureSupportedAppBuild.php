<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For the SIS mobile app's routes: an app older than the oldest build still
 * allowed (config/mobile_app.php) gets 426 APP_UPDATE_REQUIRED instead of an
 * answer it may no longer understand.
 *
 * The app sends its build in the X-App-Build header. A request without it
 * (a browser, a script) goes through.
 */
class EnsureSupportedAppBuild
{
    public function handle(Request $request, Closure $next): Response
    {
        $build = $request->header('X-App-Build');

        if (is_string($build) && ctype_digit($build) && (int) $build < (int) config('mobile_app.minimum_build')) {
            return response()->json([
                'message' => 'This version of the app is no longer supported. Please update it to keep using the SIS.',
                'code' => 'APP_UPDATE_REQUIRED',
                'update_url' => config('mobile_app.update_url'),
            ], 426);
        }

        return $next($request);
    }
}
