<?php

namespace App\Services;

use App\Models\NstpSectionSchedule;
use App\Models\YearSection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which other classes the students of a section's classes, or of an NSTP section, have, so that
 * the schedule form can say who would have two at the same time. It only warns: one irregular
 * student doesn't stop a class from moving, so ScheduleConflicts doesn't look at the students.
 */
class StudentSchedules
{
    /**
     * How many students each class of a section has, by its id, and those of them who also have
     * a class outside of the section: which classes of it they take, and what is on elsewhere,
     * by the ids of ScheduleConflicts::busyTimes(). `nstp_class` is the class that their NSTP
     * section is for, since those two are one class. Dropped subjects don't count.
     *
     * @return array{counts: Collection, students: Collection}
     */
    public function ofSection(YearSection $section, bool $onlyGened = false): array
    {
        $taken = DB::table('student_subjects as taking')
            ->join('year_section_subjects as class', 'class.id', '=', 'taking.year_section_subjects_id')
            ->leftJoin('student_subject_nstp_schedule as chosen', 'chosen.student_subject_id', '=', 'taking.id')
            ->where('class.year_section_id', $section->id)
            ->where($this->notDropped(...))
            ->when($onlyGened, fn (Builder $query) => $query->whereIn('class.subject_id', DB::table('subjects')->where('type', 'gened')->select('id')))
            ->get(['taking.enrolled_students_id as student', 'class.id as class', 'chosen.nstp_section_schedule_id as nstp']);
        $elsewhere = $this->elsewhere($taken->pluck('student')->unique()->values(), outsideOf: $section->id);
        $classes = $taken->groupBy('student');
        $nstpClasses = $taken->whereNotNull('nstp')->pluck('class', 'student');

        return [
            'counts' => $taken->countBy('class'),
            'students' => $this->names($elsewhere->keys())->map(fn (array $student) => [
                ...$student,
                'classes' => $classes[$student['id']]->pluck('class')->unique()->values(),
                'busy' => $elsewhere[$student['id']],
                'nstp_class' => $nstpClasses[$student['id']] ?? null,
            ]),
        ];
    }

    /**
     * The same for an NSTP section, which is one class here, with the id of its busy time. Its
     * students come from many sections, so all else that they take counts, but not the subject
     * that this NSTP section is for.
     *
     * @return array{counts: array, students: Collection}
     */
    public function ofNstpSection(NstpSectionSchedule $schedule): array
    {
        $class = "nstp-{$schedule->id}";
        $taken = DB::table('student_subjects as taking')
            ->join('student_subject_nstp_schedule as chosen', 'chosen.student_subject_id', '=', 'taking.id')
            ->where('chosen.nstp_section_schedule_id', $schedule->id)
            ->where($this->notDropped(...))
            ->pluck('taking.enrolled_students_id', 'taking.id');
        $students = $taken->unique()->values();
        $elsewhere = $this->elsewhere($students, except: $taken->keys());

        return [
            'counts' => [$class => $students->count()],
            'students' => $this->names($elsewhere->keys())->map(fn (array $student) => [
                ...$student,
                'classes' => [$class],
                'busy' => $elsewhere[$student['id']],
                'nstp_class' => null,
            ]),
        ];
    }

    /**
     * What else is on for each of these enrolled students, by their id: outside of a section,
     * or apart from some of the subjects they take (ids of student_subjects).
     */
    private function elsewhere(Collection $students, ?int $outsideOf = null, ?Collection $except = null): Collection
    {
        $taking = fn () => DB::table('student_subjects as taking')
            ->whereIn('taking.enrolled_students_id', $students)
            ->when($except, fn (Builder $query) => $query->whereNotIn('taking.id', $except))
            ->where($this->notDropped(...))
            ->addSelect('taking.enrolled_students_id as student');
        $classes = fn () => $taking()
            ->join('year_section_subjects as class', 'class.id', '=', 'taking.year_section_subjects_id')
            ->when($outsideOf, fn (Builder $query) => $query->where('class.year_section_id', '<>', $outsideOf));

        return collect([
            'class' => $classes(),
            'second' => $classes()->join('subject_secondary_schedule as second', 'second.year_section_subjects_id', '=', 'class.id'),
            'nstp' => $taking()
                ->join('student_subject_nstp_schedule as chosen', 'chosen.student_subject_id', '=', 'taking.id')
                ->join('nstp_section_schedules as nstp', 'nstp.id', '=', 'chosen.nstp_section_schedule_id'),
        ])
            ->flatMap(fn (Builder $query, string $kind) => $query->addSelect("{$kind}.id")->where("{$kind}.start_time", '<>', 'TBA')->get()
                ->map(fn (object $row) => ['student' => $row->student, 'id' => "{$kind}-{$row->id}"]))
            ->groupBy('student')
            ->map(fn (Collection $rows) => $rows->pluck('id')->unique()->values());
    }

    /** Who they are and the section they are enrolled in, by last name. */
    private function names(Collection $students): Collection
    {
        return DB::table('enrolled_students as enrolled')
            ->join('users', 'users.id', '=', 'enrolled.student_id')
            ->join('year_section as own', 'own.id', '=', 'enrolled.year_section_id')
            ->join('course', 'course.id', '=', 'own.course_id')
            ->leftJoin('user_information as info', fn ($join) => $join->on('info.user_id', '=', 'enrolled.student_id')
                // The latest profile, so old rows don't repeat a student.
                ->whereRaw('info.id = (select max(latest.id) from user_information as latest where latest.user_id = enrolled.student_id)'))
            ->whereIn('enrolled.id', $students)
            ->orderBy('info.last_name')
            ->orderBy('info.first_name')
            ->get(['enrolled.id', 'users.user_id_no', 'info.first_name', 'info.middle_name', 'info.last_name', 'course.course_name_abbreviation', 'own.year_level_id', 'own.section'])
            ->map(fn (object $student) => [
                ...Arr::except((array) $student, ['course_name_abbreviation', 'year_level_id']),
                'section' => "{$student->course_name_abbreviation}-{$student->year_level_id}{$student->section}",
            ]);
    }

    private function notDropped(Builder $query): void
    {
        $query->whereNull('taking.dropped')->orWhere('taking.dropped', 0);
    }
}
