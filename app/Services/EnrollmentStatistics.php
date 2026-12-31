<?php

namespace App\Services;

use App\Models\SchoolYear;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The numbers of the Enrollment Statistics page, by program: how full its sections are, who
 * enrolled and when, the same semester of last year, and how many of last semester's students
 * came back. The page adds them up (Pages/Enrollment/StatisticsPartials/counts.js).
 */
class EnrollmentStatistics
{
    private const SUMMER = 3;

    /** They graduate, so they are not expected back. */
    private const LAST_YEAR_LEVEL = 4;

    public function __construct(private EnrollmentSemester $semesters) {}

    /** @param  Collection|null  $departmentIds  the departments to count, or null for all of them */
    public function forSemester(SchoolYear $semester, ?Collection $departmentIds = null): array
    {
        $lastYear = $this->lastYear($semester);
        $sections = $this->sections($semester);
        $people = $this->people($semester);
        $days = $this->days($semester);
        $lastYearDays = $lastYear ? $this->days($lastYear) : collect();
        $returning = $this->returning($semester);

        $programs = $this->programs($departmentIds)
            ->map(fn (object $program) => [
                'id' => $program->id,
                'name' => $program->course_name,
                'abbreviation' => $program->course_name_abbreviation,
                'department' => $program->department_name_abbreviation,
                'sections' => $sections->get($program->id, []),
                'people' => $people->get($program->id, []),
                'days' => $days->get($program->id, []),
                'last_year_days' => $lastYearDays->get($program->id, []),
                'returning' => $returning->get($program->id),
            ])
            // Leaves out the programs that this semester has nothing to do with.
            ->filter(fn (array $program) => count($program['sections']) || count($program['last_year_days']) || $program['returning'])
            ->values();

        return [
            'closed' => $this->semesters->isClosed($semester),
            'today' => today()->toDateString(),
            // Of the whole school, so every program counts its weeks from the same day.
            'first_day' => $this->firstDay($semester),
            'last_year_first_day' => $lastYear ? $this->firstDay($lastYear) : null,
            'programs' => $programs,
        ];
    }

    /**
     * The students behind the "came back" number who are not enrolled again, with the program,
     * year level and section they had last semester. Without contact details: program heads and
     * evaluators see this list too.
     */
    public function notBack(SchoolYear $semester, ?Collection $departmentIds = null): Collection
    {
        return $this->expectedBack($semester)
            ?->join('course', 'course.id', '=', 'section.course_id')
            ->join('users', 'users.id', '=', 'enrolled.student_id')
            ->leftJoin('user_information as info', 'info.user_id', '=', 'users.id')
            ->whereNull('again.student_id')
            ->when($departmentIds !== null, fn (Builder $query) => $query->whereIn('course.department_id', $departmentIds))
            // The programs in the order of the page.
            ->orderBy('course.department_id')
            ->orderBy('course.course_name_abbreviation')
            ->orderBy('section.year_level_id')
            ->orderBy('info.last_name')
            ->orderBy('info.first_name')
            ->get([
                'users.id',
                'users.user_id_no',
                'info.last_name',
                'info.first_name',
                'info.middle_name',
                'section.course_id as program',
                'section.year_level_id as year',
                'section.section',
            ])
            ?? collect();
    }

    /** Three numbers of the whole school, added up as the page does. */
    public function totals(SchoolYear $semester): array
    {
        $sections = $this->sections($semester)->flatten(1);
        $returning = $this->returning($semester);

        return [
            'students' => $sections->sum('students'),
            // A section over its limit has no places left, not fewer than none.
            'places_left' => $sections->sum(fn (array $section) => max($section['places'] - $section['students'], 0)),
            'not_back' => $returning->sum('expected') - $returning->sum('back'),
        ];
    }

    private function programs(?Collection $departmentIds): Collection
    {
        return DB::table('course')
            ->leftJoin('department', 'department.id', '=', 'course.department_id')
            ->when($departmentIds !== null, fn (Builder $query) => $query->whereIn('course.department_id', $departmentIds))
            ->orderBy('course.department_id')
            ->orderBy('course.course_name_abbreviation')
            ->get(['course.id', 'course.course_name', 'course.course_name_abbreviation', 'department.department_name_abbreviation']);
    }

