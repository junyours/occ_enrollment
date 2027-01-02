<?php

namespace App\Services;

use App\Models\SchoolYear;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The teachers who belong to the GenEd coordinator instead of a department: their role is
 * gened_faculty, and the coordinator checks the grades of all their classes (OwnDepartment).
 * They keep the department they came from, so they can be moved back to it.
 */
class GenedFaculty
{
    /**
     * The GenEd faculty and the teachers who can be moved there, each with their classes of this
     * semester, and those who only teach GenEd but have another job in the SIS, so they stay.
     *
     * @return array{teachers: Collection, others: Collection, staying: Collection}
     */
    public function ofSemester(SchoolYear $semester): array
    {
        $classes = $this->classes($semester->id);
        $before = $this->otherSubjectsBefore($semester);

        $people = User::query()
            ->whereIn('user_role', ['gened_faculty', 'faculty', 'evaluator', 'program_head', 'registrar'])
            ->join('faculty', 'faculty.faculty_id', '=', 'users.id')
            ->leftJoin('department', 'department.id', '=', 'faculty.department_id')
            ->leftJoin('user_information', 'user_information.user_id', '=', 'users.id')
            ->orderBy('last_name')->orderBy('first_name')->orderBy('users.id')
            ->get([
                'users.id', 'user_id_no', 'user_role', 'first_name', 'middle_name', 'last_name',
                'department_name_abbreviation as department', 'faculty.active',
            ])
            ->toBase()
            ->unique('id')
            ->map(fn (User $person) => [
                ...$person->only('id', 'user_id_no', 'user_role', 'first_name', 'middle_name', 'last_name', 'department'),
                'active' => (bool) $person->active,
                ...$this->count($classes->get($person->id, collect())),
            ]);

        $onlyGened = fn (array $person) => $person['gened'] > 0 && $person['other'] === 0;

        return [
            'teachers' => $people->where('user_role', 'gened_faculty')->values(),
            'others' => $people->where('user_role', 'faculty')
                ->map(fn (array $person) => [...$person, 'suggested' => $onlyGened($person), 'before' => $before[$person['id']] ?? []])
                ->values(),
            'staying' => $people->whereNotIn('user_role', ['gened_faculty', 'faculty'])->filter($onlyGened)->values(),
        ];
    }

    /** Moves these teachers to the GenEd faculty, all of them or none. */
    public function transfer(array $ids): void
    {
        DB::transaction(function () use ($ids) {
            $teachers = User::whereKey($ids)->where('user_role', 'faculty')->whereHas('Faculty')->lockForUpdate()->get();

            if ($teachers->count() < count($ids)) {
                throw ValidationException::withMessages(['teachers' => 'Someone you picked can’t be moved anymore. Nobody was moved. Refresh the page and try again.']);
            }

            // Saved on the model, not with a query, so AppServiceProvider also ends their sign-ins
            // to the school apps they no longer qualify for.
            $teachers->each->update(['user_role' => 'gened_faculty']);
        });
    }

    /** Back to the department they came from. */
    public function moveBack(User $teacher): void
    {
        if ($teacher->user_role !== 'gened_faculty') {
            throw ValidationException::withMessages(['teacher' => 'This teacher is not in the GenEd faculty anymore.']);
        }

        if ($teacher->Faculty?->department_id === null) {
            throw ValidationException::withMessages(['teacher' => 'This teacher has no department to go back to.']);
        }

        $teacher->update(['user_role' => 'faculty']);
    }

    /** @param  Collection  $classes  of one teacher */
    private function count(Collection $classes): array
    {
        $gened = $classes->where('type', 'gened')->count();
        $with = fn (string $period, array $statuses) => $classes->whereIn($period, $statuses)->count();

        return [
            'gened' => $gened,
            'other' => $classes->count() - $gened,
            // Grades that wait to be checked, a midterm and a final apart.
            'waiting' => $with('midterm', ['submitted']) + $with('final', ['submitted']),
            'midterm' => $with('midterm', ['verified', 'deployed']),
            'final' => $with('final', ['verified', 'deployed']),
        ];
    }

    /** The classes of the semester by teacher. */
    private function classes(int $semesterId): Collection
    {
        return DB::table('year_section_subjects as class')
            ->join('year_section', 'year_section.id', '=', 'class.year_section_id')
            ->join('subjects', 'subjects.id', '=', 'class.subject_id')
            ->leftJoin('grade_submissions as grades', 'grades.year_section_subjects_id', '=', 'class.id')
            ->where('year_section.school_year_id', $semesterId)
            ->whereNotNull('class.faculty_id')
            ->get(['class.id', 'class.faculty_id', 'subjects.type', 'grades.midterm_status as midterm', 'grades.final_status as final'])
            ->unique('id')
            ->groupBy('faculty_id');
    }

    /** What else than GenEd each teacher taught in the semesters before this one, the last time first. */
    private function otherSubjectsBefore(SchoolYear $semester): Collection
    {
        return DB::table('year_section_subjects as class')
            ->join('year_section', 'year_section.id', '=', 'class.year_section_id')
            ->join('school_years', 'school_years.id', '=', 'year_section.school_year_id')
            ->join('semesters', 'semesters.id', '=', 'school_years.semester_id')
            ->join('subjects', 'subjects.id', '=', 'class.subject_id')
            ->whereNotNull('class.faculty_id')
            ->where(fn ($query) => $query->whereNull('subjects.type')->orWhere('subjects.type', '<>', 'gened'))
            ->where(fn ($query) => $query->where('start_year', '<', $semester->start_year)
                ->orWhere(fn ($query) => $query->where('start_year', $semester->start_year)->where('semester_id', '<', $semester->semester_id)))
            ->orderByDesc('start_year')->orderByDesc('semester_id')->orderBy('descriptive_title')
            ->get(['class.faculty_id', 'descriptive_title', 'semester_name', 'start_year', 'end_year'])
            ->groupBy('faculty_id')
            ->map(fn (Collection $classes) => $classes->unique('descriptive_title')->map(fn (object $class) => [
                'title' => $class->descriptive_title,
                'semester_name' => $class->semester_name,
                'start_year' => $class->start_year,
                'end_year' => $class->end_year,
            ])->values());
    }
}
