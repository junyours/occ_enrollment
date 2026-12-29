<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\FindsAppClass;
use App\Http\Controllers\AttendanceController as WebAttendanceController;
use App\Http\Controllers\Controller;
use App\Services\OAuth\ClassDirectory;
use App\Support\PersonName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A teacher's attendance for one class in the SIS mobile app
 * (/api/v1/classes/{classId}/attendance/meetings…).
 *
 * The website's AttendanceController does the work, so its rules hold here
 * too: one class at a time, a version on every change (409 when the meeting
 * was changed elsewhere), a request id so marks sent twice are saved once,
 * and no changes to a locked meeting (423). This only finds the class by the
 * app's ID and shapes the answers for the app.
 *
 * Every change carries `actor_id`, the account the marks were made under:
 * marks waiting on a phone never go out under someone else's sign-in.
 */
class AttendanceController extends Controller
{
    use FindsAppClass;

    public function __construct(private WebAttendanceController $web, private ClassDirectory $directory) {}

    /** GET …/attendance/meetings: every meeting, oldest first, and the grading period last worked on. */
    public function index(Request $request, string $classId): JsonResponse
    {
        $id = $this->classId($request, $classId);
        $data = $this->web->index($request, $id)->getData(true);

        return response()->json([
            'meetings' => array_map(self::meeting(...), $data['sessions']),
            // Midterm or Final, as last picked on any device; null when never picked.
            'term' => $data['term'],
            // For what only the website has: points and export.
            'web' => '/classes/classroom/'.hash('sha256', (string) $id).'?tab=attendance',
        ])->header('Cache-Control', 'private, no-store');
    }

    /** POST …/attendance/meetings: adds a meeting with the class's students, or opens the one already there. */
    public function store(Request $request, string $classId): JsonResponse
    {
        $request->merge(['attendance_date' => $request->input('date'), 'session_number' => $request->input('number')]);

        return self::roll($this->web->store($request, $this->classId($request, $classId)));
    }

    /** GET …/attendance/meetings/{meetingId}: a meeting with each student's mark. */
    public function show(Request $request, string $classId, int $meetingId): JsonResponse
    {
        return self::roll($this->web->show($request, $this->classId($request, $classId), $meetingId));
    }

    /** POST …/attendance/meetings/{meetingId}/start: puts the students in a meeting added without them. */
    public function start(Request $request, string $classId, int $meetingId): JsonResponse
    {
        return self::roll($this->web->start($request, $this->classId($request, $classId), $meetingId));
    }

    /** PUT …/attendance/meetings/{meetingId}/marks: some students' marks and remarks. */
    public function save(Request $request, string $classId, int $meetingId): JsonResponse
    {
        return self::roll($this->web->save($request, $this->classId($request, $classId), $meetingId));
    }

    /** PATCH …/attendance/meetings/{meetingId}/status: cancels a meeting ("cancelled") or restores it ("open"). */
    public function setStatus(Request $request, string $classId, int $meetingId): JsonResponse
    {
        return self::roll($this->web->setStatus($request, $this->classId($request, $classId), $meetingId));
    }

    /** PATCH …/attendance/meetings/{meetingId}/period: moves a meeting to the other grading period. */
    public function setPeriod(Request $request, string $classId, int $meetingId): JsonResponse
    {
        return self::roll($this->web->setPeriod($request, $this->classId($request, $classId), $meetingId));
    }

    /** POST …/attendance/meetings/{meetingId}/lock: makes a fully marked meeting read-only, for good. */
    public function lock(Request $request, string $classId, int $meetingId): JsonResponse
    {
        return self::roll($this->web->lock($request, $this->classId($request, $classId), $meetingId));
    }

    /** PUT …/attendance/term: remembers the grading period being worked on, for the website too. */
    public function saveTerm(Request $request, string $classId): JsonResponse
    {
        return $this->web->saveTerm($request, $this->classId($request, $classId));
    }

    private function classId(Request $request, string $classId): int
    {
        abort_unless($request->attributes->get('app_role') === 'instructor', 403, 'Only the class’s teacher takes attendance.');

        return $this->regularClassId($request, $this->directory, $classId);
    }

    /** The website's answer about one meeting, as the app takes it. */
    private static function roll(JsonResponse $response): JsonResponse
    {
        $data = $response->getData(true);

        return response()->json([
            'meeting' => self::meeting($data['session']),
            // By last name, as on the website.
            'students' => array_map(self::student(...), $data['records']),
        ])->header('Cache-Control', 'private, no-store');
    }

    private static function meeting(array $session): array
    {
        $count = fn (string $name) => (int) ($session["{$name}_count"] ?? 0);

        return [
            'id' => (int) $session['id'],
            'date' => substr($session['attendance_date'], 0, 10),
            'number' => (int) $session['session_number'],
            'period' => $session['period'],
            'state' => match (true) {
                $session['locked_at'] !== null => 'locked',
                $session['status'] === 'cancelled' => 'cancelled',
                // Added, but its students were never put in.
                $session['roster_initialized_at'] === null => 'not_started',
                default => 'open',
            },
            'version' => (int) $session['lock_version'],
            'counts' => [
                'total' => $count('roster'),
                'present' => $count('present'),
                'late' => $count('late'),
                'absent' => $count('absent'),
                'excused' => $count('excused'),
                'unmarked' => $count('roster') - $count('marked'),
            ],
        ];
    }

    private static function student(array $row): array
    {
        // "Dela Cruz Jr.": the suffix is what tells a father's namesake apart in a list.
        $last = implode(' ', array_filter([PersonName::part($row['last_name']), PersonName::suffix($row['suffix'])]));

        return [
            'student_subject_id' => (int) $row['student_subject_id'],
            'id_number' => $row['user_id_no'],
            'name' => PersonName::display($row['first_name'], $row['middle_name'], $row['last_name']) ?? $row['user_id_no'] ?? 'Unknown student',
            'first_name' => PersonName::part($row['first_name']),
            'middle_name' => PersonName::part($row['middle_name']),
            'last_name' => $last === '' ? null : $last,
            'status' => $row['status'],
            'remarks' => $row['remarks'],
            'dropped' => (bool) $row['dropped'],
            // In this meeting's grading period: present or late, out of present, late and absent.
            'attended' => $row['term_attended'],
            'counted' => $row['term_count'],
        ];
    }
}
