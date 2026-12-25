<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\FacultyEvaluation;
use App\Services\StudentDashboard;
use App\Services\StudentRecord;
use App\Support\PersonName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A student's grades in the SIS mobile app: the website's own Enrollment
 * Record (App\Services\StudentRecord), so a grade the website still hides is
 * never sent here either.
 */
class GradeController extends Controller
{
    /** GET /api/v1/grades: semesters, newest first, each with its subjects. */
    public function index(Request $request, StudentRecord $records, FacultyEvaluation $evaluations): JsonResponse
    {
        abort_unless($request->attributes->get('app_role') === 'student', 403, 'Only students have grades here.');

        $user = $request->user();

        // The website asks for the student's personal details before it shows the record.
        if (! DB::table('user_information')->where('user_id', $user->id)->value('civil_status')) {
            return $this->answer(true, []);
        }

        $open = $evaluations->classes((int) $user->id)->where('submitted', false)->pluck('student_subject_id')->flip();

        return $this->answer(false, array_map(fn (array $semester) => [
            'id' => (string) $semester['id'],
            'semester' => $semester['semester_name'],
            'start_year' => (int) $semester['start_year'],
            'end_year' => (int) $semester['end_year'],
            'year_level' => $semester['year_level_name'],
            // Records from before the SIS have no section and one grade per subject.
            'section' => $semester['section'] === 'N/A' ? null : $semester['section'],
            'old' => str_starts_with((string) $semester['id'], 'old_'),
            'subjects' => array_map(fn (array $subject) => $this->subject($subject, $open->has($subject['id'])), $semester['subjects']),
        ], $records->of($user)));
    }

    /**
     * GET /api/v1/grades/new: how many midterm and final grades were released
     * lately, for Home; the website's dashboard shows the same ones. The grades
     * themselves come only from index().
     */
    public function recent(Request $request, StudentDashboard $dashboard): JsonResponse
    {
        abort_unless($request->attributes->get('app_role') === 'student', 403, 'Only students have grades here.');

        ['grades' => $grades, 'evaluation_open' => $open] = $dashboard->newGrades((int) $request->user()->id);
        [$shown, $hidden] = collect($grades)->partition('visible');

        return response()->json([
            'midterm' => collect($grades)->where('period', 'midterm')->count(),
            'final' => collect($grades)->where('period', 'final')->count(),
            'visible' => $shown->count(),
            // A class's midterm and final wait on the same instructor.
            'to_evaluate' => $hidden->pluck('class.key')->unique()->count(),
            'evaluation_open' => $open,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function answer(bool $needsDetails, array $semesters): JsonResponse
    {
        return response()->json(['needs_details' => $needsDetails, 'semesters' => $semesters])
            ->header('Cache-Control', 'private, no-store');
    }

    /** Grades have one decimal ("1.5"); "0.0" is a drop. */
    private function subject(array $subject, bool $canEvaluate): array
    {
        $grade = fn ($value) => $value === null || $value === '' ? null : number_format((float) $value, 1, '.', '');
        $status = StudentRecord::status($subject);

        return [
            'id' => (int) $subject['id'],
            'subject_code' => $subject['subject_code'],
            'title' => $subject['descriptive_title'],
            'units' => $subject['credit_units'] === null ? null : (int) $subject['credit_units'],
            'instructor' => PersonName::display($subject['first_name'], $subject['middle_name'], $subject['last_name'])
                ?? PersonName::display($subject['nstp_faculty_first_name'], $subject['nstp_faculty_middle_name'], $subject['nstp_faculty_last_name']),
            'midterm' => $grade($subject['midterm_grade']),
            'final' => $grade($subject['final_grade']),
            'rating' => $grade($subject['grade'] ?? $subject['final_rating'] ?? null),
            'status' => $status,
            // Its instructor can be evaluated now (/evaluation/{id}), which shows the grade.
            'can_evaluate' => $status === StudentRecord::EVALUATION_REQUIRED && $canEvaluate,
        ];
    }
}
