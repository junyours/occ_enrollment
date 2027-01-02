<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogNstpDirectorActivity;
use App\Models\User;
use App\Services\GradeReleaseNotices;
use App\Services\NstpActivityLog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/**
 * Everyone who checks grades opens and reviews only those of their own
 * instructors: program heads those of their department, the GenEd coordinator
 * those of the GenEd faculty and the NSTP director those of the NSTP faculty.
 * The instructor decides, as for the list on Submitted Grades, not the subject
 * or the program the class is for.
 */
class SubmittedGradesDepartmentTest extends TestCase
{
    use UsesAppDatabase;

    /** Instructor of department 1: a class of their own program, and one of department 2's. */
    private const OWN = [1, 2];

    /** Instructor of department 2 (3, and 4 for department 1's program), one without a department, and nobody. */
    private const OTHERS = [3, 4, 5, 6];

    /** Of someone from department 1 who is in the GenEd faculty now: in both departments' programs, one not a GenEd subject. */
    private const GENED = [7, 8];

    private const REFUSAL = 'This belongs to another department. You can only open and review the grades of your own department.';

    private const TO_GENED = 'The grades of this instructor go to the GenEd coordinator.';

    private const TO_NSTP = 'The grades of this instructor go to the NSTP director.';

    private const TO_HEAD = 'The grades of this instructor go to the program head of their department.';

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

