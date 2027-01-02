<?php

namespace App\Services;

use App\Models\Department;
use App\Models\SchoolYear;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The registrar's dashboard: what waits for them, where the grades are, how enrollment goes, how
 * far the next semester is, and the dates that are near. It is always about today, whatever
 * semester was picked in the menu.
 */
class RegistrarDashboard
{
    /** Days before a grade upload closes that its missing grades need attention. */
    private const CLOSING_SOON = 3;

    /** Days before enrollment opens that scheduling which is still on needs attention. */
    private const OPENING_SOON = 7;

    /** "Coming up" looks this many days ahead, and lists this many dates. */
    private const DAYS_AHEAD = 45;

    private const DATES = 5;

    /** Out of the teacher's hands. A class without a status is a draft that nobody has opened yet. */
    private const SENT = ['submitted', 'verified', 'deployed'];

    public function __construct(
        private EnrollmentSemester $semesters,
        private EnrollmentStatistics $statistics,
        private GradeDeployment $deployment,
        private ScheduleLocks $locks,
    ) {}

    public function build(): array
    {
        $semesters = $this->semesters->all();
        $current = $semesters->firstWhere('is_current');

        if (! $current) {
            return ['now' => now()->toIso8601String(), 'semester' => null];
        }

        [$graded, $departments] = $this->graded($semesters);
        $verified = collect(SchoolYear::GRADE_PERIODS)
            ->mapWithKeys(fn (string $period) => [$period => $this->deployment->verified($graded->id, $period)]);
        $dated = $verified['midterm']->where('state', 'dated');
        $open = $this->semesters->start($semesters);
        $next = $semesters->get($this->position($semesters, $current) - 1);

        return [
            'now' => now()->toIso8601String(),
            'semester' => $this->semesters->describe($current),
            'attention' => array_values(array_filter([
                ...$this->uploads($graded, $departments),
                $this->noDean($departments),
                ...$this->toDeploy($graded, $verified),
                ...$this->requests($semesters),
                ...$this->scheduling($semesters),
                $this->noTeacher($current),
                $this->unfinished($semesters),
            ])),
            'grades' => [
                'semester' => $this->semesters->describe($graded),
                'period' => $departments->contains(fn (array $row) => $this->sent($row, 'final') > 0) ? 'final' : 'midterm',
                'departments' => $departments,
                // Verified midterms that go out by themselves, so they don't wait for the registrar.
                'dated' => $dated->count(),
            ],
            'enrollment' => [
                ...$this->semesters->describe($open),
                'enrollment_status' => $open->enrollmentStatus(),
                ...$this->statistics->totals($open),
            ],
            'next' => $next ? $this->next($semesters, $next) : null,
            'coming_up' => $this->comingUp($semesters, $graded, $dated),
        ];
    }

    /** The current semester's classes that have students but no teacher. */
    public function classesWithoutTeacher(): Collection
    {
        $current = $this->semesters->all()->firstWhere('is_current');

        return $current ? $this->taughtByNobody($current)
            ->join('course', 'course.id', '=', 'section.course_id')
            ->leftJoin('department', 'department.id', '=', 'course.department_id')
            ->groupBy(
                'class.id', 'subject.subject_code', 'subject.descriptive_title', 'subject.type', 'course.course_name_abbreviation',
                'section.year_level_id', 'section.section', 'department.department_name_abbreviation',
            )
            ->orderBy('course.course_name_abbreviation')
            ->orderBy('section.year_level_id')
            ->orderBy('section.section')
            ->orderBy('subject.descriptive_title')
            ->get([
                'class.id',
                'subject.subject_code as code',
                'subject.descriptive_title as title',
                'subject.type',
                'course.course_name_abbreviation as program',
                'section.year_level_id as year',
                'section.section',
                'department.department_name_abbreviation as department',
                DB::raw('COUNT(*) as students'),
            ]) : collect();
    }

