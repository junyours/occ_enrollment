<?php

namespace App\Services;

use App\Models\Department;
use App\Models\ScheduleLock;
use App\Models\SchoolYear;
use App\Models\SubjectSecondarySchedule;
use App\Models\YearSectionSubjects;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The parts of the class schedules that the registrar has locked, by semester
 * and department. Only program heads are held to them: the GenEd coordinator
 * and the NSTP director save schedules through their own pages.
 *
 * The department is the one the section's program belongs to, not the
 * program head's own.
 */
class ScheduleLocks
{
    /** Every part that can be locked, as named in the refusal message. */
    public const PARTS = [
        'day' => 'the day',
        'time' => 'the time',
        'room' => 'the room',
        'instructor' => 'the instructor',
        // Subjects, second schedules and whole sections.
        'classes' => 'adding and deleting',
    ];

    private const COLUMNS = [
        'day' => ['day'],
        'time' => ['start_time', 'end_time'],
        'room' => ['room_id'],
        'instructor' => ['faculty_id'],
    ];

    /** @return list<string> */
    public function forDepartment(int $schoolYearId, ?int $departmentId): array
    {
        if (! $departmentId) {
            return [];
        }

        return ScheduleLock::where('school_year_id', $schoolYearId)
            ->where('department_id', $departmentId)
            ->first()?->locked_parts ?? [];
    }

    /** @return list<string> */
    public function forSection(?int $yearSectionId): array
    {
        $section = DB::table('year_section')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->where('year_section.id', $yearSectionId)
            ->first(['year_section.school_year_id', 'course.department_id']);

        return $section ? $this->forDepartment($section->school_year_id, $section->department_id) : [];
    }

    /**
     * The changes that may be saved to a schedule. Stops the whole save when
     * it would change a locked part, so nothing is dropped silently.
     */
    public function allowedChanges(YearSectionSubjects|SubjectSecondarySchedule $schedule, array $changes): array
    {
        $refused = [];

        foreach ($this->forSection($this->sectionOf($schedule)) as $part) {
            foreach (self::COLUMNS[$part] ?? [] as $column) {
                if (! array_key_exists($column, $changes)) {
                    continue;
                }

                $value = $changes[$column];
                unset($changes[$column]);

                // A day or time is never empty ("TBA" when not set), so an empty one means it was left out.
                $leftOut = $value === null && in_array($part, ['day', 'time'], true);

                if (! $leftOut && (string) $value !== (string) $schedule->{$column}) {
                    $refused[$part] = $part;
                }
            }
        }

        if ($refused) {
            $this->refuse($refused);
        }

        return $changes;
    }

    /** Stops adding or deleting classes in a section when that is locked. */
    public function guardClasses(?int $yearSectionId): void
    {
        if (in_array('classes', $this->forSection($yearSectionId), true)) {
            $this->refuse(['classes']);
        }
    }

    /** Stops a new section, which comes with its classes, when that is locked. */
    public function guardNewSection(int $schoolYearId, ?int $departmentId): void
    {
        if (in_array('classes', $this->forDepartment($schoolYearId, $departmentId), true)) {
            $this->refuse(['classes']);
        }
    }

    /** Locks or unlocks parts for one department, or for all of them. */
    public function set(int $schoolYearId, ?int $departmentId, array $parts, bool $locked, ?int $userId): void
    {
        DB::transaction(function () use ($schoolYearId, $departmentId, $parts, $locked, $userId) {
            // One change at a time, so two quick clicks can't undo each other.
            SchoolYear::whereKey($schoolYearId)->lockForUpdate()->firstOrFail(['id']);

            $departmentIds = $departmentId ? [$departmentId] : Department::pluck('id');

            foreach ($departmentIds as $id) {
                $current = $this->forDepartment($schoolYearId, $id);
                $next = $locked ? [...$current, ...$parts] : array_diff($current, $parts);

                ScheduleLock::updateOrCreate(
                    ['school_year_id' => $schoolYearId, 'department_id' => $id],
                    [
                        'locked_parts' => array_values(array_intersect(array_keys(self::PARTS), $next)),
                        'updated_by' => $userId,
                    ],
                );
            }
        });
    }

    private function sectionOf(YearSectionSubjects|SubjectSecondarySchedule $schedule): ?int
    {
        return $schedule instanceof YearSectionSubjects
            ? $schedule->year_section_id
            : YearSectionSubjects::whereKey($schedule->year_section_subjects_id)->value('year_section_id');
    }

    private function refuse(array $parts): never
    {
        $names = Arr::join(array_values(Arr::only(self::PARTS, $parts)), ', ', ' and ');

        throw ValidationException::withMessages([
            'schedule_lock' => "The registrar has locked {$names} for this semester. Nothing was changed.",
        ]);
    }
}
