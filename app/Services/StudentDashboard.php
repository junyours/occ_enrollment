<?php

namespace App\Services;

use App\Models\User;
use App\Support\ClassSchedule;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A student's home page for the current semester: today's classes, absences
 * in a row, unread announcements, newly released grades and the faculty
 * evaluation. Their unfinished classwork comes from StudentTodo, which the
 * page loads on its own.
 *
 * Released grade values are never shown here: the student's enrollment
 * record shows a grade only after they evaluate that class's instructor, and
 * the dashboard keeps that rule by pointing there.
 */
class StudentDashboard
{
    /** How many unread announcements are listed; the rest are counted. */
    public const ANNOUNCEMENTS_SHOWN = 5;

    /** Released grades count as new, and stay on the dashboard, this long. */
    public const GRADES_SHOWN_DAYS = 14;

    private CarbonImmutable $now;

    public function __construct(private ClassAnnouncements $announcements) {}

    public function build(int $studentId, ?CarbonInterface $now = null): array
    {
        $this->now = CarbonImmutable::instance($now ?? now())->setTimezone(config('app.timezone'));

        $schoolYear = $this->schoolYear();

        $dashboard = [
            'first_name' => $this->firstName($studentId),
            'school_year' => $schoolYear ? [
                'id' => (int) $schoolYear->id,
                'start_year' => $schoolYear->start_year,
                'end_year' => $schoolYear->end_year,
                'semester' => $schoolYear->semester_name,
            ] : null,
            'now' => $this->now->toIso8601String(),
            'drop_after' => InstructorDashboard::DROP_AFTER,
            'enrolled' => false,
            'today' => [],
            'next' => null,
            'absences' => [],
            'announcements' => ['total' => 0, 'items' => []],
            'grades' => [],
            'evaluation' => null,
        ];

        if (! $schoolYear) {
            return $dashboard;
        }

        $classes = $this->classes($studentId, (int) $schoolYear->id);

        if ($classes->isEmpty()) {
            return $dashboard;
        }

        $regular = $classes->where('kind', 'regular');
        $summer = $this->isSummer($schoolYear);

        $dashboard['enrolled'] = true;
        $dashboard['today'] = $this->today($classes);
        $dashboard['next'] = $this->next($classes, $dashboard['today']);
        $dashboard['absences'] = $this->absences($regular);
        $dashboard['announcements'] = $this->unreadAnnouncements($studentId, $regular);
        $dashboard['grades'] = $this->releasedGrades($studentId, $regular, $summer);
        $dashboard['evaluation'] = $summer ? null : $this->evaluation($studentId, (int) $schoolYear->id, $regular);

        return $dashboard;
    }

    /**
     * Only the newly released grades, for the mobile app's Home.
     *
     * @return array{grades: array, evaluation_open: bool}
     */
    public function newGrades(int $studentId): array
    {
        $this->now = CarbonImmutable::now(config('app.timezone'));
        $schoolYear = $this->schoolYear();

        if (! $schoolYear) {
            return ['grades' => [], 'evaluation_open' => false];
        }

        $summer = $this->isSummer($schoolYear);
        $regular = $this->classes($studentId, (int) $schoolYear->id)->where('kind', 'regular');

        return [
            'grades' => $this->releasedGrades($studentId, $regular, $summer),
            'evaluation_open' => ! $summer && $this->evaluation($studentId, (int) $schoolYear->id, $regular) !== null,
        ];
    }

    /** The current semester. */
    private function schoolYear(): ?object
    {
        return DB::table('school_years')
            ->leftJoin('semesters', 'semesters.id', '=', 'school_years.semester_id')
            ->where('school_years.is_current', 1)
            ->select('school_years.id', 'school_years.start_year', 'school_years.end_year', 'school_years.semester_id', 'semesters.semester_name')
            ->first();
    }

    /** Summer classes have no faculty evaluation. */
    private function isSummer(object $schoolYear): bool
    {
        return (int) $schoolYear->semester_id === 3;
    }

    private function firstName(int $studentId): ?string
    {
        return DB::table('user_information')
            ->where('user_id', $studentId)
            ->orderByDesc('id')
            ->value('first_name');
    }

