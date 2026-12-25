<?php

namespace App\Services;

use App\Models\SchoolYear;
use App\Models\SubjectSecondarySchedule;
use App\Models\YearSection;
use App\Models\YearSectionSubjects;
use App\Support\ClassSchedule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves a class or a second schedule only while its section, room and
 * instructor are free at that time. The scheduling pages check the same from
 * what they loaded, so this catches what someone else has saved since.
 *
 * NSTP sections keep their schedules in a table of their own and are not
 * compared, as on those pages.
 */
class ScheduleConflicts
{
    /** What can't be in two classes at once, and how the refusal says it. */
    private const PARTS = [
        'section' => 'This section already has',
        'room' => 'The room is already used by',
        'instructor' => 'The instructor already teaches',
    ];

    public function save(YearSectionSubjects|SubjectSecondarySchedule $schedule, array $changes): void
    {
        $schoolYearId = YearSection::whereKey($this->classOf($schedule)->year_section_id)->value('school_year_id');

        DB::transaction(function () use ($schedule, $changes, $schoolYearId) {
            // One save at a time in a semester, so two people can't both take the last free time.
            SchoolYear::whereKey($schoolYearId)->lockForUpdate()->firstOrFail(['id']);

            $schedule->refresh()->fill($changes);

            if ($clash = $this->clashOf($schedule, $schoolYearId)) {
                throw ValidationException::withMessages(['schedule_conflict' => $clash]);
            }

            $schedule->save();
        });
    }

    /** Why the schedule can't be saved as it is now, or null when nothing is in the way. */
    public function clashOf(YearSectionSubjects|SubjectSecondarySchedule $schedule, int $schoolYearId): ?string
    {
        $class = $this->classOf($schedule);
        $kind = $schedule instanceof SubjectSecondarySchedule ? 'second' : 'class';
        $others = $this->schedulesOf($schoolYearId);

        $clash = $this->firstClash(
            $schedule,
            ['section' => $class->year_section_id, 'room' => $schedule->room_id, 'instructor' => $class->faculty_id],
            $others->reject(fn ($other) => $other->kind === $kind && $other->id == $schedule->id),
        );

        if ($clash || $kind === 'second' || ! $class->isDirty('faculty_id')) {
            return $clash;
        }

        // A new instructor also gets the class's second schedule.
        $rest = $others->reject(fn ($other) => $other->class_id == $class->id);

        return $others
            ->filter(fn ($other) => $other->kind === 'second' && $other->class_id == $class->id)
            ->map(fn ($own) => $this->firstClash($own, ['instructor' => $class->faculty_id], $rest))
            ->first(fn ($clash) => $clash !== null);
    }

    private function firstClash(object $schedule, array $parts, Collection $others): ?string
    {
        $overlapping = $others->filter(fn ($other) => $this->overlap($schedule, $other));

        foreach (array_filter($parts) as $part => $id) {
            if ($other = $overlapping->first(fn ($other) => $other->{$part} == $id)) {
                $time = fn (string $value) => date('g:i A', strtotime(ClassSchedule::clock($value)));

                return self::PARTS[$part]." {$other->descriptive_title} ({$other->class_code}) on {$other->day}, "
                    ."{$time($other->start_time)} to {$time($other->end_time)}. Nothing was saved.";
            }
        }

        return null;
    }

    /** Whether two schedules meet at the same time. Without a day or a time (TBA) they don't yet. */
    private function overlap(object $one, object $two): bool
    {
        [$start, $end, $otherStart, $otherEnd] = array_map(
            ClassSchedule::clock(...),
            [$one->start_time, $one->end_time, $two->start_time, $two->end_time],
        );

        return $start && $end && $otherStart && $otherEnd
            && $start < $otherEnd && $otherStart < $end
            && array_intersect(ClassSchedule::days($one->day), ClassSchedule::days($two->day));
    }

    /** The semester's schedules, the classes' own and their second ones. */
    private function schedulesOf(int $schoolYearId): Collection
    {
        $classes = DB::table('year_section_subjects as class')
            ->join('year_section', 'year_section.id', '=', 'class.year_section_id')
            ->join('subjects', 'subjects.id', '=', 'class.subject_id')
            ->where('year_section.school_year_id', $schoolYearId)
            ->select(['class.id as class_id', 'class.year_section_id as section', 'class.faculty_id as instructor', 'class.class_code', 'subjects.descriptive_title']);

        $of = fn ($query, string $table) => $query
            ->addSelect(["{$table}.id", "{$table}.room_id as room", "{$table}.day", "{$table}.start_time", "{$table}.end_time"])
            ->selectRaw('? as kind', [$table])
            ->get();

        return $of(clone $classes, 'class')->concat($of(
            $classes->join('subject_secondary_schedule as second', 'second.year_section_subjects_id', '=', 'class.id'),
            'second',
        ));
    }

    private function classOf(YearSectionSubjects|SubjectSecondarySchedule $schedule): YearSectionSubjects
    {
        return $schedule instanceof YearSectionSubjects
            ? $schedule
            : YearSectionSubjects::findOrFail($schedule->year_section_subjects_id);
    }
}
