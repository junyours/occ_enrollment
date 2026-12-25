<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\EvaluationFeedback;
use App\Models\StudentAnswer;
use App\Models\StudentDraft;
use App\Services\FacultyEvaluation;
use App\Support\PersonName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The faculty evaluation in the SIS mobile app: the instructors a student can
 * evaluate now, the questions, a draft that saves while they answer, and the
 * submission. Drafts are the website's, so an evaluation started on one can
 * be finished on the other. {studentSubjectId} is the student's own class in
 * the evaluation that is open now; anything else is a 404.
 */
class EvaluationController extends Controller
{
    private const MAX_COMMENT = 10000;

    public function __construct(private FacultyEvaluation $evaluations) {}

    /** GET /api/v1/evaluation: null and no instructors when none is open. */
    public function index(Request $request): JsonResponse
    {
        $studentId = $this->studentId($request);
        $classes = $this->evaluations->classes($studentId);
        $first = $classes->first();

        // One evaluation is open at a time, so its questions are the same for every class.
        $questions = $first ? $this->evaluations->questions((int) $first->evaluation_id) : collect();
        $drafts = StudentDraft::where('student_id', $studentId)
            ->whereIn('student_subject_id', $classes->pluck('student_subject_id'))
            ->when($first, fn ($query) => $query->where('evaluation_id', $first->evaluation_id))
            ->get()->keyBy('student_subject_id');

        return $this->answer([
            'evaluation' => $first ? [
                'semester' => $first->semester_name,
                'start_year' => (int) $first->start_year,
                'end_year' => (int) $first->end_year,
                'end_date' => substr((string) $first->end_date, 0, 10),
                'questions' => $questions->count(),
            ] : null,
            'classes' => $classes->map(fn (object $class) => [
                ...self::ref($class),
                'submitted' => $class->submitted,
                'answered' => $class->submitted
                    ? $questions->count()
                    : count($this->evaluations->ratings($drafts->get($class->student_subject_id)?->answers ?? [], $questions)),
            ])->all(),
        ]);
    }

    /** GET /api/v1/evaluation/{studentSubjectId}: the questions, with the draft or what was submitted. */
    public function show(Request $request, int $studentSubjectId): JsonResponse
    {
        $class = $this->find($request, $studentSubjectId);

        return $this->page($class, $this->studentId($request));
    }

    /** PUT /api/v1/evaluation/{studentSubjectId}/draft */
    public function saveDraft(Request $request, int $studentSubjectId): JsonResponse
    {
        [$class, $questions, $input] = $this->input($request, $studentSubjectId);

        StudentDraft::updateOrCreate([
            'student_id' => $this->studentId($request),
            'evaluation_id' => $class->evaluation_id,
            'student_subject_id' => $class->student_subject_id,
        ], [
            'answers' => $this->evaluations->ratings($input['answers'] ?? [], $questions),
            'strengths' => $input['strengths'] ?? null,
            'weaknesses' => $input['weaknesses'] ?? null,
            'anonymous' => true,
        ]);

        return $this->answer(['saved' => true]);
    }

    /** POST /api/v1/evaluation/{studentSubjectId}/submit: every question and both comments. Final. */
    public function submit(Request $request, int $studentSubjectId): JsonResponse
    {
        [$class, $questions, $input] = $this->input($request, $studentSubjectId);
        $answers = $this->evaluations->ratings($input['answers'] ?? [], $questions);

        $errors = [];
        if ($questions->isEmpty() || count($answers) < $questions->count()) {
            $errors['answers'] = 'Answer every question before you submit.';
        }
        foreach (['strengths', 'weaknesses'] as $comment) {
            if (FacultyEvaluation::wordCount($input[$comment] ?? null) < FacultyEvaluation::MIN_WORDS) {
                $errors[$comment] = 'Write at least '.FacultyEvaluation::MIN_WORDS.' words.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $studentId = $this->studentId($request);
        $stored = $this->evaluations->store(
            $studentId, (int) $class->evaluation_id, (int) $class->student_subject_id,
            $answers, $input['strengths'], $input['weaknesses'],
        );
        if (! $stored) {
            return self::alreadySubmitted();
        }

        $class->submitted = true;

        return $this->page($class, $studentId);
    }

    private function page(object $class, int $studentId): JsonResponse
    {
        $questions = $this->evaluations->questions((int) $class->evaluation_id);
        $of = ['student_id' => $studentId, 'student_subject_id' => $class->student_subject_id];

        if ($class->submitted) {
            $comments = EvaluationFeedback::where($of)->where('evaluation_session_id', $class->evaluation_id)->first();
            $answers = StudentAnswer::where($of)->whereIn('evaluation_question_id', $questions->pluck('id'))
                ->pluck('rating', 'evaluation_question_id')->all();
        } else {
            $comments = StudentDraft::where($of)->where('evaluation_id', $class->evaluation_id)->first();
            $answers = $comments?->answers ?? [];
        }

        return $this->answer([
            ...self::ref($class),
            'submitted' => $class->submitted,
            'min_words' => FacultyEvaluation::MIN_WORDS,
            'criteria' => $questions->groupBy('criteria_id')->map(fn (Collection $group, $id) => [
                'id' => (int) $id,
                'title' => $group->first()->criteria_title,
                'questions' => $group->map(fn (object $question) => ['id' => (int) $question->id, 'text' => $question->question_text])->values()->all(),
            ])->values()->all(),
            // Ratings by question id. An object even when empty.
            'answers' => (object) $this->evaluations->ratings($answers, $questions),
            'strengths' => (string) $comments?->strengths,
            'weaknesses' => (string) $comments?->weaknesses,
        ]);
    }

    /** @return array{0: object, 1: Collection, 2: array} the class, its questions, and the checked input */
    private function input(Request $request, int $studentSubjectId): array
    {
        $class = $this->find($request, $studentSubjectId);
        if ($class->submitted) {
            abort(self::alreadySubmitted());
        }

        $input = $request->validate([
            'answers' => 'nullable|array',
            'strengths' => 'nullable|string|max:'.self::MAX_COMMENT,
            'weaknesses' => 'nullable|string|max:'.self::MAX_COMMENT,
        ]);

        return [$class, $this->evaluations->questions((int) $class->evaluation_id), $input];
    }

    private function find(Request $request, int $studentSubjectId): object
    {
        $class = $this->evaluations->classes($this->studentId($request))->firstWhere('student_subject_id', $studentSubjectId);
        abort_unless($class, 404, "This evaluation isn't open.");

        return $class;
    }

    private static function ref(object $class): array
    {
        return [
            'id' => (int) $class->student_subject_id,
            'instructor' => PersonName::display($class->first_name, $class->middle_name, $class->last_name) ?? 'Instructor',
            'subject_code' => $class->subject_code,
            'title' => $class->descriptive_title,
        ];
    }

    private static function alreadySubmitted(): JsonResponse
    {
        return response()->json(['message' => 'You have already submitted this evaluation.', 'code' => 'ALREADY_SUBMITTED'], 409);
    }

    private function studentId(Request $request): int
    {
        abort_unless($request->attributes->get('app_role') === 'student', 403, 'Only students evaluate their instructors.');

        return (int) $request->user()->id;
    }

    private function answer(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }
}