    /**
     * The student's classes this semester, dropped ones left out, with their
     * weekly meetings. An NSTP class meets on the schedule the student chose.
     */
    private function classes(int $studentId, int $schoolYearId): Collection
    {
        $profiles = DB::table('user_information')
            ->select('user_id')
            ->selectRaw('MAX(id) as id')
            ->groupBy('user_id');

        $rows = DB::table('student_subjects as ss')
            ->join('enrolled_students as e', 'e.id', '=', 'ss.enrolled_students_id')
            ->join('year_section as sec', 'sec.id', '=', 'e.year_section_id')
            ->join('year_section_subjects as ys', 'ys.id', '=', 'ss.year_section_subjects_id')
            ->join('subjects as sub', 'sub.id', '=', 'ys.subject_id')
            ->leftJoin('rooms as r', 'r.id', '=', 'ys.room_id')
            ->leftJoinSub($profiles, 'profile', 'profile.user_id', '=', 'ys.faculty_id')
            ->leftJoin('user_information as ui', 'ui.id', '=', 'profile.id')
            ->where('e.student_id', $studentId)
            ->where('sec.school_year_id', $schoolYearId)
            ->where(fn($query) => $query->whereNull('ss.dropped')->orWhere('ss.dropped', 0))
            ->select(
                'ss.id as student_subject_id',
                'ys.id',
                'ys.faculty_id',
                'ys.day',
                'ys.start_time',
                'ys.end_time',
                'r.room_name',
                'sub.subject_code',
                'sub.descriptive_title',
                'sub.type',
                'ui.first_name',
                'ui.middle_name',
                'ui.last_name',
            )
            ->orderBy('sub.descriptive_title')
            ->get()
            ->unique('student_subject_id');

        $regularRows = $rows->filter(fn($row) => strtolower((string) $row->type) !== 'nstp');
        $nstpRows = $rows->filter(fn($row) => strtolower((string) $row->type) === 'nstp');

        $secondary = DB::table('subject_secondary_schedule as two')
            ->leftJoin('rooms as r', 'r.id', '=', 'two.room_id')
            ->whereIn('two.year_section_subjects_id', $regularRows->pluck('id'))
            ->select('two.year_section_subjects_id', 'two.day', 'two.start_time', 'two.end_time', 'r.room_name')
            ->orderBy('two.id')
            ->get()
            ->groupBy('year_section_subjects_id');

        $regular = $regularRows->map(fn($row) => [
            'key' => 'regular:' . $row->id,
            'id' => (int) $row->id,
            'student_subject_id' => (int) $row->student_subject_id,
            'kind' => 'regular',
            'hash' => hash('sha256', (string) $row->id),
            'code' => $row->subject_code,
            'title' => $row->descriptive_title,
            'has_teacher' => $row->faculty_id !== null,
            'instructor' => $this->person($row),
            'meetings' => ClassSchedule::meetings([$row, ...$secondary->get($row->id, collect())->all()]),
        ]);

        $nstp = collect();

        if ($nstpRows->isNotEmpty()) {
            $nstp = DB::table('student_subject_nstp_schedule as link')
                ->join('nstp_section_schedules as nss', 'nss.id', '=', 'link.nstp_section_schedule_id')
                ->join('nstp_sections as ns', 'ns.id', '=', 'nss.nstp_section_id')
                ->join('nstp_components as comp', 'comp.id', '=', 'ns.nstp_component_id')
                ->leftJoin('rooms as r', 'r.id', '=', 'nss.room_id')
                ->leftJoinSub($profiles, 'profile', 'profile.user_id', '=', 'nss.faculty_id')
                ->leftJoin('user_information as ui', 'ui.id', '=', 'profile.id')
                ->whereIn('link.student_subject_id', $nstpRows->pluck('student_subject_id'))
                ->select('link.student_subject_id', 'nss.id', 'nss.day', 'nss.start_time', 'nss.end_time', 'r.room_name', 'comp.component_name', 'ui.first_name', 'ui.middle_name', 'ui.last_name')
                ->get()
                ->map(fn($row) => [
                    'key' => 'nstp:' . $row->id,
                    'id' => (int) $row->id,
                    'student_subject_id' => (int) $row->student_subject_id,
                    'kind' => 'nstp',
                    // NSTP classes have no class page for students.
                    'hash' => null,
                    'code' => 'NSTP',
                    'title' => 'NSTP-' . strtoupper((string) $row->component_name),
                    'has_teacher' => false,
                    'instructor' => $this->person($row),
                    'meetings' => ClassSchedule::meetings([$row]),
                ]);
        }

        return $regular->concat($nstp)->keyBy('key');
    }

    private function person(object $row): ?array
    {
        if ($row->first_name === null && $row->last_name === null) {
            return null;
        }

        return ['first_name' => $row->first_name, 'middle_name' => $row->middle_name, 'last_name' => $row->last_name];
    }