    /** Every section with its students and places, also the empty ones. */
    private function sections(SchoolYear $semester): Collection
    {
        return DB::table('year_section as section')
            ->leftJoin('enrolled_students as enrolled', 'enrolled.year_section_id', '=', 'section.id')
            ->where('section.school_year_id', $semester->id)
            ->groupBy('section.id', 'section.course_id', 'section.year_level_id', 'section.section', 'section.max_students')
            ->orderBy('section.year_level_id')
            ->orderBy('section.section')
            ->get([
                'section.course_id',
                'section.year_level_id as year',
                'section.section as name',
                'section.max_students as places',
                DB::raw('COUNT(enrolled.id) as students'),
            ])
            ->groupBy('course_id')
            ->map(fn (Collection $rows) => $rows->map(fn (object $row) => [
                'year' => (int) $row->year,
                'name' => $row->name,
                'places' => (int) $row->places,
                'students' => (int) $row->students,
            ]));
    }

    /** How many students by year level, gender and student type. */
    private function people(SchoolYear $semester): Collection
    {
        return $this->enrolled($semester)
            ->leftJoin('user_information as info', 'info.user_id', '=', 'enrolled.student_id')
            ->groupBy('section.course_id', 'section.year_level_id', 'info.gender', 'enrolled.student_type_id')
            ->get([
                'section.course_id',
                'section.year_level_id as year',
                'info.gender',
                'enrolled.student_type_id as type',
                DB::raw('COUNT(*) as students'),
            ])
            ->groupBy('course_id')
            ->map(fn (Collection $rows) => $rows->map(fn (object $row) => [
                'year' => (int) $row->year,
                'gender' => $row->gender,
                'type' => (int) $row->type,
                'students' => (int) $row->students,
            ]));
    }

    /** How many enrolled on each day that anyone did, by date. */
    private function days(SchoolYear $semester): Collection
    {
        return $this->enrolled($semester)
            ->groupBy('section.course_id', 'enrolled.date_enrolled')
            ->orderBy('enrolled.date_enrolled')
            ->get(['section.course_id', 'enrolled.date_enrolled as date', DB::raw('COUNT(*) as students')])
            ->groupBy('course_id')
            ->map(fn (Collection $rows) => $rows->map(fn (object $row) => [
                'date' => $row->date,
                'students' => (int) $row->students,
            ]));
    }

    private function firstDay(SchoolYear $semester): ?string
    {
        return $this->enrolled($semester)->min('enrolled.date_enrolled');
    }

    /**
     * Of last semester's 1st to 3rd years: how many there were, and how many are enrolled again,
     * in any program. A student who shifted counts for the program they came from.
     */
    private function returning(SchoolYear $semester): Collection
    {
        return $this->expectedBack($semester)
            ?->groupBy('section.course_id')
            ->get([
                'section.course_id',
                DB::raw('COUNT(DISTINCT enrolled.student_id) as expected'),
                DB::raw('COUNT(DISTINCT again.student_id) as back'),
            ])
            ->keyBy('course_id')
            ->map(fn (object $row) => ['expected' => (int) $row->expected, 'back' => (int) $row->back])
            ?? collect();
    }

    /** Last semester's 1st to 3rd years, with `again.student_id` for the ones who are enrolled again. */
    private function expectedBack(SchoolYear $semester): ?Builder
    {
        $before = $this->semesterBefore($semester);

        return $before ? $this->enrolled($before)
            ->leftJoinSub(
                $this->enrolled($semester)->select('enrolled.student_id')->distinct(),
                'again', 'again.student_id', '=', 'enrolled.student_id'
            )
            ->where('section.year_level_id', '<', self::LAST_YEAR_LEVEL) : null;
    }

    private function lastYear(SchoolYear $semester): ?SchoolYear
    {
        return SchoolYear::where('start_year', $semester->start_year - 1)
            ->where('semester_id', $semester->semester_id)
            ->first();
    }

    /** The First Semester follows last year's Second. Only some take a Summer, so it has none. */
    private function semesterBefore(SchoolYear $semester): ?SchoolYear
    {
        if ((int) $semester->semester_id === self::SUMMER) {
            return null;
        }

        [$startYear, $semesterId] = (int) $semester->semester_id === 1
            ? [$semester->start_year - 1, 2]
            : [$semester->start_year, 1];

        return SchoolYear::where('start_year', $startYear)->where('semester_id', $semesterId)->first();
    }

    private function enrolled(SchoolYear $semester): Builder
    {
        return DB::table('enrolled_students as enrolled')
            ->join('year_section as section', 'section.id', '=', 'enrolled.year_section_id')
            ->where('section.school_year_id', $semester->id);
    }
}
