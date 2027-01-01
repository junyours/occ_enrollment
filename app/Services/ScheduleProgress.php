<?php

namespace App\Services;

use App\Models\YearSectionSubjects;
use App\Support\ClassSchedule;
use Illuminate\Support\Collection;

/**
 * What the class schedules of sections still need: a time, a room or an instructor.
 *
 * GenEd subjects are counted apart, because the GenEd office schedules most of them: a program
 * head is done once the program's own subjects are. NSTP has schedules of its own, so it is left
 * out. The planner of a section counts the same way (resources/js/Lib/scheduleProgress.js).
 */
class ScheduleProgress
{
    /**
     * By the id of the section, also for one without classes.
     *
     * @return Collection<int, array{own: array, gened: array}>
     */
    public function ofSections(Collection $sectionIds): Collection
    {
        $sections = YearSectionSubjects::with(['Subject:id,type', 'SecondarySchedule'])
            ->whereIn('year_section_id', $sectionIds)
            ->get(['id', 'year_section_id', 'subject_id', 'faculty_id', 'room_id', 'day', 'start_time'])
            ->groupBy('year_section_id');

        return $sectionIds->mapWithKeys(function (int $id) use ($sections) {
            $classes = $sections->get($id, collect())->groupBy(fn (YearSectionSubjects $class) => match ($class->Subject?->type) {
                'gened', 'nstp' => $class->Subject->type,
                default => 'own',
            });

            return [$id => [
                'own' => $this->count($classes->get('own', collect())),
                'gened' => $this->count($classes->get('gened', collect())),
            ]];
        });
    }

    /** A second schedule counts as one more, but it has the instructor of its class. */
    private function count(Collection $classes): array
    {
        $count = ['total' => 0, 'done' => 0, 'time' => 0, 'room' => 0, 'instructor' => 0, 'started' => false];

        foreach ($classes as $class) {
            $hasInstructor = $class->faculty_id !== null;
            $count['instructor'] += $hasInstructor ? 0 : 1;

            foreach (array_filter([$class, $class->SecondarySchedule]) as $schedule) {
                $hasTime = ClassSchedule::days($schedule->day) !== [] && ClassSchedule::clock($schedule->start_time) !== null;
                $hasRoom = $schedule->room_id !== null;

                $count['total']++;
                $count['done'] += $hasTime && $hasRoom && $hasInstructor ? 1 : 0;
                $count['time'] += $hasTime ? 0 : 1;
                $count['room'] += $hasRoom ? 0 : 1;
                $count['started'] = $count['started'] || $hasTime || $hasRoom || $hasInstructor;
            }
        }

        return $count;
    }
}
