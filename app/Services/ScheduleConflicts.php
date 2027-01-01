<?php

namespace App\Services;

use App\Models\SchoolYear;
use App\Models\SubjectSecondarySchedule;
use App\Models\YearSection;
use App\Models\YearSectionSubjects;
use App\Support\ClassSchedule;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves classes and second schedules only while their section, room and
 * instructor are free at that time. The scheduling pages check the same from
 * what they loaded, so this catches what someone else has saved since.
 *
 * NSTP sections keep their schedules in a table of their own and don't stop a
 * save here. busyTimes() does list them, so the pages can show them.
 *
 * An online room is never full: any number of classes can be there at once.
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

        $this->saveAll($schoolYearId, [[$schedule, $changes]]);
    }

    /**
     * Saves schedules of one semester together, or none of them when something is in the
     * way of one. They are checked as they will be, so two classes can trade their times.
     *
     * @param  list<array{YearSectionSubjects|SubjectSecondarySchedule, array}>  $schedules  each with its changes
     */
    public function saveAll(int $schoolYearId, array $schedules): void
    {
        DB::transaction(function () use ($schoolYearId, $schedules) {
            // One save at a time in a semester, so two people can't both take the last free time.
            SchoolYear::whereKey($schoolYearId)->lockForUpdate()->firstOrFail(['id']);

            foreach ($schedules as [$schedule, $changes]) {
                $schedule->refresh()->fill($changes)->save();
            }

            $all = $this->schedulesOf($schoolYearId);

            foreach ($schedules as [$schedule]) {
                if ($clash = $this->clashOf($schedule, $all)) {
                    $class = $this->classOf($schedule);
                    $which = count($schedules) > 1 ? "{$class->Subject->descriptive_title} ({$class->class_code}): " : '';

                    throw ValidationException::withMessages(['schedule_conflict' => $which.$clash]);
                }
            }
        });
    }

    /** What a schedule that was just saved clashes with, out of all of the semester, or null when nothing is in the way. */
    public function clashOf(YearSectionSubjects|SubjectSecondarySchedule $schedule, Collection $others): ?string
    {
        $class = $this->classOf($schedule);
        $kind = $schedule instanceof SubjectSecondarySchedule ? 'second' : 'class';

        $clash = $this->firstClash(
            $schedule,
            ['section' => $class->year_section_id, 'room' => $schedule->room_id, 'instructor' => $class->faculty_id],
            $others->reject(fn ($other) => $other->kind === $kind && $other->id == $schedule->id),
        );

        if ($clash || $kind === 'second' || ! $class->wasChanged('faculty_id')) {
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

    /**
     * When the sections, rooms and instructors of a semester are busy, for the
     * schedule form. Days are numbered from Sunday (0) and times are "HH:MM";
     * schedules without a day or a time (TBA) are left out.
     */
    public function busyTimes(int $schoolYearId): Collection
    {
        return $this->schedulesOf($schoolYearId)
            ->map(fn ($row) => $this->busyTime($row, $row->section, "{$row->descriptive_title} ({$row->class_code})"))
            ->concat($this->nstpSchedulesOf($schoolYearId)->map(fn ($row) => $this->busyTime(
                $row,
                // Sections of one component are kept apart, like the classes of one section.
                "nstp-{$row->nstp_component_id}",
                strtoupper($row->component_name)." section {$row->section}",
            )))
            ->filter(fn (array $busy) => $busy['days'] && $busy['start'] && $busy['end'])
            ->values();
    }

    private function busyTime(object $row, int|string $section, string $what): array
    {
        return [
            'id' => "{$row->kind}-{$row->id}",
            'class_id' => $row->class_id ?? null,
            'section' => $section,
            'room' => $row->room,
            'instructor' => $row->instructor,
            'days' => ClassSchedule::days($row->day),
            'start' => ClassSchedule::clock($row->start_time),
            'end' => ClassSchedule::clock($row->end_time),
            'what' => $what,
            'nstp' => $row->kind === 'nstp',
        ];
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

        $of = fn ($query, string $table) => $this->addRoom($query, $table)
            ->addSelect(["{$table}.id", "{$table}.day", "{$table}.start_time", "{$table}.end_time"])
            ->selectRaw('? as kind', [$table])
            ->get();

        return $of(clone $classes, 'class')->concat($of(
            $classes->join('subject_secondary_schedule as second', 'second.year_section_subjects_id', '=', 'class.id'),
            'second',
        ));
    }

    private function nstpSchedulesOf(int $schoolYearId): Collection
    {
        $schedules = DB::table('nstp_section_schedules as nstp')
            ->join('nstp_sections as section', 'section.id', '=', 'nstp.nstp_section_id')
            ->join('nstp_components as component', 'component.id', '=', 'section.nstp_component_id')
            ->where('section.school_year_id', $schoolYearId)
            ->select([
                'nstp.id', 'nstp.faculty_id as instructor', 'nstp.day', 'nstp.start_time', 'nstp.end_time',
                'section.section', 'section.nstp_component_id', 'component.component_name',
            ])
            ->selectRaw("'nstp' as kind");

        return $this->addRoom($schedules, 'nstp')->get();
    }

    /** The room that a schedule keeps busy: none when it has no room yet or when it is online. */
    private function addRoom(Builder $query, string $table): Builder
    {
        return $query
            ->leftJoin('rooms', fn ($join) => $join->on('rooms.id', '=', "{$table}.room_id")->where('rooms.is_online', false))
            ->addSelect('rooms.id as room');
    }

    private function classOf(YearSectionSubjects|SubjectSecondarySchedule $schedule): YearSectionSubjects
    {
        return $schedule instanceof YearSectionSubjects
            ? $schedule
            : YearSectionSubjects::findOrFail($schedule->year_section_subjects_id);
    }
}
