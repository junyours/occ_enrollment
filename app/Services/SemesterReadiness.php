<?php

namespace App\Services;

use App\Models\SchoolYear;
use App\Support\ClassSchedule;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * How ready a semester is to become the current one, for the registrar's semester settings: its
 * sections beside those of a semester like it, and the classes that still need a time or a teacher.
 *
 * NSTP has schedules and teachers of its own, so its classes are left out.
 */
class SemesterReadiness
{
    public function __construct(private EnrollmentSemester $semesters) {}

    /** @return array{like: ?array, sections: int, sections_before: ?int, classes: int, timed: int, with_teacher: int} */
    public function of(SchoolYear $semester): array
    {
        $like = $this->semesters->like($this->semesters->all(), $semester);
        $sections = DB::table('year_section')
            ->whereIn('school_year_id', array_filter([$semester->id, $like?->id]))
            ->groupBy('school_year_id')
            ->pluck(DB::raw('COUNT(*)'), 'school_year_id');

        // One row for each schedule: a class with a second one is here twice.
        $schedules = DB::table('year_section_subjects as class')
            ->join('year_section as section', 'section.id', '=', 'class.year_section_id')
            ->join('subjects as subject', 'subject.id', '=', 'class.subject_id')
            ->leftJoin('subject_secondary_schedule as second', 'second.year_section_subjects_id', '=', 'class.id')
            ->where('section.school_year_id', $semester->id)
            ->where(fn (Builder $query) => $query->whereNull('subject.type')->orWhere('subject.type', '<>', 'nstp'))
            ->get(['class.id', 'class.faculty_id', 'class.day', 'class.start_time', 'second.id as second', 'second.day as second_day', 'second.start_time as second_start']);

        $isTimed = fn (?string $day, ?string $start) => ClassSchedule::days($day) !== [] && ClassSchedule::clock($start) !== null;
        $classes = $schedules->unique('id');
        $untimed = $schedules->reject(fn (object $class) => $isTimed($class->day, $class->start_time)
            && ($class->second === null || $isTimed($class->second_day, $class->second_start)))->unique('id');

        return [
            'like' => $like ? $this->semesters->describe($like) : null,
            'sections' => (int) $sections->get($semester->id, 0),
            'sections_before' => $like ? (int) $sections->get($like->id, 0) : null,
            'classes' => $classes->count(),
            'timed' => $classes->count() - $untimed->count(),
            'with_teacher' => $classes->whereNotNull('faculty_id')->count(),
        ];
    }
}