    /**
     * The classes and NSTP sections of past semesters whose grades were never submitted, checked or
     * deployed. The first semesters are left out: no grades were submitted here yet.
     */
    public function unfinishedClasses(?Collection $semesters = null): Collection
    {
        $semesters ??= $this->semesters->all();

        if (! $semesters->firstWhere('is_current')) {
            return collect();
        }

        $past = $semesters->slice($this->position($semesters, $this->graded($semesters)[0]) + 1)->pluck('id');
        $used = $this->sentGrades()->whereIn('section.school_year_id', $past)->distinct()->pluck('section.school_year_id');
        // The final grade is what finishes a class, but a midterm grade that was sent goes out too.
        $unfinished = fn (Builder $query) => $query->whereNull('grades.id')
            ->orWhere('grades.final_status', '<>', 'deployed')
            ->orWhereIn('grades.midterm_status', ['submitted', 'verified']);
        $columns = [
            'section.school_year_id', 'section.section', 'grades.midterm_status as midterm', 'grades.final_status as final',
            'teacher.user_id_no as teacher_id', 'info.first_name', 'info.middle_name', 'info.last_name',
        ];

        $classes = DB::table('year_section_subjects as class')
            ->join('year_section as section', 'section.id', '=', 'class.year_section_id')
            ->join('course', 'course.id', '=', 'section.course_id')
            ->join('subjects as subject', 'subject.id', '=', 'class.subject_id')
            ->leftJoin('grade_submissions as grades', 'grades.year_section_subjects_id', '=', 'class.id')
            ->whereExists(fn (Builder $query) => $query->from('student_subjects as taking')->whereColumn('taking.year_section_subjects_id', 'class.id'))
            ->select('class.id', 'subject.descriptive_title as title', 'course.course_name_abbreviation as program', 'section.year_level_id as year', ...$columns)
            ->selectRaw("'class' as kind");

        $sections = DB::table('nstp_sections as section')
            ->join('nstp_components as component', 'component.id', '=', 'section.nstp_component_id')
            // Each section has one schedule, with the same id (see GradeUploadGate::nstpSchedule).
            ->join('nstp_section_schedules as class', 'class.id', '=', 'section.id')
            ->leftJoin('nstp_grade_submissions as grades', 'grades.nstp_section_id', '=', 'section.id')
            ->whereExists(fn (Builder $query) => $query->from('student_subject_nstp_schedule as taking')->whereColumn('taking.nstp_section_schedule_id', 'class.id'))
            ->select('section.id', 'component.component_name as program', ...$columns)
            ->selectRaw("'nstp' as kind, 'NSTP' as title, null as year");

        return collect([$classes, $sections])->flatMap(fn (Builder $query) => $query
            ->join('users as teacher', 'teacher.id', '=', 'class.faculty_id')
            ->leftJoin('user_information as info', 'info.user_id', '=', 'teacher.id')
            ->whereIn('section.school_year_id', $used)
            ->where($unfinished)
            ->orderBy('info.last_name')
            ->orderBy('info.first_name')
            ->get());
    }

    /**
     * The semester whose grades are being worked on, with its departments. The current one has no
     * grades when it starts: until the first are submitted, it stays the one before, if some of
     * that one's grades are not out yet.
     *
     * @return array{SchoolYear, Collection}
     */
    private function graded(Collection $semesters): array
    {
        $current = $semesters->firstWhere('is_current');
        $before = $semesters->get($this->position($semesters, $current) + 1);
        $departments = $this->departments($current);

        if ($before && ! $this->hasStarted($departments)) {
            $departmentsBefore = $this->departments($before);

            if ($this->hasStarted($departmentsBefore) && ! $this->isFinished($departmentsBefore)) {
                return [$before, $departmentsBefore];
            }
        }

        return [$current, $departments];
    }

