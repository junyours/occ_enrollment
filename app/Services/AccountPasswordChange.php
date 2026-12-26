<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Recaller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AccountPasswordChange
{
    public static function rules(): array
    {
        return [
            'password' => ['bail', 'required', 'string', 'not_regex:/\x00/', 'max:72', 'confirmed',
                Password::min(8)->mixedCase()->numbers(),
                static function (string $attribute, mixed $value, \Closure $fail) {
                    if (is_string($value) && strlen($value) > 72) {
                        $fail('The password must not exceed 72 bytes.');
                    }
                },
            ],
        ];
    }

    public static function messages(): array
    {
        return ['password.not_regex' => 'The password must not contain null characters.'];
    }

    /**
     * Saves a new password and signs the person out everywhere. The browser or phone they change
     * their own password on stays signed in; an admin who sets it for them stays signed in too.
     */
    public function change(Request $request, User $user, string $password, array $attributes = []): void
    {
        $own = (bool) $request->user()?->is($user);
        $session = $own && $request->hasSession() ? $request->session() : null;
        $token = $own ? $request->user()->currentAccessToken() : null;
        $remembered = $session && $this->isRemembered($request, $user);
        $attributes = ['password' => Hash::make($password), ...$attributes];

        $user->getConnection()->transaction(fn () => self::saveAndSignOut(
            $user, $attributes, $session?->getId(), $token instanceof PersonalAccessToken ? $token->getKey() : null,
        ));

        if ($session) {
            // A new session ID, and a new "Keep me logged in" cookie if this browser had one.
            Auth::guard('web')->login($user, $remembered);
        }
    }

    /**
     * Saves the account and ends its sign-ins in the SIS: browsers, also those with "Keep me
     * logged in", and phones. Keeps the given session or token. Call it inside a transaction.
     * (AppServiceProvider ends the sign-ins to other school apps.)
     */
    public static function saveAndSignOut(User $user, array $attributes, ?string $keepSessionId = null, ?int $keepTokenId = null): void
    {
        $user->forceFill([...$attributes, 'remember_token' => Str::random(60)])->save();

        $tokens = $user->tokens();
        if ($keepTokenId !== null) {
            $tokens->where('id', '<>', $keepTokenId);
        }
        $tokens->delete();

        if (config('session.driver') === 'database') {
            $sessions = DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))->where('user_id', $user->id);
            if ($keepSessionId !== null) {
                $sessions->where('id', '<>', $keepSessionId);
            }
            $sessions->delete();
        }
    }

    public function updateRequired(User $actor, string $password, ?string $keepSessionId = null, ?int $keepTokenId = null): User
    {
        return $actor->getConnection()->transaction(function () use ($actor, $password, $keepSessionId, $keepTokenId) {
            $user = $actor->newQuery()->whereKey($actor->getKey())->lockForUpdate()->firstOrFail();
            // Only the mandatory flow may rely on the already authenticated session/token.
            if (! $user->requiresPasswordChange()) {
                throw ValidationException::withMessages(['general' => 'Your password update is no longer required. Refresh the page to continue.']);
            }
            if (Hash::check($password, $user->getAuthPassword())) {
                throw ValidationException::withMessages(['password' => 'Choose a different password from your current password.']);
            }

            $attributes = [
                'password' => Hash::make($password),
                'password_change' => true,
            ];
            if (array_key_exists('first_login_at', $user->getAttributes()) && $user->first_login_at === null) {
                $attributes['first_login_at'] = now();
            }
            self::saveAndSignOut($user, $attributes, $keepSessionId, $keepTokenId);

            return $user;
        }, 3);
    }

    /** Whether this browser still has a working "Keep me logged in" cookie of theirs. */
    private function isRemembered(Request $request, User $user): bool
    {
        $cookie = new Recaller($request->cookies->getString(Auth::guard('web')->getRecallerName()));

        return $cookie->valid()
            && $cookie->id() === (string) $user->getAuthIdentifier()
            && hash_equals((string) $user->getRememberToken(), $cookie->token());
    }
}
