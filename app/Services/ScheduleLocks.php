<?php

namespace App\Services;

use App\Models\Department;
use App\Models\ScheduleLock;
use App\Models\SchoolYear;
use App\Models\SubjectSecondarySchedule;
use App\Models\YearSection;
use App\Models\YearSectionSubjects;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Whether program heads can change the class schedules, by semester and department. The registrar
 * turns scheduling on and off whenever they want, whatever the enrollment dates are. While it is
 * on, they can still lock some parts.
 *
 * Only program heads are held to it: the GenEd coordinator and the NSTP director save schedules
 * through their own pages. The department is the one the section's program belongs to, not the
 * program head's own.
 */
class ScheduleLocks
{
    /** Every part that can be locked, with what it covers. */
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

    public function __construct(private EnrollmentSemester $semesters) {}

    /** Every department with its switch and the parts that are locked while it is on. */
    public function departments(int $schoolYearId): Collection
    {
        $locks = ScheduleLock::where('school_year_id', $schoolYearId)->get()->keyBy('department_id');

        return Department::orderBy('id')
            ->get(['id', 'department_name', 'department_name_abbreviation'])
            ->map(fn (Department $department) => [
                'id' => $department->id,
                'name' => $department->department_name,
                'abbreviation' => $department->department_name_abbreviation,
                'open' => $this->isOn($locks->get($department->id)),
                'locked_parts' => $locks->get($department->id)?->locked_parts ?? [],
            ]);
    }

    /** The short names of the departments that have scheduling on, by the id of the semester. */
    public function open(Collection $semesters): Collection
    {
        $departments = Department::orderBy('id')->pluck('department_name_abbreviation', 'id');
        $off = ScheduleLock::whereIn('school_year_id', $semesters->pluck('id'))->get()
            ->reject(fn (ScheduleLock $lock) => $this->isOn($lock))
            ->groupBy('school_year_id');

        return $semesters->mapWithKeys(fn (SchoolYear $semester) => [
            $semester->id => $departments->except($off->get($semester->id)?->pluck('department_id'))->values(),
        ]);
    }

    /** Whether scheduling is on for a department. */
    public function isOpen(int $schoolYearId, ?int $departmentId): bool
    {
        return $this->isOn($this->lock($schoolYearId, $departmentId));
    }

    /**
     * What a department's program head can't change: every part while scheduling is off.
     *
     * @return list<string>
     */
    public function forDepartment(int $schoolYearId, ?int $departmentId): array
    {
        $lock = $this->lock($schoolYearId, $departmentId);

        return $this->isOn($lock) ? $lock?->locked_parts ?? [] : array_keys(self::PARTS);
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
        $isRefused = false;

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
                    $isRefused = true;
                }
            }
        }

        if ($isRefused) {
            $this->refuse();
        }

        return $changes;
    }

    /** Stops adding or deleting classes in a section when that is locked. */
    public function guardClasses(?int $yearSectionId): void
    {
        if (in_array('classes', $this->forSection($yearSectionId), true)) {
            $this->refuse();
        }
    }

    /** Stops a new section, which comes with its classes, when that is locked. */
    public function guardNewSection(int $schoolYearId, ?int $departmentId): void
    {
        if (in_array('classes', $this->forDepartment($schoolYearId, $departmentId), true)) {
            $this->refuse();
        }
    }

    /**
     * Stops a new name or size for a section. How many students it takes is part of enrolling too,
     * so that can also change while scheduling is off, until enrollment ends.
     */
    public function guardEditing(YearSection $section, array $changes): void
    {
        if ($this->isOpen($section->school_year_id, $section->Course->department_id)) {
            return;
        }

        $isRenamed = (string) $changes['section'] !== (string) $section->section;

        if ($isRenamed || $this->semesters->isClosed($section->SchoolYear)) {
            $this->refuse();
        }
    }

    /**
     * Whether a page with schedules can only be looked at. That is a closed semester, unless
     * scheduling is on in it for this program head.
     */
    public function isViewOnly(SchoolYear $semester, ?int $departmentId): bool
    {
        return $this->semesters->isClosed($semester)
            && ! (Auth::user()->user_role === 'program_head' && $this->isOpen($semester->id, $departmentId));
    }

    /** Turns scheduling on or off for one department, or for all of them. The locked parts are kept. */
    public function turn(bool $on, int $schoolYearId, ?int $departmentId, ?int $userId): void
    {
        $this->change($schoolYearId, $departmentId, $userId, fn () => ['is_open' => $on]);
    }

    /** Turns it off for a new department in the semesters that are already closed, as it is for the others. */
    public function turnOffPast(int $departmentId, int $userId): void
    {
        $this->semesters->all()
            ->filter(fn (SchoolYear $semester) => $this->semesters->isClosed($semester))
            ->each(fn (SchoolYear $semester) => $this->turn(false, $semester->id, $departmentId, $userId));
    }

    /** Locks or unlocks parts for one department, or for all of them. */
    public function set(int $schoolYearId, ?int $departmentId, array $parts, bool $locked, ?int $userId): void
    {
        $this->change($schoolYearId, $departmentId, $userId, function (ScheduleLock $lock) use ($parts, $locked) {
            $next = $locked ? [...$lock->locked_parts, ...$parts] : array_diff($lock->locked_parts, $parts);

            return ['locked_parts' => array_values(array_intersect(array_keys(self::PARTS), $next))];
        });
    }

    private function change(int $schoolYearId, ?int $departmentId, ?int $userId, Closure $changes): void
    {
        DB::transaction(function () use ($schoolYearId, $departmentId, $userId, $changes) {
            // One change at a time, so two quick clicks can't undo each other.
            SchoolYear::whereKey($schoolYearId)->lockForUpdate()->firstOrFail(['id']);

            foreach ($departmentId ? [$departmentId] : Department::pluck('id') as $id) {
                $lock = ScheduleLock::firstOrNew(['school_year_id' => $schoolYearId, 'department_id' => $id]);
                $lock->fill([...$changes($lock), 'updated_by' => $userId])->save();
            }
        });
    }

    private function lock(int $schoolYearId, ?int $departmentId): ?ScheduleLock
    {
        return ScheduleLock::where('school_year_id', $schoolYearId)->where('department_id', $departmentId)->first();
    }

    /** It is on until the registrar turns it off, so also for a department without a row. */
    private function isOn(?ScheduleLock $lock): bool
    {
        return $lock?->is_open ?? true;
    }

    private function sectionOf(YearSectionSubjects|SubjectSecondarySchedule $schedule): ?int
    {
        return $schedule instanceof YearSectionSubjects
            ? $schedule->year_section_id
            : YearSectionSubjects::whereKey($schedule->year_section_subjects_id)->value('year_section_id');
    }

    private function refuse(): never
    {
        // Program heads are not told about the locks.
        throw ValidationException::withMessages([
            'schedule_lock' => 'This cannot be changed right now. Nothing was saved.',
        ]);
    }
}
