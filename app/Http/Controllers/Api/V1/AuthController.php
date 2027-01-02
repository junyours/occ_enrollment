<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\InstructorDashboardController;
use App\Models\User;
use App\Services\AccountPasswordChange;
use App\Services\AppAccount;
use App\Services\SignInSwitch;
use App\Services\WrongPasswords;
use App\Support\AppMaintenance;
use App\Support\PersonName;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sign-in for the SIS mobile app (sis-mobile-app), with Sanctum tokens.
 *
 * Only students and teachers can use the app. The older /api/mobile/* routes
 * stay as they are for the old app.
 */
class AuthController extends Controller
{
    /** POST /api/v1/auth/login */
    public function login(Request $request, WrongPasswords $wrongPasswords): JsonResponse
    {
        $credentials = $request->validate([
            'user_id_no' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        $wrongPasswords->stopIfTooMany($request->ip());

        $user = User::where('user_id_no', $credentials['user_id_no'])->first();

        // The same answer for an unknown ID and a wrong password.
        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            $wrongPasswords->add($request->ip());

            throw ValidationException::withMessages([
                'user_id_no' => 'Your ID number or password is incorrect.',
            ]);
        }

        if (SignInSwitch::isOff($user)) {
            return SignInSwitch::refusal();
        }

        if (self::roleOf($user) === null) {
            return self::roleNotAllowed();
        }

        if (AppMaintenance::blocks($user)) {
            return AppMaintenance::response();
        }

        $passwordChangeRequired = $user->requiresPasswordChange();

        // Like the website, which records the first sign-in once the password is settled.
        if (! $passwordChangeRequired && $user->first_login_at === null) {
            $user->update(['first_login_at' => now()]);
        }

        $token = $user->createToken(self::tokenName($credentials['device_name'] ?? null));

        return response()->json([
            'token' => $token->plainTextToken,
            'password_change_required' => $passwordChangeRequired,
            ...self::account($user),
        ]);
    }

    /** GET /api/v1/auth/me */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        // The account's role changed after it signed in: end this sign-in too.
        if (self::roleOf($user) === null) {
            self::revokeCurrentToken($request);

            return self::roleNotAllowed();
        }

        if (AppMaintenance::blocks($user)) {
            return AppMaintenance::response();
        }

        return response()->json(self::account($user));
    }

    /**
     * POST /api/v1/auth/password
     *
     * The new password that new accounts must choose before anything else
     * (EnsurePasswordChanged lets this route through). Keeps this sign-in
     * and ends the account's others.
     */
    public function updateRequiredPassword(Request $request, AccountPasswordChange $passwords): JsonResponse
    {
        $validated = $request->validate(AccountPasswordChange::rules(), AccountPasswordChange::messages());

        $token = $request->user()->currentAccessToken();
        $user = $passwords->updateRequired(
            $request->user(),
            $validated['password'],
            keepTokenId: $token instanceof PersonalAccessToken ? $token->getKey() : null,
        );
        event(new PasswordReset($user));

        return response()->json([
            'message' => 'Your password has been updated.',
            'password_change_required' => false,
            ...self::account($user),
        ]);
    }

    /** POST /api/v1/auth/logout: ends this sign-in only. */
    public function logout(Request $request): Response
    {
        self::revokeCurrentToken($request);

        return response()->noContent();
    }

    /** 'student' or 'instructor', or null when the app isn't for this account. */
    public static function roleOf(User $user): ?string
    {
        return match (true) {
            $user->user_role === 'student' => 'student',
            in_array($user->user_role, InstructorDashboardController::ROLES, true) => 'instructor',
            default => null,
        };
    }

    /**
     * Who is signed in, as login, me and the password change return it: the
     * user, their student or teacher details, and their semesters (AppAccount).
     */
    private static function account(User $user): array
    {
        return ['user' => self::present($user), ...AppAccount::details($user, self::roleOf($user))];
    }

    private static function present(User $user): array
    {
        $information = $user->information;

        return [
            'id' => $user->id,
            'user_id_no' => $user->user_id_no,
            'role' => self::roleOf($user),
            'user_role' => $user->user_role,
            // Capitalized, however they were typed in ("DELA CRUZ" → "Dela Cruz").
            'first_name' => PersonName::part($information?->first_name),
            'middle_name' => PersonName::part($information?->middle_name),
            'last_name' => PersonName::part($information?->last_name),
            'email' => $user->email,
        ];
    }

    public static function roleNotAllowed(): JsonResponse
    {
        return response()->json([
            'message' => 'This app is for students and teachers. Please use the SIS website instead.',
            'code' => 'ROLE_NOT_ALLOWED',
        ], 403);
    }

    public static function revokeCurrentToken(Request $request): void
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }

    private static function tokenName(?string $device): string
    {
        $device = trim((string) $device);

        return Str::limit($device === '' ? 'sis-app' : 'sis-app: '.$device, 255, '');
    }
}
