<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogNstpDirectorActivity;
use App\Models\User;
use App\Services\EnrollmentCheck;
use App\Services\StudentTypes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** Program heads and evaluators open and enroll only the students of their own department. */
class StudentPagesDepartmentTest extends TestCase
{
    use UsesAppDatabase;

    // Department 1 has program 1 with sections A (1) and B (2). Department 2 has program 2 with sections A (3) and B (4).
    // Each section has one class with the same id. Enrollment 1 is in section 1 and enrollment 2 in section 3.
    private const OWN = ['course' => 1, 'section' => 1, 'otherSection' => 2, 'enrollment' => 1, 'student' => 'student-1', 'subject' => 1, 'newClass' => 2];

    private const OTHER = ['course' => 2, 'section' => 3, 'otherSection' => 4, 'enrollment' => 2, 'student' => 'student-2', 'subject' => 2, 'newClass' => 4];

    // The rest of the actions only look at something.
    private const CHANGES = ['change student type', 'add subject', 'save subjects', 'delete subject', 'enroll', 'move', 'unenroll'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->withoutMiddleware([EnsurePasswordChanged::class, HandleInertiaRequests::class, LogNstpDirectorActivity::class]);
        DB::connection()->getPdo()->sqliteCreateFunction('MD5', fn ($value) => md5((string) $value), 1);
        $this->addMissingTables();
        $this->seedSchool();

        // Prerequisites and student types have their own tests.
        $this->mock(EnrollmentCheck::class, function (MockInterface $mock) {
            $mock->shouldReceive(['duplicates' => [], 'filledUp' => null]);
            $mock->shouldReceive('check')->andReturn(['program' => ['id' => 1]]);
        });
        $this->mock(StudentTypes::class, fn (MockInterface $mock) => $mock->shouldReceive('suggest')->andReturn(['id' => 1]));
    }

    public function test_another_departments_students_cannot_be_opened_or_changed(): void
    {
        $before = $this->rows();

        foreach ([['program_head', 1], ['evaluator', 1], ['program_head', null], ['evaluator', null]] as [$role, $departmentId]) {
            $this->actingAs($this->person($role, $departmentId));

            foreach ($this->actions(self::OTHER) as $name => $action) {
                $this->assertSame(403, $action()->status(), "{$role}: {$name}");
                $this->assertEquals($before, $this->rows(), "{$role}: {$name}");
            }
        }
    }

    public function test_everything_still_works_for_their_own_department(): void
    {
        foreach (['program_head', 'evaluator'] as $role) {
            $this->actingAs($this->person($role, 1));
            $this->assertAllWork(self::OWN, $role);
        }
    }

    public function test_the_registrar_and_nstp_director_are_not_limited(): void
    {
        foreach (['registrar', 'nstp_director'] as $role) {
            $this->actingAs($this->person($role, 1));
            $this->assertAllWork(self::OTHER, $role);
        }
    }

    public function test_the_school_year_pages_are_limited_too(): void
    {
        $pages = fn (int $course) => [
            fn () => $this->open("/school-year/2026-2027/First/{$this->hash($course)}/students/First-Year?section=A"),
            fn () => $this->open("/school-year/2026-2027/First/{$this->hash($course)}/students/First-Year/cor?section=A&id-no=student-1"),
        ];

        $this->actingAs($this->person('program_head', 1));
        foreach ($pages(1) as $page) {
            $page()->assertOk();
        }
        foreach ($pages(2) as $page) {
            $page()->assertForbidden();
        }

        $this->actingAs($this->person('registrar', 1));
        foreach ($pages(2) as $page) {
            $page()->assertOk();
        }
    }

    public function test_a_closed_semester_can_only_be_looked_at(): void
    {
        DB::table('school_years')->update(['start_date' => now()->subMonth()->toDateString(), 'end_date' => now()->subDay()->toDateString()]);
        $before = $this->rows();

        foreach (['registrar', 'program_head', 'evaluator', 'nstp_director'] as $role) {
            $this->actingAs($this->person($role, 1));

            foreach ($this->actions(self::OWN) as $name => $action) {
                $response = $action();
                if (in_array($name, self::CHANGES, true)) {
                    $this->assertInstanceOf(ValidationException::class, $response->exception, "{$role}: {$name}");
                } else {
                    $this->assertLessThan(400, $response->getStatusCode(), "{$role}: {$name}");
                }
                $this->assertEquals($before, $this->rows(), "{$role}: {$name}");
            }
        }
    }

