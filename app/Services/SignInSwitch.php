<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Whether an account can sign in (`users.active`). Switched off means everywhere: the website, the
 * phone apps and the school apps connected to the SIS. The person's classes and grades stay.
 *
 * The Active switch of a department's faculty list (`faculty.active`) is something else: that one only
 * says whether the teacher still teaches there.
 */
class SignInSwitch
{
    public const MESSAGE = 'You cannot sign in with this account. Please contact the CICT office with your school ID.';

    public static function isOff(User $user): bool
    {
        return in_array($user->getAttribute('active'), [false, 0, '0'], true);
    }

    /** Switching off also signs the person out everywhere. (AppServiceProvider does it for the connected apps.) */
    public static function turn(User $user, bool $canSignIn): void
    {
        $user->getConnection()->transaction(fn () => $canSignIn
            ? $user->forceFill(['active' => true])->save()
            : AccountPasswordChange::saveAndSignOut($user, ['active' => false]));
    }

    /** What the phone apps get: 403 when signing in, 401 when they were signed in already. */
    public static function refusal(int $status = 403): JsonResponse
    {
        return response()->json(['message' => self::MESSAGE, 'code' => 'ACCOUNT_SWITCHED_OFF'], $status);
    }
}
