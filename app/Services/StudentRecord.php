<?php

namespace App\Services;

use App\Models\EnrolledStudent;
use App\Models\StudentAnswer;
use App\Models\StudentGrade;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A student's own enrollment record: every semester with its subjects and the
 * grades they may see. Shown on the website's Enrollment Record page and on
 * the mobile app's Grades page (GET /api/v1/grades).
 *
 * A grade comes with the record only once its period is deployed and the
 * student has evaluated the class's instructor. Summer classes, NSTP and the
 * first two school years have no evaluation. Grades the student can't see yet
 * are null here, so neither page ever receives them.
 */
class StudentRecord
{
    public const PASSED = 'passed';
    public const FAILED = 'failed';
    public const DROPPED = 'dropped';
    public const PENDING = 'pending';
    public const EVALUATION_REQUIRED = 'evaluation_required';

    /**
     * The student's semesters, newest first, each with its subjects. Empty
     * without any enrollment record.
     */
    public function of(User $student): array
    {
        $answers = StudentAnswer::where('student_id', '=', $student->id)
            ->select('student_id', 'student_subject_id')
            ->groupBy('student_id', 'student_subject_id')
            ->get();

        // Extract student_subject_ids into an array for easier checking
        $answeredSubjectIds = $answers->pluck('student_subject_id')->toArray();

        $record = EnrolledStudent::select(
            'enrolled_students.id',
            'year_level_name',
            'section',
            'semester_name',
            'start_year',
            'end_year'
        )
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->join('year_level', 'year_level.id', '=', 'year_section.year_level_id')
            ->join('school_years', 'school_years.id', '=', 'year_section.school_year_id')
            ->join('semesters', 'semesters.id', '=', 'school_years.semester_id')
            ->where('student_id', '=', $student->id)
            ->with([
                'Subjects' => function ($query) use ($answeredSubjectIds) {
                    $hasAnswers = !empty($answeredSubjectIds);
                    $idsString = $hasAnswers ? implode(',', array_map('intval', $answeredSubjectIds)) : '0';

                    $query->select([
                        'student_subjects.id',
                        'enrolled_students_id',
                        'user_information.first_name',
                        'user_information.last_name',
                        'user_information.middle_name',
                        'user_nstp_faculty_information.first_name as nstp_faculty_first_name',
                        'user_nstp_faculty_information.last_name as nstp_faculty_last_name',
                        'user_nstp_faculty_information.middle_name as nstp_faculty_middle_name',
                        'subject_code',
                        'descriptive_title',
                        'credit_units',

                        // MIDTERM GRADE (Kept exactly as you had it)
                        DB::raw("IF(
                                (student_subjects.id IN (" . $idsString . ") AND (grade_submissions.is_deployed = 1 OR grade_submissions.midterm_status = 'deployed'))
                                OR (year_section.school_year_id < 3)
                                OR (school_years.semester_id = 3)
                                OR (LOWER(subjects.type) = 'nstp' AND nstp_grade_submissions.midterm_status = 'deployed'),
                                midterm_grade,
                                NULL
                                ) as midterm_grade"),

                        // FINAL GRADE (Kept exactly as you had it)
                        DB::raw("IF(
                                (student_subjects.id IN (" . $idsString . ") AND (grade_submissions.is_deployed = 1 OR grade_submissions.final_status = 'deployed'))
                                OR (year_section.school_year_id < 3)
                                OR (school_years.semester_id = 3)
                                OR (LOWER(subjects.type) = 'nstp' AND nstp_grade_submissions.final_status = 'deployed'),
                                final_grade,
                                NULL
                                ) as final_grade"),

                        // NEW: Added a null 'grade' column so it matches the old record structure
                        DB::raw("NULL as grade"),

                        // The rating saved at deploy (shown below only when both grades are).
                        FinalRating::column('stored_final_rating'),

                        // EVALUATED STATUS
                        DB::raw("IF(
                                student_subjects.id IN (" . $idsString . ")
                                OR year_section.school_year_id < 3
                                OR school_years.semester_id = 3
                                OR LOWER(subjects.type) = 'nstp',
                                1,
                                0
                                ) as evaluated"),
                        'remarks',
                        'student_subjects.year_section_subjects_id',
                    ])
                        ->join('year_section_subjects', 'year_section_subjects.id', '=', 'student_subjects.year_section_subjects_id')
                        ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
                        ->join('school_years', 'school_years.id', '=', 'year_section.school_year_id')
                        ->join('semesters', 'semesters.id', '=', 'school_years.semester_id')
                        ->leftJoin('grade_submissions', 'year_section_subjects.id', '=', 'grade_submissions.year_section_subjects_id')
                        ->leftJoin('student_subject_nstp_schedule', 'student_subject_nstp_schedule.student_subject_id', '=', 'student_subjects.id')
                        ->leftJoin('nstp_section_schedules', 'nstp_section_schedules.id',   '=', 'student_subject_nstp_schedule.nstp_section_schedule_id')
                        ->leftJoin('nstp_sections', 'nstp_sections.id', '=', 'nstp_section_schedules.nstp_section_id')
                        ->leftJoin('nstp_grade_submissions', 'nstp_sections.id', '=', 'nstp_grade_submissions.nstp_section_id')
                        ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
                        ->leftJoin('users', 'users.id', '=', 'year_section_subjects.faculty_id')
                        ->leftJoin('user_information', 'users.id', '=', 'user_information.user_id')
                        ->leftJoin('users as user_nstp_faculty', 'user_nstp_faculty.id', '=', 'nstp_section_schedules.faculty_id')
                        ->leftJoin('user_information as user_nstp_faculty_information', 'user_nstp_faculty.id', '=', 'user_nstp_faculty_information.user_id');
                }
            ])
            ->orderBy('enrolled_students.id', 'DESC')
            ->get();

        // The official rating, only once both grades are visible to the student.
        $record->each(function ($enrollment) {
            $enrollment->Subjects->each(function ($subject) {
                $visible = $subject->midterm_grade !== null && $subject->final_grade !== null;
                $subject->final_rating = $visible ? FinalRating::of((object) [
                    'final_rating'  => $subject->stored_final_rating,
                    'midterm_grade' => $subject->midterm_grade,
                    'final_grade'   => $subject->final_grade,
                ]) : null;
                unset($subject->stored_final_rating);
            });
        });

        $semesterWeights = [
            'First' => 1,
            '1st' => 1,
            'Second' => 2,
            '2nd' => 2,
            'Summer' => 3,
        ];

        $oldData = StudentGrade::where('id_no', $student->user_id_no)
            ->select('student_grades.*', 'units as credit_units')
            ->get()
            ->sort(function ($a, $b) use ($semesterWeights) {
                // Compare school year (latest first)
                $yearA = (int) explode('-', $a->school_year)[0];
                $yearB = (int) explode('-', $b->school_year)[0];

                $yearComparison = $yearB <=> $yearA;

                if ($yearComparison === 0) {
                    $semA = $semesterWeights[$a->semester] ?? 99;
                    $semB = $semesterWeights[$b->semester] ?? 99;

                    // Latest semester first: Summer > Second > First
                    return $semB <=> $semA;
                }

                return $yearComparison;
            })
            ->values();

        // Group the old data by school year, semester, and year level
        $groupedOldData = $oldData->groupBy(function ($item) {
            return $item->school_year . '|' . $item->semester . '|' . $item->year_level;
        });

        $formattedOldData = [];

        // Loop through grouped data and format it
        foreach ($groupedOldData as $groupKey => $subjects) {
            $firstItem = $subjects->first();

            $years = explode('-', $firstItem->school_year);
            $startYear = isset($years[0]) ? (int)$years[0] : null;
            $endYear = isset($years[1]) ? (int)$years[1] : null;

            $formattedYearLevel = ucwords(strtolower($firstItem->year_level));
            if (!str_contains($formattedYearLevel, 'Year')) {
                $formattedYearLevel .= ' Year';
            }

            $formattedOldData[] = [
                'id' => 'old_' . $firstItem->id,
                'year_level_name' => $formattedYearLevel,
                'section' => 'N/A',
                'semester_name' => ucfirst(strtolower($firstItem->semester)),
                'start_year' => $startYear,
                'end_year' => $endYear,
                'subjects' => $subjects->map(function ($sub) use ($firstItem) {
                    return [
                        'id' => $sub->id,
                        'enrolled_students_id' => 'old_' . $firstItem->id,
                        'first_name' => null,
                        'last_name' => null,
                        'middle_name' => null,
                        'nstp_faculty_first_name' => null,
                        'nstp_faculty_last_name' => null,
                        'nstp_faculty_middle_name' => null,
                        'subject_code' => $sub->subject_code,
                        'descriptive_title' => $sub->subject,
                        'midterm_grade' => null, // Left null since old records don't have this
                        'final_grade' => null,   // Left null since old records don't have this
                        'grade' => $sub->grade,  // Added the grade specifically here
                        'evaluated' => 1,
                        'remarks' => null,
                        'year_section_subjects_id' => null,
                        'credit_units' => $sub->credit_units,
                    ];
                })->values()->toArray(),
            ];
        }

        // Merge the active records with the formatted old records
        $mergedRecords = array_merge($record->toArray(), $formattedOldData);

        return collect($mergedRecords)->sort(function ($a, $b) {
            $semesterWeights = [
                'First' => 1,
                '1st' => 1,
                'Second' => 2,
                '2nd' => 2,
                'Summer' => 3,
            ];

            // Descending School Year
            $yearComparison = strcmp(
                $b['start_year'] . '-' . $b['end_year'],
                $a['start_year'] . '-' . $a['end_year']
            );

            if ($yearComparison === 0) {
                $semA = $semesterWeights[ucfirst(strtolower($a['semester_name']))] ?? 4;
                $semB = $semesterWeights[ucfirst(strtolower($b['semester_name']))] ?? 4;

                // Descending Semester
                return $semB <=> $semA;
            }

            return $yearComparison;
        })->values()->toArray();
    }

    /** Where a subject from of() stands: one of the constants above. */
    public static function status(array $subject): string
    {
        if (! $subject['evaluated']) {
            return self::EVALUATION_REQUIRED;
        }

        // Records from before the SIS have one grade instead of a rating. A
        // zero in either period is a drop, even with the other one blank.
        $rating = $subject['grade']
            ?? $subject['final_rating']
            ?? FinalRating::compute($subject['midterm_grade'], $subject['final_grade']);

        return match (FinalRating::remark($rating === null ? null : (string) $rating)) {
            'PASSED' => self::PASSED,
            'FAILED' => self::FAILED,
            'DROPPED' => self::DROPPED,
            default => self::PENDING,
        };
    }
}
