<?php

namespace App\Services;

use App\Models\SchoolYear;
use App\Models\StudentGradeMatch;
use App\Support\EnrolledStudents;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sorts the students of a semester into three lists, for program heads and evaluators:
 *
 * - "failed": has a failed or dropped subject that they haven't passed yet, from this or an
 *   earlier semester, and that their program has (one who shifted doesn't need the old ones);
 * - "regular": none of those, and takes all the subjects of their section and nothing else;
 * - "other": none of those, but takes only some of them, or some with another section.
 *
 * A grade that the instructor is still typing (a draft) doesn't count yet. Without a final
 * grade, only a drop at midterm puts someone on the failed list: who fails the midterm can
 * still pass the subject.
 */
class StudentStanding
{
    private const NOT_SUBMITTED = ['draft', 'rejected'];

    /** How alike two titles are (0 to 1) when they only differ by a typo. */
    private const TYPO = 0.9;

    /** The same subjects come back for hundreds of students, so each is only worked out once. */
    private array $subjects = [];

    private array $comparisons = [];

    public function __construct(private GradeRecords $grades, private CurriculumAudit $audit) {}

    /**
     * `waiting` is how many students have a subject without a final result yet.
     *
     * @return array{waiting: int, students: Collection}
     */
    public function ofSemester(SchoolYear $semester, ?Collection $departmentIds = null): array
    {
        $this->audit->reset();
        $this->subjects = $this->comparisons = [];

        $students = EnrolledStudents::query()
            ->where('own.school_year_id', $semester->id)
            ->when($departmentIds !== null, fn ($query) => $query->whereIn('course.department_id', $departmentIds))
            ->get();
        $taken = $this->taken($semester->id, $departmentIds);
        $sections = $this->classesOfSections($taken);
        $needed = $students->pluck('course_id')->unique()->mapWithKeys(fn ($courseId) => [$courseId => $this->subjectsOfProgram($courseId)]);
        $waiting = 0;

        $listed = $students->filter(fn (object $student) => $taken->has($student->id))->chunk(1000)->flatMap(
            function (Collection $some) use ($semester, $taken, $sections, $needed, &$waiting) {
                $ids = $some->pluck('student_id')->map(fn ($id) => (int) $id);
                $before = $this->grades->forStudents($ids->all(), $semester->id);
                $matches = $this->approvedMatches($ids);

                return $some->map(function (object $student) use ($semester, $taken, $sections, $needed, $before, $matches, &$waiting) {
                    $classes = $taken[$student->id];
                    $waiting += $classes->contains('result', null) ? 1 : 0;
                    $earlier = $this->earlier($before[$student->student_id], $matches[$student->student_id] ?? collect(), $semester);
                    $open = $this->notPassedYet($earlier, $classes, $needed[$student->course_id]);
                    $section = $sections[$student->year_section_id] ?? collect();
                    $missing = $section->diffKeys($classes->keyBy('class'));
                    $outside = $classes->where('class_section', '<>', $student->year_section_id);

                    return [
                        ...EnrolledStudents::describe($student),
                        'list' => match (true) {
                            $open !== [] => 'failed',
                            $missing->isEmpty() && $outside->isEmpty() => 'regular',
                            default => 'other',
                        },
                        'taken' => $section->count() - $missing->count(),
                        'of' => $section->count(),
                        'missing' => $missing->values(),
                        'outside' => $outside->map(fn (object $class) => "{$class->title} ({$class->class_code})")->values(),
                        'open' => $open,
                        'failing_midterm' => $classes->where('failing_midterm', true)->pluck('title')->values(),
                    ];
                });
            },
        );

        return ['waiting' => $waiting, 'students' => $listed->values()];
    }

    /** What each enrolled student takes this semester, by the id of their enrollment, with the result so far. */
    private function taken(int $schoolYearId, ?Collection $departmentIds): Collection
    {
        return DB::table('student_subjects')
            ->join('enrolled_students as enrolled', 'enrolled.id', '=', 'student_subjects.enrolled_students_id')
            ->join('year_section as own', 'own.id', '=', 'enrolled.year_section_id')
            ->join('course', 'course.id', '=', 'own.course_id')
            ->join('year_section_subjects as class', 'class.id', '=', 'student_subjects.year_section_subjects_id')
            ->join('subjects', 'subjects.id', '=', 'class.subject_id')
            ->leftJoin('grade_submissions as submission', 'submission.year_section_subjects_id', '=', 'class.id')
            ->where('own.school_year_id', $schoolYearId)
            ->when($departmentIds !== null, fn ($query) => $query->whereIn('course.department_id', $departmentIds))
            ->orderBy('student_subjects.id')
            ->get([
                'enrolled.id as student', 'enrolled.year_section_id as own_section', 'class.id as class', 'class.year_section_id as class_section', 'class.class_code',
                'subjects.id as subject_id', 'subjects.subject_code as code', 'subjects.descriptive_title as title', 'student_subjects.dropped',
                'student_subjects.midterm_grade', 'student_subjects.final_grade', FinalRating::column(), 'submission.midterm_status', 'submission.final_status',
            ])
            ->each(function (object $row) {
                $row->midterm_grade = in_array($row->midterm_status, self::NOT_SUBMITTED, true) ? null : $row->midterm_grade;
                $row->final_grade = in_array($row->final_status, self::NOT_SUBMITTED, true) ? null : $row->final_grade;
                $remark = $row->dropped ? 'DROPPED' : FinalRating::remark(FinalRating::of($row));
                $row->result = $remark === null ? null : strtolower($remark);
                $row->failing_midterm = $row->result === null && FinalRating::remark((string) $row->midterm_grade) === 'FAILED';
            })
            ->groupBy('student');
    }

    /** The classes of each section that its own students take, as class id => title. One that none of them takes is not part of their load. */
    private function classesOfSections(Collection $taken): Collection
    {
        return $taken->flatten(1)
            ->filter(fn (object $row) => $row->class_section === $row->own_section)
            ->unique('class')
            ->groupBy('own_section')
            ->map(fn (Collection $classes) => $classes->pluck('title', 'class'));
    }

    /** Every subject in the program's curricula, or null when it has none to go by. */
    private function subjectsOfProgram(int $courseId): ?Collection
    {
        $subjects = DB::table('curriculum_term_subjects as entry')
            ->join('curriculum_term as term', 'term.id', '=', 'entry.curriculum_term_id')
            ->join('curriculum', 'curriculum.id', '=', 'term.curriculum_id')
            ->join('subjects', 'subjects.id', '=', 'entry.subject_id')
            ->where('curriculum.course_id', $courseId)
            ->distinct()
            ->get(['subjects.id', 'subject_code', 'descriptive_title'])
            ->map(fn (object $subject) => $this->subject((int) $subject->id, $subject->subject_code, $subject->descriptive_title));

        return $subjects->isEmpty() ? null : $subjects;
    }

    /** Grades matched to a subject by hand, by student and grade reference. */
    private function approvedMatches(Collection $studentIds): Collection
    {
        return DB::table('student_grade_matches')
            ->whereIn('student_id', $studentIds)
            ->where('status', StudentGradeMatch::APPROVED)
            ->get(['student_id', 'source_type', 'source_id', 'subject_id'])
            ->groupBy('student_id')
            ->map(fn (Collection $rows) => $rows->keyBy(fn (object $row) => "{$row->source_type}:{$row->source_id}"));
    }

    /** The results of earlier semesters, oldest first, as subjects to compare. */
    private function earlier(array $records, Collection $matches, SchoolYear $semester): Collection
    {
        $now = $semester->start_year * 10 + $semester->semester_id;

        return collect($records)
            ->filter(function (array $record) use ($matches, $now) {
                $match = $matches[$record['ref']] ?? null;

                return $record['order'] < $now && $record['status'] !== 'pending'
                    // By hand: "doesn't count" has no subject. Another school's grades only count once matched.
                    && ($match === null ? ! $record['transferee'] : $match->subject_id !== null);
            })
            ->map(function (array $record) use ($matches) {
                $match = $matches[$record['ref']] ?? null;
                $subject = $match ? $this->audit->subject((int) $match->subject_id) : $record;

                return [
                    ...$this->subject($match ? (int) $match->subject_id : $record['subject_id'], $subject['code'], $subject['title']),
                    'status' => $record['status'],
                    'term' => $record['term'],
                ];
            })
            ->values();
    }

    /**
     * The failed and dropped subjects without a pass, each once with its latest result.
     *
     * @return list<array{title: string, status: string, term: ?string, again: bool}> no term means this semester
     */
    private function notPassedYet(Collection $earlier, Collection $classes, ?Collection $needed): array
    {
        $now = $classes->map(fn (object $class) => [
            ...$this->subject((int) $class->subject_id, $class->code, $class->title),
            'status' => $class->result,
            'term' => null,
        ]);
        $bad = fn (array $result) => in_array($result['status'], ['failed', 'dropped'], true);
        $passed = $earlier->concat($now)->where('status', 'passed');
        $open = [];

        foreach ($earlier->filter($bad)->filter(fn (array $result) => $needed === null || $this->isIn($needed, $result))->concat($now->filter($bad)) as $result) {
            if ($this->isIn($passed, $result)) {
                continue;
            }

            $open = array_filter($open, fn (array $other) => ! $this->isSame($other, $result));
            $open[] = $result;
        }

        return array_values(array_map(fn (array $result) => [
            'title' => $result['title'],
            'status' => $result['status'],
            'term' => $result['term'],
            // Taking it now, without a result yet.
            'again' => $this->isIn($now->where('status', null), $result),
        ], $open));
    }

    private function subject(?int $id, ?string $code, ?string $title): array
    {
        if ($id) {
            $this->audit->remember($id, (string) $code, (string) $title); // Saves a query for each subject.
        }

        return $this->subjects["{$id}|{$code}|{$title}"] ??= [
            'key' => $id ? $this->audit->key($id) : null,
            'code' => CurriculumAudit::looseCode((string) $code),
            'title' => trim((string) $title),
            'plain' => CurriculumComparison::canonicalTitle((string) $title),
        ];
    }

    private function isIn(Collection $subjects, array $subject): bool
    {
        return $subjects->contains(fn (array $other) => $this->isSame($other, $subject));
    }

    /** The same subject, also under the code or title of another curriculum or of an old grade. */
    private function isSame(array $one, array $other): bool
    {
        if ($one['key'] !== null && $one['key'] === $other['key']) {
            return true;
        }

        $sameCode = $one['code'] !== '' && $one['code'] === $other['code'];

        // NSTP 1 and NSTP 2 have the same title, so only the code tells them apart.
        if (! $sameCode && str_starts_with($one['code'], 'NSTP') && str_starts_with($other['code'], 'NSTP')) {
            return false;
        }

        // A code can be reused for another subject, and another code needs the same title, but for a typo.
        return $this->comparisons["{$sameCode}|{$one['plain']}|{$other['plain']}"] ??= CurriculumAudit::similarTitles($one['plain'], $other['plain'], $sameCode ? CurriculumComparison::SIMILAR_TITLE_THRESHOLD : self::TYPO);
    }
}