    public function test_only_new_enrollments_stop_while_it_is_paused_or_before_its_first_day(): void
    {
        $sections = "/enrollment/{$this->hash(1)}?semester=1";
        $open = ['allow_enrollment' => true, 'start_date' => now()->toDateString()];

        foreach ([['allow_enrollment' => false], ['start_date' => now()->addDay()->toDateString()]] as $stopped) {
            foreach (['registrar', 'program_head', 'evaluator'] as $role) {
                $this->actingAs($this->person($role, 1));
                $actions = $this->actions(self::OWN);

                DB::table('school_years')->update([...$open, ...$stopped]);
                $before = $this->rows();

                // The same request as from a page that was open before the pause.
                $actions['enroll']()->assertJsonPath('message', 'Enrollment is not open right now. The student was not enrolled.')->assertUnprocessable();
                $this->assertEquals($before, $this->rows(), $role);
                $actions['enroll page']()->assertRedirect($sections);
                $this->open($sections)->assertJsonPath('props.allowEnrollment', false)->assertJsonPath('props.viewOnly', false);

                unset($actions['enroll'], $actions['enroll page']);
                $this->assertWork($actions, $role);

                DB::table('school_years')->update($open);
                $this->open($sections)->assertJsonPath('props.allowEnrollment', true);
                $this->assertAllWork(self::OWN, $role);
            }
        }
    }

    public function test_the_school_year_page_can_still_move_students_of_a_closed_semester(): void
    {
        DB::table('school_years')->update(['end_date' => now()->subDay()->toDateString()]);

        // Evaluators can't open that page.
        $this->actingAs($this->person('evaluator', 1));
        $this->postJson('/enrollment/move-student/1/2?correction=1')->assertJsonValidationErrors('schedule_lock');

        foreach (['program_head' => 2, 'registrar' => 1] as $role => $section) {
            $this->actingAs($this->person($role, 1));
            $this->postJson("/enrollment/move-student/1/{$section}?correction=1")->assertOk();
            $this->assertDatabaseHas('enrolled_students', ['id' => 1, 'year_section_id' => $section]);
        }
    }

    public function test_a_student_cannot_be_moved_into_or_out_of_another_department(): void
    {
        $this->actingAs($this->person('evaluator', 1));

        $this->postJson('/enrollment/move-student/1/3')->assertForbidden();
        $this->postJson('/enrollment/move-student/2/1')->assertForbidden();

        $this->assertDatabaseHas('enrolled_students', ['id' => 1, 'year_section_id' => 1]);
        $this->assertDatabaseHas('enrolled_students', ['id' => 2, 'year_section_id' => 3]);
    }

    public function test_their_own_students_can_still_take_another_departments_classes(): void
    {
        $this->actingAs($this->person('evaluator', 1));

        $this->postJson('/api/enrollment/add/subject/1/student-1/3')->assertOk();
        $this->postJson('/enrollment/save-staged-subjects', [
            'studentId' => 'student-1', 'schoolYearId' => 1, 'addedSubjects' => [['classId' => 4]], 'removedSubjects' => [],
        ])->assertOk();
        $this->postJson('/enrollment/enroll-student/'.$this->newStudent().'/1/1/2026-08-01', ['classID' => [1, 3]])->assertOk();

        $this->assertDatabaseHas('student_subjects', ['enrolled_students_id' => 1, 'year_section_subjects_id' => 3]);
        $this->assertDatabaseHas('student_subjects', ['enrolled_students_id' => 1, 'year_section_subjects_id' => 4]);

        // The other department can't take that class off this student: the student isn't theirs.
        $added = DB::table('student_subjects')->where(['enrolled_students_id' => 1, 'year_section_subjects_id' => 3])->value('id');
        $this->actingAs($this->person('evaluator', 2));
        $this->deleteJson("/api/enrollment/delete/subject/{$added}")->assertForbidden();
        $this->assertDatabaseHas('student_subjects', ['id' => $added]);

        $this->actingAs($this->person('evaluator', 1));
        $this->deleteJson("/api/enrollment/delete/subject/{$added}")->assertOk();
        $this->assertDatabaseMissing('student_subjects', ['id' => $added]);
    }

    public function test_unenrolling_twice_is_not_refused(): void
    {
        $this->actingAs($this->person('evaluator', 1));

        $this->delete('/enrollment/unenroll/1')->assertRedirect();
        $this->delete('/enrollment/unenroll/1')->assertRedirect();
        $this->assertDatabaseMissing('enrolled_students', ['id' => 1]);
    }

    /** Runs every action as the signed-in person and puts the enrollments back after. */
    private function assertAllWork(array $school, string $role): void
    {
        $this->assertWork($this->actions($school), $role);
    }

    private function assertWork(array $actions, string $role): void
    {
        foreach ($actions as $name => $action) {
            DB::beginTransaction();
            $response = $action();
            $this->assertLessThan(400, $response->getStatusCode(), "{$role}: {$name}: ".mb_substr((string) ($response->exception ?? null)?->getMessage(), 0, 300));
            DB::rollBack();
        }
    }