    private function ref(array $class): array
    {
        return [
            'key' => $class['key'],
            'kind' => $class['kind'],
            'hash' => $class['hash'],
            'code' => $class['code'],
            'title' => $class['title'],
        ];
    }

    /** Today's meetings, earliest first, each upcoming, ongoing, done or unknown (TBA). */
    private function today(Collection $classes): array
    {
        $weekday = $this->now->dayOfWeek;
        $clock = $this->now->format('H:i');
        $rows = [];

        foreach ($classes as $class) {
            foreach ($class['meetings'] as $meeting) {
                if (in_array($weekday, $meeting['days'], true)) {
                    $rows[] = [
                        'class' => $this->ref($class),
                        'instructor' => $class['instructor'],
                        'start' => $meeting['start'],
                        'end' => $meeting['end'],
                        'room' => $meeting['room'],
                        'state' => ClassSchedule::state($meeting, $clock),
                    ];
                }
            }
        }

        usort($rows, fn($a, $b) => [$a['start'] ?? '99:99', $a['class']['title']] <=> [$b['start'] ?? '99:99', $b['class']['title']]);

        return $rows;
    }

    /**
     * When nothing is left today: the next meeting within the coming week,
     * with the other classes that day.
     */
    private function next(Collection $classes, array $today): ?array
    {
        $left = array_filter($today, fn($row) => in_array($row['state'], ['upcoming', 'ongoing'], true));

        if ($left !== []) {
            return null;
        }

        for ($offset = 1; $offset <= 7; $offset++) {
            $date = $this->now->addDays($offset);
            $rows = [];

            foreach ($classes as $class) {
                foreach ($class['meetings'] as $meeting) {
                    if (in_array($date->dayOfWeek, $meeting['days'], true)) {
                        $rows[] = [
                            'class' => $this->ref($class),
                            'start' => $meeting['start'],
                            'end' => $meeting['end'],
                            'room' => $meeting['room'],
                        ];
                    }
                }
            }

            if ($rows !== []) {
                usort($rows, fn($a, $b) => [$a['start'] ?? '99:99', $a['class']['title']] <=> [$b['start'] ?? '99:99', $b['class']['title']]);

                return ['date' => $date->toDateString(), 'classes' => $rows];
            }
        }

        return null;
    }

    /**
     * Classes where the student has missed meetings in a row, counted the
     * way the teacher's dashboard counts them: present, late and excused
     * end a run, unmarked meetings count neither way, cancelled ones don't
     * count. Listed from one meeting before the drop limit.
     */
    private function absences(Collection $classes): array
    {
        $byStudentSubject = $classes->keyBy('student_subject_id');

        $marks = DB::table('attendance_records as r')
            ->join('attendance_sessions as s', 's.id', '=', 'r.attendance_session_id')
            ->whereIn('r.student_subject_id', $byStudentSubject->keys())
            ->where('s.status', '!=', 'cancelled')
            ->where('s.attendance_date', '<=', $this->now->toDateString())
            ->whereNotNull('r.status')
            ->orderBy('s.attendance_date')
            ->orderBy('s.session_number')
            ->orderBy('s.id')
            ->get(['r.student_subject_id', 's.attendance_date', 'r.status']);

        $runs = [];

        foreach ($marks as $mark) {
            $id = (int) $mark->student_subject_id;

            if ($mark->status === 'absent') {
                $runs[$id][] = substr((string) $mark->attendance_date, 0, 10);
            } else {
                unset($runs[$id]);
            }
        }

        $list = [];

        foreach ($runs as $id => $dates) {
            if (count($dates) < InstructorDashboard::WARN_AT) {
                continue;
            }

            $list[] = [
                'class' => $this->ref($byStudentSubject->get($id)),
                'absences' => count($dates),
                'dates' => $dates,
                'reached_limit' => count($dates) >= InstructorDashboard::DROP_AFTER,
            ];
        }

        usort($list, fn($a, $b) => [$b['absences'], end($b['dates'])] <=> [$a['absences'], end($a['dates'])]);

        return $list;
    }

