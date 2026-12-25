<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\FindsAppClass;
use App\Http\Controllers\ClassworkController as WebClasswork;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ClassworkDrive;
use App\Services\OAuth\ClassDirectory;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Classwork in the SIS mobile app: a class's assignments and materials, one
 * of them in full, a student's assignments across their classes (the Tasks
 * tab), opening attached files, a student's own work: answers, links and
 * files saved as a draft, then turned in; and a teacher checking it: who
 * turned in, what they turned in, a score and feedback.
 *
 * Everything goes through the website's own ClassworkController, so the app
 * shows and enforces what the website does: students see published work
 * only, and their own status and score; teachers see every item and how many
 * turned it in. Turned-in work is final, as on the website.
 */
class ClassworkController extends Controller
{
    use FindsAppClass;

    /** GET /api/v1/classes/{classId}/classwork: topics, then assignments and materials, newest first. */
    public function index(Request $request, ClassDirectory $directory, string $classId): JsonResponse
    {
        $id = $this->regularClassId($request, $directory, $classId);
        $teacher = $this->isTeacher($request);

        return response()->json([
            'topics' => DB::table('classwork_topics')->where('year_section_subject_id', $id)
                ->orderBy('sort_order')->orderBy('id')->get(['id', 'name'])
                ->map(fn ($topic) => ['id' => (int) $topic->id, 'name' => $topic->name])->all(),
            'items' => $this->items($request, $id, $teacher),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** GET /api/v1/classes/{classId}/classwork/{kind}/{itemId}: one assignment or material in full. */
    public function show(Request $request, ClassDirectory $directory, string $classId, string $kind, int $itemId): JsonResponse
    {
        $id = $this->regularClassId($request, $directory, $classId);
        $teacher = $this->isTeacher($request);
        $web = app(WebClasswork::class);

        // The website's list, so the item reads the same as in the list (and is visible to this person).
        $raw = collect($web->index($request, $id, $kind)->getData(true)['items'])->firstWhere('id', $itemId);
        abort_unless($raw && ($teacher || ($raw['published'] && empty($raw['archived_at']))), 404, 'This classwork is no longer here.');

        $item = $kind === 'assignments' ? self::assignment($raw, $teacher) : self::material($raw);
        $item['body'] = self::body($raw[$kind === 'assignments' ? 'instructions' : 'description'] ?? null, $raw['body_format'] ?? 'text');
        $item['attachments'] = $web->files($request, $id, $kind, $itemId)->getData(true);
        $item['attachments'] = array_map(fn (array $file) => self::file($file), $item['attachments']);

        if ($kind === 'assignments') {
            // Its linked materials that this person can open.
            $materials = collect($web->index($request, $id, 'materials')->getData(true)['items'])
                ->filter(fn (array $m) => in_array($m['id'], $raw['material_ids'] ?? [], true))
                ->filter(fn (array $m) => $teacher || empty($m['archived_at']));
            $item['materials'] = $materials->map(fn (array $m) => ['id' => (int) $m['id'], 'title' => $m['title']])->values()->all();
            $settings = $raw['submission_settings'];
            $types = $settings['files']['types'];
            $item['submission'] = [
                'type' => $settings['type'],
                'file_types' => $types,
                'extensions' => $settings['files']['extensions'],
                // The website's own limits. Null: any file type.
                'allowed_extensions' => match ($types) {
                    'any' => null,
                    'custom' => $settings['files']['extensions'],
                    default => WebClasswork::FILE_PRESETS[$types] ?? null,
                },
                'max_files' => WebClasswork::SUBMISSION_MAX_FILES,
                'max_file_mb' => WebClasswork::MAX_UPLOAD_MB,
                'link_domain' => $settings['links']['domain'],
                'max_links' => $settings['links']['max_links'],
                'questions' => array_map(fn (array $q) => [
                    'id' => (int) $q['id'], 'type' => $q['type'], 'prompt' => $q['prompt'], 'required' => (bool) $q['required'],
                    'max_length' => $q['type'] === 'short_answer' ? WebClasswork::SHORT_ANSWER_MAX : null,
                ], $raw['questions'] ?? []),
            ];
        }

        return response()->json([
            'item' => $item,
            'mine' => $kind === 'assignments' && ! $teacher ? $this->mine($request, $id, $itemId, $item) : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * GET /api/v1/tasks: a student's assignments across this semester's
     * classes, each with its class, for the Tasks tab. The app sorts them
     * into missing, due soon and done.
     */
    public function tasks(Request $request, ClassDirectory $directory): JsonResponse
    {
        abort_unless($request->attributes->get('app_role') === 'student', 404, 'Tasks are for students.');

        $classes = collect($directory->classesOf($request->user()) ?? [])
            ->filter(fn (array $class) => $class['role'] === 'student' && $class['kind'] === 'class');
        $ids = DB::table('year_section_subjects')->whereIn('public_id', $classes->pluck('id'))->pluck('id', 'public_id');

        $items = [];
        foreach ($classes as $class) {
            $id = (int) ($ids[$class['id']] ?? 0);
            if (! $id) {
                continue;
            }
            $assignments = app(WebClasswork::class)->index($request, $id, 'assignments')->getData(true)['items'];
            foreach ($assignments as $raw) {
                $items[] = self::assignment($raw, false) + [
                    'class' => ['id' => $class['id'], 'subject_code' => $class['subject_code'], 'title' => $class['title']],
                ];
            }
        }

        return response()->json(['items' => $items])->header('Cache-Control', 'private, no-store');
    }

    /**
     * GET /api/v1/classes/{classId}/files/{fileId}/link: a link to open one
     * attached file, good for five minutes. The phone's browser opens it, so
     * it can't send the app's token: the link carries a signature instead.
     */
    public function fileLink(Request $request, ClassDirectory $directory, string $classId, int $fileId): JsonResponse
    {
        $id = $this->regularClassId($request, $directory, $classId);
        $file = DB::table('classwork_files')->find($fileId);
        abort_unless($file, 404, 'This file is no longer here.');

        // The website's own check: this person may list the files of the file's owner.
        [$kind, $ownerId] = self::ownerOf($file);
        $listed = collect(app(WebClasswork::class)->files($request, $id, $kind, $ownerId)->getData(true))->pluck('id');
        abort_unless($listed->contains($fileId), 404, 'This file is no longer here.');

        $expires = now()->addMinutes(5);
        $path = URL::temporarySignedRoute(
            'api.v1.files.open',
            $expires,
            ['fileId' => $fileId, 'class' => $id, 'user' => $request->user()->id, 'preview' => 1],
            absolute: false,
        );

        return response()->json(['path' => $path, 'expires_at' => $expires->toIso8601String()])
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * GET /api/v1/files/{fileId}?…&signature=…: the file itself, for a link
     * from fileLink. The website's download runs as the person the link was
     * made for, so it checks again that they may still open it.
     */
    public function openFile(Request $request, ClassworkDrive $drive, int $fileId)
    {
        $user = User::find((int) $request->query('user'));
        abort_unless($user, 404);
        $request->setUserResolver(fn () => $user);

        return app(WebClasswork::class)->download($request, $drive, (int) $request->query('class'), $fileId);
    }

    /**
     * POST /api/v1/classes/{classId}/classwork/assignments/{itemId}/draft:
     * saves a student's answers ({question id: text}) or links before they
     * turn the work in, starting the draft if there is none. Answers with the
     * assignment's page, as GET …/classwork/assignments/{itemId} does.
     */
    public function saveDraft(Request $request, ClassDirectory $directory, string $classId, int $itemId): JsonResponse
    {
        $id = $this->studentClassId($request, $directory, $classId);
        app(WebClasswork::class)->draft($request, $id, $itemId);

        return $this->show($request, $directory, $classId, 'assignments', $itemId);
    }

    /**
     * POST …/assignments/{itemId}/files: adds one file (the "file" field) to
     * a student's work, of the types and sizes the website allows. Starts the
     * draft first when the student hasn't typed anything yet, as the website
     * does.
     */
    public function addFile(Request $request, ClassDirectory $directory, ClassworkDrive $drive, string $classId, int $itemId): JsonResponse
    {
        $id = $this->studentClassId($request, $directory, $classId);
        $web = app(WebClasswork::class);
        $request->validate(['file' => ['required', 'file']], ['file.required' => 'Choose a file to add.']);

        $submission = $web->draft($request, $id, $itemId)->getData(true);
        self::drive(fn () => $web->upload($request, $drive, $id, 'submissions', (int) $submission['id']));

        return $this->show($request, $directory, $classId, 'assignments', $itemId);
    }

    /** DELETE …/assignments/{itemId}/files/{fileId}: takes a file off a student's work before it is turned in. */
    public function removeFile(Request $request, ClassDirectory $directory, ClassworkDrive $drive, string $classId, int $itemId, int $fileId): JsonResponse
    {
        $id = $this->studentClassId($request, $directory, $classId);

        // Only files of work on this assignment: the website then checks it is
        // this student's own and not turned in yet.
        $submissionId = DB::table('classwork_files')->where('id', $fileId)->value('submission_id');
        abort_unless(
            $submissionId && DB::table('class_submissions')->where('id', $submissionId)->where('assignment_id', $itemId)->exists(),
            404,
            'This file is no longer here.',
        );
        app(WebClasswork::class)->deleteFile($request, $drive, $id, $fileId);

        return $this->show($request, $directory, $classId, 'assignments', $itemId);
    }

    /**
     * POST …/assignments/{itemId}/turn-in: turns the work in, with the
     * answers or links sent (they win over the draft). The website checks it
     * is complete, and it is final afterwards.
     */
    public function turnIn(Request $request, ClassDirectory $directory, string $classId, int $itemId): JsonResponse
    {
        $id = $this->studentClassId($request, $directory, $classId);
        app(WebClasswork::class)->submit($request, $id, $itemId);

        return $this->show($request, $directory, $classId, 'assignments', $itemId);
    }

    /**
     * GET …/assignments/{itemId}/student-work: every student in the class and
     * where their work stands, for the teacher. Work not turned in yet stays
     * private to the student, as on the website.
     */
    public function studentWork(Request $request, ClassDirectory $directory, string $classId, int $itemId): JsonResponse
    {
        $id = $this->teacherClassId($request, $directory, $classId);
        [$assignment, $students] = $this->turnedIn($request, $id, $itemId);

        return response()->json([
            'assignment' => ['id' => $itemId, 'title' => $assignment->title, 'points' => $assignment->points, 'due_at' => $assignment->due_at],
            'students' => array_map(fn (array $row) => self::studentStanding($row, $assignment->due_at), $students),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** GET …/assignments/{itemId}/student-work/{submissionId}: what one student turned in, with its score and feedback. */
    public function oneStudentsWork(Request $request, ClassDirectory $directory, string $classId, int $itemId, int $submissionId): JsonResponse
    {
        $id = $this->teacherClassId($request, $directory, $classId);
        [$assignment, $students] = $this->turnedIn($request, $id, $itemId);
        $row = collect($students)->firstWhere('submission_id', $submissionId);
        abort_unless($row, 404, 'This work is no longer here.');

        $saved = collect($row['answers']);
        $answers = DB::table('class_assignment_questions')->where('assignment_id', $itemId)->whereNull('deleted_at')
            ->orderBy('position')->orderBy('id')->get(['id as question_id', 'prompt'])
            ->map(fn ($question) => [
                'question_id' => (int) $question->question_id,
                'prompt' => $question->prompt,
                'answer' => $saved->firstWhere('question_id', (int) $question->question_id)['answer'] ?? null,
                'removed' => false,
            ])
            // Questions the teacher removed after this was turned in: only what was answered.
            ->concat($saved->where('removed', true)->filter(fn (array $answer) => filled($answer['answer']))
                ->map(fn (array $answer) => ['question_id' => $answer['question_id'], 'prompt' => $answer['prompt'], 'answer' => $answer['answer'], 'removed' => true]))
            ->map(fn (array $answer) => [...$answer, 'answer' => filled($answer['answer']) ? trim($answer['answer']) : null]);

        return response()->json([
            'student' => self::studentStanding($row, $assignment->due_at),
            'points' => $assignment->points,
            'feedback' => self::feedback($row['feedback']),
            'files' => array_map(fn (array $file) => self::file($file), app(WebClasswork::class)->files($request, $id, 'submissions', $submissionId)->getData(true)),
            'links' => array_values($row['links'] ?? []),
            'answers' => $answers->values()->all(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * PUT …/assignments/{itemId}/student-work/{submissionId}: saves the score
     * (null: not graded yet) and the feedback, as the website does. `before`
     * is what the app showed: when the score or feedback has changed since,
     * on the website say, nothing is saved and the answer is a 409. Sending the
     * same again (its answer got lost on the way) is fine.
     */
    public function scoreWork(Request $request, ClassDirectory $directory, string $classId, int $itemId, int $submissionId): JsonResponse
    {
        $id = $this->teacherClassId($request, $directory, $classId);
        $request->validate(['before' => ['nullable', 'array'], 'before.score' => ['nullable', 'integer'], 'before.feedback' => ['nullable', 'string']]);
        [$assignment, $students] = $this->turnedIn($request, $id, $itemId);
        abort_unless(collect($students)->contains('submission_id', $submissionId), 404, 'This work is no longer here.');

        DB::transaction(function () use ($request, $id, $itemId, $submissionId, $assignment) {
            // The lock the website takes for every score, so nothing changes between the check and the save.
            DB::table('assessments')->where('id', $assignment->assessment_id)->lockForUpdate()->first();
            if ($request->filled('before')) {
                self::refuseIfChanged($request->input('before'), $request->only('score', 'feedback'), $submissionId, $assignment);
            }
            app(WebClasswork::class)->grade($request, $id, $itemId, $submissionId);
        });

        return $this->oneStudentsWork($request, $directory, $classId, $itemId, $submissionId);
    }

    /**
     * @param  array{score?: ?int, feedback?: ?string}  $before  what the app showed
     * @param  array{score?: ?int, feedback?: ?string}  $new  what it sends
     */
    private static function refuseIfChanged(array $before, array $new, int $submissionId, object $assignment): void
    {
        $submission = DB::table('class_submissions')->find($submissionId);
        $score = DB::table('assessment_scores')->where('assessment_id', $assignment->assessment_id)
            ->where('student_subject_id', $submission->student_subject_id)->whereNull('deleted_at')->value('score');

        $sameScore = fn (array $work) => ($score === null ? null : (int) $score) === (is_numeric($work['score'] ?? null) ? (int) $work['score'] : null);
        $isSaved = fn (array $work) => $sameScore($work) && self::feedback($submission->feedback) === self::feedback(is_string($work['feedback'] ?? null) ? $work['feedback'] : null);
        if ($isSaved($before) || $isSaved($new)) {
            return;
        }

        throw new HttpResponseException(response()->json([
            'code' => 'WORK_CHANGED',
            'message' => match (true) {
                $sameScore($before) => 'The feedback was changed somewhere else after you opened this.',
                $score === null => 'The score was removed somewhere else after you opened this.',
                default => 'This was graded somewhere else after you opened it. The score there is '.(int) $score." of {$assignment->points}.",
            },
        ], 409));
    }

    /**
     * The assignment with its points, and the website's list of the class's
     * students with what they turned in.
     *
     * @return array{0: object, 1: list<array<string, mixed>>}
     */
    private function turnedIn(Request $request, int $id, int $itemId): array
    {
        $students = app(WebClasswork::class)->submissions($request, $id, $itemId)->getData(true);
        $assignment = DB::table('class_assignments')->join('assessments', 'assessments.id', '=', 'class_assignments.assessment_id')
            ->where('class_assignments.id', $itemId)
            ->first(['class_assignments.title', 'assessments.name', 'class_assignments.assessment_id', 'assessments.max_score', 'class_assignments.due_at']);
        abort_unless($assignment, 404, 'This classwork is no longer here.');
        $assignment->title = $assignment->title ?: $assignment->name;
        $assignment->points = (int) $assignment->max_score;
        $assignment->due_at = self::utc($assignment->due_at);

        return [$assignment, $students];
    }

    /** A student on the teacher's list: scored once turned in, waiting for a score, or not turned in. */
    private static function studentStanding(array $row, ?string $dueAt): array
    {
        $submittedAt = self::utc($row['submitted_at']);
        $score = $row['score'] === null ? null : (int) $row['score'];

        return [
            'student_subject_id' => (int) $row['student_subject_id'],
            'id_number' => $row['user_id_no'],
            'first_name' => $row['first_name'],
            'last_name' => $row['last_name'],
            'status' => match (true) {
                $submittedAt === null => 'not_turned_in',
                $score === null => 'to_grade',
                default => 'graded',
            },
            'submission_id' => $row['submission_id'] === null ? null : (int) $row['submission_id'],
            'submitted_at' => $submittedAt,
            'late' => self::late($submittedAt, $dueAt),
            'score' => $score,
        ];
    }

    /** The class, for checking student work: students see only their own. */
    private function teacherClassId(Request $request, ClassDirectory $directory, string $classId): int
    {
        abort_unless($this->isTeacher($request), 404, "Only the class's teacher checks its work.");

        return $this->regularClassId($request, $directory, $classId);
    }

    /** The class, for a student's own work: teachers don't turn work in. */
    private function studentClassId(Request $request, ClassDirectory $directory, string $classId): int
    {
        abort_unless($request->attributes->get('app_role') === 'student', 404, 'Only students turn in work.');

        return $this->regularClassId($request, $directory, $classId);
    }

    /**
     * Google Drive calls. The website answers 503 when Drive fails; the app
     * gets a code with it, so it shows this message rather than a general
     * "the SIS had a problem".
     */
    private static function drive(Closure $work): mixed
    {
        try {
            return $work();
        } catch (HttpException $error) {
            if ($error->getStatusCode() !== 503) {
                throw $error;
            }

            throw new HttpResponseException(response()->json([
                'message' => "Google Drive isn't answering, so the file wasn't added. Try again in a moment.",
                'code' => 'DRIVE_UNAVAILABLE',
            ], 503));
        }
    }

    /** The class's items, in the app's shape: assignments and materials together, newest first. */
    private function items(Request $request, int $id, bool $teacher): array
    {
        $web = app(WebClasswork::class);
        $files = DB::table('classwork_files')
            ->where(fn ($q) => $q->whereIn('assignment_id', DB::table('class_assignments')->where('year_section_subject_id', $id)->select('id'))
                ->orWhereIn('material_id', DB::table('class_materials')->where('year_section_subject_id', $id)->select('id')))
            ->get(['assignment_id', 'material_id']);
        $count = fn (string $column, int $owner) => $files->where($column, $owner)->count();

        $assignments = collect($web->index($request, $id, 'assignments')->getData(true)['items'])
            ->map(fn (array $raw) => self::assignment($raw, $teacher) + ['files' => $count('assignment_id', (int) $raw['id'])]);
        $materials = collect($web->index($request, $id, 'materials')->getData(true)['items'])
            // Archived materials are put away: the app leaves them out for teachers too.
            ->filter(fn (array $raw) => empty($raw['archived_at']))
            ->map(fn (array $raw) => self::material($raw) + ['files' => $count('material_id', (int) $raw['id'])]);

        return $assignments->concat($materials)
            ->sortByDesc(fn (array $item) => [$item['posted_at'] ?? '', $item['id']])
            ->values()->all();
    }

    /** An assignment from the website's list, in the app's shape. */
    private static function assignment(array $raw, bool $teacher): array
    {
        $dueAt = $raw['due_at'] ?? null;
        $mine = $raw['mine'] ?? null;

        return [
            'kind' => 'assignment',
            'id' => (int) $raw['id'],
            'title' => $raw['title'],
            'topic_id' => isset($raw['topic_id']) ? (int) $raw['topic_id'] : null,
            'period' => $raw['period'] ?? null,
            'category' => $raw['category'] ?? null,
            'points' => isset($raw['max_score']) ? (int) $raw['max_score'] : null,
            'posted_at' => $raw['created_at'] ?? null,
            'due_at' => $dueAt,
            'allow_late' => (bool) ($raw['allow_late'] ?? true),
            'published' => (bool) $raw['published'],
            // Students: where their work stands. Teachers: the class's counts.
            ...$teacher ? ['progress' => $raw['progress'] ?? null] : self::standing($mine, $dueAt),
        ];
    }

    /**
     * A student's status on one assignment: graded once scored, turned in
     * once submitted (late if after the due time), missing once the due time
     * passes without it, otherwise assigned.
     */
    private static function standing(?array $mine, ?string $dueAt): array
    {
        $submittedAt = $mine['submitted_at'] ?? null;
        $due = $dueAt ? CarbonImmutable::parse($dueAt) : null;

        return [
            'status' => match (true) {
                ($mine['score'] ?? null) !== null => 'graded',
                $submittedAt !== null => 'turned_in',
                $due !== null && $due->isPast() => 'missing',
                default => 'assigned',
            },
            'submitted_at' => $submittedAt,
            'late' => self::late($submittedAt, $dueAt),
            'score' => $mine['score'] ?? null,
            'has_feedback' => (bool) ($mine['has_feedback'] ?? false),
        ];
    }

    /** A material from the website's list, in the app's shape. */
    private static function material(array $raw): array
    {
        return [
            'kind' => 'material',
            'id' => (int) $raw['id'],
            'title' => $raw['title'],
            'topic_id' => isset($raw['topic_id']) ? (int) $raw['topic_id'] : null,
            'period' => $raw['period'] ?? null,
            'posted_at' => $raw['created_at'] ?? null,
            'published' => (bool) $raw['published'],
        ];
    }

    /**
     * The student's own work on an assignment: their draft or what they
     * turned in, the score and the feedback, and whether they can still turn
     * it in (not once turned in, nor past the due time when late work isn't
     * accepted).
     */
    private function mine(Request $request, int $classId, int $assignmentId, array $item): array
    {
        $web = app(WebClasswork::class);
        $data = $web->mine($request, $classId, $assignmentId)->getData(true);
        $submission = $data['submission'] ?? null;

        $files = $submission ? $web->files($request, $classId, 'submissions', (int) $submission['id'])->getData(true) : [];

        // Answers are plain text, in the order of the questions. Answers to
        // questions removed after the work was turned in come last.
        $questions = collect($item['submission']['questions'] ?? [])->values();
        $order = $questions->pluck('id')->flip();
        $prompts = $questions->pluck('prompt', 'id');
        $answers = collect($submission['answers'] ?? [])
            ->map(fn ($answer, $questionId) => ['question_id' => (int) $questionId, 'prompt' => $prompts[(int) $questionId] ?? null, 'answer' => trim((string) $answer)])
            ->filter(fn (array $a) => $a['prompt'] !== null && $a['answer'] !== '')
            ->sortBy(fn (array $a) => $order[$a['question_id']])
            ->concat(collect($submission['removed_answers'] ?? [])->map(fn (array $a) => [
                'question_id' => (int) $a['question_id'], 'prompt' => $a['prompt'], 'answer' => trim((string) $a['answer']),
            ]))
            ->values()->all();

        $submittedAt = $item['submitted_at'];
        $due = $item['due_at'] ? CarbonImmutable::parse($item['due_at']) : null;
        $closed = $submittedAt === null && ! $item['allow_late'] && $due !== null && $due->isPast();

        return [
            'status' => $item['status'],
            'submitted_at' => $item['submitted_at'],
            'late' => $item['late'],
            'score' => $data['score'] === null ? null : (int) $data['score'],
            'feedback' => self::feedback($submission['feedback'] ?? null),
            'files' => array_map(fn (array $file) => self::file($file), $files),
            'links' => array_values($submission['links'] ?? []),
            'answers' => $answers,
            'can_turn_in' => $submittedAt === null && ! $closed,
            // Past the due time, with late work not accepted: nothing can be added or turned in.
            'closed' => $closed,
        ];
    }

    private function isTeacher(Request $request): bool
    {
        return $request->attributes->get('app_role') === 'instructor';
    }

    /** Which item a file belongs to, as the website names it. */
    private static function ownerOf(object $file): array
    {
        return match (true) {
            (bool) $file->material_id => ['materials', (int) $file->material_id],
            (bool) $file->assignment_id => ['assignments', (int) $file->assignment_id],
            ! empty($file->announcement_id) => ['announcements', (int) $file->announcement_id],
            default => ['submissions', (int) $file->submission_id],
        };
    }

    private static function file(array $file): array
    {
        return ['id' => (int) $file['id'], 'name' => $file['name'], 'size' => (int) $file['size'], 'mime_type' => $file['mime_type'] ?? null];
    }

    /** Feedback is plain text, tags included ("close your <div>"). Null when there is none. */
    private static function feedback(?string $value): ?string
    {
        return filled($value) ? trim($value) : null;
    }

    /** Turned in after the due time. */
    private static function late(?string $submittedAt, ?string $dueAt): bool
    {
        return $submittedAt !== null && $dueAt !== null && CarbonImmutable::parse($submittedAt)->greaterThan(CarbonImmutable::parse($dueAt));
    }

    /** A time the website stores in UTC, for the app. */
    private static function utc(?string $value): ?string
    {
        return $value ? CarbonImmutable::parse($value, 'UTC')->toIso8601String() : null;
    }

    /** Instructions and descriptions are plain text or the cleaned HTML of the editor. */
    private static function body(?string $value, string $format): string
    {
        return $format === 'html' ? ClassController::plainText($value) : trim((string) $value);
    }
}