            $this->assertButtonsRefuse($head, array_diff($classes, [5]), self::REFUSAL);
            $this->assertButtonsRefuse($head, [5], self::TO_NSTP);
            $this->assertButtonsRefuse($head, self::GENED, self::TO_GENED);
        }
    }

    public function test_the_gened_coordinator_checks_only_the_gened_faculty(): void
    {
        $coordinator = $this->person('gened_coordinator', false);
        $this->assertButtonsWork($coordinator, self::GENED);
        $this->assertButtonsRefuse($coordinator, [...self::OWN, 3, 4, 6], self::TO_HEAD);
        $this->assertButtonsRefuse($coordinator, [5], self::TO_NSTP);

        $this->open('/submitted-grades')->assertOk()->assertJsonPath('component', 'Grades/SubmittedGrades');
        $this->assertSame(['teacher-4'], $this->postJson('/faculty-list/submitted-grades', ['schoolYearId' => 1, 'departmentId' => 1])->assertOk()->json('*.user_id_no'));

        $this->open($this->page('teacher-4'))->assertOk()->assertJsonPath('component', 'Grades/FacultySubjects');
        $this->postJson($this->page('teacher-4'), ['schoolYearId' => 1, 'facultyId' => $this->id('teacher-4')])->assertOk()->assertJsonCount(2);
        foreach (self::GENED as $class) {
            $this->open($this->page('teacher-4', $class))->assertOk()->assertJsonPath('component', 'Grades/SubjectStudentLIst')->assertJsonPath('props.subject.id', $class);
            $this->postJson('/submitted-grades/subject-students', ['yearSectionSubjectsId' => $class])->assertOk()->assertJsonCount(1);
            $this->postJson("/grade-submissions/settings/{$class}")->assertOk()->assertJsonPath('year_section_subjects_id', $class);
        }

        foreach (['teacher-1', 'teacher-2', 'teacher-3'] as $teacher) {
            $this->get($this->page($teacher))->assertForbidden();
            $this->postJson($this->page($teacher), ['schoolYearId' => 1, 'facultyId' => $this->id($teacher)])->assertForbidden();
        }
        // An own teacher's page doesn't open someone else's class.
        $this->get($this->page('teacher-4', 1))->assertForbidden();
        $this->postJson('/submitted-grades/subject-students', ['yearSectionSubjectsId' => 1])->assertForbidden();
    }

    public function test_the_nstp_director_also_checks_the_other_classes_of_the_nstp_faculty(): void
    {
        $log = $this->spy(NstpActivityLog::class);
        $director = $this->person('nstp_director', false);
        // The same number as the other class of this teacher.
        DB::table('nstp_components')->insert(['id' => 1, 'component_name' => 'cwts']);
        DB::table('nstp_sections')->insert(['id' => 5, 'nstp_component_id' => 1, 'school_year_id' => 1, 'section' => 'A']);
        DB::table('nstp_section_schedules')->insert(['id' => 5, 'nstp_section_id' => 5, 'faculty_id' => $this->id('teacher-3')]);
        DB::table('nstp_grade_submissions')->insert(['nstp_section_id' => 5, 'midterm_status' => 'submitted']);

        $this->assertButtonsWork($director, [5]);
        $log->shouldHaveReceived('record')->times(8);
        $log->shouldHaveReceived('record')->withArgs(fn ($action, $subject, $did) => $action === 'midterm_grades_rejected' && $did === 'rejected midterm grades of Ethics for BSIT-1A')->once();
        $this->assertButtonsRefuse($director, [...self::OWN, 3, 4, 6], self::TO_HEAD);
        $this->assertButtonsRefuse($director, self::GENED, self::TO_GENED);

        DB::table('grade_submissions')->update(['midterm_status' => 'verified', 'final_status' => 'submitted']);
        $list = $this->postJson('/nstp/faculty-list/submitted-grades', ['schoolYearId' => 1])->assertOk()->json();
        $this->assertSame(
            [['teacher-3', 2, 2, 1, 0]],
            array_map(fn ($row) => [$row['user_id_no'], $row['subjects_count'], $row['submitted_count'], $row['midterm_verified_count'], $row['final_verified_count']], $list)
        );

        $this->open($this->page('teacher-3'))->assertOk()->assertJsonPath('props.hasOtherClasses', true);
        $this->open($this->page('teacher-1'))->assertOk()->assertJsonPath('props.hasOtherClasses', false);
        $this->postJson($this->page('teacher-3'), ['schoolYearId' => 1, 'facultyId' => $this->id('teacher-3')])->assertOk()->assertJsonCount(1);
        $this->open($this->page('teacher-3', 5))->assertOk()->assertJsonPath('component', 'Grades/Nstp/SectionStudents');
        $this->open($this->page('teacher-3', 5).'?other=1')->assertOk()->assertJsonPath('component', 'Grades/SubjectStudentLIst')->assertJsonPath('props.subject.id', 5);
        $this->get($this->page('teacher-1', 1).'?other=1')->assertForbidden();
    }

    public function test_the_registrar_sees_the_other_classes_of_the_nstp_faculty_to_deploy_them(): void
    {
        $this->actingAs($this->person('registrar', 1));

        $this->assertSame(['teacher-1', 'teacher-2', 'teacher-3', 'teacher-4'], $this->getJson('/grade-submission-overview/1')->assertOk()->json('teachers.*.user_id_no'));
    }

    public function test_the_buttons_still_work_for_their_own_instructors(): void
    {
        $this->assertButtonsWork($this->person('program_head', 1), self::OWN);
    }

    public function test_another_departments_grades_cannot_be_opened(): void
    {
        $this->actingAs($this->person('program_head', 1));

        foreach (['teacher-2' => self::REFUSAL, 'teacher-3' => self::TO_NSTP, 'teacher-4' => self::TO_GENED] as $teacher => $why) {
            $this->assertRefused($this->get($this->page($teacher)), $why);
            $this->assertRefused($this->postJson($this->page($teacher), ['schoolYearId' => 1, 'facultyId' => $this->id($teacher)]), $why);
            // An own class, or none at all, doesn't open them either.
            $this->assertRefused($this->get($this->page($teacher, 1)), $why);
            $this->assertRefused($this->get($this->page($teacher, 99)), $why);
        }
        foreach ([...self::OTHERS, ...self::GENED] as $class) {
            $why = in_array($class, self::GENED, true) ? self::TO_GENED : ($class === 5 ? self::TO_NSTP : self::REFUSAL);
            $this->assertRefused($this->get($this->page('teacher-1', $class)), $why);
            $this->assertRefused($this->postJson('/submitted-grades/subject-students', ['yearSectionSubjectsId' => $class]), $why);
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

    public function test_the_registrar_and_the_nstp_sections_are_not_limited(): void
    {
        $this->actingAs($this->person('registrar', 1));
        foreach ([...self::OWN, ...self::OTHERS, ...self::GENED] as $class) {
            DB::table('grade_submissions')->update(['midterm_status' => 'verified']);
            $this->post(route('deploy.midterm-grades', $class))->assertOk();
            $this->assertSame('deployed', DB::table('grade_submissions')->where('year_section_subjects_id', $class)->value('midterm_status'));
        }

        $this->actingAs($this->person('nstp_director', 1));
        foreach (['teacher-1', 'teacher-2', 'teacher-3'] as $teacher) {
            $this->open($this->page($teacher))->assertOk()->assertJsonPath('component', 'Grades/Nstp/FacultySubjects');
        }
    }

    private function assertButtonsWork(User $checker, array $classes): void
    {
        $this->actingAs($checker);

        foreach ($this->presses($classes) as $case => [$url, $class, $period, $from, $to]) {
            DB::table('grade_submissions')->update(["{$period}_status" => $from]);

            $this->post($url, ['message' => 'No.', 'deploy_days' => 14])->assertOk();

            $this->assertSame($to, DB::table('grade_submissions')->where('year_section_subjects_id', $class)->value("{$period}_status"), $case);
        }
    }

    private function assertButtonsRefuse(User $checker, array $classes, string $why): void
    {
        $this->actingAs($checker);

        foreach ($this->presses($classes) as $case => [$url, $class, $period, $from]) {
            DB::table('grade_submissions')->update(["{$period}_status" => $from]);
            $before = $this->grades();

            $this->postJson($url, ['message' => 'No.', 'deploy_days' => 14])->assertForbidden()->assertJson(['message' => $why]);

            $this->assertEquals($before, $this->grades(), $case);
        }
    }

    private function assertRefused(TestResponse $response, string $why): void
    {
        $response->assertForbidden();
        $this->assertStringContainsString($why, html_entity_decode($response->getContent()));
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

    /** False as the department makes someone without a faculty record, as the NSTP faculty and the offices are. */
    private function person(string $role, int|false|null $departmentId = null, ?string $idNo = null): User
    {
        $id = DB::table('users')->insertGetId(['user_id_no' => $idNo ?? uniqid($role), 'user_role' => $role, 'password' => 'not-a-real-password']);
        DB::table('user_information')->insert(['user_id' => $id, 'first_name' => 'Some', 'last_name' => $idNo ?? 'One', 'email_address' => 'private@example.test']);
        if ($role !== 'student' && $departmentId !== false) {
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
        Schema::create('nstp_grade_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nstp_section_id');
            $table->string('midterm_status')->default('draft');
            $table->string('final_status')->default('draft');
        });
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
        DB::table('subjects')->insert([['id' => 1, 'type' => 'gened', 'subject_code' => 'GE 1', 'descriptive_title' => 'Ethics'], ['id' => 2, 'type' => null, 'subject_code' => 'IT 1', 'descriptive_title' => 'Computing']]);
        foreach ([1 => 'BSIT', 2 => 'BSBA'] as $id => $program) {
            DB::table('department')->insert(['id' => $id, 'department_name' => $program, 'department_name_abbreviation' => $program]);
            DB::table('course')->insert(['id' => $id, 'department_id' => $id, 'course_name' => $program, 'course_name_abbreviation' => $program]);
            DB::table('year_section')->insert(['id' => $id, 'school_year_id' => 1, 'course_id' => $id, 'year_level_id' => 1, 'section' => 'A']);
        }

        // So a person's id and the id of their details are never the same number.
        DB::table('user_information')->insert(['id' => 100, 'user_id' => 0]);
        $first = $this->person('faculty', 1, 'teacher-1')->id;
        $second = $this->person('faculty', 2, 'teacher-2')->id;
        $third = $this->person('nstp_faculty', false, 'teacher-3')->id;
        $fourth = $this->person('gened_faculty', 1, 'teacher-4')->id;
        $student = $this->person('student', null, 'student-1')->id;
        DB::table('enrolled_students')->insert(['id' => 1, 'student_id' => $student, 'year_section_id' => 1]);

        foreach ([1 => [1, $first], 2 => [2, $first], 3 => [2, $second], 4 => [1, $second], 5 => [1, $third], 6 => [1, null], 7 => [1, $fourth], 8 => [2, $fourth]] as $id => [$section, $teacher]) {
            DB::table('year_section_subjects')->insert(['id' => $id, 'year_section_id' => $section, 'faculty_id' => $teacher, 'subject_id' => $id === 8 ? 2 : 1, 'day' => 'TBA', 'start_time' => 'TBA', 'end_time' => 'TBA']);
            DB::table('student_subjects')->insert(['enrolled_students_id' => 1, 'year_section_subjects_id' => $id, 'midterm_grade' => 1 + $id / 10, 'final_grade' => 2.5]);
            DB::table('grade_submissions')->insert(['year_section_subjects_id' => $id]);
        }
    }
}