    /** Every address that opens or changes students, for one department's program. */
    private function actions(array $school): array
    {
        [
            'course' => $course, 'section' => $section, 'otherSection' => $otherSection, 'enrollment' => $enrollment,
            'student' => $student, 'subject' => $subject, 'newClass' => $newClass,
        ] = $school;
        $program = "/enrollment/{$this->hash($course)}";
        $newStudent = $this->newStudent();

        return [
            'student list page' => fn () => $this->open("{$program}/students/First-Year?section=A"),
            'student list' => fn () => $this->postJson("{$program}/enroll-student/First-Year?yearSectionId={$section}"),
            'student list download' => fn () => $this->download("/enrollment/download/1/{$this->hash($course)}/1/A"),
            'enroll page' => fn () => $this->open("{$program}/enroll-student/First-Year?section=A"),
            'COR list page' => fn () => $this->open("{$program}/cor/First-Year?section=A"),
            'student subjects page' => fn () => $this->open("{$program}/students/First-Year/subjects?section=A&id-no={$student}"),
            'student COR page' => fn () => $this->open("{$program}/students/First-Year/cor?section=A&id-no={$student}"),
            'student COR' => fn () => $this->postJson("/enrollment/student-info/cor/{$course}/A/First-Year/{$student}/1"),
            'student COR by enrollment' => fn () => $this->postJson("/student/cor/{$enrollment}"),
            'COR print status' => fn () => $this->postJson('/enrollment/corinfo', ['enrolledStudentId' => $enrollment]),
            'student subjects' => fn () => $this->postJson('/api/enrollment/get-student-subjects', ['studentId' => $student, 'schoolYearId' => 1]),
            'student type' => fn () => $this->postJson("/enrollment-get-student-type/{$enrollment}"),
            'sections to move to' => fn () => $this->postJson("/enrollment/yearlevel/sections/{$section}"),
            'enrollment check' => fn () => $this->postJson('/enrollment/check-classes', ['student_id_no' => $student, 'year_section_id' => $section, 'class_ids' => []]),
            'enrollment check by school year' => fn () => $this->postJson('/enrollment/check-classes', ['student_id_no' => $student, 'school_year_id' => 1, 'class_ids' => []]),
            'student picked to enroll' => fn () => $this->postJson('/enrollment/student-status', ['student_id' => $newStudent, 'year_section_id' => $section]),
            'change student type' => fn () => $this->postJson("/enrollment-set-student-type/{$enrollment}", ['studentTypeId' => 2]),
            'add subject' => fn () => $this->postJson("/api/enrollment/add/subject/1/{$student}/{$newClass}"),
            'save subjects' => fn () => $this->postJson('/enrollment/save-staged-subjects', [
                'studentId' => $student, 'schoolYearId' => 1,
                'addedSubjects' => [['classId' => $newClass]], 'removedSubjects' => [['studentSubjectId' => $subject]],
            ]),
            'subject history' => fn () => $this->postJson('/enrollment/subject-history', ['studentId' => $student, 'schoolYearId' => 1]),
            'subject removals' => fn () => $this->postJson('/enrollment/subject-removals', ['studentId' => $student, 'schoolYearId' => 1, 'studentSubjectIds' => [$subject]]),
            'delete subject' => fn () => $this->deleteJson("/api/enrollment/delete/subject/{$subject}"),
            'enroll' => fn () => $this->postJson("/enrollment/enroll-student/{$newStudent}/{$section}/1/2026-08-01", ['classID' => [$section]]),
            'move' => fn () => $this->postJson("/enrollment/move-student/{$enrollment}/{$otherSection}"),
            'unenroll' => fn () => $this->delete("/enrollment/unenroll/{$enrollment}"),
        ];
    }

    private function rows(): array
    {
        return array_map(
            fn ($table) => DB::table($table)->orderBy('id')->get()->toArray(),
            ['enrolled_students', 'student_subjects', 'cor_info', 'student_subject_changes'],
        );
    }

    private function hash(int $id): string
    {
        return md5((string) $id);
    }

    /** Opens a page the way Inertia does, so no built assets are needed. */
    private function open(string $url): TestResponse
    {
        return $this->get($url, ['X-Inertia' => 'true']);
    }

    /** Nothing sends the file here, so nothing would delete it either. */
    private function download(string $url): TestResponse
    {
        $response = $this->get($url);
        if ($response->baseResponse instanceof BinaryFileResponse) {
            unlink($response->baseResponse->getFile()->getPathname());
        }

        return $response;
    }

