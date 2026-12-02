<?php

namespace App\Http\Controllers\OAuth\Concerns;

use App\Models\OAuth\Client;
use App\Models\OAuth\OAuthUser;
use App\Models\User;
use App\Services\OAuth\AccessPolicy;
use App\Services\OAuth\TokenRevoker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Passport\Contracts\ScopeAuthorizable;

/**
 * The checks every "Continue with SIS-OCC" API call makes before answering:
 * the app is still switched on, and the person still meets its rules. Run on
 * every call, so an app that keeps a token stops getting data as soon as the
 * person no longer qualifies (their tokens for that app are revoked).
 */
trait ChecksAppAccess
{
    /**
     * @return array{0: User, 1: Client, 2: ScopeAuthorizable}|JsonResponse
     */
    protected function appAccess(Request $request, AccessPolicy $policy, TokenRevoker $revoker): array|JsonResponse
    {
        /** @var OAuthUser $oauthUser */
        $oauthUser = $request->user('api');

        /** @var Client|null $client */
        $client = Auth::guard('api')->client();
        // Always the latest settings, even if this client object was loaded earlier.
        $client?->load('settings');

        $user = $oauthUser->account();
        $settings = $client?->settings;

        if (! $client || ! $settings || ! $settings->isActive()) {
            $oauthUser->token()?->revoke();

            return $this->refuse(($client?->name ?? 'This app').' is switched off in SIS-OCC.');
        }

        $decision = $policy->evaluate($user, $settings, $client->name);

        if (! $decision->allowed) {
            $revoker->revokeForUser($user, [$client->getKey()], 'no longer meets the rules for '.$client->name);

            return $this->refuse('This person can no longer use '.$client->name.'.', $decision->failedKeys());
        }

        return [$user, $client, $oauthUser->token()];
    }

    /**
     * @param  string[]  $failedChecks
     */
    protected function refuse(string $description, array $failedChecks = []): JsonResponse
    {
        return response()->json(array_filter([
            'error' => 'invalid_token',
            'error_description' => $description,
            'failed_checks' => $failedChecks ?: null,
        ]), 401, ['WWW-Authenticate' => 'Bearer error="invalid_token"']);
    }

    /** The token is fine but wasn't given this scope. */
    protected function needsScope(string $scope): JsonResponse
    {
        return response()->json([
            'error' => 'insufficient_scope',
            'error_description' => "This needs the \"{$scope}\" scope.",
        ], 403, ['WWW-Authenticate' => 'Bearer error="insufficient_scope", scope="'.$scope.'"']);
    }
}
