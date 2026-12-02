<?php

namespace App\Http\Controllers\OAuth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\OAuth\Concerns\ChecksAppAccess;
use App\Services\OAuth\AccessPolicy;
use App\Services\OAuth\ClassDirectory;
use App\Services\OAuth\Scopes;
use App\Services\OAuth\TokenRevoker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/oauth/classes/{id}/students: the students in a class the signed-in
 * person teaches this semester (needs the "rosters" scope). Each student comes
 * with their `sub`, the same value they get from /api/oauth/me, so the app can
 * match them when they sign in. Names and ID numbers only (and email with the
 * "email" scope); dropped students are left out.
 *
 * A class that doesn't exist and one the person doesn't teach look the same
 * (404), so an app can't find out about other teachers' classes.
 */
class ClassRosterController extends Controller
{
    use ChecksAppAccess;

    public function __invoke(Request $request, string $classId, AccessPolicy $policy, TokenRevoker $revoker, ClassDirectory $directory): JsonResponse
    {
        $access = $this->appAccess($request, $policy, $revoker);
        if ($access instanceof JsonResponse) {
            return $access;
        }

        [$user, , $token] = $access;

        if (! $token->can(Scopes::ROSTERS)) {
            return $this->needsScope(Scopes::ROSTERS);
        }

        $roster = $directory->rosterFor($user, $classId, $token->can(Scopes::EMAIL));

        if (! $roster) {
            return response()->json([
                'error' => 'not_found',
                'error_description' => 'No class with this ID that you teach this semester.',
            ], 404);
        }

        return response()->json($roster);
    }
}
