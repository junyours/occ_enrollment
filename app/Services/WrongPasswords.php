<?php

namespace App\Services;

use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Counts wrong passwords by the internet address they come from, whichever accounts they were for.
 *
 * The limits per account don't notice someone who tries one password on every student: each account
 * gets a single wrong try. So the website and every app that signs in here share this count too.
 * Right passwords never count, because people on the same Wi-Fi may share one address.
 */
class WrongPasswords
{
    // From May to November 2026, at most 7 people signed in from one address within 10 minutes, so this
    // leaves room for a full computer lab. One person who keeps getting it wrong is stopped much
    // earlier, by the limits per account.
    public const LIMIT = 100;

    public const MINUTES = 10;

    /** How many seconds nobody can sign in from this address, or 0. */
    public function secondsLeft(string $address): int
    {
        $key = $this->key($address);

        return RateLimiter::tooManyAttempts($key, self::LIMIT) ? RateLimiter::availableIn($key) : 0;
    }

    public function message(int $secondsLeft): string
    {
        $minutes = (int) ceil($secondsLeft / 60);

        return "Too many wrong passwords from this internet connection. Try again in {$minutes} "
            .Str::plural('minute', $minutes).', or use another connection.';
    }

    /** For the apps: answers 429, with the seconds in Retry-After, while this address has to wait. */
    public function stopIfTooMany(string $address): void
    {
        $seconds = $this->secondsLeft($address);

        if ($seconds > 0) {
            throw new ThrottleRequestsException($this->message($seconds), headers: ['Retry-After' => $seconds]);
        }
    }

    /** One more wrong password, or an ID number that nobody has. */
    public function add(string $address): void
    {
        if (RateLimiter::hit($this->key($address), self::MINUTES * 60) === self::LIMIT) {
            Log::warning('Too many wrong passwords from one address. Nobody can sign in from it for a few minutes.', ['address' => $address]);
        }
    }

    /** One home or phone can switch between millions of IPv6 addresses, so those count by their first half. */
    private function key(string $address): string
    {
        return 'wrong-passwords|'.IpUtils::anonymize($address, 0, 8);
    }
}
