<?php

namespace App\Http\Middleware;

use App\Models\OAuth\Client;
use App\Models\OAuth\ClientSetting;
use App\Models\User;
use App\Services\OAuth\AccessPolicy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Laravel\Passport\Exceptions\OAuthServerException as PassportException;
use Laravel\Passport\Passport;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\RequestTypes\AuthorizationRequestInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the school's rules on /oauth/authorize, after the person has signed
 * in to SIS-OCC and before Passport issues a code. If they don't qualify, no
 * code is issued and the app learns nothing except "access_denied".
 *
 * For apps used on shared computers, it also asks for the password every time
 * and leaves nobody signed in to SIS-OCC afterwards.
 */
class EnforceOAuthClientPolicy
{
    /** Session key: the request that the sign-in page was shown for. */
    private const SIGNING_IN_FOR = 'oauth.signing_in_for';

    public function __construct(
        private AuthorizationServer $server,
        private AccessPolicy $policy,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        // The sign-in page posts through Inertia; its redirect back here must become a
        // full page load, because Passport then redirects the browser to another site.
        if ($request->isMethod('GET') && $request->header('X-Inertia')) {
            return Inertia::location($request->fullUrl());
        }

        $user = $request->user();

        // Guests: Passport sends them to the sign-in page and back here afterwards.
        if (! $user instanceof User) {
            return $this->askToSignIn($request, $next);
        }

        $authRequest = $this->authorizationRequest($request);

        if (! $authRequest) {
            return $next($request); // Passport reports the malformed request itself.
        }

        $client = Passport::client()->newQuery()->with('settings')->find($authRequest->getClient()->getIdentifier());

        if (! $client instanceof Client) {
            return $next($request);
        }

        if ($this->mustSignInAgain($request, $client->settings)) {
            if ($this->prompt($request)->contains('none')) {
                throw PassportException::loginRequired($authRequest);
            }

            // Passport signs out whoever is signed in, then does the same as for guests.
            $request->merge(['prompt' => 'login']);

            return $this->askToSignIn($request, $next);
        }

        // "Cancel" on the "allow access?" screen gives the app no code, so there's nothing to check.
        $response = $request->isMethod('DELETE')
            ? $next($request)
            : $this->applyRules($request, $next, $user, $client, $authRequest);

        // Only the "allow access?" screen is a normal page; anything else ends the visit.
        if ($client->settings?->shared_computers && ! $response->isOk()) {
            $this->signOutOfThisBrowser($request);
        }

        return $response;
    }

    private function applyRules(
        Request $request,
        Closure $next,
        User $user,
        Client $client,
        AuthorizationRequestInterface $authRequest,
    ): Response {
        $settings = $client->settings;

        if (! $settings || ! $settings->isActive()) {
            return $this->deny($request, $client, $authRequest, $user, [
                $client->name.' is switched off in SIS-OCC right now. Try again later or contact the MIS office.',
            ], ['app_suspended']);
        }

        $decision = $this->policy->evaluate($user, $settings, $client->name);

        if (! $decision->allowed) {
            return $this->deny($request, $client, $authRequest, $user, $decision->reasons(), $decision->failedKeys());
        }

        if ($this->isStarting($request)) {
            log_activity('oauth.sign_in_allowed', $settings, "{$user->user_id_no} passed the sign-in rules for {$client->name}", [
                'client_id' => $client->getKey(),
                'user_id_no' => $user->user_id_no,
            ]);
        }

        return $next($request);
    }

    /**
     * Whether this request starts a sign-in, rather than answers the "allow access?" screen.
     * HEAD too: Laravel runs it like GET, and its answer would carry the code.
     */
    private function isStarting(Request $request): bool
    {
        return $request->isMethodSafe();
    }

    /**
     * Whether the person has to type their password even though SIS-OCC is open in this browser:
     * the app asked for it (also "Use another account"), or it's used on shared computers.
     *
     * Passport's own `promptedForLogin` isn't enough to tell that they just did. If someone leaves
     * the sign-in page and signs in from elsewhere, it stays behind for the next person.
     */
    private function mustSignInAgain(Request $request, ?ClientSetting $settings): bool
    {
        if (! $this->isStarting($request)) {
            return false;
        }

        $justSignedIn = $request->session()->pull(self::SIGNING_IN_FOR) === $request->fullUrl();

        return ! $justSignedIn && ($settings?->shared_computers || $this->prompt($request)->contains('login'));
    }

