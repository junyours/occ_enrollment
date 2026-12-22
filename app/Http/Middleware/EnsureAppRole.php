<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Api\V1\AuthController;
use App\Support\AppMaintenance;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For the SIS mobile app's routes (/api/v1/*, after auth:sanctum): lets
 * students and teachers through, with their app role ('student' or
 * 'instructor') in the request's "app_role" attribute.
 *
 * Any other account had its role changed after it signed in, so its sign-in
 * ends here with 403 ROLE_NOT_ALLOWED, as on /api/v1/auth/me.
 */
class EnsureAppRole
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $role = $user ? AuthController::roleOf($user) : null;

        if ($role === null) {
            AuthController::revokeCurrentToken($request);

            return AuthController::roleNotAllowed();
        }

        // The SIS's maintenance mode keeps this role out of the website: the app too.
        if (AppMaintenance::blocks($user)) {
            return AppMaintenance::response();
        }

        $request->attributes->set('app_role', $role);

        return $next($request);
    }
}