    /** The newest announcements the student hasn't opened, in their current classes. */
    private function unreadAnnouncements(int $studentId, Collection $classes): array
    {
        $byId = $classes->keyBy('id');

        if ($byId->isEmpty()) {
            return ['total' => 0, 'items' => []];
        }

        $unread = DB::table('notifications as n')
            ->join('class_announcements as a', 'a.id', '=', 'n.subject_id')
            ->where('n.notifiable_type', (new User())->getMorphClass())
            ->where('n.notifiable_id', $studentId)
            ->where('n.subject_type', ClassAnnouncements::SUBJECT)
            ->where('n.type', 'announcement.posted')
            ->whereNull('n.read_at')
            ->where('a.published', true)
            ->whereIn('a.year_section_subject_id', $byId->keys())
            ->select('a.id', 'a.year_section_subject_id', 'a.author_id', 'a.body', 'a.posted_at')
            ->distinct()
            ->orderByDesc('a.posted_at')
            ->orderByDesc('a.id')
            ->get();

        $shown = $unread->take(self::ANNOUNCEMENTS_SHOWN);

        return [
            'total' => $unread->count(),
            'items' => $shown->map(fn($post) => [
                'id' => (int) $post->id,
                'class' => $this->ref($byId->get((int) $post->year_section_subject_id)),
                'author' => $this->announcements->personName($this->announcements->person($post->author_id === null ? null : (int) $post->author_id)),
                'excerpt' => $this->announcements->excerpt((string) $post->body),
                'posted_at' => $post->posted_at ? CarbonImmutable::parse($post->posted_at, 'UTC')->toIso8601String() : null,
            ])->values()->all(),
        ];
    }

    /**
     * Midterm and final grades released in the last two weeks, newest first.
     * Each says whether the student can see it yet: their enrollment record
     * shows a grade only once they've evaluated the class's instructor.
     */
    private function releasedGrades(int $studentId, Collection $classes, bool $summer): array
    {
        $byId = $classes->keyBy('id');

        if ($byId->isEmpty()) {
            return [];
        }

        $submissions = DB::table('grade_submissions')
            ->whereIn('year_section_subjects_id', $byId->keys())
            ->get();

        $evaluated = DB::table('student_answers')
            ->where('student_id', $studentId)
            ->whereIn('student_subject_id', $classes->pluck('student_subject_id'))
            ->distinct()
            ->pluck('student_subject_id')
            ->map(fn($id) => (int) $id)
            ->all();

        $since = $this->now->subDays(self::GRADES_SHOWN_DAYS);
        $list = [];

        foreach ($submissions as $submission) {
            $class = $byId->get((int) $submission->year_section_subjects_id);
            $visible = $summer || in_array($class['student_subject_id'], $evaluated, true);

            // Nobody to evaluate, so the student can't see these at all.
            if (! $visible && ! $class['has_teacher']) {
                continue;
            }

            foreach (['midterm', 'final'] as $period) {
                // The enrollment record's rule: the old all-at-once deploy, or this period's.
                $released = (int) $submission->is_deployed === 1 || $submission->{$period . '_status'} === 'deployed';
                $at = $submission->{$period . '_deployed_at'} ?? $submission->deployed_at;

                if (! $released) {
                    continue;
                }

                $releasedAt = $at ? CarbonImmutable::parse($at, config('app.timezone')) : null;

                if ($releasedAt && $releasedAt->lessThan($since)) {
                    continue;
                }

                $list[] = [
                    'class' => $this->ref($class),
                    'period' => $period,
                    'released_at' => $releasedAt?->toIso8601String(),
                    'visible' => $visible,
                ];
            }
        }

        usort($list, fn($a, $b) => [$b['released_at'] ?? '', $a['class']['title'], $a['period']] <=> [$a['released_at'] ?? '', $b['class']['title'], $b['period']]);

        return $list;
    }

    /**
     * The open faculty evaluation for this semester and how many of the
     * student's instructors they still need to evaluate. Null when none is
     * open.
     */
    private function evaluation(int $studentId, int $schoolYearId, Collection $classes): ?array
    {
        $evaluation = DB::table('evaluation')
            ->where('school_year_id', $schoolYearId)
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->first(['id', 'start_date', 'end_date']);

        if (! $evaluation) {
            return null;
        }

        $taught = $classes->where('has_teacher', true);

        if ($taught->isEmpty()) {
            return null;
        }

        $done = DB::table('evaluation_feedback')
            ->where('evaluation_session_id', $evaluation->id)
            ->where('student_id', $studentId)
            ->whereIn('student_subject_id', $taught->pluck('student_subject_id'))
            ->distinct()
            ->count('student_subject_id');

        return [
            'end_date' => substr((string) $evaluation->end_date, 0, 10),
            'total' => $taught->count(),
            'done' => $done,
        ];
    }
}
