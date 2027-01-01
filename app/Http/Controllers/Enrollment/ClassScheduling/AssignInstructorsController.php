<?php

namespace App\Http\Controllers\Enrollment\ClassScheduling;

use App\Http\Controllers\Controller;
use App\Models\Faculty;
use App\Models\SchoolYear;
use App\Models\YearSectionSubjects;
use App\Services\CurriculumComparison;
use App\Services\EnrollmentSemester;
use App\Services\OwnDepartment;
use App\Services\ScheduleConflicts;
use App\Services\ScheduleLocks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Where a program head gives an instructor to several sections of a subject at once. */
class AssignInstructorsController extends Controller
{
    public function __construct(
        private EnrollmentSemester $semesters,
        private OwnDepartment $ownDepartment,
        private ScheduleLocks $locks,
    ) {}

    public function view(): Response
    {
        $schoolYear = $this->semesters->chosen();
        $departmentId = $this->departmentId();

        return Inertia::render('Enrollment/ClassScheduling/AssignInstructors', [
            'schoolYearId' => $schoolYear->id,
            'departmentId' => $departmentId,
            'viewOnly' => $this->locks->isViewOnly($schoolYear, $departmentId),
        ]);
    }

    /** The classes of their department by subject, and what helps to choose an instructor for them. */
    public function subjects(SchoolYear $schoolYear): JsonResponse
    {
        $departmentId = $this->departmentId();
        $this->ownDepartment->guardDepartment($departmentId);

        // Two programs can have the same subject under another number and code. Here it is one.
        $titles = DB::table('subjects')->pluck('descriptive_title', 'id')->map(fn ($title) => CurriculumComparison::normalizeTitle($title));
        $before = $this->taughtBefore($schoolYear, $departmentId, $titles);

        $subjects = $this->classes($schoolYear->id, $departmentId)
            ->groupBy(fn ($class) => $titles[$class->subject_id])
            ->map(fn (Collection $classes, string $title) => [
                'key' => $title,
                'title' => $classes->first()->descriptive_title,
                'code' => $classes->pluck('subject_code')->unique(fn ($code) => CurriculumComparison::normalizeCode($code))->implode(', '),
                'year' => $classes->min('year_level_id'),
                'before' => $before[$title] ?? [],
                'classes' => $classes->map(fn ($class) => [
                    'id' => $class->id,
                    'section' => "{$class->program}-{$class->year_level_id}{$class->section}",
                    'hours' => $class->hours,
                    'instructor' => $class->faculty_id,
                    'instructor_name' => $class->faculty_id ? [
                        'id' => $class->faculty_id,
                        'first_name' => $class->first_name,
                        'middle_name' => $class->middle_name,
                        'last_name' => $class->last_name,
                    ] : null,
                    'schedules' => [
                        ['day' => $class->day, 'start_time' => $class->start_time, 'end_time' => $class->end_time, 'room' => $class->room_name],
                        ...($class->second_id ? [['day' => $class->second_day, 'start_time' => $class->second_start, 'end_time' => $class->second_end, 'room' => $class->second_room]] : []),
                    ],
                ])->values(),
            ])
            ->sortBy([['year', 'asc'], ['key', 'asc']])
            ->values();

        return response()->json([
            'subjects' => $subjects,
            'hours' => $this->hours($schoolYear->id),
            // Program heads are not told about the registrar's locks: the page just can't change anything.
            'locked' => in_array('instructor', $this->locks->forDepartment($schoolYear->id, $departmentId), true),
        ]);
    }

    /** Saves the new instructors of these classes, all of them or none. */
    public function save(SchoolYear $schoolYear, Request $request, ScheduleConflicts $conflicts): JsonResponse
    {
        $changes = $request->validate([
            'classes' => ['required', 'array'],
            'classes.*.id' => ['required', 'integer', 'distinct'],
            'classes.*.instructor' => ['present', 'nullable', 'integer', Rule::exists('faculty', 'faculty_id')->where('active', 1)],
        ])['classes'];

        $classes = YearSectionSubjects::whereKey(array_column($changes, 'id'))
            ->whereRelation('YearSection', 'school_year_id', $schoolYear->id)
            ->get()
            ->keyBy('id');

        if ($classes->count() < count($changes)) {
            throw ValidationException::withMessages(['schedule_conflict' => 'One of these classes no longer exists. Nothing was saved.']);
        }

        $classes->pluck('year_section_id')->unique()->each(fn ($sectionId) => $this->ownDepartment->guardSection($sectionId));

        $conflicts->saveAll($schoolYear->id, array_map(fn ($change) => [
            $classes[$change['id']],
            $this->locks->allowedChanges($classes[$change['id']], ['faculty_id' => $change['instructor']]),
        ], $changes));

        return response()->json(['message' => 'success']);
    }

