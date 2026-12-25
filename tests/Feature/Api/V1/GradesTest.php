<?php

namespace Tests\Feature\Api\V1;

use App\Models\StudentDraft;
use App\Models\User;
use App\Services\FinalRating;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use ReflectionProperty;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/**
 * A student's grades in the mobile app, and the faculty evaluation that shows
 * them: /api/v1/grades and /api/v1/evaluation.
 */
class GradesTest extends TestCase
{
    use UsesAppDatabase;

    private const COMMENT = 'Explains each lesson well and always answers our questions in class.';

    private User $ana;   // teaches Data Structures and Web Development
    private User $juan;  // evaluated Data Structures and Networking, not Web Development
    private User $pedro; // takes Web Development too
    /** @var array<string, int> juan's student_subjects ids, by subject code */
    private array $takes = [];
    private int $pedroInWeb;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->forgetStoredRating();
        $this->createGradeTables();
        $this->travelTo(now('Asia/Manila')->setDate(2026, 12, 10)->setTime(9, 0));
        $this->seedSchool();
    }

    protected function tearDown(): void
    {
        $this->forgetStoredRating();
        parent::tearDown();
    }

    public function test_grades_show_only_once_released_and_evaluated(): void
    {
        $response = $this->as($this->juan)->getJson('/api/v1/grades')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('needs_details', false);

        $this->assertSame([
            ['First', 2026, 2027, 'Third Year', 'A', false],
            ['Summer', 2025, 2026, 'Second Year', 'A', false],
            ['First', 2024, 2025, 'First Year', 'A', false],
            ['First', 2020, 2021, 'First Year', null, true],
        ], array_map(fn ($semester) => [
            $semester['semester'], $semester['start_year'], $semester['end_year'], $semester['year_level'], $semester['section'], $semester['old'],
        ], $response->json('semesters')));

        $now = collect($response->json('semesters.0.subjects'))->keyBy('subject_code');
        $this->assertSame([
            'id' => $this->takes['IT 201'], 'subject_code' => 'IT 201', 'title' => 'Data Structures', 'units' => 3,
            'instructor' => 'Ana T. Lopez', 'midterm' => '1.5', 'final' => '1.3', 'rating' => '1.4',
            'status' => 'passed', 'can_evaluate' => false,
        ], $now['IT 201']);

        $grades = fn (string $code) => [$now[$code]['midterm'], $now[$code]['final'], $now[$code]['rating'], $now[$code]['status'], $now[$code]['can_evaluate']];
        // Released, but not evaluated yet: the grades themselves are never sent.
        $this->assertSame([null, null, null, 'evaluation_required', true], $grades('IT 202'));
        // Evaluated, with only the midterm released.
        $this->assertSame(['2.0', null, null, 'pending', false], $grades('IT 203'));
        // No instructor, so there is nobody to evaluate.
        $this->assertSame([null, null, null, 'evaluation_required', false], $grades('IT 204'));
        // NSTP has no evaluation, and its own submissions and instructor.
        $this->assertSame(['1.8', null, null, 'pending', false], $grades('NSTP 1'));
        $this->assertSame('Ana T. Lopez', $now['NSTP 1']['instructor']);

        // Summer and the first school years have no evaluation either.
        $response->assertJsonPath('semesters.1.subjects.0.rating', '5.0')
            ->assertJsonPath('semesters.1.subjects.0.status', 'failed')
            ->assertJsonPath('semesters.2.subjects.0.rating', '0.0')
            ->assertJsonPath('semesters.2.subjects.0.status', 'dropped');
    }

    public function test_old_records_have_one_grade_per_subject(): void
    {
        $old = $this->as($this->juan)->getJson('/api/v1/grades')->json('semesters.3.subjects');

        $this->assertSame([
            ['ENG 1', '1.5', 'passed'],
            ['MATH 1', '5.0', 'failed'],
            ['PE 1', '0.0', 'dropped'],
            ['HIST 1', null, 'pending'],
        ], array_map(fn ($subject) => [$subject['subject_code'], $subject['rating'], $subject['status']], $old));
        $this->assertNull($old[0]['midterm']);
        $this->assertNull($old[0]['instructor']);
    }

    public function test_the_website_shows_the_same_record(): void
    {
        $web = $this->actingAs($this->juan)->postJson('/enrollment-record')->assertOk()->json('record');
        $app = $this->as($this->juan)->getJson('/api/v1/grades')->json('semesters');

        $this->assertSame(array_map(fn ($semester) => (string) $semester['id'], $web), array_column($app, 'id'));
        $this->assertSame(
            array_map(fn ($semester) => array_column($semester['subjects'], 'id'), $web),
            array_map(fn ($semester) => array_column($semester['subjects'], 'id'), $app),
        );

        $this->actingAs($this->person('2026-00999', 'student', 'New', null, 'Student'))->postJson('/enrollment-record')
            ->assertForbidden()->assertJsonPath('error', 'You have no enrollment record.');
    }

    public function test_who_gets_grades(): void
    {
        $this->getJson('/api/v1/grades')->assertUnauthorized();
        $this->getJson('/api/v1/evaluation')->assertUnauthorized();
        $this->as($this->ana)->getJson('/api/v1/grades')->assertForbidden();
        $this->as($this->person('2026-00999', 'student', 'New', null, 'Student'))->getJson('/api/v1/grades')
            ->assertOk()->assertExactJson(['needs_details' => false, 'semesters' => []]);

        // As on the website: personal details first, then the record.
        DB::table('user_information')->where('user_id', $this->juan->id)->update(['civil_status' => null]);
        $this->as($this->juan)->getJson('/api/v1/grades')->assertOk()->assertExactJson(['needs_details' => true, 'semesters' => []]);
    }

    public function test_home_hears_only_about_newly_released_grades(): void
    {
        // Data Structures: midterm released long ago, final last week. Networking: midterm just now.
        DB::table('grade_submissions')->where('year_section_subjects_id', 1)
            ->update(['midterm_deployed_at' => '2026-10-20 08:00:00', 'final_deployed_at' => '2026-12-03 08:00:00']);
        DB::table('grade_submissions')->where('year_section_subjects_id', 2)
            ->update(['midterm_deployed_at' => '2026-12-09 08:00:00', 'final_deployed_at' => '2026-12-09 08:00:00']);
        DB::table('grade_submissions')->where('year_section_subjects_id', 3)->update(['midterm_deployed_at' => '2026-12-10 08:00:00']);

        // Web Development's two wait on one instructor; Capstone has nobody to evaluate.
        $this->as($this->juan)->getJson('/api/v1/grades/new')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['midterm' => 2, 'final' => 2, 'visible' => 2, 'to_evaluate' => 1, 'evaluation_open' => true]);

        DB::table('evaluation')->update(['status' => 'closed']);
        $this->getJson('/api/v1/grades/new')->assertJsonPath('evaluation_open', false)->assertJsonPath('to_evaluate', 1);

        // Two weeks later nothing is new.
        $this->travelTo(now('Asia/Manila')->setDate(2026, 12, 25)->setTime(9, 0));
        $this->getJson('/api/v1/grades/new')->assertExactJson(['midterm' => 0, 'final' => 0, 'visible' => 0, 'to_evaluate' => 0, 'evaluation_open' => false]);

        DB::table('school_years')->update(['is_current' => false]);
        $this->getJson('/api/v1/grades/new')->assertOk()->assertJsonPath('midterm', 0);
        $this->as($this->ana)->getJson('/api/v1/grades/new')->assertForbidden();
    }

    public function test_the_open_evaluation_lists_the_students_instructors(): void
    {
        $response = $this->as($this->juan)->getJson('/api/v1/evaluation')->assertOk()
            ->assertJsonPath('evaluation', ['semester' => 'First', 'start_year' => 2026, 'end_year' => 2027, 'end_date' => '2026-12-20', 'questions' => 3]);

        // Not the class without an instructor, nor NSTP or other semesters.
        $this->assertSame([
            ['id' => $this->takes['IT 201'], 'instructor' => 'Ana T. Lopez', 'subject_code' => 'IT 201', 'title' => 'Data Structures', 'submitted' => true, 'answered' => 3],
            ['id' => $this->takes['IT 202'], 'instructor' => 'Ana T. Lopez', 'subject_code' => 'IT 202', 'title' => 'Web Development', 'submitted' => false, 'answered' => 0],
            ['id' => $this->takes['IT 203'], 'instructor' => 'Jose Ramos', 'subject_code' => 'IT 203', 'title' => 'Networking', 'submitted' => true, 'answered' => 3],
        ], $response->json('classes'));

        $this->as($this->ana)->getJson('/api/v1/evaluation')->assertForbidden();
    }

    public function test_a_draft_is_kept_and_then_submitted_once(): void
    {
        $path = "/api/v1/evaluation/{$this->takes['IT 202']}";
        $this->as($this->juan)->getJson($path)->assertOk()
            ->assertJsonPath('submitted', false)
            ->assertJsonPath('min_words', 10)
            ->assertJsonPath('criteria', [
                ['id' => 1, 'title' => 'Teaching', 'questions' => [['id' => 1, 'text' => 'Explains clearly.'], ['id' => 2, 'text' => 'Knows the subject.']]],
                ['id' => 2, 'title' => 'Attitude', 'questions' => [['id' => 3, 'text' => 'Is fair.']]],
            ])
            ->assertJsonPath('strengths', '');

        // A rating over 5 and another evaluation's question are left out.
        $this->putJson("{$path}/draft", ['answers' => [1 => 5, 2 => 9, 99 => 4], 'strengths' => 'Explains well', 'weaknesses' => ''])->assertOk();
        $this->getJson($path)->assertJsonPath('answers', [1 => 5])->assertJsonPath('strengths', 'Explains well');
        $this->assertSame(1, $this->getJson('/api/v1/evaluation')->json('classes.1.answered'));
        // It's the website's draft.
        $this->assertDatabaseHas('student_drafts', ['student_id' => $this->juan->id, 'student_subject_id' => $this->takes['IT 202'], 'evaluation_id' => 1]);

        $this->postJson("{$path}/submit", ['answers' => [1 => 5, 2 => 4], 'strengths' => 'Too short', 'weaknesses' => self::COMMENT])
            ->assertUnprocessable()->assertJsonValidationErrors(['answers', 'strengths'])->assertJsonMissingValidationErrors('weaknesses');
        $this->assertDatabaseMissing('evaluation_feedback', ['student_subject_id' => $this->takes['IT 202']]);

        $whole = ['answers' => [1 => 5, 2 => 4, 3 => 3], 'strengths' => self::COMMENT, 'weaknesses' => self::COMMENT];
        $this->postJson("{$path}/submit", $whole)->assertOk()
            ->assertJsonPath('submitted', true)->assertJsonPath('answers', [1 => 5, 2 => 4, 3 => 3])->assertJsonPath('weaknesses', self::COMMENT);
        $this->assertDatabaseMissing('student_drafts', ['student_id' => $this->juan->id]);
        $this->assertDatabaseHas('student_answers', ['student_subject_id' => $this->takes['IT 202'], 'evaluation_question_id' => 2, 'rating' => 4, 'anonymous' => 1]);
        // The feedback's analysis ran with it, as on the website.
        $this->assertDatabaseHas('evaluation_feedback', ['student_subject_id' => $this->takes['IT 202'], 'anonymous' => 1, 'sentiment' => 'neutral']);

        // Final: neither a second submission nor a late draft changes it.
        $this->postJson("{$path}/submit", $whole)->assertConflict()->assertJsonPath('code', 'ALREADY_SUBMITTED');
        $this->putJson("{$path}/draft", ['answers' => [1 => 1]])->assertConflict();
        $this->assertSame(3, DB::table('student_answers')->where('student_subject_id', $this->takes['IT 202'])->count());

        // And the grade shows now.
        $subject = collect($this->getJson('/api/v1/grades')->json('semesters.0.subjects'))->firstWhere('subject_code', 'IT 202');
        $this->assertSame(['1.0', '1.2', '1.1', 'passed'], [$subject['midterm'], $subject['final'], $subject['rating'], $subject['status']]);
    }

    public function test_only_the_students_own_class_in_the_open_evaluation_can_be_evaluated(): void
    {
        $whole = ['answers' => [1 => 5, 2 => 4, 3 => 3], 'strengths' => self::COMMENT, 'weaknesses' => self::COMMENT];

        // Another student's class, one without an instructor, and one from another semester.
        foreach ([$this->pedroInWeb, $this->takes['IT 204'], $this->takes['IT 150']] as $id) {
            $this->as($this->juan)->getJson("/api/v1/evaluation/{$id}")->assertNotFound();
            $this->putJson("/api/v1/evaluation/{$id}/draft", ['answers' => [1 => 5]])->assertNotFound();
            $this->postJson("/api/v1/evaluation/{$id}/submit", $whole)->assertNotFound();
        }

        DB::table('evaluation')->update(['status' => 'closed']);
        $this->postJson("/api/v1/evaluation/{$this->takes['IT 202']}/submit", $whole)->assertNotFound();
        $this->getJson('/api/v1/evaluation')->assertOk()->assertExactJson(['evaluation' => null, 'classes' => []]);
        $this->assertFalse(collect($this->getJson('/api/v1/grades')->json('semesters.0.subjects'))->contains('can_evaluate', true));
        $this->assertSame(2, DB::table('evaluation_feedback')->count());
    }

    public function test_the_websites_form_still_submits_once(): void
    {
        $id = $this->takes['IT 202'];
        $form = ['evaluation_id' => 1, 'student_subject_id' => $id, 'answers' => [1 => 5, 2 => 4, 3 => 3], 'strengths' => self::COMMENT, 'weaknesses' => self::COMMENT];
        DB::table('student_drafts')->insert(['student_id' => $this->juan->id, 'evaluation_id' => 1, 'student_subject_id' => $id, 'answers' => '{"1":5}']);

        $this->actingAs($this->juan)->post('/student/evaluation/submit', $form)->assertRedirect(route('student.evaluation'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('evaluation_feedback', ['student_subject_id' => $id, 'student_id' => $this->juan->id, 'strengths' => self::COMMENT, 'anonymous' => 1]);
        $this->assertDatabaseCount('student_drafts', 0);

        $this->post('/student/evaluation/submit', $form)->assertRedirect(route('student.evaluation'))
            ->assertSessionHasErrors(['error' => 'You have already submitted this evaluation.']);
        $this->assertSame(3, DB::table('student_answers')->where('student_subject_id', $id)->count());

        // Final: a late draft is refused, and the form opens what was submitted.
        $this->postJson('/draft/save', [...$form, 'anonymous' => false])->assertConflict();
        $this->assertDatabaseCount('student_drafts', 0);
        $this->get("/student_eval_question/{$id}")->assertRedirect(route('student.eval_question_preview', ['evaluationId' => 1, 'studentSubjectId' => $id]));
    }

    public function test_the_websites_form_refuses_an_incomplete_evaluation(): void
    {
        $id = $this->takes['IT 202'];
        $form = ['evaluation_id' => 1, 'student_subject_id' => $id, 'answers' => [1 => 5, 2 => 4, 3 => 3], 'strengths' => self::COMMENT, 'weaknesses' => self::COMMENT];
        $this->actingAs($this->juan)->from("/student_eval_question/{$id}");

        foreach ([
            [['answers' => [1 => 5, 2 => 4]], 'Answer every question before you submit.'],
            // Ratings outside 1 to 5, or for a question that isn't in this evaluation, don't count.
            [['answers' => [1 => 5, 2 => 4, 3 => 6]], 'Answer every question before you submit.'],
            [['answers' => [1 => 5, 2 => 4, 3 => 0]], 'Answer every question before you submit.'],
            [['answers' => [1 => 5, 2 => 4, 99 => 5]], 'Answer every question before you submit.'],
            [['weaknesses' => 'None at all.'], 'Write at least 10 words in each comment.'],
        ] as [$change, $message]) {
            $this->post('/student/evaluation/submit', [...$form, ...$change])
                ->assertRedirect("/student_eval_question/{$id}")->assertSessionHasErrors(['error' => $message]);
        }
        $this->assertDatabaseMissing('evaluation_feedback', ['student_subject_id' => $id]);
        $this->assertDatabaseMissing('student_answers', ['student_subject_id' => $id]);

        // An unfinished draft is fine; ratings that can't be are left out of it.
        $this->postJson('/draft/save', [...$form, 'answers' => [1 => 5, 2 => 9], 'weaknesses' => '', 'anonymous' => false])->assertOk();
        $this->assertSame([1 => 5], StudentDraft::where('student_subject_id', $id)->sole()->answers);
    }

    public function test_the_websites_form_is_only_for_the_students_own_class_in_the_open_evaluation(): void
    {
        $whole = ['evaluation_id' => 1, 'answers' => [1 => 5, 2 => 4, 3 => 3], 'strengths' => self::COMMENT, 'weaknesses' => self::COMMENT, 'anonymous' => false];
        $refused = function (int $id, array $form) {
            $this->get("/student_eval_question/{$id}")->assertRedirect(route('student.evaluation'));
            $this->postJson('/draft/save', $form)->assertNotFound()->assertJsonPath('message', "This evaluation isn't open anymore.");
            $this->post('/student/evaluation/submit', $form)->assertRedirect(route('student.evaluation'))
                ->assertSessionHasErrors(['error' => "This evaluation isn't open. Your answers weren't submitted."]);
        };
        $this->actingAs($this->juan);

        // Another student's class, one without an instructor, and one from another semester.
        foreach ([$this->pedroInWeb, $this->takes['IT 204'], $this->takes['IT 150']] as $id) {
            $refused($id, [...$whole, 'student_subject_id' => $id]);
        }

        // Their own class, under another evaluation.
        $id = $this->takes['IT 202'];
        DB::table('evaluation')->insert(['id' => 2, 'school_year_id' => 3, 'start_date' => '2026-06-01', 'end_date' => '2026-06-20', 'status' => 'closed']);
        $this->post('/student/evaluation/submit', [...$whole, 'evaluation_id' => 2, 'student_subject_id' => $id])->assertSessionHasErrors('error');

        $this->get("/student_eval_question/{$id}")->assertOk();
        DB::table('evaluation')->update(['status' => 'closed']);
        $refused($id, [...$whole, 'student_subject_id' => $id]);

        $this->assertSame(2, DB::table('evaluation_feedback')->count());
        $this->assertDatabaseCount('student_drafts', 0);
    }

    // ------------------------------------------------------------------

    /** Whether final_rating exists is remembered for the whole run; other tests' databases don't have it. */
    private function forgetStoredRating(): void
    {
        (new ReflectionProperty(FinalRating::class, 'stored'))->setValue(null, null);
    }

    private function as(User $user): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('sis-app')->plainTextToken);
    }

    private function person(string $idNo, string $role, string $first, ?string $middle, string $last): User
    {
        $id = DB::table('users')->insertGetId([
            'user_id_no' => $idNo, 'user_role' => $role, 'email' => strtolower($first).'@example.test',
            'password' => Hash::make('OldPassword123'), 'password_change' => true, 'active' => true,
            'created_at' => '2026-10-26 09:00:00', 'updated_at' => '2026-10-26 09:00:00',
        ]);
        DB::table('user_information')->insert([
            'user_id' => $id, 'first_name' => $first, 'middle_name' => $middle, 'last_name' => $last, 'civil_status' => 'Single',
        ]);

        return User::findOrFail($id);
    }

    private function seedSchool(): void
    {
        $this->ana = $this->person('FAC-0042', 'faculty', 'ANA', 'TORRES', 'LOPEZ');
        $jose = $this->person('FAC-0043', 'faculty', 'Jose', null, 'Ramos');
        $this->juan = $this->person('2023-00123', 'student', 'JUAN', 'PEREZ', 'DELA CRUZ');
        $this->pedro = $this->person('2023-00124', 'student', 'Pedro', null, 'Cruz');
        DB::table('faculty')->insert([['faculty_id' => $this->ana->id], ['faculty_id' => $jose->id]]);

        DB::table('semesters')->insert([['id' => 1, 'semester_name' => 'First'], ['id' => 2, 'semester_name' => 'Second'], ['id' => 3, 'semester_name' => 'Summer']]);
        DB::table('year_level')->insert([['id' => 1, 'year_level_name' => 'First Year'], ['id' => 2, 'year_level_name' => 'Second Year'], ['id' => 3, 'year_level_name' => 'Third Year']]);
        DB::table('school_years')->insert([
            ['id' => 1, 'semester_id' => 1, 'start_year' => 2024, 'end_year' => 2025, 'is_current' => false],
            ['id' => 3, 'semester_id' => 3, 'start_year' => 2025, 'end_year' => 2026, 'is_current' => false],
            ['id' => 4, 'semester_id' => 1, 'start_year' => 2026, 'end_year' => 2027, 'is_current' => true],
        ]);
        DB::table('year_section')->insert([
            ['id' => 1, 'school_year_id' => 1, 'course_id' => 1, 'year_level_id' => 1, 'section' => 'A'],
            ['id' => 3, 'school_year_id' => 3, 'course_id' => 1, 'year_level_id' => 2, 'section' => 'A'],
            ['id' => 4, 'school_year_id' => 4, 'course_id' => 1, 'year_level_id' => 3, 'section' => 'A'],
        ]);

        // Subject, section, instructor, midterm, final, submission.
        $both = ['midterm_status' => 'deployed', 'final_status' => 'deployed'];
        $classes = [
            ['IT 201', 'Data Structures', 4, $this->ana->id, 1.5, 1.3, $both],
            ['IT 202', 'Web Development', 4, $this->ana->id, 1.0, 1.2, $both],
            ['IT 203', 'Networking', 4, $jose->id, 2.0, 2.4, ['midterm_status' => 'deployed', 'final_status' => 'submitted']],
            ['IT 204', 'Capstone', 4, null, 1.0, 1.0, $both],
            ['NSTP 1', 'National Service Training Program 1', 4, null, 1.8, 1.9, null],
            ['IT 150', 'Statistics', 3, $jose->id, 3.5, 3.5, null],
            ['IT 101', 'Introduction to Computing', 1, $jose->id, 2.0, 0.0, null],
        ];
        $enrollments = [];
        foreach ([1, 3, 4] as $section) {
            $enrollments[$section] = DB::table('enrolled_students')->insertGetId(['student_id' => $this->juan->id, 'year_section_id' => $section]);
        }
        foreach ($classes as $index => [$code, $title, $section, $faculty, $midterm, $final, $submission]) {
            $id = $index + 1;
            DB::table('subjects')->insert(['id' => $id, 'type' => str_starts_with($code, 'NSTP') ? 'NSTP' : null, 'subject_code' => $code, 'descriptive_title' => $title, 'credit_units' => 3]);
            DB::table('year_section_subjects')->insert(['id' => $id, 'year_section_id' => $section, 'faculty_id' => $faculty, 'subject_id' => $id, 'day' => 'Monday', 'start_time' => '07:30', 'end_time' => '09:00']);
            $this->takes[$code] = DB::table('student_subjects')->insertGetId(['enrolled_students_id' => $enrollments[$section], 'year_section_subjects_id' => $id, 'midterm_grade' => $midterm, 'final_grade' => $final]);
            if ($submission) {
                DB::table('grade_submissions')->insert(['year_section_subjects_id' => $id, ...$submission]);
            }
        }
        $pedroIn = DB::table('enrolled_students')->insertGetId(['student_id' => $this->pedro->id, 'year_section_id' => 4]);
        $this->pedroInWeb = DB::table('student_subjects')->insertGetId(['enrolled_students_id' => $pedroIn, 'year_section_subjects_id' => 2]);

        DB::table('nstp_components')->insert(['id' => 1, 'component_name' => 'cwts']);
        DB::table('nstp_sections')->insert(['id' => 1, 'nstp_component_id' => 1, 'school_year_id' => 4, 'section' => 'B']);
        DB::table('nstp_section_schedules')->insert(['id' => 1, 'nstp_section_id' => 1, 'faculty_id' => $this->ana->id]);
        DB::table('student_subject_nstp_schedule')->insert(['student_subject_id' => $this->takes['NSTP 1'], 'nstp_section_schedule_id' => 1]);
        DB::table('nstp_grade_submissions')->insert(['nstp_section_id' => 1, 'midterm_status' => 'deployed', 'final_status' => 'draft']);

        DB::table('evaluation')->insert(['id' => 1, 'school_year_id' => 4, 'start_date' => '2026-12-01', 'end_date' => '2026-12-20', 'status' => 'active']);
        DB::table('evaluation_questions')->insert(array_map(fn ($row) => array_combine(
            ['id', 'evaluation_session_id', 'question_id', 'criteria_id', 'question_text', 'question_position', 'criteria_title', 'criteria_position'], $row,
        ), [
            [3, 1, 3, 2, 'Is fair.', 1, 'Attitude', 2],
            [2, 1, 2, 1, 'Knows the subject.', 2, 'Teaching', 1],
            [1, 1, 1, 1, 'Explains clearly.', 1, 'Teaching', 1],
        ]));
        foreach (['IT 201', 'IT 203'] as $code) {
            $of = ['student_id' => $this->juan->id, 'student_subject_id' => $this->takes[$code]];
            DB::table('student_answers')->insert(array_map(fn ($question) => [...$of, 'evaluation_question_id' => $question, 'rating' => 5], [1, 2, 3]));
            DB::table('evaluation_feedback')->insert([...$of, 'evaluation_session_id' => 1, 'strengths' => self::COMMENT, 'weaknesses' => self::COMMENT]);
        }

        $old = fn (string $code, string $subject, ?float $grade) => [
            'school_year' => '2020-2021', 'semester' => 'FIRST', 'year_level' => 'FIRST YEAR', 'id_no' => '2023-00123',
            'subject_code' => $code, 'subject' => $subject, 'units' => 3, 'grade' => $grade,
        ];
        DB::table('student_grades')->insert([
            $old('ENG 1', 'Purposive Communication', 1.5), $old('MATH 1', 'Mathematics in the Modern World', 5.0),
            $old('PE 1', 'Physical Fitness', 0.0), $old('HIST 1', 'Readings in Philippine History', null),
        ]);
    }

    /** What grades and evaluations read besides the shared tables. */
    private function createGradeTables(): void
    {
        Schema::table('user_information', fn (Blueprint $table) => $table->string('civil_status')->nullable());
        Schema::table('subjects', fn (Blueprint $table) => $table->integer('credit_units')->nullable());
        Schema::table('student_subjects', function (Blueprint $table) {
            $table->double('midterm_grade')->nullable();
            $table->double('final_grade')->nullable();
            $table->decimal('final_rating', 3, 1)->nullable();
            $table->string('remarks')->nullable();
        });
        Schema::create('year_level', function (Blueprint $table) {
            $table->id();
            $table->string('year_level_name');
        });
        Schema::create('grade_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subjects_id');
            $table->boolean('is_deployed')->default(false);
            foreach (['deployed_at', 'midterm_deployed_at', 'final_deployed_at'] as $column) {
                $table->dateTime($column)->nullable();
            }
            $table->string('midterm_status')->default('draft');
            $table->string('final_status')->default('draft');
        });
        Schema::create('nstp_grade_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nstp_section_id');
            $table->string('midterm_status')->default('draft');
            $table->string('final_status')->default('draft');
        });
        Schema::create('student_grades', function (Blueprint $table) {
            $table->id();
            foreach (['school_year', 'semester', 'year_level', 'id_no', 'subject_code', 'subject'] as $column) {
                $table->string($column)->nullable();
            }
            $table->integer('units')->nullable();
            $table->decimal('grade', 3, 1)->nullable();
        });
        foreach ([
            '2025_06_23_110802_create_evaluation_table', '2025_06_25_112409_create_evaluation_questions_table',
            '2025_07_03_121130_create_student_answers_table', '2025_07_03_121258_create_evaluation_feedback_table',
            '2025_07_03_155406_create_student_drafts_table', '2026_03_01_111201_create_feedback_categories_table',
            '2026_03_01_111229_create_feedback_keywords_table', '2026_03_01_111236_create_feedback_analyses_table',
            '2026_03_01_195134_create_unknown_feedback_keywords_table', '2026_03_01_211605_add_sentiment_to_feedback_keywords_table',
            '2026_03_01_221040_add_sentiment_fields_to_evaluation_feedback_table',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
    }
}
