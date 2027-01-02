<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Mail\PasswordResetMail;
use App\Models\User;
use App\Services\PasswordRecoverySession;
use App\Services\PasswordResetOtp;
use App\Services\SignInSwitch;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * "Forgot password?" for the SIS mobile app, the same steps as the website's:
 * find the account, email it a six-digit code, check the code, set a new password.
 *
 * The website keeps who is recovering which account in its session. The app has
 * no session, so the first step hands it a random recovery ticket instead: the
 * ticket only names a record kept on the server (the account, the code request,
 * whether the code was checked), which lives for 30 minutes like the website's.
 * The code itself, its limits and the reset are PasswordResetOtp's, unchanged.
 */
class PasswordResetController extends Controller
{
    private const TICKET_MINUTES = 30;

    public function __construct(
        private PasswordResetOtp $codes,
        private PasswordRecoverySession $recovery,
    ) {}

    /** POST /api/v1/auth/forgot-password/find */
    public function find(Request $request): JsonResponse
    {
        if (is_string($request->input('user_id_no'))) {
            $request->merge(['user_id_no' => trim($request->input('user_id_no'))]);
        }
        $validated = $request->validate(['user_id_no' => ['required', 'string', 'max:255']]);

        $user = User::where('user_id_no', $validated['user_id_no'])->first();

        // The website's answer, word for word.
        if (! $user || ! filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages([
                'user_id_no' => 'We could not find an account with a registered email. Check your ID or contact MIS for help.',
            ]);
        }

        if (SignInSwitch::isOff($user)) {
            throw ValidationException::withMessages(['user_id_no' => SignInSwitch::MESSAGE]);
        }

        $ticket = $this->saveTicket(null, ['user_id' => $user->id, 'request_id' => null, 'verified_request_id' => null]);

        return response()->json([
            'ticket' => $ticket,
            'account' => $this->recovery->props($user),
            'expires_in_minutes' => PasswordResetOtp::CODE_MINUTES,
            'max_attempts' => PasswordResetOtp::MAX_ATTEMPTS,
        ]);
    }

    /** POST /api/v1/auth/forgot-password/code: emails a new code to the account found. */
    public function send(Request $request): JsonResponse
    {
        [$ticket, $state, $user] = $this->open($request);
        if (! $user) {
            return self::expired();
        }

        // issue() refuses while the last code is too recent or the hour's sends are used up.
        $delivery = $this->codes->issue($user);
        try {
            Mail::to($delivery['email'])->send(new PasswordResetMail($delivery['code'], PasswordResetOtp::CODE_MINUTES));
        } catch (Throwable $exception) {
            $this->codes->invalidateDelivery($user, $delivery['request_id']);
            $this->saveTicket($ticket, [...$state, 'request_id' => null, 'verified_request_id' => null]);
            Log::warning('Password reset code delivery failed (app).', ['exception_type' => $exception::class]);

            throw ValidationException::withMessages([
                'general' => 'We could not send your code. Please try again after the cooldown or contact MIS for help.',
            ]);
        }

        $this->saveTicket($ticket, [...$state, 'request_id' => $delivery['request_id'], 'verified_request_id' => null]);

        return response()->json([
            'account' => $this->recovery->props($user),
            ...$this->codes->state($user, $delivery['request_id']),
        ]);
    }

    /** POST /api/v1/auth/forgot-password/verify: checks the code; answers with a new ticket. */
    public function verify(Request $request): JsonResponse
    {
        [$ticket, $state, $user] = $this->open($request);
        if (! $user || ! is_string($state['request_id'] ?? null)) {
            return self::expired();
        }

        $validated = $request->validate([
            'otp' => ['bail', 'required', 'string', 'regex:/\A[0-9]{6}\z/'],
        ], ['otp.regex' => 'Enter the six-digit code from your email.']);

        $result = $this->codes->verify($user, $state['request_id'], $validated['otp']);
        if (isset($result['error'])) {
            throw ValidationException::withMessages(['otp' => $result['error']]);
        }

        // A fresh ticket once the code is checked, as the website renews its session.
        Cache::forget(self::key($ticket));
        $next = $this->saveTicket(null, [...$state, 'verified_request_id' => $state['request_id']]);

        return response()->json(['ticket' => $next]);
    }

    /** POST /api/v1/auth/forgot-password/reset */
    public function reset(Request $request): JsonResponse
    {
        [$ticket, $state, $user] = $this->open($request);
        $requestId = $state['request_id'] ?? null;
        if (! $user || ! is_string($requestId)) {
            return self::expired();
        }
        if (($state['verified_request_id'] ?? null) !== $requestId) {
            throw ValidationException::withMessages(['otp' => 'Verify your email code before choosing a new password.']);
        }

        // The website's rules for a new password.
        $validated = $request->validate([
            'password' => ['bail', 'required', 'string', 'not_regex:/\x00/', 'max:72', 'confirmed', Password::min(8)->mixedCase()->numbers(),
                static function (string $attribute, mixed $value, \Closure $fail) {
                    if (is_string($value) && strlen($value) > 72) {
                        $fail('The password must not exceed 72 bytes.');
                    }
                }],
        ], ['password.not_regex' => 'The password must not contain null characters.']);

        // Changes the password and signs the account out everywhere, the app included.
        $result = $this->codes->reset($user, $requestId, $validated['password']);
        if (isset($result['error'])) {
            Cache::forget(self::key($ticket));

            return self::expired($result['error']);
        }
        if (isset($result['password_error'])) {
            throw ValidationException::withMessages(['password' => $result['password_error']]);
        }

        Cache::forget(self::key($ticket));
        event(new PasswordReset($result['user']));

        return response()->json(['message' => 'Your password has been changed. Sign in with your new password.']);
    }

    /**
     * The request's ticket, what it holds, and its account; no account when the
     * ticket is unknown, expired, or names an account that is gone.
     *
     * @return array{0: string, 1: array<string, mixed>, 2: ?User}
     */
    private function open(Request $request): array
    {
        $ticket = $request->validate(['ticket' => ['required', 'string', 'size:64']])['ticket'];
        $state = Cache::get(self::key($ticket));
        $user = is_array($state) ? User::find($state['user_id'] ?? null) : null;

        return [$ticket, is_array($state) ? $state : [], $user];
    }

    /** Stores what a ticket holds for another 30 minutes; a new ticket when none is given. */
    private function saveTicket(?string $ticket, array $state): string
    {
        $ticket ??= Str::random(64);
        Cache::put(self::key($ticket), $state, now()->addMinutes(self::TICKET_MINUTES));

        return $ticket;
    }

    /** Only a hash of the ticket is kept, so the cache never holds one that works. */
    private static function key(string $ticket): string
    {
        return 'app-password-recovery:'.hash('sha256', $ticket);
    }

    private static function expired(?string $message = null): JsonResponse
    {
        return response()->json([
            'message' => $message ?? 'Your recovery session has expired. Find your account and request a new code.',
            'code' => 'RECOVERY_EXPIRED',
        ], 410);
    }
}