    /**
     * How many classes are at each step, by the department of their teacher, or by the office
     * they belong to instead: that is who checks the grades. Counts what the Grade Submission
     * page does, and NSTP.
     */
    private function departments(SchoolYear $semester): Collection
    {
        $classes = DB::table('year_section_subjects as class')
            ->join('year_section as section', 'section.id', '=', 'class.year_section_id')
            ->join('users', 'users.id', '=', 'class.faculty_id')
            ->leftJoin('faculty as teacher', 'teacher.faculty_id', '=', 'class.faculty_id')
            ->leftJoin('department', fn ($join) => $join->on('department.id', '=', 'teacher.department_id')->whereNotIn('users.user_role', array_keys(OwnDepartment::OFFICES)))
            ->leftJoin('grade_submissions as grades', 'grades.year_section_subjects_id', '=', 'class.id')
            ->where('section.school_year_id', $semester->id)
            ->where(fn ($query) => $query->whereNotNull('teacher.faculty_id')->orWhere('users.user_role', 'nstp_faculty'))
            ->selectRaw("CASE users.user_role WHEN 'gened_faculty' THEN 'GenEd' WHEN 'nstp_faculty' THEN 'NSTP' ELSE department.department_name_abbreviation END as name")
            ->addSelect('department.id as department_id', 'grades.midterm_status as midterm', 'grades.final_status as final')
            ->selectRaw('COUNT(DISTINCT class.id) as classes')
            ->groupBy('department.id', 'name', 'grades.midterm_status', 'grades.final_status')
            ->get();

        $nstp = DB::table('nstp_sections as section')
            ->join('nstp_section_schedules as class', 'class.id', '=', 'section.id')
            ->leftJoin('nstp_grade_submissions as grades', 'grades.nstp_section_id', '=', 'section.id')
            ->where('section.school_year_id', $semester->id)
            ->whereNotNull('class.faculty_id')
            ->groupBy('grades.midterm_status', 'grades.final_status')
            ->get(['grades.midterm_status as midterm', 'grades.final_status as final', DB::raw('COUNT(*) as classes')]);

        [$ofNstpFaculty, $others] = $classes->partition('name', 'NSTP');
        $nstp = $nstp->concat($ofNstpFaculty);

        return $others->groupBy(fn (object $group) => "{$group->department_id} {$group->name}")
            ->map(fn (Collection $groups) => $this->department($groups, $groups[0]->name, $groups[0]->department_id))
            // After the departments comes GenEd, then the teachers without a department.
            ->sortBy([fn (array $a, array $b) => [$a['id'] === null, $a['name'] === null, $a['name']] <=> [$b['id'] === null, $b['name'] === null, $b['name']]])
            ->when($nstp->isNotEmpty(), fn (Collection $rows) => $rows->push($this->department($nstp, 'NSTP')))
            ->values();
    }

    /** @param  Collection  $groups  numbers of classes, by their midterm and final status */
    private function department(Collection $groups, ?string $name, ?int $id = null): array
    {
        $steps = fn (string $period) => $groups->reduce(function (array $steps, object $group) use ($period) {
            $step = match ($group->$period) {
                'submitted' => 'submitted',
                'verified' => 'ready',
                'deployed' => 'deployed',
                default => 'not_submitted',
            };
            $steps[$step] += (int) $group->classes;

            return $steps;
        }, ['not_submitted' => 0, 'submitted' => 0, 'ready' => 0, 'deployed' => 0]);

        return [
            'id' => $id,
            'name' => $name,
            'classes' => (int) $groups->sum('classes'),
            'midterm' => $steps('midterm'),
            'final' => $steps('final'),
            // Once the final grade is in, nobody waits for a midterm grade that was never submitted.
            'midterm_due' => (int) $groups->whereNotIn('midterm', self::SENT)->whereNotIn('final', self::SENT)->sum('classes'),
        ];
    }

    private function sent(array $department, string $period): int
    {
        return $department['classes'] - $department[$period]['not_submitted'];
    }

    private function hasStarted(Collection $departments): bool
    {
        return $departments->contains(fn (array $row) => $this->sent($row, 'midterm') + $this->sent($row, 'final') > 0);
    }

    private function isFinished(Collection $departments): bool
    {
        return $departments->every(fn (array $row) => $row['final']['deployed'] === $row['classes']
            && $row['midterm']['submitted'] + $row['midterm']['ready'] === 0);
    }