    private function newStudent(): int
    {
        return DB::table('users')->where('user_id_no', 'student-3')->value('id');
    }

    private function person(string $role, ?int $departmentId = null, ?string $idNo = null): User
    {
        $id = DB::table('users')->insertGetId(['user_id_no' => $idNo ?? uniqid($role), 'user_role' => $role, 'password' => 'not-a-real-password']);
        DB::table('user_information')->insert(['user_id' => $id, 'first_name' => 'Some', 'middle_name' => null, 'last_name' => 'One']);
        if ($role !== 'student') {
            DB::table('faculty')->insert(['faculty_id' => $id, 'department_id' => $departmentId]);
        }

        return User::findOrFail($id);
    }

    private function addMissingTables(): void
    {
        Schema::table('school_years', function (Blueprint $table) {
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('allow_enrollment')->default(true);
        });
        Schema::table('user_information', function (Blueprint $table) {
            foreach (['gender', 'contact_number', 'birthday', 'present_address'] as $column) {
                $table->string($column)->nullable();
            }
        });
        Schema::table('year_section', fn (Blueprint $table) => $table->integer('max_students')->default(50));
        Schema::table('year_section_subjects', fn (Blueprint $table) => $table->string('class_code')->nullable());
        Schema::table('subjects', fn (Blueprint $table) => $table->integer('credit_units')->default(3));
        Schema::table('enrolled_students', function (Blueprint $table) {
            $table->foreignId('evaluator_id')->nullable();
            $table->foreignId('student_type_id')->nullable();
            $table->string('enroll_type')->nullable();
            $table->string('registration_number')->nullable();
            $table->dateTime('date_enrolled')->nullable();
        });
        Schema::table('student_subjects', function (Blueprint $table) {
            foreach (['midterm_grade', 'final_grade', 'remarks'] as $column) {
                $table->string($column)->nullable();
            }
        });
        Schema::create('year_level', function (Blueprint $table) {
            $table->id();
            $table->string('year_level');
            $table->string('year_level_name');
        });
        Schema::create('student_type', function (Blueprint $table) {
            $table->id();
            $table->string('student_type_name');
        });
        (require database_path('migrations/2026_01_08_110607_create_cor_info_table.php'))->up();
        (require database_path('migrations/2026_12_30_100000_create_student_subject_changes_table.php'))->up();
        foreach (['class_submissions', 'exam_scores', 'assessment_scores', 'student_answers'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->foreignId('student_subject_id');
            });
        }
    }

    private function seedSchool(): void
    {
        DB::table('semesters')->insert(['id' => 1, 'semester_name' => 'First']);
        DB::table('school_years')->insert([
            'id' => 1, 'semester_id' => 1, 'start_year' => 2026, 'end_year' => 2027,
            'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addDay()->toDateString(),
        ]);
        DB::table('year_level')->insert(['id' => 1, 'year_level' => '1', 'year_level_name' => 'First Year']);
        DB::table('student_type')->insert([['id' => 1, 'student_type_name' => 'Regular'], ['id' => 2, 'student_type_name' => 'Irregular']]);
        DB::table('subjects')->insert(['id' => 1, 'subject_code' => 'GE 1', 'descriptive_title' => 'Ethics']);

        foreach ([1 => ['Computing', 'CC', 'BSIT'], 2 => ['Business', 'CB', 'BSBA']] as $id => [$department, $short, $program]) {
            DB::table('department')->insert(['id' => $id, 'department_name' => $department, 'department_name_abbreviation' => $short]);
            DB::table('course')->insert(['id' => $id, 'department_id' => $id, 'course_name' => $program, 'course_name_abbreviation' => $program]);
        }
        foreach ([1 => [1, 'A'], 2 => [1, 'B'], 3 => [2, 'A'], 4 => [2, 'B']] as $id => [$course, $section]) {
            DB::table('year_section')->insert(['id' => $id, 'school_year_id' => 1, 'course_id' => $course, 'year_level_id' => 1, 'section' => $section]);
            DB::table('year_section_subjects')->insert([
                'id' => $id, 'year_section_id' => $id, 'subject_id' => 1, 'day' => 'TBA', 'start_time' => 'TBA', 'end_time' => 'TBA',
            ]);
        }
        foreach ([1 => 1, 2 => 3] as $id => $section) {
            $student = $this->person('student', null, "student-{$id}");
            DB::table('enrolled_students')->insert(['id' => $id, 'student_id' => $student->id, 'year_section_id' => $section, 'student_type_id' => 1]);
            DB::table('student_subjects')->insert(['id' => $id, 'enrolled_students_id' => $id, 'year_section_subjects_id' => $section]);
        }
        $this->person('student', null, 'student-3');
    }
}
