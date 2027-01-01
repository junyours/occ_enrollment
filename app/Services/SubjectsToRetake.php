<?php

namespace App\Services;

use App\Models\SchoolYear;
use App\Models\YearSectionSubjects;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The subjects that students failed or dropped before a semester, and the classes of that
 * semester that they could take them in, for whoever makes its schedules.
 *
 * The students are those of the last semester before it that is not a summer, since few take a
 * summer. What they passed in that summer still counts. Who already has a class of the subject
 * is left out.
 */
class SubjectsToRetake
{
    private const SUMMER = 3;

    public function __construct(private StudentStanding $standing, private SubjectMatcher $matcher, private ScheduleConflicts $schedules) {}

    /**
     * `from` is the semester of the students, or null when there is none before it. `retaking` of
     * a subject is how many more take it again in that semester, without a result yet.
     *
     * @return array{from: ?array, waiting: int, sections: array{all: int, without_classes: int}, subjects: Collection}
     */
    public function forSemester(SchoolYear $semester, ?Collection $departmentIds = null): array
    {
        $from = $this->semesterBefore($semester);
        $standing = $from ? $this->standing->ofSemester($from, $departmentIds, $semester) : ['waiting' => 0, 'students' => collect()];
        $this->matcher->reset();

        $students = $standing['students']->where('list', 'failed');
        $nowTaken = $this->nowTaken($semester->id, $students->pluck('student_id'));
        $classes = $this->classes($semester->id);
        $offered = $classes->unique('subject_id')->map(fn (object $class) => $this->matcher->subject((int) $class->subject_id, $class->code, $class->title));
        $terms = $this->termsOfPrograms($students->pluck('program')->unique());
        $busy = $this->schedules->busyTimes($semester->id)->whereNotNull('class_id')->groupBy('class_id');

        $subjects = collect($this->bySubject($students, $nowTaken))
            ->filter(fn (array $group) => $group['students'] !== [])
            ->map(function (array $group, int $index) use ($semester, $from, $classes, $offered, $terms, $busy) {
                $sameIds = $offered->filter(fn (array $subject) => $this->matcher->isSame($group['subject'], $subject))->pluck('subject_id');
                $joinable = $classes->whereIn('subject_id', $sameIds)->values();
                $places = $joinable->sum('places');
                $usual = $this->usualTerms($group, $terms);
                $count = count($group['students']);

                return [
                    'id' => $index,
                    'title' => $group['subject']['title'],
                    'status' => match (true) {
                        $joinable->isEmpty() => $usual->isEmpty() || $usual->contains($semester->semester_id) ? 'none' : 'later',
                        $places < $count => 'few',
                        default => 'has',
                    },
                    'usual' => $usual,
                    'retaking' => $group['retaking'],
                    'places' => $places,
                    'classes' => $joinable->map(fn (object $class) => [
                        'id' => $class->id,
                        'code' => $class->class_code,
                        'places' => $class->places,
                        // Without a day or a time yet, it has none.
                        'meets' => collect($busy[$class->id] ?? [])->map(fn (array $row) => collect($row)->only('days', 'start', 'end'))->values(),
                    ]),
                    'students' => collect($group['students'])->values()->map(fn (array $student) => [
                        ...$student,
                        'term' => $student['term'] ?? GradeRecords::termName($from->start_year, $from->semester_id),
                    ]),
                ];
            })
            ->sortBy([fn (array $one, array $other) => count($other['students']) <=> count($one['students']), fn (array $one, array $other) => $one['title'] <=> $other['title']])
            ->values();

        return [
            'from' => $from ? [...$from->only('start_year', 'end_year'), 'semester_name' => $from->Semester?->semester_name] : null,
            'waiting' => $standing['waiting'],
            'sections' => $this->sections($semester->id, $departmentIds),
            'subjects' => $subjects,
        ];
    }

