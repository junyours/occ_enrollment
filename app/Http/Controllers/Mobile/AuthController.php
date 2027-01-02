<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Controllers\InstructorDashboardController;
use App\Models\User;
use App\Services\SignInSwitch;
use App\Services\WrongPasswords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function user(Request $request)
    {
        $user_id = $request->user()->id;

        $user = User::select(
            "users.id",
            "users.user_id_no",
            "users.user_role",
            "users.email",
            "users.password_change",
            "user_information.first_name",
            "user_information.last_name",
            "user_information.middle_name",
            "user_information.gender",
            "user_information.birthday",
            "user_information.contact_number",
            "user_information.present_address",
            "user_information.zip_code"
        )
            ->join("user_information", "user_information.user_id", "=", "users.id")
            ->where("users.id", $user_id)
            ->first();

        return response()->json($user);
    }

    public function login(Request $request, WrongPasswords $wrongPasswords)
    {
        $wrongPasswords->stopIfTooMany($request->ip());

        $user = User::where('user_id_no', $request->user_id_no)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            $wrongPasswords->add($request->ip());

            return response()->json(['message' => 'The provided credentials are incorrect.'], 422);
        }

        if (SignInSwitch::isOff($user)) {
            return SignInSwitch::refusal();
        }

        // Students and every teaching role (the same roles as the instructor dashboard).
        if (!in_array($user->user_role, ['student', ...InstructorDashboardController::ROLES], true)) {
            return response()->json(['message' => 'Access to this portal is restricted to students and teachers only.'], 403);
        }

        $token = $user->createToken('mobile-token')->plainTextToken;

        return response()->json([
            'token' => $token,
            'password_change_required' => $user->requiresPasswordChange(),
        ]);
    }

    public function changePassword(Request $request)
    {
        $user = $request->user();
        if ($user->requiresPasswordChange()) {
            $validated = $request->validate(\App\Services\AccountPasswordChange::rules(), \App\Services\AccountPasswordChange::messages());
            $token = $user->currentAccessToken();
            $keepTokenId = $token instanceof \Laravel\Sanctum\PersonalAccessToken ? $token->getKey() : null;
            $user = app(\App\Services\AccountPasswordChange::class)->updateRequired(
                $user, $validated['password'], keepTokenId: $keepTokenId,
            );
            event(new \Illuminate\Auth\Events\PasswordReset($user));

            return response()->json(['message' => 'Your password has been updated.', 'password_change_required' => false]);
        }

        $request->validate(['current_password' => ['required', 'string']]);
        if (! Hash::check($request->current_password, $user->password)) {
            throw ValidationException::withMessages(['message' => 'The current password is incorrect.']);
        }
        $validated = $request->validate([
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
        app(\App\Services\AccountPasswordChange::class)->change(
            $request, $user, $validated['password'], ['password_change' => true],
        );

        return response()->json(['message' => 'Your password has been updated.', 'password_change_required' => false]);
    }
    public function logout(Request $request)
    {
        $user = $request->user();

        $user->currentAccessToken()->delete();
    }
}
