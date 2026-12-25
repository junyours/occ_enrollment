<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\GradeEditRequest;
use App\Models\GradeSubmission;
use App\Models\NstpGradeSubmission;
use App\Models\SchoolYear;
use App\Models\StudentSubject;
use App\Models\User;
use App\Support\PersonName;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A class's midterm and final grades for its teacher in the SIS mobile app:
 * the grade sheet, entering grades, and handing a period in or taking it
 * back. Works on the same rows as the website's Grades tab, and
 * GradeUploadGate decides when, so both always agree.
 *
 * $kind is 'class' ($id: year_section_subjects) or 'nstp' ($id:
 * nstp_section_schedules, which NSTP grade submissions are keyed by).
 */
class ClassGrades
{
    /** Roles that can ask for a released grade to be changed, as on the website. */
    private const CAN_REQUEST = ['faculty', 'evaluator', 'program_head'];

    public function __construct(private GradeUploadGate $gate) {}

    /** Both periods' status and what can be done with them now, and every student's grades. */
    public function sheet(string $kind, int $id, User $teacher): array
    {
        $context = $this->context($kind, $id, $teacher);
        $submission = $this->submission($kind, $id)->first();
        $periods = [];

        foreach (SchoolYear::GRADE_PERIODS as $period) {
            $periods[$period] = $this->period($kind, $id, $teacher, $context, $submission, $period);
        }

        return [
            // Who checks submitted grades.
            'reviewer' => $kind === 'nstp' ? 'NSTP director' : 'program head',
            'periods' => $periods,
            'students' => $this->students($kind, $id)
                ->leftJoin('user_information as ui', 'ui.user_id', '=', 'u.id')
                ->orderBy('ui.last_name')->orderBy('ui.first_name')->orderBy('student_subjects.id')
                ->get([
                    'student_subjects.id', 'u.user_id_no', 'ui.first_name', 'ui.middle_name', 'ui.last_name',
                    'student_subjects.midterm_grade', 'student_subjects.final_grade', FinalRating::column(),
                ])
                ->unique('id')
                ->map(self::student(...))
                ->values()->all(),
        ];
    }

    /**
     * Saves some students' grades for a period. Each one comes with the grade
     * the phone thought was there (`was`): one that's something else by now,
     * changed on the website say, isn't overwritten. Sending the same grades
     * again changes nothing.
     *
     * @param  array<int, array{student_subject_id: int, grade: ?float, was: ?float}>  $grades
     * @return list<int> the students whose grade was changed elsewhere
     */
    public function save(string $kind, int $id, User $teacher, string $period, array $grades, Request $request): array
    {
        return DB::transaction(function () use ($kind, $id, $teacher, $period, $grades, $request) {
            $this->allowed($kind, $id, $teacher, $period, 'edit');

            $column = "{$period}_grade";
            $students = $this->students($kind, $id)
                ->whereIn('student_subjects.id', array_column($grades, 'student_subject_id'))
                ->lockForUpdate()
                ->get(['student_subjects.id', "student_subjects.{$column}"])
                ->keyBy('id');
            $conflicts = [];
            $changed = [];

            foreach ($grades as $grade) {
                // Not in the class anymore: nothing to save.
                if (! $student = $students->get($grade['student_subject_id'])) {
                    continue;
                }

                [$had, $new] = [self::grade($student->$column), self::grade($grade['grade'])];
                if ($had === $new) {
                    continue;
                }
                if ($had !== self::grade($grade['was'])) {
                    $conflicts[] = $student->id;

                    continue;
                }

                StudentSubject::whereKey($student->id)->update([$column => $new]);
                $changed[] = ['id' => $student->id, 'old' => $had, 'new' => $new];
            }

            if ($kind === 'class' && $changed !== []) {
                FinalRating::sync(array_column($changed, 'id'));
            } elseif ($kind === 'nstp') {
                $this->logNstp($teacher, $column, $changed, $request);
            }

            return $conflicts;
        });
    }