    /** Uploads that are closed, or close soon, while classes have not submitted their grades. */
    private function uploads(SchoolYear $semester, Collection $departments): array
    {
        [$nstp, $regular] = $departments->partition('name', 'NSTP');
        $rows = [];

        foreach ($semester->gradeUploadWindows() as $period => $upload) {
            $closesAt = $semester->getAttribute("{$period}_upload_closes_at");
            $isDue = $upload['status'] === 'closed'
                || ($upload['status'] === 'open' && $closesAt?->lte(now()->addDays(self::CLOSING_SOON)));
            $count = $period === 'midterm' ? 'midterm_due' : 'final.not_submitted';
            $missing = $regular->sum($count);
            $missingNstp = $nstp->sum($count);

            if ($isDue && $missing + $missingNstp > 0) {
                $rows[] = [
                    'type' => 'upload',
                    'period' => $period,
                    'semester' => $this->semesters->describe($semester),
                    'upload' => $upload,
                    'missing' => $missing,
                    'missing_nstp' => $missingNstp,
                    'none_submitted' => $departments->every(fn (array $row) => $this->sent($row, $period) === 0),
                ];
            }
        }

        return $rows;
    }

    /** Departments with grades to check, but nobody who can. */
    private function noDean(Collection $departments): ?array
    {
        $headed = DB::table('users')
            ->join('faculty', 'faculty.faculty_id', '=', 'users.id')
            ->where('users.user_role', 'program_head')
            ->where('users.active', true)
            ->pluck('faculty.department_id');

        $without = $departments->whereNotNull('id')->whereNotIn('id', $headed)
            ->map(fn (array $row) => ['name' => $row['name'], 'classes' => $row['final']['not_submitted'] + $row['final']['submitted']])
            ->where('classes', '>', 0)
            ->values();

        return $without->isEmpty() ? null : ['type' => 'no_dean', 'departments' => $without];
    }

    /** Checked grades that go out only when the registrar deploys them. */
    private function toDeploy(SchoolYear $semester, Collection $verified): array
    {
        return $verified->map(function (Collection $classes, string $period) use ($semester) {
            $states = $classes->groupBy('state');
            $count = fn (string $state) => $states->get($state, collect())->count();

            return $count('ready') + $count('held') + $count('missing') === 0 ? null : [
                'type' => 'deploy',
                'period' => $period,
                'semester' => $this->semesters->describe($semester),
                'ready' => $count('ready'),
                'held' => $count('held'),
                'missing' => $count('missing'),
                'since' => $states->get('ready')?->min('verified_at'),
            ];
        })->values()->all();
    }

    /** Teachers who ask to correct grades they already sent, by semester. */
    private function requests(Collection $semesters): array
    {
        return DB::table('grade_edit_requests as request')
            ->join('year_section_subjects as class', 'class.id', '=', 'request.year_section_subjects_id')
            ->join('year_section as section', 'section.id', '=', 'class.year_section_id')
            ->where('request.status', 'pending')
            ->groupBy('section.school_year_id')
            ->orderBy('oldest')
            ->get([
                'section.school_year_id',
                DB::raw('COUNT(DISTINCT class.faculty_id) as teachers'),
                DB::raw('MIN(request.request_date) as oldest'),
            ])
            ->map(fn (object $row) => [
                'type' => 'requests',
                'semester' => $this->semesters->describe($semesters->firstWhere('id', $row->school_year_id)),
                'teachers' => (int) $row->teachers,
                'oldest' => $row->oldest,
            ])
            ->all();
    }

