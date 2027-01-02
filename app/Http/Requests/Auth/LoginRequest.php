<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Services\SignInSwitch;
use App\Services\WrongPasswords;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'user_id_no' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    // app/Http/Requests/Auth/LoginRequest.php

    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        // Check if user with this ID exists
        $user = User::where('user_id_no', $this->user_id_no)->first();

        if (!$user) {
            $this->countWrongTry();

            throw ValidationException::withMessages([
                'user_id_no' => __('This ID number does not exist in our records.'),
            ]);
        }

        // User exists, now check password. Only who knows it is told that the account is switched off.
        $isOff = false;
        $signedIn = Auth::attemptWhen($this->only('user_id_no', 'password'), function (User $user) use (&$isOff) {
            return ! ($isOff = SignInSwitch::isOff($user));
        }, $this->boolean('remember'));

        if ($isOff) {
            throw ValidationException::withMessages(['user_id_no' => SignInSwitch::MESSAGE]);
        }

        if (! $signedIn) {
            $this->countWrongTry();

            throw ValidationException::withMessages([
                'password' => __('The password you entered is incorrect.'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        $wrongPasswords = app(WrongPasswords::class);
        $secondsLeft = $wrongPasswords->secondsLeft($this->ip());

        if ($secondsLeft > 0) {
            throw ValidationException::withMessages(['user_id_no' => $wrongPasswords->message($secondsLeft)]);
        }

        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'user_id_no' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /** Counts for this account, and for the address whichever account it was for. */
    private function countWrongTry(): void
    {
        RateLimiter::hit($this->throttleKey());
        app(WrongPasswords::class)->add($this->ip());
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('user_id_no')).'|'.$this->ip());
    }
}
