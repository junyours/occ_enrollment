<?php

namespace App\Http\Controllers\Enrollment;

use App\Http\Controllers\Controller;
use App\Services\OwnDepartment;
use App\Services\SubjectChanges;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/** The students who keep a class or a section from being deleted: where they are enrolled and what they have in it. */
class ClassStudentsController extends Controller
{
    public function __construct(private OwnDepartment $ownDepartment, private SubjectChanges $changes)
    {
    }

    public function ofClass(int $classId): JsonResponse
    {
        $this->ownDepartment->guardSection(DB::table('year_section_subjects')->where('id', $classId)->value('year_section_id'));

        return $this->students([['year_section_subjects.id', '=', $classId]]);
    }

    /** Only those of other sections who take its classes. Its own students are on the section's list. */
    public function ofSection(int $yearSectionId): JsonResponse
    {
        $this->ownDepartment->guardSection($yearSectionId);

        return $this->students([
            ['year_section_subjects.year_section_id', '=', $yearSectionId],
            ['enrolled_students.year_section_id', '<>', $yearSectionId],
        ]);
    }

    private function students(array $where): JsonResponse
    {
        $students = DB::table('student_subjects')
            ->join('year_section_subjects', 'year_section_subjects.id', '=', 'student_subjects.year_section_subjects_id')
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->join('enrolled_students', 'enrolled_students.id', '=', 'student_subjects.enrolled_students_id')
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->join('users', 'users.id', '=', 'enrolled_students.student_id')
            ->leftJoin('user_information', 'user_information.user_id', '=', 'users.id')
            ->where($where)
            ->orderByRaw('enrolled_students.year_section_id = year_section_subjects.year_section_id')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get([
                'student_subjects.id', 'user_id_no', 'first_name', 'middle_name', 'last_name', 'midterm_grade', 'final_grade',
                'course_name_abbreviation', 'year_level_id', 'section', 'enrolled_students.year_section_id as own_section_id',
                'year_section_subjects.id as class_id', 'year_section_subjects.year_section_id as class_section_id',
                'descriptive_title', 'subjects.type',
            ]);

        $records = $this->changes->records($students->pluck('id')->all());

        // By class. First those who can't be taken out of it, then those of other sections, who are on no list of its own section.
        $students = $students->sortBy(fn ($student) => [$student->descriptive_title, $student->class_id, $records[$student->id]['kept'] === []]);

        return response()->json($students->values()->map(fn ($student) => [
            'id' => $student->id,
            'user_id_no' => $student->user_id_no,
            'first_name' => $student->first_name,
            'middle_name' => $student->middle_name,
            'last_name' => $student->last_name,
            'section' => "{$student->course_name_abbreviation}-{$student->year_level_id}{$student->section}",
            'from_other_section' => $student->own_section_id !== $student->class_section_id,
            'class_id' => $student->class_id,
            'class' => $student->descriptive_title,
            'is_nstp' => $student->type === 'nstp',
            'midterm' => $student->midterm_grade,
            'final' => $student->final_grade,
            ...$records[$student->id],
        ]));
    }
}
