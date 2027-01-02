<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SignInSwitch;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/** Ends a sign-in that is still open when the account is switched off. */
class EnsureAccountCanSignIn
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Not for the connected school apps (OAuthUser): AccessPolicy refuses those, with its own answer.
        if (! $user instanceof User || ! SignInSwitch::isOff($user)) {
            return $next($request);
        }

        // The super admin can still look at the SIS as this person.
        if ($request->hasSession() && $request->session()->has('impersonator_id')) {
            return $next($request);
        }

        $token = $user->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return SignInSwitch::refusal(401);
        }

        return redirect()
            ->route('login', [], $request->isMethod('GET') || $request->isMethod('HEAD') ? 302 : 303)
            ->withErrors(['user_id_no' => SignInSwitch::MESSAGE]);
    }
}