    /** Lets Passport show the sign-in page, and notes which request it was for. */
    private function askToSignIn(Request $request, Closure $next): Response
    {
        $request->session()->forget('promptedForLogin');
        $response = $next($request);

        if ($request->session()->get('promptedForLogin')) {
            $request->session()->put(self::SIGNING_IN_FOR, $request->fullUrl());
        }

        return $response;
    }

    /**
     * The words in `prompt`, read exactly as Passport reads them: `none` cancels the others.
     * Any difference would let someone skip the rules.
     */
    private function prompt(Request $request): Collection
    {
        $prompt = $request->string('prompt')->explode(' ')->map(trim(...))->filter()->values();

        return $prompt->contains('none') ? collect(['none']) : $prompt;
    }

    /** Unlike a normal sign-out, "Keep me logged in" stays on the person's other devices. */
    private function signOutOfThisBrowser(Request $request): void
    {
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    /**
     * The validated request: from the query string at the start, from the session on approve and cancel.
     */
    private function authorizationRequest(Request $request): ?AuthorizationRequestInterface
    {
        if ($this->isStarting($request)) {
            try {
                return $this->server->validateAuthorizationRequest(app(ServerRequestInterface::class));
            } catch (OAuthServerException) {
                return null;
            }
        }

        $serialized = $request->session()->get('authRequest');

        if (! is_string($serialized)) {
            return null;
        }

        $authRequest = unserialize($serialized, ['allowed_classes' => [
            \League\OAuth2\Server\RequestTypes\AuthorizationRequest::class,
            \Laravel\Passport\Bridge\Client::class,
            \Laravel\Passport\Bridge\Scope::class,
            \Laravel\Passport\Bridge\User::class,
        ]]);

        return $authRequest instanceof AuthorizationRequestInterface ? $authRequest : null;
    }

    /**
     * @param  string[]  $reasons
     * @param  string[]  $failedKeys
     */
    private function deny(
        Request $request,
        Client $client,
        AuthorizationRequestInterface $authRequest,
        User $user,
        array $reasons,
        array $failedKeys,
    ): Response {
        $request->session()->forget(['authToken', 'authRequest']);

        if ($client->settings) {
            log_activity('oauth.sign_in_blocked', $client->settings, "{$user->user_id_no} was blocked from {$client->name}", [
                'client_id' => $client->getKey(),
                'user_id_no' => $user->user_id_no,
                'failed_checks' => $failedKeys,
            ]);
        }

        $backUrl = $this->errorRedirectUrl($client, $authRequest);

        // prompt=none asks for no screens at all: answer the app directly.
        if ($backUrl && $this->prompt($request)->contains('none')) {
            return redirect()->away($backUrl);
        }

        $user->loadMissing('information');
        $name = trim(collect([$user->information?->first_name, $user->information?->last_name])->filter()->implode(' '));

        return Inertia::render('OAuth/Denied', [
            'appName' => $client->name,
            'reasons' => $reasons,
            'backUrl' => $backUrl,
            'switchAccountUrl' => $this->isStarting($request) ? $this->withQuery($request->fullUrl(), ['prompt' => 'login']) : null,
            'account' => [
                'name' => $name !== '' ? $name : $user->user_id_no,
                'user_id_no' => $user->user_id_no,
            ],
        ])->toResponse($request)->setStatusCode(403);
    }

    /**
     * The app's own callback with error=access_denied, as OAuth 2.0 expects.
     */
    private function errorRedirectUrl(Client $client, AuthorizationRequestInterface $authRequest): ?string
    {
        $redirectUri = $authRequest->getRedirectUri() ?? ($client->redirect_uris[0] ?? null);

        if (! $redirectUri) {
            return null;
        }

        return $this->withQuery($redirectUri, array_filter([
            'error' => 'access_denied',
            'error_description' => 'SIS-OCC did not allow this person to use '.$client->name.'.',
            'state' => $authRequest->getState(),
        ], fn ($value) => $value !== null && $value !== ''));
    }

    private function withQuery(string $url, array $params): string
    {
        $parts = parse_url($url);
        parse_str($parts['query'] ?? '', $query);
        $query = array_merge($query, $params);
        $base = strtok($url, '?');

        return $base.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
}
