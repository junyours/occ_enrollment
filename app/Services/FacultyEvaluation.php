<?php

namespace App\Services;

use App\Models\EvaluationFeedback;
use App\Models\StudentAnswer;
use App\Models\StudentDraft;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The faculty evaluation from a student's side: the classes whose instructor
 * they can evaluate now, the questions, their draft and their submission.
 * The website's evaluation pages (Guidance\StudentController) and the mobile
 * app (/api/v1/evaluation) make the same checks here: open(), then missing(),
 * then store().
 *
 * A grade shows on the student's record only once its class's instructor is
 * evaluated (see StudentRecord).
 */
class FacultyEvaluation
{
    /** The fewest words in each comment, as on the website's form. */
    public const MIN_WORDS = 10;

    public function __construct(private FeedbackAnalyzerService $analyzer) {}

    /**
     * The student's classes in the evaluation that is open now, one per class
     * with an instructor. Empty when none is open.
     *
     * @return Collection<int, object> each with student_subject_id, evaluation_id,
     *                                 the instructor's and the subject's names, the
     *                                 semester, the dates, and submitted
     */
    public function classes(int $studentId): Collection
    {
        return DB::table('student_subjects as ss')
            ->join('enrolled_students as es', 'es.id', '=', 'ss.enrolled_students_id')
            ->join('year_section_subjects as yss', 'yss.id', '=', 'ss.year_section_subjects_id')
            ->join('subjects as s', 's.id', '=', 'yss.subject_id')
            ->join('year_section as ys', 'ys.id', '=', 'es.year_section_id')
            ->join('school_years as sy', 'sy.id', '=', 'ys.school_year_id')
            ->join('semesters as sem', 'sem.id', '=', 'sy.semester_id')
            ->join('faculty as fac', 'fac.faculty_id', '=', 'yss.faculty_id')
            ->join('user_information as ui', 'ui.user_id', '=', 'yss.faculty_id')
            ->join('evaluation as e', 'e.school_year_id', '=', 'sy.id')
            ->where('e.status', 'active')
            ->whereNull('e.deleted_at')
            ->where('es.student_id', $studentId)
            ->orderBy('ss.id')
            ->select([
                'ss.id as student_subject_id',
                'e.id as evaluation_id',
                'e.start_date',
                'e.end_date',
                'ui.first_name',
                'ui.middle_name',
                'ui.last_name',
                's.subject_code',
                's.descriptive_title',
                'sem.semester_name',
                'sy.start_year',
                'sy.end_year',
            ])
            ->selectRaw('EXISTS (SELECT 1 FROM evaluation_feedback f WHERE f.evaluation_session_id = e.id
                AND f.student_subject_id = ss.id AND f.student_id = es.student_id) as submitted')
            ->get()
            // Someone listed twice as faculty would repeat the class.
            ->unique('student_subject_id')
            ->values()
            ->map(function (object $class) {
                $class->submitted = (bool) $class->submitted;

                return $class;
            });
    }

    /** The student's own class in the evaluation that is open now. Null for anything else. */
    public function open(int $studentId, int $studentSubjectId): ?object
    {
        return $this->classes($studentId)->firstWhere('student_subject_id', $studentSubjectId);
    }

    /** An evaluation's questions, in the order they're asked. */
    public function questions(int $evaluationId): Collection
    {
        return DB::table('evaluation_questions')
            ->where('evaluation_session_id', $evaluationId)
            ->orderBy('criteria_position')
            ->orderBy('question_position')
            ->orderBy('id')
            ->get(['id', 'question_text', 'criteria_id', 'criteria_title']);
    }

    /** The ratings (1 to 5) in $input that are for these questions, by question id. */
    public function ratings(array $input, Collection $questions): array
    {
        $ratings = [];

        foreach ($questions as $question) {
            $rating = filter_var($input[$question->id] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);

            if ($rating !== false) {
                $ratings[(int) $question->id] = $rating;
            }
        }

        return $ratings;
    }

    /**
     * What an evaluation still needs before it can be submitted, by field.
     *
     * @param  array<int, int>  $answers  from ratings()
     * @return array<string, string>
     */
    public function missing(Collection $questions, array $answers, ?string $strengths, ?string $weaknesses): array
    {
        $missing = [];

        if ($questions->isEmpty() || count($answers) < $questions->count()) {
            $missing['answers'] = 'Answer every question before you submit.';
        }
        foreach (['strengths' => $strengths, 'weaknesses' => $weaknesses] as $field => $comment) {
            if (self::wordCount($comment) < self::MIN_WORDS) {
                $missing[$field] = 'Write at least '.self::MIN_WORDS.' words.';
            }
        }

        return $missing;
    }

    public static function wordCount(?string $text): int
    {
        return count(preg_split('/\s+/u', (string) $text, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /**
     * Saves a student's evaluation of one class's instructor and deletes the
     * draft. The caller has already checked it (open() and missing()). False when it was
     * submitted before: an evaluation is final.
     *
     * @param  array<int, int>  $answers  ratings by evaluation_questions id
     */
    public function store(int $studentId, int $evaluationId, int $studentSubjectId, array $answers, string $strengths, string $weaknesses): bool
    {
        $of = ['student_id' => $studentId, 'student_subject_id' => $studentSubjectId];

        $stored = DB::transaction(function () use ($of, $evaluationId, $answers, $strengths, $weaknesses) {
            // Sent twice at the same moment: the second waits here, then finds the first.
            DB::table('student_subjects')->where('id', $of['student_subject_id'])->lockForUpdate()->first(['id']);

            if (EvaluationFeedback::where($of)->where('evaluation_session_id', $evaluationId)->exists()) {
                return false;
            }

            foreach ($answers as $questionId => $rating) {
                StudentAnswer::create([...$of, 'evaluation_question_id' => $questionId, 'rating' => $rating, 'anonymous' => 1]);
            }

            $this->analyzer->analyze(EvaluationFeedback::create([
                ...$of,
                'evaluation_session_id' => $evaluationId,
                'strengths' => $strengths,
                'weaknesses' => $weaknesses,
                'anonymous' => 1,
            ]));

            return true;
        });

        StudentDraft::where($of)->where('evaluation_id', $evaluationId)->delete();

        return $stored;
    }
}
