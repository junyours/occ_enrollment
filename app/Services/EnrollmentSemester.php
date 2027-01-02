<?php

namespace App\Services;

use App\Models\EnrolledStudent;
use App\Models\SchoolYear;
use App\Models\YearSection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * The semester that the enrollment pages show. They start on the one that is open for
 * enrollment, and people can switch to any other one in the menu.
 *
 * Enrollment opens and closes by its dates, unless the registrar pauses it. The students of a
 * closed semester can only be looked at there. On the School Year page they can still be moved
 * to another section, which it marks with "correction" (resources/js/Lib/semester.js).
 *
 * The schedules don't follow these dates: the registrar turns scheduling on and off (ScheduleLocks).
 */
class EnrollmentSemester
{
    private const REMEMBERED = 'enrollment_semester';

    /** The semester to show: the one picked in the menu, or else the one people start on. */
    public function chosen(): ?SchoolYear
    {
        $semesters = $this->all();
        $start = $this->start($semesters);

        // The links of the enrollment pages name their semester, so the Back button or a second
        // tab can't lead to the same section of another semester.
        $picked = $semesters->firstWhere('id', request()->query('semester'));

        if ($picked) {
            // The one people start on is not remembered: once it closes, they start on the next one.
            session([self::REMEMBERED => $picked->is($start) ? null : $picked->id]);
        }

        return $picked ?? $semesters->firstWhere('id', session(self::REMEMBERED)) ?? $start;
    }

    /**
     * The semester for a new student's ID number: the one their form showed, or else the one in
     * the menu. A closed one gives way to the open one. Null when no enrollment is open.
     */
    public function forNewStudent(?int $shownId = null): ?SchoolYear
    {
        $semesters = $this->all();

        return collect([$semesters->firstWhere('id', $shownId), $this->chosen(), $this->start($semesters)])
            ->first(fn (?SchoolYear $semester) => $semester && ! $this->isClosed($semester));
    }

    /** Every semester, the newest first. */
    public function all(): Collection
    {
        return SchoolYear::with('Semester')
            ->orderByDesc('start_year')
            ->orderByDesc('semester_id')
            ->get();
    }

    /** What the menu and the pages show of a semester. */
    public function describe(SchoolYear $semester): array
    {
        $status = $this->status($semester);

        return [
            'id' => $semester->id,
            'start_year' => $semester->start_year,
            'end_year' => $semester->end_year,
            'semester_id' => $semester->semester_id,
            'semester_name' => $semester->Semester?->semester_name,
            'status' => $status !== 'closed' && ! $semester->allow_enrollment ? 'paused' : $status,
        ];
    }

    public function isClosed(SchoolYear $semester): bool
    {
        return $this->status($semester) === 'closed';
    }

    /** Whether students can be enrolled: from the first day to the last, unless the registrar paused it. */
    public function canEnroll(SchoolYear $semester): bool
    {
        return $this->status($semester) === 'ongoing' && $semester->allow_enrollment;
    }

    /** Stops a new enrollment, also one from a page that was opened before the registrar paused it. */
    public function guardEnrolling(int $schoolYearId): void
    {
        $this->guard($schoolYearId);

        if (! $this->canEnroll(SchoolYear::findOrFail($schoolYearId))) {
            throw ValidationException::withMessages([
                'schedule_lock' => 'Enrollment is not open right now. The student was not enrolled.',
            ]);
        }
    }

    /** Stops a change to a closed semester. One that no longer exists is left to the action itself. */
    public function guard(?int $schoolYearId): void
    {
        $semester = SchoolYear::find($schoolYearId);

        if ($semester && $this->isClosed($semester) && ! $this->isCorrection()) {
            // The same key as ScheduleLocks, which the pages already show.
            throw ValidationException::withMessages([
                'schedule_lock' => 'This semester is closed, so it can only be viewed. Nothing was saved.',
            ]);
        }
    }

    /** The same, by section. */
    public function guardSection(?int $yearSectionId): void
    {
        $this->guard(YearSection::whereKey($yearSectionId)->value('school_year_id'));
    }

    /** The same, by a student's enrollment. */
    public function guardEnrollment(?int $enrolledStudentId): void
    {
        $this->guardSection(EnrolledStudent::whereKey($enrolledStudentId)->value('year_section_id'));
    }

    /** By its enrollment dates: preparing, ongoing (the last day included) or closed. */
    private function status(SchoolYear $semester): string
    {
        $today = today()->toDateString();

        return match (true) {
            $semester->end_date !== null && $semester->end_date < $today => 'closed',
            $semester->start_date > $today => 'preparing',
            default => 'ongoing',
        };
    }

    /** The one open for enrollment, or opening within two weeks, or else the current one. */
    public function start(Collection $semesters): ?SchoolYear
    {
        // More than one can be open: the current one goes first.
        $inTurn = $semesters->sortBy([['is_current', 'desc'], ['id', 'asc']]);
        $soon = today()->addWeeks(2)->toDateString();

        return $inTurn->first(fn ($semester) => $this->status($semester) === 'ongoing')
            ?? $inTurn->first(fn ($semester) => $this->status($semester) === 'preparing' && $semester->start_date <= $soon)
            ?? $semesters->firstWhere('is_current')
            ?? $semesters->first();
    }

    /**
     * The one to compare a semester with. The Second Semester goes on with the sections of the
     * First; the others start anew each year.
     */
    public function like(Collection $semesters, SchoolYear $semester): ?SchoolYear
    {
        return $semesters->first(fn (SchoolYear $other) => (int) $semester->semester_id === 2
            ? (int) $other->semester_id === 1 && $other->start_year === $semester->start_year
            : $other->semester_id === $semester->semester_id && $other->start_year === $semester->start_year - 1);
    }

    /** Only the people who can open the School Year page can correct a closed semester. */
    private function isCorrection(): bool
    {
        return request()->boolean('correction')
            && in_array(Auth::user()?->user_role, ['registrar', 'program_head'], true);
    }
}