    /**
     * What one student needs, for their subjects page, each with every class of it in the
     * semester. Without classes when they took it again and that grade is not out yet.
     */
    public function forStudent(SchoolYear $semester, int $studentId, int $courseId): Collection
    {
        $program = DB::table('course')->where('id', $courseId)->value('course_name_abbreviation');
        $open = $this->standing->openBefore($semester, $studentId, $courseId);

        if ($open === []) {
            return collect();
        }

        $this->matcher->reset();
        $terms = $this->termsOfPrograms(collect([$program]));
        $offered = DB::table('year_section_subjects as class')
            ->join('year_section as section', 'section.id', '=', 'class.year_section_id')
            ->join('subjects', 'subjects.id', '=', 'class.subject_id')
            ->where('section.school_year_id', $semester->id)
            ->distinct()
            ->get(['subjects.id', 'subject_code', 'descriptive_title'])
            ->map(fn (object $row) => $this->matcher->subject((int) $row->id, $row->subject_code, $row->descriptive_title));

        return collect($open)->map(function (array $open) use ($semester, $program, $terms, $offered) {
            $subject = $this->matcher->subject($open['subject_id'], $open['code'], $open['title']);

            return [
                ...collect($open)->only('title', 'status', 'term', 'again'),
                'usual' => $this->usualTerms(['subject' => $subject, 'programs' => [$program => true]], $terms),
                'classes' => $this->classesToAdd($semester->id, $offered->filter(fn (array $other) => $this->matcher->isSame($subject, $other))->pluck('subject_id')),
            ];
        });
    }

    /** As the subjects page adds them: the same columns as its search, with the size of the section. */
    private function classesToAdd(int $schoolYearId, Collection $subjectIds): Collection
    {
        return YearSectionSubjects::query()
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->where('school_year_id', $schoolYearId)
            ->whereIn('subject_id', $subjectIds)
            ->orderBy('class_code')
            ->select(['year_section_subjects.id', 'class_code', 'subject_code', 'descriptive_title', 'day', 'start_time', 'end_time', 'credit_units', 'max_students', 'course_name_abbreviation as program'])
            ->with('SecondarySchedule')
            ->withCount('SubjectEnrolledStudents as student_count')
            ->get();
    }

    private function semesterBefore(SchoolYear $semester): ?SchoolYear
    {
        return SchoolYear::with('Semester')
            ->where('semester_id', '<>', self::SUMMER)
            ->whereIn('id', DB::table('year_section')->join('enrolled_students', 'enrolled_students.year_section_id', '=', 'year_section.id')->select('school_year_id'))
            ->get()
            ->filter(fn (SchoolYear $other) => StudentStanding::order($other) < StudentStanding::order($semester))
            ->sortBy(StudentStanding::order(...))
            ->last();
    }

    /**
     * The students by the subject that they need, also when their curricula name it differently.
     * It gets the title that most of them have it under.
     */
    private function bySubject(Collection $students, Collection $nowTaken): array
    {
        $groups = [];
        $groupOf = [];

        foreach ($students as $student) {
            $taking = $nowTaken[$student['student_id']] ?? collect();

            foreach ($student['open'] as $open) {
                $subject = $this->matcher->subject($open['subject_id'], $open['code'], $open['title']);

                if ($this->matcher->isIn($taking, $subject)) {
                    continue;
                }

                $name = "{$subject['key']}|{$subject['code']}|{$subject['title']}";

                if (! isset($groupOf[$name])) {
                    $same = collect($groups)->search(fn (array $group) => $this->matcher->isSame($group['subject'], $subject));
                    $groupOf[$name] = $same === false ? count($groups) : $same;
                }

                $index = $groupOf[$name];
                $groups[$index] ??= ['subject' => $subject, 'names' => [], 'retaking' => 0, 'programs' => [], 'students' => []];

                if ($open['again']) {
                    $groups[$index]['retaking']++;

                    continue;
                }

                $groups[$index]['names'][$subject['title']] = ($groups[$index]['names'][$subject['title']] ?? 0) + 1;
                $groups[$index]['programs'][$student['program']] = true;
                $groups[$index]['students'][$student['id']] = [
                    ...collect($student)->only('id', 'user_id_no', 'first_name', 'middle_name', 'last_name', 'program', 'section', 'subjects_url'),
                    'status' => $open['status'],
                    'term' => $open['term'],
                ];
            }
        }

        return array_map(function (array $group) {
            arsort($group['names']);

            return [...$group, 'subject' => [...$group['subject'], 'title' => array_key_first($group['names']) ?? $group['subject']['title']]];
        }, $groups);
    }

