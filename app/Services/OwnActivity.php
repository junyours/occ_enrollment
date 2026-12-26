<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\StudentSubject;
use App\Models\User;
use App\Models\UserLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * A person's own activity, for the Activity tab in Settings. It only reads what is already recorded:
 * the activity logs, and sign-ins from the request log (user_logs) for accounts whose sign-ins
 * aren't in the activity logs. Only the NSTP director's are (LogNstpDirectorActivity).
 */
class OwnActivity
{
    public function __construct(private NstpActivityLog $names) {}

    /** Looking things up, which would bury what was done. */
    private const LOOKING = ['%viewed', '%inspected', '%looked_up', 'searches.made'];

    private const SECURITY = ['account.%', 'oauth.sign_in%'];

    /** Newest first, worded for the person themselves. */
    public function list(User $user, bool $securityOnly = false): LengthAwarePaginator
    {
        $logs = ActivityLog::where('user_id', $user->id)
            ->select('id', 'action', 'description', 'properties', 'subject_id', 'user_agent', 'created_at')
            ->selectRaw("'activity' as source")
            ->where(function ($query) {
                foreach (self::LOOKING as $action) {
                    $query->where('action', 'not like', $action);
                }
            })
            // A grade saved again without changing it.
            ->where(fn ($query) => $query->where('action', '<>', 'grade_updated')
                ->orWhereColumn('properties->old_value', '<>', 'properties->new_value'))
            ->when($securityOnly, fn ($query) => $query->where(function ($query) {
                foreach (self::SECURITY as $action) {
                    $query->orWhere('action', 'like', $action);
                }
            }))
            ->unionAll($this->signIns($user))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15);

        $grades = StudentSubject::with(['EnrolledStudent.Student.information', 'YearSectionSubjects.Subject'])
            ->findMany($logs->getCollection()->where('action', 'grade_updated')->pluck('subject_id'))
            ->keyBy('id');

        return $logs->through(function (ActivityLog $log) use ($user, $grades) {
            $security = Str::is(str_replace('%', '*', self::SECURITY), $log->action);

            return [
                'id' => "{$log->source}-{$log->id}",
                'action' => $log->action,
                'text' => $log->action === 'grade_updated'
                    ? $this->gradeText($log, $grades->get($log->subject_id))
                    : $this->text($log, $user),
                // The request log doesn't keep the device.
                'device' => $security && $log->user_agent ? $this->device($log->user_agent) : null,
                'created_at' => $log->created_at?->toISOString(),
            ];
        });
    }

    /** Website sign-ins in the request log, up to when the account's sign-ins are in the activity logs. */
    private function signIns(User $user): Builder
    {
        $logged = ActivityLog::where('user_id', $user->id)->where('action', 'account.signed_in')->min('created_at');

        // Found first: the request log is big, and the list below reads its sign-ins twice (count, then page).
        $ids = UserLog::where('user_id', $user->id)
            ->where('method', 'POST')->where('endpoint', 'login')->where('status_code', 302)
            ->when($logged, fn ($query) => $query->where('created_at', '<', $logged))
            ->pluck('id');

        return UserLog::whereKey($ids)
            ->selectRaw("id, 'account.signed_in' as action, null as description, null as properties,
                null as subject_id, null as user_agent, created_at, 'request' as source");
    }

    /** Grade logs don't say whose grade it was. */
    private function gradeText(ActivityLog $log, ?StudentSubject $grade): string
    {
        $student = $grade?->EnrolledStudent?->Student;
        $subject = $grade?->YearSectionSubjects?->Subject?->subject_code;
        $value = fn ($key) => (string) ($log->properties[$key] ?? '') === '' ? 'none' : $log->properties[$key];

        return ($student ? 'Changed the ' : 'Changed a ') . str_replace('_', ' ', $log->properties['field'] ?? 'grade')
            . ($student ? " of {$this->names->person($student)}" : '') . ($subject ? " in {$subject}" : '')
            . " from {$value('old_value')} to {$value('new_value')}";
    }

    private function text(ActivityLog $log, User $user): string
    {
        // The app's name ends the sentence in these.
        $app = Str::of((string) $log->description)->after(' sign-in rules for ')->after(' was blocked from ');

        return match ($log->action) {
            'account.signed_in' => 'Signed in',
            'account.password_changed' => 'Changed your password',
            'account.email_changed' => 'Changed your email address',
            'account.information_updated' => 'Updated your profile information',
            'oauth.sign_in_allowed' => "Used your SIS-OCC account for {$app}",
            'oauth.sign_in_blocked' => "Was not allowed into {$app}",
            // The log is about someone else when MIS deactivated them, for example.
            'oauth.tokens_revoked' => (int) $log->subject_id === $user->id
                ? 'Was signed out of school apps: ' . ($log->properties['reason'] ?? 'access ended')
                : $this->withoutName((string) $log->description, $user),
            default => $this->withoutName((string) $log->description, $user),
        };
    }

    /** "Dina Director (DIR-1) added section ROTC-B." → "Added section ROTC-B" */
    private function withoutName(string $description, User $user): string
    {
        $info = $user->information;
        $number = preg_quote((string) $user->user_id_no, '/');
        $listed = preg_quote(format_name($info?->only('first_name', 'middle_name', 'last_name') ?? [], ['format' => 'LFM']), '/');

        // Logs start with "Name (ID)", or only the ID without a name. Grade logs start with "Last, First M."
        $did = preg_replace("/^(?:[^(]*\({$number}\)|{$number}" . ($listed !== '' ? "|{$listed}" : '') . ')\s+/u', '', $description);

        return rtrim(Str::ucfirst($did ?? $description), '.');
    }

    /** "Chrome on Windows" */
    private function device(string $userAgent): string
    {
        // The first match wins: Edge and Opera also say Chrome, and Chrome also says Safari.
        $first = fn (array $names) => collect($names)->first(fn ($name, $pattern) => preg_match("/{$pattern}/i", $userAgent));

        $browser = $first([
            'Edg(e|A|iOS)?\/' => 'Edge', 'OPR\/|Opera' => 'Opera', 'SamsungBrowser' => 'Samsung Internet',
            'FBAN|FBAV' => 'Facebook', 'Firefox|FxiOS' => 'Firefox', 'Chrome|CriOS' => 'Chrome', 'Safari' => 'Safari',
        ]);
        $system = $first([
            'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows',
            'CrOS' => 'Chromebook', 'Macintosh|Mac OS' => 'Mac', 'Linux' => 'Linux',
        ]);

        return $browser && $system ? "{$browser} on {$system}" : ($browser ?? $system ?? 'Unknown device');
    }
}
