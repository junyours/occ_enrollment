<?php

namespace App\Services;

use App\Models\SchoolYear;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The accounts that something is wrong with, for the Users page of the MIS. Of the students only those of
 * this semester count: the others no longer use their accounts.
 */
class AccountsToFix
{
    public const KINDS = ['no-email', 'no-name', 'shared-email', 'never-signed-in', 'temporary-password', 'switched-off'];

    /** @return array<string, int> How many of each kind, without the accounts that the page hides. */
    public function counts(array $hiddenRoles): array
    {
        return collect(self::KINDS)->mapWithKeys(fn (string $kind) => [$kind => $this->only(
            DB::table('users')->whereNotIn('users.user_role', $hiddenRoles), $kind,
        )->count()])->all();
    }

    /** Leaves only the accounts of this kind in a query on `users`. */
    public function only(Builder $users, string $kind): Builder
    {
        return match ($kind) {
            'no-email' => $this->inUse($users)->where(fn ($query) => $query->whereNull('users.email')
                ->orWhereIn('users.email', DB::table('users')->whereNotNull('email')->distinct()->pluck('email')->reject(self::works(...)))),
            'no-name' => $this->inUse($users)->whereNotExists(fn ($query) => $query->from('user_information as named')
                ->whereColumn('named.user_id', 'users.id')
                ->where(fn ($name) => $name->where('named.first_name', '<>', '')->orWhere('named.last_name', '<>', ''))),
            // With everybody who has the same email, also an old account, or nobody could see who it is shared with.
            'shared-email' => $users->whereIn('users.email', $this->inUse(DB::table('users'))
                ->whereIn('users.email', self::shared())->distinct()->pluck('users.email')),
            // Somebody who stopped at choosing their own password has been here, but has no first sign-in.
            'never-signed-in' => $this->inUse($users)->whereNull('users.first_login_at')
                ->whereNotExists(fn ($query) => $query->from('user_logs')->whereColumn('user_logs.user_id', 'users.id')),
            'temporary-password' => $users->whereNotNull('users.temporary_password_at')->where('users.password_change', false),
            'switched-off' => $users->where('users.active', false),
        };
    }

    /** The emails that more than one account has: all of them, or only some of `$emails`. */
    public static function shared(?Collection $emails = null): Collection
    {
        return DB::table('users')->whereNotNull('email')
            ->when($emails, fn ($query) => $query->whereIn('email', $emails))
            ->groupBy('email')->havingRaw('count(*) > 1')->pluck('email')->filter(self::works(...))->values();
    }

    /** Whether the SIS can send to it, as Forgot password checks it. Some have a word or a typo there. */
    public static function works(?string $email): bool
    {
        return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
    }

    private function inUse(Builder $users): Builder
    {
        $current = SchoolYear::where('is_current', true)->value('id');

        return $users->where(fn ($query) => $query->where('users.user_role', '<>', 'student')
            ->orWhereExists(fn ($enrolled) => $enrolled->from('enrolled_students')
                ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
                ->whereColumn('enrolled_students.student_id', 'users.id')
                ->where('year_section.school_year_id', $current)));
    }
}
