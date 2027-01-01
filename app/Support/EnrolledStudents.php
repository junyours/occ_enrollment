<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Who the enrolled students are and the section they are enrolled in, for the lists of the enrollment pages. */
class EnrolledStudents
{
    /** By program, year level, section and last name. Add where() to it: "enrolled", "own" (their section) and "course". */
    public static function query(): Builder
    {
        return DB::table('enrolled_students as enrolled')
            ->join('users', 'users.id', '=', 'enrolled.student_id')
            ->join('year_section as own', 'own.id', '=', 'enrolled.year_section_id')
            ->join('year_level', 'year_level.id', '=', 'own.year_level_id')
            ->join('course', 'course.id', '=', 'own.course_id')
            ->leftJoin('user_information as info', fn ($join) => $join->on('info.user_id', '=', 'enrolled.student_id')
                // The latest profile, so old rows don't repeat a student.
                ->whereRaw('info.id = (select max(latest.id) from user_information as latest where latest.user_id = enrolled.student_id)'))
            ->orderBy('course_name_abbreviation')
            ->orderBy('own.year_level_id')
            ->orderBy('own.section')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->select([
                'enrolled.id', 'enrolled.student_id', 'user_id_no', 'first_name', 'middle_name', 'last_name', 'enrolled.year_section_id',
                'own.course_id', 'course_name_abbreviation', 'own.year_level_id', 'year_level_name', 'own.section', 'own.school_year_id',
            ]);
    }

    /** What every list shows of one of those rows. */
    public static function describe(object $student): array
    {
        return [
            'id' => $student->id,
            'student_id' => $student->student_id,
            'user_id_no' => $student->user_id_no,
            'first_name' => $student->first_name,
            'middle_name' => $student->middle_name,
            'last_name' => $student->last_name,
            'program' => $student->course_name_abbreviation,
            'section' => "{$student->course_name_abbreviation}-{$student->year_level_id}{$student->section}",
            'subjects_url' => StudentSubjectsPage::url($student),
        ];
    }
}