    /** The subjects that these students already have a class of in the semester, by student. */
    private function nowTaken(int $schoolYearId, Collection $studentIds): Collection
    {
        return DB::table('student_subjects as taking')
            ->join('enrolled_students as enrolled', 'enrolled.id', '=', 'taking.enrolled_students_id')
            ->join('year_section as own', 'own.id', '=', 'enrolled.year_section_id')
            ->join('year_section_subjects as class', 'class.id', '=', 'taking.year_section_subjects_id')
            ->join('subjects', 'subjects.id', '=', 'class.subject_id')
            ->where('own.school_year_id', $schoolYearId)
            ->whereIn('enrolled.student_id', $studentIds)
            ->get(['enrolled.student_id', 'subjects.id', 'subject_code', 'descriptive_title'])
            ->groupBy('student_id')
            ->map(fn (Collection $rows) => $rows->map(fn (object $row) => $this->matcher->subject((int) $row->id, $row->subject_code, $row->descriptive_title)));
    }

    /** Every class of the semester, of any department, with the places left in it. */
    private function classes(int $schoolYearId): Collection
    {
        return DB::table('year_section_subjects as class')
            ->join('year_section as section', 'section.id', '=', 'class.year_section_id')
            ->join('subjects', 'subjects.id', '=', 'class.subject_id')
            ->where('section.school_year_id', $schoolYearId)
            ->orderBy('class.class_code')
            ->get([
                'class.id', 'class.class_code', 'class.subject_id', 'subjects.subject_code as code', 'subjects.descriptive_title as title', 'section.max_students',
                DB::raw('(select count(*) from student_subjects as taking where taking.year_section_subjects_id = class.id) as students'),
            ])
            ->each(fn (object $class) => $class->places = max(0, $class->max_students - $class->students));
    }

    /** What these programs' curricula have in which semester (1, 2 or 3 for summer), by program. */
    private function termsOfPrograms(Collection $programs): Collection
    {
        return DB::table('curriculum_term_subjects as entry')
            ->join('curriculum_term as term', 'term.id', '=', 'entry.curriculum_term_id')
            ->join('curriculum', 'curriculum.id', '=', 'term.curriculum_id')
            ->join('course', 'course.id', '=', 'curriculum.course_id')
            ->join('subjects', 'subjects.id', '=', 'entry.subject_id')
            ->whereIn('course.course_name_abbreviation', $programs)
            ->distinct()
            ->get(['course.course_name_abbreviation as program', 'term.semester_id', 'subjects.id', 'subject_code', 'descriptive_title'])
            ->map(fn (object $row) => [
                ...$this->matcher->subject((int) $row->id, $row->subject_code, $row->descriptive_title),
                'program' => $row->program,
                'semester_id' => (int) $row->semester_id,
            ])
            ->groupBy('program');
    }

    /** The semesters in which the programs of a subject's students have it. */
    private function usualTerms(array $group, Collection $terms): Collection
    {
        return $terms->only(array_keys($group['programs']))
            ->flatten(1)
            ->filter(fn (array $subject) => $this->matcher->isSame($group['subject'], $subject))
            ->pluck('semester_id')
            ->unique()
            ->sort()
            ->values();
    }

    /** How far the department's schedules are, since a subject can still get a class. */
    private function sections(int $schoolYearId, ?Collection $departmentIds): array
    {
        $sections = DB::table('year_section')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->where('school_year_id', $schoolYearId)
            ->when($departmentIds !== null, fn ($query) => $query->whereIn('course.department_id', $departmentIds));

        return [
            'all' => (clone $sections)->count(),
            'without_classes' => $sections->whereNotExists(fn ($query) => $query->from('year_section_subjects')->whereColumn('year_section_subjects.year_section_id', 'year_section.id'))->count(),
        ];
    }
}
