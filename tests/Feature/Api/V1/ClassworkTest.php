<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use App\Services\ClassworkDrive;
use App\Support\PublicClassId;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use RuntimeException;
use Tests\TestCase;

/** Classwork in the SIS mobile app: /api/v1/classes/{classId}/classwork, /api/v1/tasks, files and turning work in. */
class ClassworkTest extends TestCase
{
    use UsesAppDatabase;

    private User $juan;   // student: Lab 1 graded, Lab 3 turned in late
    private User $pedro;  // student: nothing turned in
    private User $ana;    // teaches Data Structures
    private int $class;
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->createClassworkTables();
        $this->travelTo(now()->setDate(2026, 10, 26)->setTime(12, 0));
        $this->seedClass();
    }

    public function test_students_see_published_work_with_their_own_status(): void
    {
        $response = $this->as($this->juan)->getJson($this->url('/classwork'))->assertOk();

        $this->assertSame([['id' => $this->ids['week1'], 'name' => 'Week 1'], ['id' => $this->ids['week2'], 'name' => 'Week 2']], $response->json('topics'));
        $items = collect($response->json('items'))->keyBy('title');

        // No draft quiz, no archived or draft material.
        $this->assertEqualsCanonicalizing(['Lab 1', 'Lab 2', 'Lab 3', 'Week 1 slides'], $items->keys()->all());
        $this->assertSame(['graded', 18, false], [$items['Lab 1']['status'], $items['Lab 1']['score'], $items['Lab 1']['late']]);
        $this->assertSame(['turned_in', true], [$items['Lab 3']['status'], $items['Lab 3']['late']]);
        $this->assertSame('assigned', $items['Lab 2']['status']);
        $this->assertSame([20, 'Laboratory', 'midterm', $this->ids['week1'], 1], [
            $items['Lab 1']['points'], $items['Lab 1']['category'], $items['Lab 1']['period'], $items['Lab 1']['topic_id'], $items['Lab 1']['files'],
        ]);
        $this->assertSame(['material', 1, true], [$items['Week 1 slides']['kind'], $items['Week 1 slides']['files'], $items['Week 1 slides']['published']]);
        $this->assertArrayNotHasKey('progress', $items['Lab 1']);

        // Newest first.
        $this->assertSame(['Week 1 slides', 'Lab 3', 'Lab 2', 'Lab 1'], array_column($response->json('items'), 'title'));

        // Pedro turned nothing in: Lab 1 and Lab 3 are past due.
        $pedro = collect($this->as($this->pedro)->getJson($this->url('/classwork', $this->pedro))->json('items'))->keyBy('title');
        $this->assertSame(['missing', 'missing', 'assigned'], [$pedro['Lab 1']['status'], $pedro['Lab 3']['status'], $pedro['Lab 2']['status']]);
    }

    public function test_the_teacher_sees_drafts_and_how_the_class_is_doing(): void
    {
        $items = collect($this->as($this->ana)->getJson($this->url('/classwork', $this->ana))->assertOk()->json('items'))->keyBy('title');

        $this->assertEqualsCanonicalizing(['Lab 1', 'Lab 2', 'Lab 3', 'Quiz 1', 'Week 1 slides', 'Draft notes'], $items->keys()->all());
        $this->assertFalse($items['Quiz 1']['published']);
        $this->assertSame(['students' => 2, 'turned_in' => 1, 'to_grade' => 0, 'graded' => 1], $items['Lab 1']['progress']);
        $this->assertSame(['students' => 2, 'turned_in' => 1, 'to_grade' => 1, 'graded' => 0], $items['Lab 3']['progress']);
        $this->assertArrayNotHasKey('status', $items['Lab 1']);
    }

    public function test_one_assignment_in_full_with_the_students_own_work(): void
    {
        $response = $this->as($this->juan)->getJson($this->url("/classwork/assignments/{$this->ids['lab1']}"))->assertOk();

        $response->assertJsonPath('item.title', 'Lab 1')
            ->assertJsonPath('item.body', "Implement a stack.\n• Push\n• Pop")
            ->assertJsonPath('item.attachments.0.name', 'lab1.pdf')
            ->assertJsonPath('item.materials', [['id' => $this->ids['slides'], 'title' => 'Week 1 slides']])
            ->assertJsonPath('item.submission.type', 'files')
            ->assertJsonPath('mine.status', 'graded')
            ->assertJsonPath('mine.score', 18)
            ->assertJsonPath('mine.feedback', 'Nice work. Close your <div> tag.')
            ->assertJsonPath('mine.files.0.name', 'juan-stack.zip')
            ->assertJsonPath('mine.late', false);

        // The teacher gets the counts and no "mine".
        $this->as($this->ana)->getJson($this->url("/classwork/assignments/{$this->ids['lab1']}", $this->ana))
            ->assertOk()->assertJsonPath('mine', null)->assertJsonPath('item.progress.graded', 1);
    }

    public function test_drafts_and_archived_materials_stay_hidden_from_students(): void
    {
        $this->as($this->juan)->getJson($this->url("/classwork/assignments/{$this->ids['quiz']}"))->assertNotFound();
        $this->as($this->juan)->getJson($this->url("/classwork/materials/{$this->ids['draftNotes']}"))->assertNotFound();
        $this->as($this->juan)->getJson($this->url("/classwork/materials/{$this->ids['archived']}"))->assertNotFound();

        $this->as($this->juan)->getJson($this->url("/classwork/materials/{$this->ids['slides']}"))
            ->assertOk()->assertJsonPath('item.body', 'Read before Monday.')->assertJsonPath('mine', null);
        $this->as($this->ana)->getJson($this->url("/classwork/materials/{$this->ids['draftNotes']}", $this->ana))->assertOk();
    }

    public function test_tasks_list_a_students_assignments_with_their_class(): void
    {
        $items = collect($this->as($this->juan)->getJson('/api/v1/tasks')->assertOk()->json('items'))->keyBy('title');

        $this->assertEqualsCanonicalizing(['Lab 1', 'Lab 2', 'Lab 3'], $items->keys()->all());
        $this->assertSame(['subject_code' => 'IT 201', 'title' => 'Data Structures'], array_diff_key($items['Lab 2']['class'], ['id' => 0]));
        $this->assertSame('assigned', $items['Lab 2']['status']);

        $this->as($this->ana)->getJson('/api/v1/tasks')->assertNotFound();
    }

    public function test_a_file_opens_from_a_short_signed_link(): void
    {
        $this->mock(ClassworkDrive::class, fn ($drive) => $drive->shouldReceive('stream')->andReturn(Utils::streamFor('PDF-BYTES')));

        $path = $this->as($this->juan)->getJson($this->url("/files/{$this->ids['slidesFile']}/link"))->assertOk()->json('path');
        $this->assertStringStartsWith("/api/v1/files/{$this->ids['slidesFile']}?", $path);

        // No token needed: the signature stands in for it.
        $this->app['auth']->forgetGuards();
        $response = $this->withHeaders(['Authorization' => ''])->get($path)->assertOk();
        $this->assertSame('PDF-BYTES', $response->streamedContent());

        // Tampered or expired links don't open.
        $this->get(str_replace('preview=1', 'preview=0', $path))->assertForbidden();
        $this->travel(6)->minutes();
        $this->get($path)->assertForbidden();
    }

    public function test_no_links_to_files_the_person_cant_open(): void
    {
        // Juan's own submission file: Pedro can't have it, the draft material's file is hidden.
        $this->as($this->pedro)->getJson($this->url("/files/{$this->ids['juanFile']}/link", $this->pedro))->assertStatus(403);
        $this->as($this->juan)->getJson($this->url("/files/{$this->ids['draftFile']}/link"))->assertNotFound();
        $this->as($this->juan)->getJson($this->url('/files/9999/link'))->assertNotFound();

        $this->as($this->juan)->getJson($this->url("/files/{$this->ids['juanFile']}/link"))->assertOk();
    }

    public function test_a_student_saves_answers_as_a_draft_then_turns_them_in(): void
    {
        $reflection = $this->addAssignment('Reflection', ['type' => 'questions']);
        $q1 = $this->question($reflection, 1, 'essay', 'What is a stack?', true);
        $q2 = $this->question($reflection, 2, 'short_answer', 'One example of a queue', false);
        $base = $this->url("/classwork/assignments/{$reflection}");

        $this->as($this->juan)->getJson($base)->assertOk()
            ->assertJsonPath('item.submission.questions.1.max_length', 500)
            ->assertJsonPath('mine.can_turn_in', true)
            ->assertJsonPath('mine.closed', false);

        // The draft keeps the short answer as one trimmed line; the work is not turned in yet.
        $this->as($this->juan)->postJson("{$base}/draft", ['answers' => [$q2 => "  A line   at the bank "]])->assertOk()
            ->assertJsonPath('mine.answers', [['question_id' => $q2, 'prompt' => 'One example of a queue', 'answer' => 'A line at the bank']])
            ->assertJsonPath('mine.status', 'assigned')
            ->assertJsonPath('mine.submitted_at', null);

        // The required question is still empty: the website's message.
        $this->as($this->juan)->postJson("{$base}/turn-in")->assertStatus(422)->assertJsonPath('errors.answers.0', 'Answer question 1.');

        $this->as($this->juan)->postJson("{$base}/turn-in", ['answers' => [$q1 => "Last in,\nfirst out."]])->assertOk()
            ->assertJsonPath('mine.status', 'turned_in')
            ->assertJsonPath('mine.can_turn_in', false)
            ->assertJsonPath('mine.answers.0', ['question_id' => $q1, 'prompt' => 'What is a stack?', 'answer' => "Last in,\nfirst out."])
            ->assertJsonPath('mine.answers.1.question_id', $q2);

        // Turned-in work is final: a late autosave changes nothing.
        $this->as($this->juan)->postJson("{$base}/draft", ['answers' => [$q1 => 'Changed']])->assertOk()
            ->assertJsonPath('mine.answers.0.answer', "Last in,\nfirst out.");
    }

    public function test_files_are_added_and_removed_until_the_work_is_turned_in(): void
    {
        $this->mock(ClassworkDrive::class, function ($drive) {
            $drive->shouldReceive('upload')->twice()->andReturn(['drive_file_id' => 'drive-new', 'mime_type' => 'application/pdf']);
            $drive->shouldReceive('trash')->once()->with('drive-new');
        });
        $base = $this->url("/classwork/assignments/{$this->ids['lab2']}");
        $pdf = fn () => UploadedFile::fake()->create('stack.pdf', 12, 'application/pdf');

        // The first file starts the draft.
        $response = $this->as($this->juan)->withHeader('Accept', 'application/json')->post("{$base}/files", ['file' => $pdf()])->assertOk()
            ->assertJsonPath('mine.files.0.name', 'stack.pdf')
            ->assertJsonPath('mine.status', 'assigned')
            ->assertJsonPath('item.submission.max_files', 5)
            ->assertJsonPath('item.submission.allowed_extensions', null);
        $fileId = $response->json('mine.files.0.id');

        $this->as($this->juan)->deleteJson("{$base}/files/{$fileId}")->assertOk()->assertJsonPath('mine.files', []);
        $this->as($this->juan)->postJson("{$base}/turn-in")->assertStatus(422)
            ->assertJsonPath('errors.file.0', 'Attach at least one file to turn this in.');

        $fileId = $this->as($this->juan)->withHeader('Accept', 'application/json')->post("{$base}/files", ['file' => $pdf()])->assertOk()->json('mine.files.0.id');
        $this->as($this->juan)->postJson("{$base}/turn-in")->assertOk()->assertJsonPath('mine.status', 'turned_in');

        // Final: the file stays, and nothing more can be added.
        $this->as($this->juan)->deleteJson("{$base}/files/{$fileId}")->assertStatus(409);
        $this->as($this->juan)->withHeader('Accept', 'application/json')->post("{$base}/files", ['file' => $pdf()])->assertStatus(409);
    }

    public function test_the_websites_rules_hold_in_the_app(): void
    {
        // Only the file types the teacher picked.
        $java = $this->addAssignment('Java lab', ['type' => 'files', 'files' => ['types' => 'custom', 'extensions' => ['java']]]);
        $base = $this->url("/classwork/assignments/{$java}");
        $this->as($this->juan)->getJson($base)->assertJsonPath('item.submission.allowed_extensions', ['java']);
        $this->as($this->juan)->withHeader('Accept', 'application/json')
            ->post("{$base}/files", ['file' => UploadedFile::fake()->create('notes.pdf', 5, 'application/pdf')])
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'Allowed file types: java.');

        // Links on the teacher's site only.
        $repo = $this->addAssignment('Repository', ['type' => 'links', 'links' => ['domain' => 'github.com', 'max_links' => 1]]);
        $base = $this->url("/classwork/assignments/{$repo}");
        $this->as($this->juan)->postJson("{$base}/turn-in", ['links' => ['https://gitlab.com/juan/lab']])
            ->assertStatus(422)->assertJsonPath('errors.links.0', 'Links must be on github.com.');
        $this->as($this->juan)->postJson("{$base}/turn-in", ['links' => ['https://github.com/juan/lab']])
            ->assertOk()->assertJsonPath('mine.links', ['https://github.com/juan/lab']);

        // Past the due time with no late work: closed.
        $closed = $this->addAssignment('Closed lab', ['type' => 'files'], '2026-10-25 15:59:00', false);
        $base = $this->url("/classwork/assignments/{$closed}");
        $this->as($this->juan)->getJson($base)->assertJsonPath('mine.closed', true)->assertJsonPath('mine.can_turn_in', false);
        $this->as($this->juan)->postJson("{$base}/draft", [])->assertStatus(422)
            ->assertJsonPath('errors.assignment.0', 'The submission deadline has passed.');

        // Teachers don't turn work in; nobody touches another student's files.
        $this->as($this->ana)->postJson($this->url("/classwork/assignments/{$this->ids['lab2']}/turn-in", $this->ana))->assertNotFound();
        $this->as($this->pedro)->deleteJson($this->url("/classwork/assignments/{$this->ids['lab1']}/files/{$this->ids['juanFile']}", $this->pedro))->assertForbidden();
        $this->as($this->juan)->deleteJson($this->url("/classwork/assignments/{$this->ids['lab2']}/files/{$this->ids['juanFile']}"))->assertNotFound();
        $this->as($this->juan)->deleteJson($this->url("/classwork/assignments/{$this->ids['lab1']}/files/{$this->ids['slidesFile']}"))->assertNotFound();
    }

    public function test_drive_trouble_comes_with_a_message_the_app_can_show(): void
    {
        Exceptions::fake();
        $this->mock(ClassworkDrive::class, fn ($drive) => $drive->shouldReceive('upload')->andThrow(new RuntimeException('cURL error 60')));

        $this->as($this->juan)->withHeader('Accept', 'application/json')
            ->post($this->url("/classwork/assignments/{$this->ids['lab2']}/files"), ['file' => UploadedFile::fake()->create('stack.pdf', 5)])
            ->assertStatus(503)->assertJsonPath('code', 'DRIVE_UNAVAILABLE');
        Exceptions::assertReported(RuntimeException::class);
    }

    // ----------------------------------------------- checking student work

    public function test_the_teacher_sees_where_each_students_work_stands(): void
    {
        // Pedro has started, but not turned in.
        $this->submission('lab1', $this->pedro, null);

        $lab1 = $this->as($this->ana)->getJson($this->url($this->work('lab1'), $this->ana))->assertOk();
        $lab1->assertJsonPath('assignment', ['id' => $this->ids['lab1'], 'title' => 'Lab 1', 'points' => 20, 'due_at' => '2026-10-20T15:59:00+00:00']);
        $this->assertSame([
            [
                'student_subject_id' => $this->taking($this->pedro), 'id_number' => '2023-00124', 'first_name' => 'Pedro', 'last_name' => 'Cruz',
                'status' => 'not_turned_in', 'submission_id' => null, 'submitted_at' => null, 'late' => false, 'score' => null,
            ],
            [
                'student_subject_id' => $this->taking($this->juan), 'id_number' => '2023-00123', 'first_name' => 'Juan', 'last_name' => 'Dela Cruz',
                'status' => 'graded', 'submission_id' => $this->ids['juanLab1'], 'submitted_at' => '2026-10-19T10:00:00+00:00', 'late' => false, 'score' => 18,
            ],
        ], $lab1->json('students'));

        // Turned in after the due time and not scored yet. Pedro was scored on the website without turning in.
        $this->score('lab3', $this->pedro, 7);
        $lab3 = $this->as($this->ana)->getJson($this->url($this->work('lab3'), $this->ana))->assertOk()->json('students');
        $this->assertSame([['not_turned_in', false, 7], ['to_grade', true, null]], array_map(fn ($row) => [$row['status'], $row['late'], $row['score']], $lab3));
    }

    public function test_the_teacher_opens_one_students_work(): void
    {
        $this->as($this->ana)->getJson($this->url($this->work('lab1', $this->ids['juanLab1']), $this->ana))->assertOk()
            ->assertJsonPath('student.last_name', 'Dela Cruz')
            ->assertJsonPath('student.score', 18)
            ->assertJsonPath('points', 20)
            ->assertJsonPath('feedback', 'Nice work. Close your <div> tag.')
            ->assertJsonPath('files.0.name', 'juan-stack.zip')
            ->assertJsonPath('links', [])
            ->assertJsonPath('answers', []);

        // Answers in the order of the questions, the unanswered too; those to questions removed later come last.
        $quiz = $this->ids['essay'] = $this->addAssignment('Essay', ['type' => 'questions']);
        $second = $this->question($quiz, 2, 'short_answer', 'Who made it?', false);
        $first = $this->question($quiz, 1, 'essay', 'What is a stack?', true);
        $third = $this->question($quiz, 3, 'essay', 'Anything else?', false);
        $removed = $this->question($quiz, 4, 'essay', 'Old question', false);
        DB::table('class_assignment_questions')->where('id', $removed)->update(['deleted_at' => now()]);
        $submission = $this->submission('essay', $this->juan, '2026-10-26 01:00:00', ['https://github.com/juan/stack']);
        foreach ([$second => 'Dijkstra', $first => "Last in,\nfirst out <T>", $removed => 'Still here', $third => ' '] as $question => $answer) {
            DB::table('class_submission_answers')->insert(['submission_id' => $submission, 'question_id' => $question, 'answer' => $answer]);
        }

        $this->as($this->ana)->getJson($this->url($this->work('essay', $submission), $this->ana))->assertOk()
            ->assertJsonPath('links', ['https://github.com/juan/stack'])
            ->assertJsonPath('answers', [
                ['question_id' => $first, 'prompt' => 'What is a stack?', 'answer' => "Last in,\nfirst out <T>", 'removed' => false],
                ['question_id' => $second, 'prompt' => 'Who made it?', 'answer' => 'Dijkstra', 'removed' => false],
                ['question_id' => $third, 'prompt' => 'Anything else?', 'answer' => null, 'removed' => false],
                ['question_id' => $removed, 'prompt' => 'Old question', 'answer' => 'Still here', 'removed' => true],
            ]);
    }

    public function test_the_teacher_scores_work_and_leaves_feedback(): void
    {
        $work = $this->url($this->work('lab3', $this->ids['juanLab3']), $this->ana);

        $this->as($this->ana)->putJson($work, ['score' => 9, 'feedback' => 'Good. Close your <div> tag.', 'before' => ['score' => null, 'feedback' => null]])->assertOk()
            ->assertJsonPath('student.status', 'graded')->assertJsonPath('student.score', 9)->assertJsonPath('feedback', 'Good. Close your <div> tag.');

        // Where the website keeps them, and what the student sees.
        $this->assertSame(9, $this->scoreOf('lab3', $this->juan));
        $this->assertNotNull(DB::table('class_submissions')->where('id', $this->ids['juanLab3'])->value('reviewed_at'));
        $this->as($this->juan)->getJson($this->url("/classwork/assignments/{$this->ids['lab3']}"))
            ->assertJsonPath('mine.status', 'graded')->assertJsonPath('mine.score', 9)->assertJsonPath('mine.feedback', 'Good. Close your <div> tag.');
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $this->juan->id)->count());

        // 0 is a score; none puts it back to be graded. The same feedback isn't announced again.
        $this->as($this->ana)->putJson($work, ['score' => 0, 'feedback' => 'Good. Close your <div> tag.'])->assertOk()->assertJsonPath('student.status', 'graded')->assertJsonPath('student.score', 0);
        $this->as($this->ana)->putJson($work, ['score' => null, 'feedback' => ''])->assertOk()->assertJsonPath('student.status', 'to_grade')->assertJsonPath('feedback', null);
        $this->assertSame(1, DB::table('notifications')->count());
    }

    public function test_a_score_given_on_the_website_meanwhile_is_not_overwritten(): void
    {
        $work = $this->url($this->work('lab3', $this->ids['juanLab3']), $this->ana);
        $this->score('lab3', $this->juan, 8);

        // The phone opened it before that score.
        $this->as($this->ana)->putJson($work, ['score' => null, 'feedback' => 'Late.', 'before' => ['score' => null, 'feedback' => null]])
            ->assertStatus(409)->assertJsonPath('code', 'WORK_CHANGED')
            ->assertJsonPath('message', 'This was graded somewhere else after you opened it. The score there is 8 of 10.');
        $this->assertSame(8, $this->scoreOf('lab3', $this->juan));
        $this->assertNull(DB::table('class_submissions')->where('id', $this->ids['juanLab3'])->value('feedback'));

        // Only the feedback changed.
        DB::table('class_submissions')->where('id', $this->ids['juanLab3'])->update(['feedback' => 'See me.']);
        $this->as($this->ana)->putJson($work, ['score' => 9, 'feedback' => 'Late.', 'before' => ['score' => 8, 'feedback' => null]])
            ->assertStatus(409)->assertJsonPath('message', 'The feedback was changed somewhere else after you opened this.');

        // Seen, and saved anyway. Sent once more, because the answer never reached the phone: it's what the SIS has already.
        foreach ([1, 2] as $time) {
            $this->as($this->ana)->putJson($work, ['score' => 9, 'feedback' => 'Late.', 'before' => ['score' => 8, 'feedback' => 'See me. ']])->assertOk()->assertJsonPath('student.score', 9);
        }
        $this->assertSame(9, $this->scoreOf('lab3', $this->juan));
        $this->assertSame(1, DB::table('notifications')->count());
    }

    public function test_only_turned_in_work_is_scored_within_the_points(): void
    {
        $work = $this->url($this->work('lab3', $this->ids['juanLab3']), $this->ana);
        $this->as($this->ana)->putJson($work, ['score' => 11])->assertUnprocessable()->assertJsonPath('errors.score.0', 'Maximum score is 10.');
        foreach ([-1, 7.5, 'A'] as $score) {
            $this->as($this->ana)->putJson($work, ['score' => $score])->assertUnprocessable()->assertJsonValidationErrors('score');
        }
        $this->as($this->ana)->putJson($work, ['feedback' => 'No score sent.'])->assertUnprocessable()->assertJsonValidationErrors('score');
        $this->as($this->ana)->putJson($work, ['score' => 5, 'feedback' => ['a'], 'before' => ['score' => 1]])->assertStatus(409);
        $this->as($this->ana)->putJson($work, ['score' => 5, 'feedback' => ['a']])->assertUnprocessable()->assertJsonValidationErrors('feedback');

        // A draft is still the student's own, and work goes with its own assignment.
        $draft = $this->submission('lab1', $this->pedro, null);
        $this->as($this->ana)->getJson($this->url($this->work('lab1', $draft), $this->ana))->assertNotFound();
        $this->as($this->ana)->putJson($this->url($this->work('lab1', $draft), $this->ana), ['score' => 5])->assertNotFound();
        $this->as($this->ana)->getJson($this->url($this->work('lab1', $this->ids['juanLab3']), $this->ana))->assertNotFound();
        $this->as($this->ana)->putJson($this->url($this->work('lab1', $this->ids['juanLab3']), $this->ana), ['score' => 5])->assertNotFound();

        $this->assertNull($this->scoreOf('lab3', $this->juan));
        $this->assertNull($this->scoreOf('lab1', $this->pedro));
    }

    public function test_only_the_classs_teacher_checks_its_work(): void
    {
        $other = $this->person('FAC-0043', 'faculty', 'Ben', 'Reyes');

        foreach ([$this->work('lab1') => 'get', $this->work('lab1', $this->ids['juanLab1']) => 'get', $this->work('lab3', $this->ids['juanLab3']) => 'put'] as $path => $method) {
            $url = $this->url($path);
            foreach ([$this->juan, $other] as $person) {
                $this->as($person)->json($method, $url, ['score' => 10])->assertNotFound();
            }
        }
        $this->assertNull($this->scoreOf('lab3', $this->juan));
    }

    private function work(string $assignment, ?int $submission = null): string
    {
        return "/classwork/assignments/{$this->ids[$assignment]}/student-work".($submission ? "/{$submission}" : '');
    }

    /** The student's place in the class. */
    private function taking(User $student): int
    {
        return DB::table('student_subjects')->join('enrolled_students', 'enrolled_students.id', '=', 'student_subjects.enrolled_students_id')
            ->where('student_id', $student->id)->value('student_subjects.id');
    }

    private function submission(string $assignment, User $student, ?string $submittedUtc, array $links = []): int
    {
        return DB::table('class_submissions')->insertGetId([
            'assignment_id' => $this->ids[$assignment], 'student_subject_id' => $this->taking($student), 'submitted_at' => $submittedUtc, 'links' => json_encode($links),
        ]);
    }

    private function scores(string $assignment, User $student)
    {
        $assessment = DB::table('class_assignments')->where('id', $this->ids[$assignment])->value('assessment_id');

        return DB::table('assessment_scores')->where(['assessment_id' => $assessment, 'student_subject_id' => $this->taking($student)]);
    }

    /** Scores it the way the website's grading sheet does. */
    private function score(string $assignment, User $student, int $score): void
    {
        $assessment = DB::table('class_assignments')->where('id', $this->ids[$assignment])->value('assessment_id');
        DB::table('assessment_scores')->insert(['assessment_id' => $assessment, 'student_subject_id' => $this->taking($student), 'score' => $score]);
    }

    private function scoreOf(string $assignment, User $student): ?int
    {
        return $this->scores($assignment, $student)->value('score');
    }

    // ------------------------------------------------------------------

    /** An assignment for the turning-in tests only, so the lists above stay as they are. */
    private function addAssignment(string $title, array $settings, ?string $dueUtc = '2026-10-30 15:59:00', bool $allowLate = true): int
    {
        $assessment = DB::table('assessments')->insertGetId(['grading_category_id' => $this->ids['category'], 'name' => $title, 'max_score' => 10]);

        return DB::table('class_assignments')->insertGetId([
            'year_section_subject_id' => $this->class, 'assessment_id' => $assessment, 'title' => $title, 'instructions' => '',
            'due_at' => $dueUtc, 'allow_late' => $allowLate, 'published' => true, 'submission_settings' => json_encode($settings),
            'created_at' => '2026-10-24 08:00:00', 'updated_at' => '2026-10-24 08:00:00',
        ]);
    }

    private function question(int $assignment, int $position, string $type, string $prompt, bool $required): int
    {
        return DB::table('class_assignment_questions')->insertGetId([
            'assignment_id' => $assignment, 'position' => $position, 'type' => $type, 'prompt' => $prompt, 'required' => $required,
        ]);
    }

    private function as(User $user): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('sis-app')->plainTextToken);
    }

    /** A path under the class, by the class ID on this person's list. */
    private function url(string $path, ?User $user = null): string
    {
        $user ??= $this->juan;
        $this->app['auth']->forgetGuards();
        $classes = $this->withToken($user->createToken('sis-app')->plainTextToken)->getJson('/api/v1/classes')->json('classes');
        $id = collect($classes)->firstWhere('subject_code', 'IT 201')['id'];

        return "/api/v1/classes/{$id}{$path}";
    }

    private function person(string $idNo, string $role, string $first, string $last): User
    {
        $id = DB::table('users')->insertGetId([
            'user_id_no' => $idNo, 'user_role' => $role, 'email' => strtolower($idNo).'@example.test',
            'password' => Hash::make('OldPassword123'), 'password_change' => true, 'active' => true,
            'created_at' => '2026-10-26 09:00:00', 'updated_at' => '2026-10-26 09:00:00',
        ]);
        DB::table('user_information')->insert(['user_id' => $id, 'first_name' => $first, 'last_name' => $last]);

        return User::findOrFail($id);
    }

    private function createClassworkTables(): void
    {
        Schema::table('classwork_files', function (Blueprint $table) {
            $table->foreignId('material_id')->nullable();
            $table->foreignId('assignment_id')->nullable();
            $table->foreignId('submission_id')->nullable();
            $table->string('drive_file_id')->nullable();
        });
        Schema::create('grading_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subject_id');
            $table->string('period');
            $table->string('name');
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grading_category_id');
            $table->string('name');
            $table->integer('max_score');
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('assessment_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id');
            $table->foreignId('student_subject_id');
            $table->integer('score')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('classwork_topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subject_id');
            $table->string('name');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
        Schema::create('class_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subject_id');
            $table->string('period')->nullable();
            $table->foreignId('topic_id')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('body_format')->default('text');
            $table->boolean('published')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });
        Schema::create('class_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subject_id');
            $table->foreignId('assessment_id');
            $table->foreignId('topic_id')->nullable();
            $table->string('title')->nullable();
            $table->text('instructions')->nullable();
            $table->string('body_format')->default('text');
            $table->timestamp('due_at')->nullable();
            $table->boolean('allow_late')->default(true);
            $table->json('submission_settings')->nullable();
            $table->boolean('published')->default(false);
            $table->timestamps();
        });
        Schema::create('class_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id');
            $table->foreignId('student_subject_id');
            $table->text('answer')->nullable();
            $table->json('links')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->text('feedback')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('assignment_material', function (Blueprint $table) {
            $table->foreignId('assignment_id');
            $table->foreignId('material_id');
            $table->timestamps();
        });
        Schema::create('class_assignment_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id');
            $table->unsignedInteger('position')->default(0);
            $table->string('type');
            $table->text('prompt');
            $table->boolean('required')->default(false);
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('class_submission_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id');
            $table->foreignId('question_id');
            $table->text('answer')->nullable();
            $table->timestamps();
            $table->unique(['submission_id', 'question_id']);
        });
    }

    private function seedClass(): void
    {
        $this->juan = $this->person('2023-00123', 'student', 'Juan', 'Dela Cruz');
        $this->pedro = $this->person('2023-00124', 'student', 'Pedro', 'Cruz');
        $this->ana = $this->person('FAC-0042', 'faculty', 'Ana', 'Lopez');

        $semester = DB::table('semesters')->insertGetId(['semester_name' => 'First']);
        $year = DB::table('school_years')->insertGetId(['semester_id' => $semester, 'start_year' => 2026, 'end_year' => 2027, 'is_current' => true]);
        $course = DB::table('course')->insertGetId(['course_name' => 'Bachelor of Science in Information Technology', 'course_name_abbreviation' => 'BSIT']);
        $section = DB::table('year_section')->insertGetId(['school_year_id' => $year, 'course_id' => $course, 'year_level_id' => 3, 'section' => 'A']);
        DB::table('subjects')->insert(['id' => 1, 'type' => null, 'subject_code' => 'IT 201', 'descriptive_title' => 'Data Structures']);
        DB::table('rooms')->insert(['id' => 1, 'room_name' => 'CL 2']);
        $this->class = DB::table('year_section_subjects')->insertGetId([
            'year_section_id' => $section, 'faculty_id' => $this->ana->id, 'room_id' => 1, 'subject_id' => 1,
            'day' => 'Monday', 'start_time' => '07:30', 'end_time' => '09:00',
        ]);
        $take = function (User $student) use ($section) {
            $enrollment = DB::table('enrolled_students')->insertGetId(['student_id' => $student->id, 'year_section_id' => $section]);

            return DB::table('student_subjects')->insertGetId(['enrolled_students_id' => $enrollment, 'year_section_subjects_id' => $this->class, 'dropped' => 0]);
        };
        $juan = $take($this->juan);
        $take($this->pedro);

        $week1 = DB::table('classwork_topics')->insertGetId(['year_section_subject_id' => $this->class, 'name' => 'Week 1', 'sort_order' => 1]);
        $week2 = DB::table('classwork_topics')->insertGetId(['year_section_subject_id' => $this->class, 'name' => 'Week 2', 'sort_order' => 2]);
        $category = DB::table('grading_categories')->insertGetId(['year_section_subject_id' => $this->class, 'period' => 'midterm', 'name' => 'Laboratory']);

        // Created in the app's time zone, due times in UTC (as the website stores them).
        $assignment = function (string $title, int $max, ?string $dueUtc, bool $published, string $created, ?int $topic = null, string $instructions = '', string $format = 'text') use ($category) {
            $assessment = DB::table('assessments')->insertGetId(['grading_category_id' => $category, 'name' => $title, 'max_score' => $max]);

            return [$assessment, DB::table('class_assignments')->insertGetId([
                'year_section_subject_id' => $this->class, 'assessment_id' => $assessment, 'topic_id' => $topic, 'title' => $title,
                'instructions' => $instructions, 'body_format' => $format, 'due_at' => $dueUtc, 'published' => $published,
                'submission_settings' => json_encode(['type' => 'files']), 'created_at' => $created, 'updated_at' => $created,
            ])];
        };
        [$lab1Assessment, $lab1] = $assignment('Lab 1', 20, '2026-10-20 15:59:00', true, '2026-10-12 08:00:00', $week1, '<p>Implement a stack.</p><ul><li>Push</li><li>Pop</li></ul>', 'html');
        [, $lab2] = $assignment('Lab 2', 10, '2026-10-30 15:59:00', true, '2026-10-19 08:00:00', $week2);
        [, $lab3] = $assignment('Lab 3', 10, '2026-10-25 15:59:00', true, '2026-10-20 08:00:00', $week2);
        [, $quiz] = $assignment('Quiz 1', 15, null, false, '2026-10-26 08:00:00');

        $material = fn (string $title, bool $published, ?string $archived, string $created, ?int $topic = null) => DB::table('class_materials')->insertGetId([
            'year_section_subject_id' => $this->class, 'period' => 'midterm', 'topic_id' => $topic, 'title' => $title,
            'description' => 'Read before Monday.', 'published' => $published, 'archived_at' => $archived,
            'created_at' => $created, 'updated_at' => $created,
        ]);
        $slides = $material('Week 1 slides', true, null, '2026-10-21 08:00:00', $week1);
        $archived = $material('Old handout', true, '2026-10-22 00:00:00', '2026-10-10 08:00:00');
        $draftNotes = $material('Draft notes', false, null, '2026-10-23 08:00:00');
        DB::table('assignment_material')->insert(['assignment_id' => $lab1, 'material_id' => $slides]);

        // Juan: Lab 1 turned in on time and scored; Lab 3 turned in late, not scored yet.
        $submission = DB::table('class_submissions')->insertGetId([
            'assignment_id' => $lab1, 'student_subject_id' => $juan, 'submitted_at' => '2026-10-19 10:00:00', 'feedback' => 'Nice work. Close your <div> tag.',
        ]);
        $juanLab1 = $submission;
        $juanLab3 = DB::table('class_submissions')->insertGetId(['assignment_id' => $lab3, 'student_subject_id' => $juan, 'submitted_at' => '2026-10-26 01:00:00']);
        DB::table('assessment_scores')->insert(['assessment_id' => $lab1Assessment, 'student_subject_id' => $juan, 'score' => 18]);

        $file = fn (string $column, int $owner, string $name) => DB::table('classwork_files')->insertGetId([
            $column => $owner, 'drive_file_id' => 'drive-'.$name, 'name' => $name, 'mime_type' => 'application/pdf', 'size' => 1200,
        ]);
        $slidesFile = $file('material_id', $slides, 'slides.pdf');
        $file('assignment_id', $lab1, 'lab1.pdf');
        $juanFile = $file('submission_id', $submission, 'juan-stack.zip');
        $draftFile = $file('material_id', $draftNotes, 'draft.pdf');

        $this->ids = compact('category', 'week1', 'week2', 'lab1', 'lab2', 'lab3', 'quiz', 'slides', 'archived', 'draftNotes', 'slidesFile', 'juanFile', 'draftFile', 'juanLab1', 'juanLab3');

        (require database_path('migrations/2026_12_01_100000_add_public_id_to_classes.php'))->up();
        PublicClassId::flush();
    }
}