    /** Hands a period's grades in to be checked. Everyone needs a grade first. */
    public function submit(string $kind, int $id, User $teacher, string $period): void
    {
        DB::transaction(function () use ($kind, $id, $teacher, $period) {
            $submission = $this->allowed($kind, $id, $teacher, $period, 'submit');
            abort_unless(in_array($submission->getAttribute("{$period}_status"), ['draft', 'rejected'], true), 409,
                ucfirst($period).' grades are already submitted.');

            $grades = $this->students($kind, $id)->pluck("student_subjects.{$period}_grade");
            $missing = $grades->filter(fn ($grade) => $grade === null)->count();
            if ($missing > 0 || $grades->isEmpty()) {
                throw ValidationException::withMessages(['grades' => match (true) {
                    $grades->isEmpty() => 'This class has no students yet.',
                    $missing === 1 => "1 student has no {$period} grade yet.",
                    default => "{$missing} students have no {$period} grade yet.",
                }]);
            }

            $submission->update([
                "{$period}_status" => 'submitted',
                "{$period}_submitted_at" => now(),
                "{$period}_rejection_message" => null,
            ]);
        });
    }

    /** Takes a period back to a draft, before it's checked and while upload is open. */
    public function unsubmit(string $kind, int $id, User $teacher, string $period): void
    {
        DB::transaction(function () use ($kind, $id, $teacher, $period) {
            $submission = $this->allowed($kind, $id, $teacher, $period, 'cancel');
            $status = $submission->getAttribute("{$period}_status");
            abort_unless($status === 'submitted', 409, match ($status) {
                'verified' => ucfirst($period).' grades were just verified, so they can’t be unsubmitted.',
                'deployed' => ucfirst($period).' grades are released, so they can’t be unsubmitted.',
                default => ucfirst($period).' grades aren’t submitted.',
            });

            $submission->update([
                "{$period}_status" => 'draft',
                "{$period}_submitted_at" => null,
                "{$period}_rejection_message" => null,
            ]);
        });
    }

    /** A grade as the sheets show it, with one decimal; null without one. */
    private static function grade(mixed $value): ?float
    {
        return $value === null || $value === '' ? null : round((float) $value, 1);
    }

    private static function student(object $row): array
    {
        return [
            'student_subject_id' => (int) $row->id,
            'id_number' => $row->user_id_no,
            'name' => PersonName::display($row->first_name, $row->middle_name, $row->last_name) ?? $row->user_id_no ?? 'Unknown student',
            'first_name' => PersonName::part($row->first_name),
            'middle_name' => PersonName::part($row->middle_name),
            'last_name' => PersonName::part($row->last_name),
            'midterm' => self::grade($row->midterm_grade),
            'final' => self::grade($row->final_grade),
            // Saved when the final grades were released; the app works out the rest from the two grades.
            'rating' => self::grade($row->final_rating),
        ];
    }

    private function period(string $kind, int $id, User $teacher, array $context, ?object $submission, string $period): array
    {
        $status = $context['statuses'][$period];
        $can = $this->gate->permissions($context, $period);
        $editable = $can['can_edit'];
        $request = $kind === 'class' ? GradeEditRequest::where('year_section_subjects_id', $id)
            ->where('period', $period)->orderByDesc('id')->first() : null;

        return [
            'status' => $status,
            'submitted_at' => self::time($submission?->getAttribute("{$period}_submitted_at")),
            'verified_at' => self::time($submission?->getAttribute("{$period}_verified_at")),
            'released_at' => self::time($submission?->getAttribute("{$period}_deployed_at")),
            // Why they were sent back.
            'reason' => $status === 'rejected' ? $submission?->getAttribute("{$period}_rejection_message") : null,
            // When grades can be entered: 'not_set', 'scheduled', 'open' or 'closed'.
            'upload' => ['status' => $can['status'], 'opens_at' => $can['opens_at'], 'closes_at' => $can['closes_at']],
            'can_edit' => $editable,
            'locked_reason' => $editable ? null : $this->gate->refusal($context, $period, 'edit'),
            'can_submit' => $can['can_submit'] && in_array($status, ['draft', 'rejected'], true),
            'can_unsubmit' => $can['can_cancel'] && $status === 'submitted',
            // Submitted now, they'd be marked late.
            'late' => $can['late'],
            // Asking to change released grades. NSTP grades have none, as on the website.
            'can_request_change' => $kind === 'class' && $status === 'deployed'
                && in_array($teacher->user_role, self::CAN_REQUEST, true)
                && ! in_array($request?->status, ['pending', 'approved'], true),
            'change_request' => $request ? [
                'id' => $request->id,
                'status' => $request->status,
                'requested_at' => self::time($request->request_date),
                'reason' => $request->status === 'rejected' ? $request->rejection_message : null,
            ] : null,
        ];
    }

