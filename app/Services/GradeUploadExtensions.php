<?php

namespace App\Services;

use App\Models\GradeUploadExtension;
use App\Models\SchoolYear;
use App\Models\User;
use App\Notifications\GradeUploadExtended;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * More time for some teachers. Once a period's grade upload has closed they can
 * still enter and submit the grades of all their classes, NSTP too, until the
 * day the registrar chose. SchoolYear::gradeUploadStatus() and GradeUploadGate
 * decide what that opens.
 */
class GradeUploadExtensions
{
    /** Until when one teacher has more time, by period. */
    public function of(int $schoolYearId, ?int $teacherId): array
    {
        return $teacherId ? $this->all($schoolYearId, $teacherId)[$teacherId] ?? [] : [];
    }

    /** The same for every teacher who was given some in the semester, by their id. */
    public function all(int $schoolYearId, ?int $teacherId = null): array
    {
        $until = [];

        foreach (GradeUploadExtension::where('school_year_id', $schoolYearId)
            ->when($teacherId, fn ($query) => $query->where('faculty_id', $teacherId))->get() as $extension) {
            $until[$extension->faculty_id][$extension->period] = $extension->until;
        }

        return $until;
    }

    /** Who has more time now in each period, with how many of their classes are in, by last name. */
    public function current(SchoolYear $schoolYear): array
    {
        $extensions = GradeUploadExtension::where('school_year_id', $schoolYear->id)
            ->where('until', '>', now())
            ->get()
            // Not once the closing time for everyone was moved past it.
            ->filter(fn ($extension) => $extension->until->eq($schoolYear->gradeUploadClosesAt($extension->period, $extension->until)))
            ->groupBy('period');

        return collect(SchoolYear::GRADE_PERIODS)->mapWithKeys(function (string $period) use ($schoolYear, $extensions) {
            $until = collect($extensions->get($period))->pluck('until', 'faculty_id');

            return [$period => $until->isEmpty() ? [] : $this->teachers($schoolYear->id, $period, $until->keys()->all())
                ->map(fn (array $teacher) => [...$teacher, 'until' => $until[$teacher['faculty_id']]->toIso8601String()])
                ->all()];
        })->all();
    }

    /** Who still has classes to submit, by last name. */
    public function waiting(int $schoolYearId, string $period): Collection
    {
        return $this->teachers($schoolYearId, $period)->filter(fn (array $teacher) => $teacher['submitted'] < $teacher['classes'])->values();
    }

    /** Gives these teachers until the end of a day, also when they already had more time, and tells them. */
    public function give(SchoolYear $schoolYear, string $period, array $teacherIds, CarbonInterface $day, ?int $givenBy): void
    {
        $until = $day->copy()->setTime(23, 59);

        $changed = DB::transaction(function () use ($schoolYear, $period, $teacherIds, $until, $givenBy) {
            $schoolYear = SchoolYear::whereKey($schoolYear->id)->lockForUpdate()->firstOrFail();
            $label = ucfirst($period);
            $closesAt = $schoolYear->gradeUploadClosesAt($period);

            if (! $closesAt || ! in_array($schoolYear->gradeUploadStatus($period), ['open', 'closed'], true)) {
                throw ValidationException::withMessages(['until' => "{$label} grade upload has no closing date yet, so nobody needs more time."]);
            }
            if ($until->lte(now()) || $until->lte($closesAt)) {
                throw ValidationException::withMessages(['until' => 'Choose a day after upload closes, today or later.']);
            }
            if ($this->teachers($schoolYear->id, $period, $teacherIds)->count() < count($teacherIds)) {
                throw ValidationException::withMessages(['teachers' => 'One of these instructors has no class with students this semester.']);
            }

            return array_filter($teacherIds, function (int $teacherId) use ($schoolYear, $period, $until, $givenBy) {
                $extension = GradeUploadExtension::firstOrNew(['school_year_id' => $schoolYear->id, 'faculty_id' => $teacherId, 'period' => $period]);
                $extension->fill(['until' => $until]);
                $isNew = $extension->isDirty('until');
                $extension->fill(['given_by' => $givenBy])->save();

                return $isNew;
            });
        });

        foreach (User::findMany($changed) as $teacher) {
            $teacher->notify(new GradeUploadExtended($schoolYear->id, $period, $until->format('D, M j, g:i A')));
        }
    }

    /** Ends it now. The time is kept, so grades that came in before this are not marked late. */
    public function end(SchoolYear $schoolYear, string $period, int $teacherId): void
    {
        GradeUploadExtension::where(['school_year_id' => $schoolYear->id, 'faculty_id' => $teacherId, 'period' => $period])
            ->where('until', '>', now())
            ->update(['until' => now()]);
    }

    /** The semester's teachers, or only these, with how many classes they have and how many of them are in. Empty classes are left out. */
    private function teachers(int $schoolYearId, string $period, ?array $teacherIds = null): Collection
    {
        $only = fn (Builder $query) => $query
            ->where('section.school_year_id', $schoolYearId)
            ->whereNotNull('class.faculty_id')
            ->when($teacherIds !== null, fn ($query) => $query->whereIn('class.faculty_id', $teacherIds))
            ->get(['class.faculty_id', "grades.{$period}_status as status"]);

        $classes = $only(DB::table('year_section_subjects as class')
            ->join('year_section as section', 'section.id', '=', 'class.year_section_id')
            ->leftJoin('grade_submissions as grades', 'grades.year_section_subjects_id', '=', 'class.id')
            ->whereExists(fn (Builder $query) => $query->from('student_subjects as taking')->whereColumn('taking.year_section_subjects_id', 'class.id')))
            // An NSTP submission is keyed by the schedule's id (see GradeUploadGate::nstpSchedule).
            ->concat($only(DB::table('nstp_section_schedules as class')
                ->join('nstp_sections as section', 'section.id', '=', 'class.nstp_section_id')
                ->leftJoin('nstp_grade_submissions as grades', 'grades.nstp_section_id', '=', 'class.id')
                ->whereExists(fn (Builder $query) => $query->from('student_subject_nstp_schedule as taking')->whereColumn('taking.nstp_section_schedule_id', 'class.id'))))
            ->groupBy('faculty_id');

        return DB::table('users')
            ->leftJoin('user_information as info', fn ($join) => $join->on('info.user_id', '=', 'users.id')
                // The latest profile, so old rows don't repeat a teacher.
                ->whereRaw('info.id = (select max(latest.id) from user_information as latest where latest.user_id = users.id)'))
            ->whereIn('users.id', $classes->keys())
            ->orderBy('info.last_name')
            ->orderBy('info.first_name')
            ->get(['users.id', 'info.first_name', 'info.middle_name', 'info.last_name'])
            ->map(fn (object $teacher) => [
                'faculty_id' => $teacher->id,
                'first_name' => $teacher->first_name,
                'middle_name' => $teacher->middle_name,
                'last_name' => $teacher->last_name,
                'classes' => $classes[$teacher->id]->count(),
                'submitted' => $classes[$teacher->id]->whereIn('status', ['submitted', 'verified', 'deployed'])->count(),
            ]);
    }
}
