<?php

namespace Tests\Feature;

use App\Http\Middleware\DatabaseBasedMaintenance;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogAuthenticatedUserActivity;
use App\Models\Faculty;
use App\Models\User;
use App\Models\UserInformation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MisRoleChangeTest extends TestCase
{
    private const CIT = 1;

    private const TED = 2;

    private const BEFORE = 1;

    private const NOW = 2;

    private const NEXT = 3;

    protected function setUp(): void
    {
        parent::setUp();

        // Build only isolated in-memory tables; never run production migrations.
        config([
            'app.key' => str_repeat('a', 32),
            'database.default' => 'sqlite',
            'database.connections.sqlite' => [
                'driver' => 'sqlite', 'url' => null, 'database' => ':memory:',
                'prefix' => '', 'foreign_key_constraints' => true,
            ],
            'session.driver' => 'array', 'cache.default' => 'array',
            'mail.default' => 'array', 'hashing.bcrypt.rounds' => 4,
        ]);
        DB::purge('sqlite');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->withoutMiddleware([
            DatabaseBasedMaintenance::class, EnsurePasswordChanged::class,
            HandleInertiaRequests::class, LogAuthenticatedUserActivity::class,
        ]);

        $tables = [
            'users' => ['user_id_no', 'user_role', 'email?', 'password', 'password_change=1', 'active=1', 'temporary_password_at?', 'first_login_at?', 'remember_token?'],
            'user_information' => [
                'user_id', 'first_name', 'last_name', 'middle_name?', 'gender?', 'birthday?', 'post_nominals?', 'civil_status?',
                'contact_number?', 'email_address?', 'present_address?', 'zip_code?',
            ],
            'user_logs' => ['user_id'],
            'department' => ['department_name', 'department_name_abbreviation'],
            'faculty' => ['faculty_id', 'department_id?', 'active=1'],
            'school_years' => ['start_year', 'semester_id', 'is_current=0'],
            'year_section' => ['school_year_id'],
            'year_section_subjects' => ['year_section_id', 'faculty_id?'],
            'enrolled_students' => ['student_id', 'year_section_id'],
            'subject_secondary_schedule' => ['year_section_subjects_id', 'faculty_id?'],
            'nstp_sections' => ['school_year_id'],
            'nstp_section_schedules' => ['nstp_section_id', 'faculty_id?'],
        ];
        foreach ($tables as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                $table->id();
                foreach ($columns as $column) {
                    [$column, $default] = array_pad(explode('=', $column), 2, null);
                    $isNumber = $default !== null || (str_ends_with($column, '_id') || str_ends_with($column, '_id?')) || $column === 'start_year';
                    $added = $isNumber ? $table->integer(rtrim($column, '?')) : $table->string(rtrim($column, '?'));
                    $added->nullable(str_ends_with($column, '?'));
                    if ($default !== null) {
                        $added->default((int) $default);
                    }
                }
                $table->timestamps();
            });
        }

        foreach ([self::CIT => 'CIT', self::TED => 'TED'] as $id => $name) {
            DB::table('department')->insert(['id' => $id, 'department_name' => "College {$name}", 'department_name_abbreviation' => $name]);
        }
        foreach ([self::BEFORE => [2025, 2, 0], self::NOW => [2026, 1, 1], self::NEXT => [2026, 2, 0]] as $id => [$year, $semester, $isCurrent]) {
            DB::table('school_years')->insert(['id' => $id, 'start_year' => $year, 'semester_id' => $semester, 'is_current' => $isCurrent]);
            DB::table('year_section')->insert(['id' => $id, 'school_year_id' => $id]);
            DB::table('nstp_sections')->insert(['id' => $id, 'school_year_id' => $id]);
        }

        $this->actingAs($this->person('mis'));
    }

    public function test_an_evaluator_moves_to_the_gened_faculty_and_back(): void
    {
        $evaluator = $this->person('evaluator', self::CIT);
        $this->teaches($evaluator, self::NOW);

        $this->give($evaluator, 'gened_faculty')->assertOk()
            ->assertJsonPath('user.user_role', 'gened_faculty')->assertJsonPath('user.department', null);

        // Their classes stay theirs, and so does the department they can go back to.
        $this->assertSame('gened_faculty', $evaluator->fresh()->user_role);
        $this->assertDatabaseHas('year_section_subjects', ['faculty_id' => $evaluator->id]);
        $this->assertPlace($evaluator, self::CIT, true);
        $this->details($evaluator)->assertOk()->assertJsonPath('department_id', self::CIT)->assertJsonPath('classes', 1);

        $this->give($evaluator, 'faculty', self::TED)->assertOk()->assertJsonPath('user.department', 'TED');
        $this->assertPlace($evaluator, self::TED, true);
    }

    public function test_someone_who_still_teaches_cannot_get_a_job_that_does_not(): void
    {
        foreach (['class', 'second time of a class', 'nstp', 'next semester'] as $what) {
            $teacher = $this->person('faculty', self::CIT);
            $classId = $this->teaches($what === 'second time of a class' ? null : $teacher, $what === 'next semester' ? self::NEXT : self::NOW, $what === 'nstp');
            if ($what === 'second time of a class') {
                DB::table('subject_secondary_schedule')->insert(['year_section_subjects_id' => $classId, 'faculty_id' => $teacher->id]);
            }

            $this->give($teacher, 'librarian')->assertJsonValidationErrors(['user_role' => 'They still teach 1 class. Give it to somebody else first.']);
            $this->assertSame('faculty', $teacher->fresh()->user_role, $what);
            $this->assertPlace($teacher, self::CIT, true);
            $this->give($teacher, 'registrar')->assertOk();
        }
    }

    public function test_one_who_stops_teaching_leaves_the_lists_of_teachers_and_can_come_back(): void
    {
        $teacher = $this->person('faculty', self::CIT);
        $this->teaches($teacher, self::BEFORE);

        $this->give($teacher, 'librarian')->assertOk()->assertJsonPath('user.department', null);
        $this->assertPlace($teacher, self::CIT, false);

        $this->give($teacher, 'evaluator', self::CIT)->assertOk();
        $this->assertPlace($teacher, self::CIT, true);

        // Somebody who never taught gets their first place, and a teacher who is off stays off.
        $librarian = $this->person('librarian');
        $this->give($librarian, 'faculty', self::TED)->assertOk();
        $this->assertPlace($librarian, self::TED, true);

        $off = $this->person('faculty', self::CIT);
        Faculty::where('faculty_id', $off->id)->update(['active' => false]);
        $this->give($off, 'evaluator', self::CIT)->assertOk();
        $this->assertPlace($off, self::CIT, false);

        $gened = $this->person('librarian');
        $this->give($gened, 'gened_faculty')->assertOk();
        $this->assertPlace($gened, null, true);
    }

    public function test_a_department_keeps_one_program_head(): void
    {
        $head = $this->person('program_head', self::CIT);
        $elsewhere = $this->person('program_head', self::TED);
        $teacher = $this->person('faculty', self::CIT);

        $this->details($teacher)->assertJsonPath('heads', [self::CIT => 'Ana Cruz', self::TED => 'Ana Cruz']);
        $this->details($head)->assertJsonPath('heads', [self::TED => 'Ana Cruz']);

        $this->give($teacher, 'program_head', self::CIT)->assertOk();
        $this->assertSame(['faculty', 'program_head', 'program_head'], [$head->fresh()->user_role, $teacher->fresh()->user_role, $elsewhere->fresh()->user_role]);

        $this->give($teacher, 'program_head', self::TED)->assertOk();
        $this->assertSame('faculty', $elsewhere->fresh()->user_role);
        $this->assertPlace($teacher, self::TED, true);
    }

    public function test_a_wrong_choice_changes_nothing(): void
    {
        $teacher = $this->person('faculty', self::CIT);

        foreach (['mis', 'super_admin', 'student', 'nstp_faculty', 'nobody', ''] as $role) {
            $this->give($teacher, $role, self::CIT)->assertJsonValidationErrorFor('user_role');
        }
        foreach ([null, 99] as $department) {
            $this->give($teacher, 'evaluator', $department)->assertJsonValidationErrorFor('department_id');
        }
        $this->give($teacher, 'faculty', self::CIT)->assertJsonValidationErrors(['user_role' => 'They already have this role.']);

        $this->assertSame('faculty', $teacher->fresh()->user_role);
        $this->assertPlace($teacher, self::CIT, true);
    }

    public function test_students_the_nstp_and_hidden_accounts_keep_their_role(): void
    {
        foreach (['student' => 422, 'nstp_faculty' => 422, 'cwts_evaluator' => 422, 'mis' => 404, 'super_admin' => 404] as $role => $status) {
            $person = $this->person($role);
            $this->give($person, 'librarian')->assertStatus($status);
            $this->details($person)->assertNotFound();
            $this->assertSame($role, $person->fresh()->user_role);
        }

        $rows = collect($this->get('/mis-users', ['X-Inertia' => 'true'])->assertOk()->json('props.users.data'));
        $this->assertSame([], $rows->where('can_change_role', true)->pluck('user_role')->all());
    }

    public function test_it_says_when_nobody_else_has_the_role(): void
    {
        $librarian = $this->person('librarian');
        $this->details($librarian)->assertJsonPath('is_only_one', true)->assertJsonPath('classes', 0)->assertJsonPath('department_id', null);

        // One who can't sign in does not count.
        $other = $this->person('librarian');
        $other->forceFill(['active' => false])->save();
        $this->details($librarian)->assertJsonPath('is_only_one', true);
        $this->details($other)->assertJsonPath('is_only_one', false);
    }

    public function test_only_the_mis_can_change_a_role(): void
    {
        $teacher = $this->person('faculty', self::CIT);

        foreach (['registrar', 'program_head', 'gened_coordinator', 'faculty', 'student', 'super_admin'] as $role) {
            $this->actingAs($this->person($role, $role === 'program_head' ? self::CIT : null));
            $this->give($teacher, 'registrar')->assertForbidden();
            $this->details($teacher)->assertForbidden();
        }
        $this->assertSame('faculty', $teacher->fresh()->user_role);
    }

    private function person(string $role, ?int $department = null): User
    {
        static $number = 0;
        $number++;
        $user = User::forceCreate(['user_id_no' => "T-{$number}", 'user_role' => $role, 'password' => 'secret']);
        UserInformation::create(['user_id' => $user->id, 'first_name' => 'Ana', 'last_name' => 'Cruz']);
        if ($department) {
            Faculty::create(['faculty_id' => $user->id, 'department_id' => $department]);
        }

        return $user;
    }

    private function teaches(?User $teacher, int $semester, bool $nstp = false): int
    {
        return $nstp
            ? DB::table('nstp_section_schedules')->insertGetId(['nstp_section_id' => $semester, 'faculty_id' => $teacher->id])
            : DB::table('year_section_subjects')->insertGetId(['year_section_id' => $semester, 'faculty_id' => $teacher?->id]);
    }

    private function give(User $user, string $role, ?int $department = null): TestResponse
    {
        return $this->putJson("/mis/users/{$user->id}/role", ['user_role' => $role, 'department_id' => $department]);
    }

    private function details(User $user): TestResponse
    {
        return $this->getJson("/mis/users/{$user->id}/role");
    }

    private function assertPlace(User $user, ?int $department, bool $active): void
    {
        $this->assertSame(
            [[$department, $active]],
            Faculty::where('faculty_id', $user->id)->get()->map(fn (Faculty $place) => [$place->department_id, (bool) $place->active])->all(),
        );
    }
}