    /**
     * Semesters whose schedules can still change, although enrollment is about to open or has
     * ended. While students enroll it is normal: then sections are still opened and moved.
     */
    private function scheduling(Collection $semesters): array
    {
        $soon = today()->addDays(self::OPENING_SOON)->toDateString();
        $due = $semesters->filter(fn (SchoolYear $semester) => match ($semester->enrollmentStatus()) {
            'scheduled' => $semester->start_date <= $soon,
            'closed' => true,
            default => false,
        });
        $open = $this->locks->open($due);
        $departments = Department::count();

        return $due->filter(fn (SchoolYear $semester) => $open[$semester->id]->isNotEmpty())
            ->map(fn (SchoolYear $semester) => [
                'type' => 'scheduling',
                'semester' => $this->semesters->describe($semester),
                'opens' => $semester->enrollmentStatus() === 'scheduled' ? $semester->start_date : null,
                'departments' => $open[$semester->id],
                'all' => $open[$semester->id]->count() === $departments,
            ])
            ->all();
    }

    private function noTeacher(SchoolYear $semester): ?array
    {
        $found = $this->taughtByNobody($semester)
            ->first([DB::raw('COUNT(DISTINCT class.id) as classes'), DB::raw('COUNT(DISTINCT enrolled.student_id) as students')]);

        return $found->classes ? ['type' => 'no_teacher', 'classes' => (int) $found->classes, 'students' => (int) $found->students] : null;
    }

    private function taughtByNobody(SchoolYear $semester): Builder
    {
        return DB::table('student_subjects as taking')
            ->join('enrolled_students as enrolled', 'enrolled.id', '=', 'taking.enrolled_students_id')
            ->join('year_section_subjects as class', 'class.id', '=', 'taking.year_section_subjects_id')
            ->join('year_section as section', 'section.id', '=', 'class.year_section_id')
            ->join('subjects as subject', 'subject.id', '=', 'class.subject_id')
            ->where('section.school_year_id', $semester->id)
            ->whereNull('class.faculty_id')
            ->where(fn (Builder $query) => $query->whereNull('taking.dropped')->orWhere('taking.dropped', 0))
            // An NSTP class never has one: its students are in NSTP sections, with their own teachers.
            ->where(fn (Builder $query) => $query->whereNull('subject.type')->orWhere('subject.type', '<>', 'nstp'));
    }

    private function unfinished(Collection $semesters): ?array
    {
        $classes = $this->unfinishedClasses($semesters)->countBy('school_year_id');

        return $classes->isEmpty() ? null : [
            'type' => 'unfinished',
            'classes' => $classes->sum(),
            'semesters' => $semesters->whereIn('id', $classes->keys())
                ->map(fn (SchoolYear $semester) => [...$this->semesters->describe($semester), 'classes' => $classes[$semester->id]])
                ->values(),
        ];
    }

    private function sentGrades(): Builder
    {
        return DB::table('grade_submissions as grades')
            ->join('year_section_subjects as class', 'class.id', '=', 'grades.year_section_subjects_id')
            ->join('year_section as section', 'section.id', '=', 'class.year_section_id')
            ->where(fn (Builder $query) => $query
                ->whereIn('grades.midterm_status', self::SENT)
                ->orWhereIn('grades.final_status', self::SENT));
    }

