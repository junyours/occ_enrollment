<?php

namespace App\Support;

/** The page with all the subjects of a student, where one can be added or removed. */
class StudentSubjectsPage
{
    /** From a row with the student's user_id_no and the course_id, year_level_name, section and school_year_id they are enrolled in. */
    public static function url(object $student): string
    {
        return route('enrollment.view.student.subjects', [
            'id' => md5($student->course_id),
            'yearlevel' => str_replace(' ', '-', $student->year_level_name),
            // By alphabet, as Laravel gives the address back to Inertia. If they differ, a new tab
            // starts with two history entries, and its Back button leads to the same page.
            'id-no' => $student->user_id_no,
            'section' => $student->section,
            'semester' => $student->school_year_id,
        ], absolute: false);
    }
}
