<?php

namespace App\Services;

use App\Models\SchoolYear;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What helps to choose an instructor: who teaches a subject this semester, who taught it
 * before and how many hours a week everyone has. Two programs can have the same subject
 * under another number and code, so subjects are the same here when their titles are.
 */
class TeachingHistory
{
    /** The title of every subject, as it is compared here, by the subject's id. */
    public function titles(): Collection
    {
        return DB::table('subjects')->pluck('descriptive_title', 'id')->map(fn ($title) => CurriculumComparison::normalizeTitle($title));
    }

    /**
     * For each subject that has classes in this semester, by its id: who teaches it `now` and in
     * how many sections, the most first, and who only taught it `before`.
     *
     * @return Collection<int, array{now: Collection, before: Collection}>
     */
    public function ofSemester(SchoolYear $schoolYear, ?int $departmentId): Collection
    {
        $titles = $this->titles();
        $before = $this->before($schoolYear, $departmentId, $titles);
        $classes = DB::table('year_section_subjects as class')
            ->join('year_section', 'year_section.id', '=', 'class.year_section_id')
            ->where('year_section.school_year_id', $schoolYear->id)
            ->get(['class.subject_id', 'class.faculty_id']);

        $byTitle = $classes->groupBy(fn ($class) => $titles[$class->subject_id])->map(function (Collection $classes, string $title) use ($before) {
            $sections = $classes->whereNotNull('faculty_id')->countBy('faculty_id')->sortDesc();

            return [
                'now' => $sections->map(fn (int $count, int $id) => ['id' => $id, 'sections' => $count])->values(),
                'before' => ($before[$title] ?? collect())->diff($sections->keys())->values(),
            ];
        });

        return $classes->pluck('subject_id')->unique()->mapWithKeys(fn (int $id) => [$id => $byTitle[$titles[$id]]]);
    }

    /** How many hours a week each instructor has this semester, in all departments, by their id. */
    public function hours(int $schoolYearId): Collection
    {
        return DB::table('year_section_subjects as class')
            ->join('year_section', 'year_section.id', '=', 'class.year_section_id')
            ->join('subjects', 'subjects.id', '=', 'class.subject_id')
            ->where('year_section.school_year_id', $schoolYearId)
            ->whereNotNull('class.faculty_id')
            ->get(['class.faculty_id', DB::raw('lecture_hours + coalesce(laboratory_hours, 0) as hours')])
            ->groupBy('faculty_id')
            ->map(fn (Collection $classes) => $classes->sum('hours'));
    }

    /**
     * Who taught each subject in the semesters before this one, by its title. First those who had
     * classes of this department, then by how long ago it was and how many classes they had.
     */
    public function before(SchoolYear $schoolYear, ?int $departmentId, Collection $titles): Collection
    {
        return DB::table('year_section_subjects as class')
            ->join('year_section', 'year_section.id', '=', 'class.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->join('school_years', 'school_years.id', '=', 'year_section.school_year_id')
            ->whereNotNull('class.faculty_id')
            ->where(fn ($earlier) => $earlier
                ->where('start_year', '<', $schoolYear->start_year)
                ->orWhere(fn ($sameYear) => $sameYear->where('start_year', $schoolYear->start_year)->where('semester_id', '<', $schoolYear->semester_id)))
            ->groupBy('class.subject_id', 'class.faculty_id', 'course.department_id', 'start_year', 'semester_id')
            ->orderByRaw('case when course.department_id = ? then 0 else 1 end', [$departmentId])
            ->orderByDesc('start_year')
            ->orderByDesc('semester_id')
            ->orderByRaw('count(*) desc')
            ->get(['class.subject_id', 'class.faculty_id'])
            ->groupBy(fn ($taught) => $titles[$taught->subject_id])
            ->map(fn (Collection $taught) => $taught->pluck('faculty_id')->unique()->values());
    }
}