    /** How far the next semester is: its sections beside those of a semester like it, and its teachers. */
    private function next(Collection $semesters, SchoolYear $next): array
    {
        // The Second Semester goes on with the sections of the First. The others start anew each year.
        $like = $semesters->first(fn (SchoolYear $semester) => (int) $next->semester_id === 2
            ? (int) $semester->semester_id === 1 && $semester->start_year === $next->start_year
            : $semester->semester_id === $next->semester_id && $semester->start_year === $next->start_year - 1);

        $sections = DB::table('year_section as section')
            ->join('course', 'course.id', '=', 'section.course_id')
            ->join('department', 'department.id', '=', 'course.department_id')
            ->whereIn('section.school_year_id', array_filter([$next->id, $like?->id]))
            ->groupBy('department.department_name_abbreviation', 'section.school_year_id')
            ->orderBy('department.department_name_abbreviation')
            ->get(['department.department_name_abbreviation as name', 'section.school_year_id', DB::raw('COUNT(*) as sections')])
            ->groupBy('name');

        $classes = DB::table('year_section_subjects as class')
            ->join('year_section as section', 'section.id', '=', 'class.year_section_id')
            ->join('subjects as subject', 'subject.id', '=', 'class.subject_id')
            ->where('section.school_year_id', $next->id)
            ->where(fn (Builder $query) => $query->whereNull('subject.type')->orWhere('subject.type', '<>', 'nstp'))
            // Counts only the classes that have a teacher in the second one.
            ->first([DB::raw('COUNT(class.id) as classes'), DB::raw('COUNT(class.faculty_id) as with_teacher')]);

        return [
            ...$this->semesters->describe($next),
            'enrollment_status' => $next->enrollmentStatus(),
            'like' => $like ? $this->semesters->describe($like) : null,
            'departments' => $sections->map(fn (Collection $rows, string $name) => [
                'name' => $name,
                'sections' => (int) ($rows->firstWhere('school_year_id', $next->id)->sections ?? 0),
                'before' => (int) ($rows->firstWhere('school_year_id', $like?->id)->sections ?? 0),
            ])->values(),
            'classes' => (int) $classes->classes,
            'with_teacher' => (int) $classes->with_teacher,
            'students' => DB::table('enrolled_students as enrolled')
                ->join('year_section as section', 'section.id', '=', 'enrolled.year_section_id')
                ->where('section.school_year_id', $next->id)
                ->count(),
        ];
    }

    /** When uploads, enrollment and the evaluation open and close, and midterms deploy themselves. */
    private function comingUp(Collection $semesters, SchoolYear $graded, Collection $dated): Collection
    {
        $dates = collect();
        $add = function (string $what, int $schoolYearId, CarbonInterface|string|null $at, array $more = []) use ($dates, $semesters) {
            $isTime = $at instanceof CarbonInterface;
            $date = $isTime ? $at->toDateString() : substr((string) $at, 0, 10);
            $isNear = $date >= today()->toDateString() && $date <= today()->addDays(self::DAYS_AHEAD)->toDateString();

            if ($isNear && ! ($isTime && $at->isPast())) {
                $dates->push([
                    'what' => $what,
                    'date' => $date,
                    'time' => $isTime ? $at->format('H:i') : null,
                    'semester' => $this->semesters->describe($semesters->firstWhere('id', $schoolYearId)),
                    ...$more,
                ]);
            }
        };

        foreach ($semesters->filter(fn (SchoolYear $semester) => $semester->is_current || $semester->is($graded)) as $semester) {
            foreach (SchoolYear::GRADE_PERIODS as $period) {
                $add("{$period}_upload_opens", $semester->id, $semester->getAttribute("{$period}_upload_opens_at"));
                $add("{$period}_upload_closes", $semester->id, $semester->getAttribute("{$period}_upload_closes_at"));
            }
        }

        foreach ($semesters as $semester) {
            if ($semester->allow_enrollment) {
                $add('enrollment_opens', $semester->id, $semester->start_date);
            }

            $add('enrollment_closes', $semester->id, $semester->end_date);
        }

        foreach (DB::table('evaluation')->whereNull('deleted_at')->whereIn('status', ['pending', 'active'])->get() as $evaluation) {
            $add('evaluation_opens', $evaluation->school_year_id, $evaluation->start_date);
            $add('evaluation_closes', $evaluation->school_year_id, $evaluation->end_date);
        }

        // Only the first day of them, because each class has its own.
        if ($first = $dated->min('deploy_at')) {
            $add('midterms_deploy', $graded->id, substr($first, 0, 10), [
                'classes' => $dated->filter(fn (object $class) => substr($class->deploy_at, 0, 10) === substr($first, 0, 10))->count(),
            ]);
        }

        return $dates->sortBy([['date', 'asc'], ['time', 'asc']])->take(self::DATES)->values();
    }

    /** The semesters are listed from the newest, so the next one is just before it. */
    private function position(Collection $semesters, SchoolYear $semester): int
    {
        return $semesters->search(fn (SchoolYear $other) => $other->is($semester));
    }
}