    private function departmentId(): ?int
    {
        return Faculty::where('faculty_id', Auth::id())->value('department_id');
    }

    /** NSTP sections get their instructors from the NSTP director, so those classes are left out. */
    private function classes(int $schoolYearId, int $departmentId): Collection
    {
        return DB::table('year_section_subjects as class')
            ->join('year_section', 'year_section.id', '=', 'class.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->join('subjects', 'subjects.id', '=', 'class.subject_id')
            ->leftJoin('rooms', 'rooms.id', '=', 'class.room_id')
            ->leftJoin('user_information', 'user_information.user_id', '=', 'class.faculty_id')
            ->leftJoin('subject_secondary_schedule as second', 'second.year_section_subjects_id', '=', 'class.id')
            ->leftJoin('rooms as second_room', 'second_room.id', '=', 'second.room_id')
            ->where('year_section.school_year_id', $schoolYearId)
            ->where('course.department_id', $departmentId)
            ->where(fn ($query) => $query->whereNull('subjects.type')->orWhere('subjects.type', '<>', 'nstp'))
            ->orderBy('course_name_abbreviation')
            ->orderBy('year_level_id')
            ->orderBy('year_section.section')
            ->get([
                'class.id', 'class.subject_id', 'class.faculty_id', 'class.day', 'class.start_time', 'class.end_time', 'rooms.room_name',
                'second.id as second_id', 'second.day as second_day', 'second.start_time as second_start', 'second.end_time as second_end',
                'second_room.room_name as second_room', 'course_name_abbreviation as program', 'year_level_id', 'year_section.section',
                'subject_code', 'descriptive_title', 'first_name', 'middle_name', 'last_name', $this->hoursOfClass(),
            ]);
    }

    /** How many hours a week each instructor has this semester, in all departments, by their id. */
    private function hours(int $schoolYearId): Collection
    {
        return DB::table('year_section_subjects as class')
            ->join('year_section', 'year_section.id', '=', 'class.year_section_id')
            ->join('subjects', 'subjects.id', '=', 'class.subject_id')
            ->where('year_section.school_year_id', $schoolYearId)
            ->whereNotNull('class.faculty_id')
            ->get(['class.faculty_id', $this->hoursOfClass()])
            ->groupBy('faculty_id')
            ->map(fn (Collection $classes) => $classes->sum('hours'));
    }

    private function hoursOfClass()
    {
        return DB::raw('lecture_hours + coalesce(laboratory_hours, 0) as hours');
    }

    /**
     * Who taught each subject in the semesters before this one, by its title. First those who had
     * classes of this department, then by how long ago it was and how many classes they had.
     */
    private function taughtBefore(SchoolYear $schoolYear, int $departmentId, Collection $titles): Collection
    {
        return DB::table('year_section_subjects as class')
            ->join('year_section', 'year_section.id', '=', 'class.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->join('school_years', 'school_years.id', '=', 'year_section.school_year_id')
            ->whereNotNull('class.faculty_id')
            ->where(fn ($earlier) => $earlier
                ->where('start_year', '<', $schoolYear->start_year)
                ->orWhere(fn ($sameYear) => $sameYear->where('start_year', $schoolYear->start_year)->where('semester_id', '<', $schoolYear->semester_id)))
            ->groupBy('class.subject_id', 'class.faculty_id', 'course.department_id', 'start_year', 'semester_id')
            ->orderByRaw('case when course.department_id = ? then 0 else 1 end', [$departmentId])
            ->orderByDesc('start_year')
            ->orderByDesc('semester_id')
            ->orderByRaw('count(*) desc')
            ->get(['class.subject_id', 'class.faculty_id'])
            ->groupBy(fn ($taught) => $titles[$taught->subject_id])
            ->map(fn (Collection $taught) => $taught->pluck('faculty_id')->unique()->values());
    }
}