    private function context(string $kind, int $id, User $teacher): array
    {
        $context = $kind === 'nstp' ? $this->gate->nstpSchedule($id) : $this->gate->regularClass($id);
        $this->gate->assertTeacher($context, $teacher);

        return $context;
    }

    /**
     * The period's submission row, locked, when the teacher may do this now;
     * otherwise a 409 that says why not.
     */
    private function allowed(string $kind, int $id, User $teacher, string $period, string $action): GradeSubmission|NstpGradeSubmission
    {
        // Made the first time a class's grades are opened on the website; the app may be first.
        $submission = $this->submission($kind, $id)->lockForUpdate()->first() ?? $this->submission($kind, $id)->create([
            self::classColumn($kind) => $id,
            'midterm_status' => 'draft',
            'final_status' => 'draft',
        ]);
        $refusal = $this->gate->refusal($this->context($kind, $id, $teacher), $period, $action);
        abort_if($refusal !== null, 409, $refusal ?? '');

        return $submission;
    }

    private function submission(string $kind, int $id): Builder
    {
        $rows = $kind === 'nstp' ? NstpGradeSubmission::query() : GradeSubmission::query();

        return $rows->where(self::classColumn($kind), $id);
    }

    private static function classColumn(string $kind): string
    {
        return $kind === 'nstp' ? 'nstp_section_id' : 'year_section_subjects_id';
    }

    /** The class's student subjects (dropped ones too: they get 0.0), with the student's account as u. */
    private function students(string $kind, int $id): Builder
    {
        $rows = StudentSubject::query()
            ->join('enrolled_students as es', 'es.id', '=', 'student_subjects.enrolled_students_id')
            ->join('users as u', 'u.id', '=', 'es.student_id');

        return $kind === 'nstp'
            ? $rows->join('student_subject_nstp_schedule as link', 'link.student_subject_id', '=', 'student_subjects.id')
                ->where('link.nstp_section_schedule_id', $id)
            : $rows->where('student_subjects.year_section_subjects_id', $id);
    }

    /** NSTP grade changes go in the activity log, as they do from the website. */
    private function logNstp(User $teacher, string $column, array $changes, Request $request): void
    {
        $name = trim($teacher->userInformation?->first_name.' '.$teacher->userInformation?->last_name);

        foreach ($changes as ['id' => $id, 'old' => $old, 'new' => $new]) {
            ActivityLog::create([
                'user_id' => $teacher->id,
                'action' => 'grade_updated',
                'subject_type' => StudentSubject::class,
                'subject_id' => $id,
                'description' => "{$name} updated {$column} from {$old} to {$new}",
                'properties' => ['field' => $column, 'old_value' => $old, 'new_value' => $new, 'student_subject_id' => $id],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }
    }

    // Saved in the school's time zone.
    private static function time(mixed $value): ?string
    {
        return $value ? Carbon::parse($value, config('app.timezone'))->toIso8601String() : null;
    }
}
