<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogNstpDirectorActivity;
use App\Models\User;
use App\Services\GradeReleaseNotices;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/**
 * Program heads open and review only the grades of their own department's
 * instructors. The instructor's department decides, as it does for the list on
 * Submitted Grades, not the program the class is for.
 */
class SubmittedGradesDepartmentTest extends TestCase
{
    use UsesAppDatabase;

    /** Instructor of department 1: a class of their own program, and one of department 2's. */
    private const OWN = [1, 2];

    /** Instructor of department 2 (3, and 4 for department 1's program), one without a department, and nobody. */
    private const OTHERS = [3, 4, 5, 6];

    private const REFUSAL = 'This belongs to another department. You can only open and review the grades of your own department.';

    /** Each button, the status it works from and the one it leads to. */
    private const BUTTONS = [
        ['verify.grades.{p}', 'submitted', 'verified'],
        ['grade-verification.unverify-{p}', 'verified', 'submitted'],
        ['reject.grades-{p}', 'submitted', 'rejected'],
        ['unreject.grades-{p}', 'rejected', 'submitted'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->withoutMiddleware([EnsurePasswordChanged::class, HandleInertiaRequests::class, LogNstpDirectorActivity::class]);
        DB::connection()->getPdo()->sqliteCreateFunction('SHA2', fn ($value, $bits) => hash("sha{$bits}", (string) $value), 2);
        $this->mock(GradeReleaseNotices::class)->shouldReceive('send');
        $this->addMissingTables();
        $this->seedSchool();
    }

    public function test_the_buttons_refuse_another_departments_grades(): void
    {
        foreach ([$this->person('program_head', 1), $this->person('program_head', null)] as $head) {
            $classes = $head->Faculty->department_id ? self::OTHERS : [...self::OWN, ...self::OTHERS];

            foreach ($this->presses($classes) as $case => [$url, $class, $period, $from]) {
                DB::table('grade_submissions')->update(["{$period}_status" => $from]);
                $before = $this->grades();

                $this->actingAs($head)->postJson($url, ['message' => 'No.', 'deploy_days' => 14])->assertForbidden()->assertJson(['message' => self::REFUSAL]);

                $this->assertEquals($before, $this->grades(), $case);
            }
        }
    }

    public function test_the_buttons_still_work_for_their_own_instructors(): void
    {
        $this->actingAs($this->person('program_head', 1));

        foreach ($this->presses(self::OWN) as $case => [$url, $class, $period, $from, $to]) {
            DB::table('grade_submissions')->update(["{$period}_status" => $from]);

            $this->post($url, ['message' => 'No.', 'deploy_days' => 14])->assertOk();

            $this->assertSame($to, DB::table('grade_submissions')->where('year_section_subjects_id', $class)->value("{$period}_status"), $case);
        }
    }

    public function test_another_departments_grades_cannot_be_opened(): void
    {
        $this->actingAs($this->person('program_head', 1));

        foreach (['teacher-2', 'teacher-3'] as $teacher) {
            $this->assertRefused($this->get($this->page($teacher)));
            $this->assertRefused($this->postJson($this->page($teacher), ['schoolYearId' => 1, 'facultyId' => $this->id($teacher)]));
            // An own class, or none at all, doesn't open them either.
            $this->assertRefused($this->get($this->page($teacher, 1)));
            $this->assertRefused($this->get($this->page($teacher, 99)));
        }
        foreach (self::OTHERS as $class) {
            $this->assertRefused($this->get($this->page('teacher-1', $class)));
            $this->assertRefused($this->postJson('/submitted-grades/subject-students', ['yearSectionSubjectsId' => $class]));
        }
    }

    public function test_a_number_sent_as_a_list_does_not_get_around_it(): void
    {
        $this->actingAs($this->person('program_head', 1));

        $grades = $this->postJson('/submitted-grades/subject-students', ['yearSectionSubjectsId' => [3]])->json('*.midterm_grade');
        $this->assertNotContains(1.3, $grades ?? []);

        $classes = $this->postJson($this->page('teacher-2'), ['schoolYearId' => 1, 'facultyId' => [$this->id('teacher-2')]])->json('*.id');
        $this->assertSame([], array_intersect($classes ?? [], self::OTHERS));
    }

    public function test_their_own_instructors_grades_still_open(): void
    {
        $this->actingAs($this->person('program_head', 1));

        $this->open($this->page('teacher-1'))->assertOk()->assertJsonPath('component', 'Grades/FacultySubjects')->assertJsonPath('props.faculty.user_id_no', 'teacher-1');
        $this->postJson($this->page('teacher-1'), ['schoolYearId' => 1, 'facultyId' => $this->id('teacher-1')])->assertOk()->assertJsonCount(2);

        foreach (self::OWN as $class) {
            $this->open($this->page('teacher-1', $class))->assertOk()->assertJsonPath('component', 'Grades/SubjectStudentLIst')->assertJsonPath('props.subject.id', $class);
            $this->postJson('/submitted-grades/subject-students', ['yearSectionSubjectsId' => $class])->assertOk()->assertJsonCount(1);
        }
    }

    public function test_the_list_is_always_their_own_department(): void
    {
        $list = fn (?int $asked) => $this->postJson('/faculty-list/submitted-grades', ['schoolYearId' => 1, 'departmentId' => $asked])->assertOk()->json('*.user_id_no');

        $this->actingAs($this->person('program_head', 1));
        $this->assertSame([['teacher-1'], ['teacher-1'], ['teacher-1']], [$list(1), $list(2), $list(null)]);

        // Without a department there is nobody to list, not everybody else without one.
        $this->actingAs($this->person('program_head', null));
        $this->open('/submitted-grades')->assertOk();
        $this->assertSame([[], []], [$list(1), $list(null)]);
    }

    public function test_the_registrar_and_nstp_director_are_not_limited(): void
    {
        $this->actingAs($this->person('registrar', 1));
        foreach ([...self::OWN, ...self::OTHERS] as $class) {
            DB::table('grade_submissions')->update(['midterm_status' => 'verified']);
            $this->post(route('deploy.midterm-grades', $class))->assertOk();
            $this->assertSame('deployed', DB::table('grade_submissions')->where('year_section_subjects_id', $class)->value('midterm_status'));
        }

        $this->actingAs($this->person('nstp_director', 1));
        foreach (['teacher-1', 'teacher-2', 'teacher-3'] as $teacher) {
            $this->open($this->page($teacher))->assertOk()->assertJsonPath('component', 'Grades/Nstp/FacultySubjects');
        }
    }

    private function assertRefused(TestResponse $response): void
    {
        $response->assertForbidden();
        $this->assertStringContainsString('another department', html_entity_decode($response->getContent()));
        $this->assertStringNotContainsString('private@example.test', $response->getContent());
    }

    /** Every button on each of these classes, for both periods. */
    private function presses(array $classes): array
    {
        $presses = [];
        foreach ($classes as $class) {
            foreach (['midterm', 'final'] as $period) {
                foreach (self::BUTTONS as [$name, $from, $to]) {
                    $name = str_replace('{p}', $period, $name);
                    $presses["{$name}, class {$class}"] = [route($name, $class), $class, $period, $from, $to];
                }
            }
        }

        return $presses;
    }

    private function page(string $teacher, ?int $class = null): string
    {
        return "/submitted-grades/2026-2027/First/{$teacher}".($class ? '/'.hash('sha256', (string) $class) : '');
    }

    private function open(string $url): TestResponse
    {
        return $this->get($url, ['X-Inertia' => 'true']);
    }

    private function grades(): array
    {
        return DB::table('grade_submissions')->orderBy('id')->get()->all();
    }

    private function id(string $idNo): int
    {
        return DB::table('users')->where('user_id_no', $idNo)->value('id');
    }

    private function person(string $role, ?int $departmentId = null, ?string $idNo = null): User
    {
        $id = DB::table('users')->insertGetId(['user_id_no' => $idNo ?? uniqid($role), 'user_role' => $role, 'password' => 'not-a-real-password']);
        DB::table('user_information')->insert(['user_id' => $id, 'first_name' => 'Some', 'last_name' => $idNo ?? 'One', 'email_address' => 'private@example.test']);
        if ($role !== 'student') {
            DB::table('faculty')->insert(['faculty_id' => $id, 'department_id' => $departmentId]);
        }

        return User::findOrFail($id);
    }

    private function addMissingTables(): void
    {
        Schema::table('year_section_subjects', fn (Blueprint $table) => $table->string('class_code')->nullable());
        Schema::table('student_subjects', function (Blueprint $table) {
            $table->double('midterm_grade')->nullable();
            $table->double('final_grade')->nullable();
            $table->decimal('final_rating', 3, 1)->nullable();
        });
        Schema::table('school_years', fn (Blueprint $table) => $table->unsignedTinyInteger('midterm_deploy_days')->nullable());
        Schema::create('grade_submissions', function (Blueprint $table) {
            $table->id();
            $table->dateTime('midterm_deploy_at')->nullable();
            $table->boolean('midterm_held')->default(false);
            $table->boolean('final_held')->default(false);
            $table->foreignId('year_section_subjects_id');
            foreach (['submitted', 'verified', 'rejected', 'deployed'] as $step) {
                $table->boolean("is_{$step}")->default(false);
                $table->dateTime("{$step}_at")->nullable();
            }
            foreach (['midterm', 'final'] as $period) {
                $table->string("{$period}_status")->default('draft');
                foreach (['submitted', 'verified', 'deployed'] as $step) {
                    $table->dateTime("{$period}_{$step}_at")->nullable();
                }
                $table->text("{$period}_rejection_message")->nullable();
            }
            $table->timestamps();
        });
    }

    private function seedSchool(): void
    {
        DB::table('semesters')->insert(['id' => 1, 'semester_name' => 'First']);
        DB::table('school_years')->insert(['id' => 1, 'semester_id' => 1, 'start_year' => 2026, 'end_year' => 2027]);
        DB::table('subjects')->insert(['id' => 1, 'subject_code' => 'GE 1', 'descriptive_title' => 'Ethics']);
        foreach ([1 => 'BSIT', 2 => 'BSBA'] as $id => $program) {
            DB::table('department')->insert(['id' => $id, 'department_name' => $program, 'department_name_abbreviation' => $program]);
            DB::table('course')->insert(['id' => $id, 'department_id' => $id, 'course_name' => $program, 'course_name_abbreviation' => $program]);
            DB::table('year_section')->insert(['id' => $id, 'school_year_id' => 1, 'course_id' => $id, 'year_level_id' => 1, 'section' => 'A']);
        }

        // So a person's id and the id of their details are never the same number.
        DB::table('user_information')->insert(['id' => 100, 'user_id' => 0]);
        $first = $this->person('faculty', 1, 'teacher-1')->id;
        $second = $this->person('faculty', 2, 'teacher-2')->id;
        $third = $this->person('nstp_faculty', null, 'teacher-3')->id;
        $student = $this->person('student', null, 'student-1')->id;
        DB::table('enrolled_students')->insert(['id' => 1, 'student_id' => $student, 'year_section_id' => 1]);

        foreach ([1 => [1, $first], 2 => [2, $first], 3 => [2, $second], 4 => [1, $second], 5 => [1, $third], 6 => [1, null]] as $id => [$section, $teacher]) {
            DB::table('year_section_subjects')->insert(['id' => $id, 'year_section_id' => $section, 'faculty_id' => $teacher, 'subject_id' => 1, 'day' => 'TBA', 'start_time' => 'TBA', 'end_time' => 'TBA']);
            DB::table('student_subjects')->insert(['enrolled_students_id' => 1, 'year_section_subjects_id' => $id, 'midterm_grade' => 1 + $id / 10, 'final_grade' => 2.5]);
            DB::table('grade_submissions')->insert(['year_section_subjects_id' => $id]);
        }
    }
}
