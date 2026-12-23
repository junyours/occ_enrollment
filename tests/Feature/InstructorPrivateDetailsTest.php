<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** Schedules and CORs show who teaches a class: their name, and nothing else about them. */
class InstructorPrivateDetailsTest extends TestCase
{
    use UsesAppDatabase;

    private const PRIVATE = [
        'birthday' => '1980-01-02',
        'contact_number' => '09170000001',
        'present_address' => 'Private Street',
        'place_of_birth' => 'Private Town',
        'civil_status' => 'Widowed',
        'nationality' => 'Private Nation',
        'religion' => 'Private Faith',
        'email_address' => 'private.profile',
    ];

    private User $teacher;

    private User $evaluator;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->withoutMiddleware([EnsurePasswordChanged::class, HandleInertiaRequests::class]);
        DB::connection()->getPdo()->sqliteCreateFunction('MD5', fn ($value) => md5((string) $value), 1);
        $this->addMissingTables();

        $this->teacher = $this->person('faculty', 'Ana', 'Santos', 'Lopez');
        $this->evaluator = $this->person('evaluator', 'Eva', null, 'Cruz');
        $this->student = $this->person('student', 'Juan', null, 'Reyes');
        $this->seedSchool();
    }

    public function test_the_class_list_sends_only_the_instructors_name(): void
    {
        foreach (['program_head', 'registrar', 'evaluator', 'student'] as $role) {
            $response = $this->as($role)->postJson('/api/enrollment/get-classes', ['yearSectionId' => 1]);

            $this->assertOnlyTheName($response, 'classes.0.instructor', 'instructor_info');
            // The rest of the class is still there for the schedule and enroll pages.
            $response->assertJsonPath('classes.0.faculty_id', $this->teacher->id)
                ->assertJsonPath('classes.0.room.room_name', 'Room 1')
                ->assertJsonPath('classes.0.subject.subject_code', 'IT 101')
                ->assertJsonPath('classes.1.instructor', null);
        }
    }

    public function test_nstp_sections_send_only_the_instructors_name(): void
    {
        $response = $this->as('student')->postJson('/classes/nstp-enrollment/CWTS/1', ['schoolYearId' => 1]);
        $this->assertOnlyTheName($response, '0.schedule.instructor', 'instructor_info');
        $response->assertJsonPath('0.schedule.room.room_name', 'Room 1')->assertJsonPath('0.students_count', 0);

        $response = $this->as('nstp_director')->postJson('/nstp-director/section/CWTS', ['schoolYearId' => 1]);
        $this->assertOnlyTheName($response, '0.schedule.instructor', 'instructor_info');
        $response->assertJsonPath('0.schedule.faculty_id', $this->teacher->id);
    }

    public function test_the_gened_coordinators_classes_send_only_the_instructors_name(): void
    {
        $response = $this->as('gened_coordinator')->postJson(
            '/gened-coordinator/sections/'.md5('1').'/class/First-Year?section=A', ['schoolYearId' => 1],
        );

        $this->assertOnlyTheName($response, '0.instructor', 'instructor_info');
        $response->assertJsonPath('0.faculty_id', $this->teacher->id);
    }

    public function test_a_cor_sends_only_the_names_of_the_instructors_and_evaluator(): void
    {
        $addresses = [
            '/student/cor/1',
            "/enrollment/student-info/cor/1/A/First-Year/{$this->student->user_id_no}/1",
        ];

        foreach ($addresses as $address) {
            $response = $this->as('registrar')->postJson($address);

            $this->assertOnlyTheName($response, 'student_subject.0.year_section_subjects.instructor', 'instructor_information');
            $response->assertJsonPath('evaluator', [
                'id' => $this->evaluator->id,
                'evaluator_information' => [
                    'user_id' => $this->evaluator->id, 'first_name' => 'Eva', 'middle_name' => null, 'last_name' => 'Cruz',
                ],
            ]);
            // What the COR prints about the student.
            $response->assertJsonPath('student.user_id_no', $this->student->user_id_no)
                ->assertJsonPath('student.student_information.last_name', 'Reyes')
                ->assertJsonPath('student.student_information.gender', 'Male');
        }
    }

    /** The teacher at $path is just an id and a name, and nothing private is anywhere else in the response. */
    private function assertOnlyTheName(TestResponse $response, string $path, string $information): void
    {
        $response->assertOk()->assertJsonPath($path, [
            'id' => $this->teacher->id,
            $information => [
                'user_id' => $this->teacher->id, 'first_name' => 'Ana', 'middle_name' => 'Santos', 'last_name' => 'Lopez',
            ],
        ]);

        foreach ([...self::PRIVATE, 'private.account', 'private-serial', $this->teacher->user_id_no] as $value) {
            $response->assertDontSee($value, false);
        }
    }

    private function as(string $role): static
    {
        return $this->actingAs(User::where('user_role', $role)->first() ?? $this->person($role, 'Some', null, 'One'));
    }

    private function person(string $role, string $first, ?string $middle, string $last): User
    {
        $private = in_array($role, ['faculty', 'evaluator'], true);
        $id = DB::table('users')->insertGetId([
            'user_id_no' => uniqid($role), 'user_role' => $role, 'password' => 'not-a-real-password',
            'email' => $private ? "private.account.{$role}@example.test" : null,
            'serial_number' => $private ? "private-serial-{$role}" : null,
        ]);
        DB::table('user_information')->insert([
            'user_id' => $id, 'first_name' => $first, 'middle_name' => $middle, 'last_name' => $last, 'gender' => 'Male',
            ...($private ? self::PRIVATE : []),
        ]);
        DB::table('faculty')->insert(['faculty_id' => $id, 'department_id' => 1]);

        return User::findOrFail($id);
    }

    private function addMissingTables(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('serial_number')->nullable());
        Schema::table('user_information', function (Blueprint $table) {
            foreach (['gender', ...array_diff(array_keys(self::PRIVATE), ['email_address'])] as $column) {
                $table->string($column)->nullable();
            }
        });
        Schema::table('enrolled_students', function (Blueprint $table) {
            $table->foreignId('evaluator_id')->nullable();
            $table->foreignId('student_type_id')->nullable();
        });
        Schema::create('year_level', function (Blueprint $table) {
            $table->id();
            $table->string('year_level_name');
        });
        Schema::create('student_type', function (Blueprint $table) {
            $table->id();
            $table->string('student_type_name');
        });
        (require database_path('migrations/2026_12_24_100000_create_schedule_locks_table.php'))->up();
    }

    private function seedSchool(): void
    {
        $schedule = ['faculty_id' => $this->teacher->id, 'room_id' => 1, 'day' => 'Monday', 'start_time' => '07:30', 'end_time' => '10:30'];

        DB::table('semesters')->insert(['id' => 1, 'semester_name' => 'First']);
        DB::table('school_years')->insert(['id' => 1, 'semester_id' => 1, 'start_year' => 2026, 'end_year' => 2027]);
        DB::table('department')->insert(['id' => 1, 'department_name' => 'Computing', 'department_name_abbreviation' => 'CC']);
        DB::table('course')->insert(['id' => 1, 'department_id' => 1, 'course_name' => 'Information Technology', 'course_name_abbreviation' => 'BSIT']);
        DB::table('year_level')->insert(['id' => 1, 'year_level_name' => 'First Year']);
        DB::table('year_section')->insert(['id' => 1, 'school_year_id' => 1, 'course_id' => 1, 'year_level_id' => 1, 'section' => 'A']);
        DB::table('rooms')->insert(['id' => 1, 'room_name' => 'Room 1']);
        DB::table('subjects')->insert([
            ['id' => 1, 'type' => 'major', 'subject_code' => 'IT 101', 'descriptive_title' => 'Computing'],
            ['id' => 2, 'type' => 'major', 'subject_code' => 'IT 102', 'descriptive_title' => 'Programming'],
        ]);
        DB::table('year_section_subjects')->insert([
            ['id' => 1, 'year_section_id' => 1, 'subject_id' => 1, ...$schedule],
            // Nobody teaches this one yet.
            ['id' => 2, 'year_section_id' => 1, 'subject_id' => 2, ...$schedule, 'faculty_id' => null],
        ]);
        DB::table('enrolled_students')->insert(['id' => 1, 'student_id' => $this->student->id, 'year_section_id' => 1, 'evaluator_id' => $this->evaluator->id]);
        DB::table('student_subjects')->insert(['id' => 1, 'enrolled_students_id' => 1, 'year_section_subjects_id' => 1]);
        DB::table('nstp_components')->insert(['id' => 1, 'component_name' => 'CWTS']);
        DB::table('nstp_sections')->insert(['id' => 1, 'nstp_component_id' => 1, 'school_year_id' => 1, 'section' => 'A']);
        DB::table('nstp_section_schedules')->insert(['id' => 1, 'nstp_section_id' => 1, ...$schedule]);
    }
}
