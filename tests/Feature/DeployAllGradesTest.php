<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GradeReleaseNotices;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** The registrar's "Deploy all": which verified grades it takes, and which it leaves alone. */
class DeployAllGradesTest extends TestCase
{
    use UsesAppDatabase;

    /** What the students were told about, e.g. "class 1 midterm". */
    private array $told = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->createGradeTables();
        $this->travelTo(now('Asia/Manila')->setDate(2026, 10, 26)->setTime(8, 0));
        $this->mock(GradeReleaseNotices::class, function ($mock) {
            $mock->shouldReceive('send')->andReturnUsing(fn ($id, $period) => (int) (bool) ($this->told[] = "class {$id} {$period}"));
            $mock->shouldReceive('sendNstp')->andReturnUsing(fn ($id, $period) => (int) (bool) ($this->told[] = "nstp {$id} {$period}"));
        });
        $this->seedClasses();
    }

    public function test_it_lists_what_goes_out_and_what_is_left_alone_and_why(): void
    {
        $midterm = $this->preview('midterm')->assertOk();
        $midterm->assertJsonPath('classes', [1, 2])->assertJsonPath('sections', [])
            ->assertJsonPath('teachers', 2)->assertJsonPath('students', 4)->assertJsonPath('dated', 1);
        $this->assertSame([
            ['class-4', 'Ethics', 'BSIT-1D', 'held', 0],
            ['class-5', 'Ethics', 'BSIT-1E', 'missing', 1],
        ], array_map(fn ($row) => [$row['key'], $row['title'], $row['section'], $row['reason'], $row['missing']], $midterm->json('skipped')));
        $this->assertSame(['teacher' => 'T1', 'class' => hash('sha256', '4')], $midterm->json('skipped.0.page'));
        $this->assertSame('Cruz, Teacher', $midterm->json('skipped.0.teacher'));

        // One teacher's, and NSTP finals with the rest.
        $this->preview('midterm', 102)->assertJsonPath('classes', [2])->assertJsonPath('teachers', 1)->assertJsonCount(1, 'skipped');
        $this->preview('final')->assertJsonPath('classes', [1])->assertJsonPath('sections', [1])->assertJsonPath('students', 3)->assertJsonPath('skipped', []);
        // Another school year's class is never in it.
        $this->preview('midterm', null, 2)->assertJsonPath('classes', [9]);
    }

    public function test_it_deploys_only_ready_ones_even_when_asked_for_others(): void
    {
        $this->deploy('midterm', range(1, 8), [1])->assertOk()->assertExactJson(['deployed' => 2]);

        $this->assertSame([
            1 => 'deployed', 2 => 'deployed', 3 => 'verified', 4 => 'verified', 5 => 'verified', 6 => 'submitted', 7 => 'draft', 8 => 'deployed', 9 => 'verified',
        ], DB::table('grade_submissions')->orderBy('year_section_subjects_id')->pluck('midterm_status', 'year_section_subjects_id')->all());
        $this->assertSame('2026-10-26 08:00:00', DB::table('grade_submissions')->where('year_section_subjects_id', 1)->value('midterm_deployed_at'));
        $this->assertCount(2, $this->told);
        // Finals weren't touched, and again does nothing.
        $this->assertSame('verified', DB::table('grade_submissions')->where('year_section_subjects_id', 1)->value('final_status'));
        $this->deploy('midterm', [1, 2])->assertExactJson(['deployed' => 0]);
        $this->assertCount(2, $this->told);
    }

    public function test_finals_go_out_with_nstp_and_save_the_rating(): void
    {
        $this->deploy('final', [1], [1])->assertExactJson(['deployed' => 2]);

        $this->assertSame('deployed', DB::table('nstp_grade_submissions')->value('final_status'));
        // The other one dropped by midterm, so having no final grade didn't stop the class.
        $this->assertEquals([1.8, 0.0], DB::table('student_subjects')->where('year_section_subjects_id', 1)->orderBy('id')->pluck('final_rating')->map(fn ($rating) => (float) $rating)->all());
        $this->assertCount(2, $this->told);
    }

    public function test_held_and_taken_back_grades_wait_until_deployed_one_by_one(): void
    {
        $press = fn (string $url) => $this->as('registrar')->post($url)->assertSessionHasNoErrors();

        $press(route('hold.grades', ['midterm', 1]));
        $press(route('deploy.midterm-grades', 2));
        $press(route('undeploy.midterm-grades', 2));
        $this->preview('midterm')->assertJsonPath('classes', [])->assertJsonCount(4, 'skipped');
        $this->deploy('midterm', [1, 2])->assertExactJson(['deployed' => 0]);

        $press(route('deploy.midterm-grades', 1));
        $this->assertSame(['deployed', 0], [DB::table('grade_submissions')->where('year_section_subjects_id', 1)->value('midterm_status'), (int) DB::table('grade_submissions')->where('year_section_subjects_id', 1)->value('midterm_held')]);
    }

    public function test_only_the_registrar_can_and_only_a_few_at_a_time(): void
    {
        foreach (['program_head', 'nstp_director', 'faculty', 'student'] as $role) {
            $this->as($role)->postJson(route('deploy-all'), ['period' => 'midterm', 'classes' => [1]]);
            $this->assertNotSame(200, $this->as($role)->getJson(route('deploy-all.preview', 1).'?period=midterm')->status(), $role);
        }
        $this->assertSame([], $this->told);

        $this->deploy('midterm', range(1, 21))->assertUnprocessable();
        $this->deploy('both', [1])->assertUnprocessable();
        $this->assertSame([], $this->told);
    }

    private function preview(string $period, ?int $teacher = null, int $schoolYear = 1): TestResponse
    {
        return $this->as('registrar')->getJson(route('deploy-all.preview', $schoolYear).'?'.http_build_query(['period' => $period, 'teacher' => $teacher]));
    }

    private function deploy(string $period, array $classes, array $sections = []): TestResponse
    {
        return $this->as('registrar')->postJson(route('deploy-all'), ['period' => $period, 'classes' => $classes, 'sections' => $sections]);
    }

    private function as(string $role): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs(User::where('user_role', $role)->firstOrFail());
    }

    private function seedClasses(): void
    {
        foreach (['registrar', 'program_head', 'nstp_director', 'student', 'faculty', 'faculty'] as $index => $role) {
            $id = [1, 2, 3, 4, 101, 102][$index];
            DB::table('users')->insert(['id' => $id, 'user_id_no' => $id > 100 ? 'T'.($id - 100) : $role, 'password' => 'x', 'user_role' => $role, 'password_change' => true, 'first_login_at' => now(), 'active' => true]);
            DB::table('user_information')->insert(['user_id' => $id, 'first_name' => 'TEACHER', 'last_name' => 'CRUZ']);
        }
        DB::table('semesters')->insert(['id' => 1, 'semester_name' => 'First']);
        DB::table('school_years')->insert([['id' => 1, 'semester_id' => 1, 'start_year' => 2026, 'end_year' => 2027], ['id' => 2, 'semester_id' => 1, 'start_year' => 2025, 'end_year' => 2026]]);
        DB::table('course')->insert(['id' => 1, 'course_name' => 'BSIT', 'course_name_abbreviation' => 'BSIT']);
        DB::table('subjects')->insert(['id' => 1, 'subject_code' => 'GE 1', 'descriptive_title' => 'Ethics']);

        $class = function (int $id, int $teacher, array $submission, array $grades = [[1.5, 2.0], [2.0, 2.0]], int $schoolYear = 1) {
            DB::table('year_section')->insert(['id' => $id, 'school_year_id' => $schoolYear, 'course_id' => 1, 'year_level_id' => 1, 'section' => chr(64 + $id)]);
            DB::table('year_section_subjects')->insert(['id' => $id, 'year_section_id' => $id, 'subject_id' => 1, 'faculty_id' => $teacher, 'day' => 'Monday', 'start_time' => '07:30', 'end_time' => '09:00']);
            DB::table('grade_submissions')->insert(['year_section_subjects_id' => $id, ...$submission]);
            foreach ($grades as [$midterm, $final]) {
                DB::table('student_subjects')->insert(['enrolled_students_id' => 1, 'year_section_subjects_id' => $id, 'midterm_grade' => $midterm, 'final_grade' => $final]);
            }
        };
        $verified = ['midterm_status' => 'verified'];
        $class(1, 101, $verified + ['final_status' => 'verified'], [[1.5, 2.0], [0, null]]);
        $class(2, 102, $verified);
        $class(3, 101, $verified + ['midterm_deploy_at' => '2026-11-13 08:00:00']);
        $class(4, 101, $verified + ['midterm_held' => true]);
        $class(5, 102, $verified, [[1.5, null], [null, null]]);
        $class(6, 101, ['midterm_status' => 'submitted']);
        $class(7, 101, ['midterm_status' => 'draft']);
        $class(8, 101, ['midterm_status' => 'deployed']);
        $class(9, 101, $verified, schoolYear: 2);

        DB::table('nstp_components')->insert(['id' => 1, 'component_name' => 'cwts']);
        DB::table('nstp_sections')->insert(['id' => 1, 'nstp_component_id' => 1, 'school_year_id' => 1, 'section' => 'B']);
        DB::table('nstp_section_schedules')->insert(['id' => 1, 'nstp_section_id' => 1, 'faculty_id' => 102]);
        DB::table('nstp_grade_submissions')->insert(['nstp_section_id' => 1, 'midterm_status' => 'submitted', 'final_status' => 'verified']);
        $taking = DB::table('student_subjects')->insertGetId(['enrolled_students_id' => 1, 'year_section_subjects_id' => 99, 'midterm_grade' => 1.0, 'final_grade' => 1.0]);
        DB::table('student_subject_nstp_schedule')->insert(['student_subject_id' => $taking, 'nstp_section_schedule_id' => 1]);
    }

    private function createGradeTables(): void
    {
        Schema::table('student_subjects', function (Blueprint $table) {
            $table->double('midterm_grade')->nullable();
            $table->double('final_grade')->nullable();
            $table->decimal('final_rating', 3, 1)->nullable();
        });
        foreach (['grade_submissions' => 'year_section_subjects_id', 'nstp_grade_submissions' => 'nstp_section_id'] as $name => $class) {
            Schema::create($name, function (Blueprint $table) use ($class) {
                $table->id();
                $table->foreignId($class);
                foreach (['midterm', 'final'] as $period) {
                    $table->string("{$period}_status")->default('draft');
                    foreach (['submitted', 'verified', 'deployed'] as $step) {
                        $table->dateTime("{$period}_{$step}_at")->nullable();
                    }
                }
                $table->timestamps();
            });
        }
        (require database_path('migrations/2026_12_30_120000_add_midterm_deploy_days.php'))->up();
        (require database_path('migrations/2026_12_31_100000_add_holds_to_grade_submissions.php'))->up();
    }
}
