<?php

namespace App\Services;

use App\Models\SchoolYear;
use App\Support\EnrolledStudents;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The students who have two classes at the same time in a semester. It happens when a class
 * is moved after they took it, and the schedule form only warns about that (StudentSchedules).
 */
class OverlappingClasses
{
    public function __construct(private ScheduleConflicts $schedules) {}

    /**
     * By program, year level, section and last name, each with the pairs of schedules that overlap.
     * `checked` is how many students have a class at all. A department's students are the
     * ones enrolled in its sections, and null is for every department.
     *
     * @return array{checked: int, students: Collection}
     */
    public function ofSemester(SchoolYear $semester, ?Collection $departmentIds = null): array
    {
        $taken = $this->taken($semester->id, $departmentIds);
        $busy = $this->schedules->busyTimes($semester->id);
        $byId = $busy->keyBy('id');
        $byClass = $busy->whereNotNull('class_id')->groupBy('class_id');

        $pairs = $taken
            ->map(fn (Collection $classes) => $this->pairs($classes->flatMap(fn (object $taking) => collect($byClass[$taking->class] ?? [])
                ->push($byId["nstp-{$taking->nstp}"] ?? null)
                ->filter()
                // The class it is for: an NSTP section and its subject are one class, not two.
                ->map(fn (array $row) => [...$row, 'class_id' => $taking->class]))
                ->unique('id')
                ->values()))
            ->filter();

        return [
            'checked' => $taken->count(),
            'students' => EnrolledStudents::query()->whereIn('enrolled.id', $pairs->keys())->get()->map(fn (object $student) => [
                ...EnrolledStudents::describe($student),
                'pairs' => $pairs[$student->id],
            ]),
        ];
    }

    /** The classes of each enrolled student, by the id of their enrollment. Dropped subjects don't count. */
    private function taken(int $schoolYearId, ?Collection $departmentIds): Collection
    {
        return DB::table('student_subjects as taking')
            ->join('enrolled_students as enrolled', 'enrolled.id', '=', 'taking.enrolled_students_id')
            ->join('year_section as own', 'own.id', '=', 'enrolled.year_section_id')
            ->join('course', 'course.id', '=', 'own.course_id')
            ->leftJoin('student_subject_nstp_schedule as chosen', 'chosen.student_subject_id', '=', 'taking.id')
            ->where('own.school_year_id', $schoolYearId)
            ->where(fn ($query) => $query->whereNull('taking.dropped')->orWhere('taking.dropped', 0))
            ->when($departmentIds !== null, fn ($query) => $query->whereIn('course.department_id', $departmentIds))
            ->orderBy('taking.id')
            ->get(['enrolled.id as student', 'taking.year_section_subjects_id as class', 'chosen.nstp_section_schedule_id as nstp'])
            ->groupBy('student');
    }

    /** Every two schedules of different classes that meet at the same time, ready for the page. */
    private function pairs(Collection $rows): array
    {
        $pairs = [];

        foreach ($rows as $index => $one) {
            foreach ($rows->slice($index + 1) as $other) {
                if ($one['class_id'] !== $other['class_id']
                    && $one['start'] < $other['end'] && $other['start'] < $one['end']
                    && array_intersect($one['days'], $other['days'])) {
                    $pairs[] = array_map(fn (array $row) => array_intersect_key($row, array_flip(['id', 'what', 'nstp', 'days', 'start', 'end'])), [$one, $other]);
                }
            }
        }

        return $pairs;
    }
}
