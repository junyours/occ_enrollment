<?php

namespace App\Http\Controllers\OAuth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\OAuth\Concerns\ChecksAppAccess;
use App\Services\OAuth\AccessPolicy;
use App\Services\OAuth\TokenRevoker;
use App\Services\OAuth\UserInfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/oauth/me: who signed in, for the app holding the token.
 *
 * The school's rules are checked again on every call, so an app that keeps a
 * token stops getting data as soon as the person no longer qualifies.
 */
class UserInfoController extends Controller
{
    use ChecksAppAccess;

    public function __invoke(Request $request, AccessPolicy $policy, UserInfo $userInfo, TokenRevoker $revoker): JsonResponse
    {
        $access = $this->appAccess($request, $policy, $revoker);
        if ($access instanceof JsonResponse) {
            return $access;
        }

        [$user, $client, $token] = $access;

        return response()->json($userInfo->for($user, $token, $client->settings));
    }
}
