<?php

namespace Tests\Feature;

use App\Http\Middleware\DatabaseBasedMaintenance;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogAuthenticatedUserActivity;
use App\Models\User;
use App\Services\OAuth\TokenRevoker;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** The registrar's Department page: removing a program head and assigning a new one. */
class RemoveProgramHeadTest extends TestCase
{
    private const CIT = 1;
    private const CBA = 2;

    private User $registrar;
    private User $citHead;
    private User $cbaHead;
    private User $instructor;

    protected function setUp(): void
    {
        parent::setUp();

        // Use a fresh, minimal database; never migrate or connect to the school's database.
        config([
            'app.key' => str_repeat('a', 32),
            'database.default' => 'sqlite',
            'database.connections.sqlite' => [
                'driver' => 'sqlite', 'url' => null, 'database' => ':memory:',
                'prefix' => '', 'foreign_key_constraints' => true,
            ],
            'session.driver' => 'array',
            'cache.default' => 'array',
            'mail.default' => 'array',
            'hashing.bcrypt.rounds' => 4,
        ]);
        DB::purge('sqlite');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->withoutMiddleware([
            DatabaseBasedMaintenance::class,
            EnsurePasswordChanged::class,
            HandleInertiaRequests::class,
            LogAuthenticatedUserActivity::class,
        ]);
        $this->withoutVite();
        // Called by AppServiceProvider when a role changes; its tables aren't needed here.
        $this->spy(TokenRevoker::class);
        $this->createSchema();

        DB::table('department')->insert([
            ['id' => self::CIT, 'department_name' => 'College of Information Technology', 'department_name_abbreviation' => 'CIT'],
            ['id' => self::CBA, 'department_name' => 'College of Business Administration', 'department_name_abbreviation' => 'CBA'],
        ]);
        DB::table('course')->insert([
            'id' => 1, 'department_id' => self::CIT, 'course_name' => 'BS Information Technology', 'course_name_abbreviation' => 'BSIT',
        ]);

        $this->registrar = $this->user('registrar', null, 'Rita', 'Registrar');
        $this->citHead = $this->user('program_head', self::CIT, 'Carla', 'Cruz', 'Diaz');
        $this->cbaHead = $this->user('program_head', self::CBA, 'Ben', 'Bautista');
        $this->instructor = $this->user('faculty', self::CIT, 'Ivan', 'Ilagan');
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('user_id_no')->unique();
            $table->string('user_role');
            $table->string('email')->nullable();
            $table->string('password');
            $table->boolean('password_change')->default(true);
            $table->boolean('active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('user_information', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('first_name')->nullable();
            $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('post_nominals')->nullable();
        });
        Schema::create('department', function (Blueprint $table) {
            $table->id();
            $table->string('department_name');
            $table->string('department_name_abbreviation');
            $table->timestamps();
        });
        Schema::create('course', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('department_id');
            $table->string('course_name');
            $table->string('course_name_abbreviation');
            $table->string('major')->nullable();
            $table->timestamps();
        });
        Schema::create('faculty', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('faculty_id');
            $table->unsignedBigInteger('department_id')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('year_section', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('course_id');
        });
        Schema::create('year_section_subjects', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('year_section_id');
            $table->unsignedBigInteger('faculty_id')->nullable();
        });
    }

    private function user(string $role, ?int $department, string $first, string $last, ?string $middle = null): User
    {
        $user = User::create([
            'user_id_no' => 'TEST-'.$first, 'user_role' => $role,
            'password' => 'unused-test-password', 'password_change' => true,
        ]);
        DB::table('user_information')->insert([
            'user_id' => $user->id, 'first_name' => $first, 'middle_name' => $middle, 'last_name' => $last,
        ]);
        DB::table('faculty')->insert(['faculty_id' => $user->id, 'department_id' => $department]);

        return $user;
    }

    private function remove(User $head, int $department = self::CIT)
    {
        return $this->deleteJson("/api/remove-department-head/{$department}/{$head->id}");
    }

    /** @return array<string, string[]> department => names of its program heads, as on the page */
    private function headsOnThePage(): array
    {
        return $this->actingAs($this->registrar)->postJson('/department/course')->assertOk()
            ->collect()
            ->mapWithKeys(fn ($department) => [
                $department['department_name_abbreviation'] => array_column($department['heads'], 'full_name'),
            ])
            ->all();
    }

    public function test_the_registrar_removes_a_program_head_and_the_department_has_none(): void
    {
        $this->assertSame(['CIT' => ['Carla Diaz Cruz'], 'CBA' => ['Ben Bautista']], $this->headsOnThePage());

        $this->actingAs($this->registrar)->remove($this->citHead)
            ->assertOk()->assertJsonPath('message', 'success');

        $this->assertSame(['CIT' => [], 'CBA' => ['Ben Bautista']], $this->headsOnThePage());
        $this->assertSame('program_head', $this->cbaHead->fresh()->user_role);
    }

    public function test_the_removed_person_stays_an_instructor_with_everything_they_had(): void
    {
        DB::table('year_section')->insert(['id' => 1, 'course_id' => 1]);
        DB::table('year_section_subjects')->insert(['id' => 1, 'year_section_id' => 1, 'faculty_id' => $this->citHead->id]);

        $this->actingAs($this->registrar)->remove($this->citHead)->assertOk();

        $this->assertSame('faculty', $this->citHead->fresh()->user_role);
        $this->assertTrue((bool) $this->citHead->fresh()->active);
        $this->assertDatabaseHas('faculty', ['faculty_id' => $this->citHead->id, 'department_id' => self::CIT, 'active' => 1]);
        $this->assertDatabaseHas('user_information', ['user_id' => $this->citHead->id, 'last_name' => 'Cruz']);
        $this->assertDatabaseHas('year_section_subjects', ['id' => 1, 'faculty_id' => $this->citHead->id]);
    }

    public function test_the_removed_person_loses_the_program_head_pages(): void
    {
        $this->actingAs($this->citHead)->get('/curriculum')->assertOk();
        $this->actingAs($this->citHead)->get('/submitted-grades')->assertOk();

        $this->actingAs($this->registrar)->remove($this->citHead)->assertOk();

        $this->actingAs($this->citHead->fresh())->get('/curriculum')->assertForbidden();
        // CheckRole shows the "not allowed" page with a 404 status.
        $this->actingAs($this->citHead->fresh())->get('/submitted-grades')->assertNotFound();
        $this->actingAs($this->cbaHead)->get('/curriculum')->assertOk();
    }

    public function test_school_apps_the_removed_person_no_longer_qualifies_for_are_signed_out(): void
    {
        $this->actingAs($this->registrar)->remove($this->citHead)->assertOk();

        app(TokenRevoker::class)->shouldHaveReceived('revokeWhereNoLongerAllowed')->once()
            ->withArgs(fn (User $user) => $user->is($this->citHead) && $user->user_role === 'faculty');
    }

    public function test_a_new_program_head_can_be_assigned_afterwards(): void
    {
        $this->actingAs($this->registrar)->remove($this->citHead)->assertOk();

        $this->postJson('/api/assign-department-head/'.self::CIT."/{$this->instructor->id}")->assertOk();
        $this->assertSame(['CIT' => ['Ivan Ilagan'], 'CBA' => ['Ben Bautista']], $this->headsOnThePage());

        // The removed person can come back too, and replaces the new one.
        $this->postJson('/api/assign-department-head/'.self::CIT."/{$this->citHead->id}")->assertOk();
        $this->assertSame(['CIT' => ['Carla Diaz Cruz'], 'CBA' => ['Ben Bautista']], $this->headsOnThePage());
        $this->assertSame('faculty', $this->instructor->fresh()->user_role);
    }

    public function test_only_the_registrar_can_remove_a_program_head(): void
    {
        $this->remove($this->citHead)->assertUnauthorized();

        foreach (['student', 'faculty', 'evaluator', 'program_head', 'nstp_director', 'academic_dean', 'mis', 'super_admin'] as $role) {
            $this->actingAs($this->user($role, self::CIT, 'Other-'.$role, 'Role'))
                ->remove($this->citHead)->assertForbidden();
        }

        $this->assertSame('program_head', $this->citHead->fresh()->user_role);
    }

    public function test_only_a_program_head_of_that_department_is_removed(): void
    {
        $evaluator = $this->user('evaluator', self::CIT, 'Eva', 'Evaluator');
        $this->actingAs($this->registrar);

        // Another department's head, people who aren't program heads, and nobody at all.
        $this->remove($this->cbaHead)->assertConflict();
        $this->remove($this->instructor)->assertConflict();
        $this->remove($evaluator)->assertConflict();
        $this->deleteJson('/api/remove-department-head/'.self::CIT.'/9999')->assertConflict();
        $this->deleteJson('/api/remove-department-head/'.self::CIT.'/abc')->assertNotFound();

        $this->assertSame('program_head', $this->cbaHead->fresh()->user_role);
        $this->assertSame('faculty', $this->instructor->fresh()->user_role);
        $this->assertSame('evaluator', $evaluator->fresh()->user_role);

        // Removing twice, for example from a page left open.
        $this->remove($this->citHead)->assertOk();
        $this->remove($this->citHead)->assertConflict()
            ->assertJsonPath('message', 'This person is no longer the program head of this department.');
    }

    public function test_the_grade_sheet_still_loads_without_a_program_head(): void
    {
        DB::table('year_section')->insert(['id' => 1, 'course_id' => 1]);
        DB::table('year_section_subjects')->insert(['id' => 1, 'year_section_id' => 1, 'faculty_id' => $this->instructor->id]);

        $this->actingAs($this->instructor)->postJson('/program-head-name/1')
            ->assertOk()->assertJsonPath('last_name', 'Cruz')->assertJsonPath('title', 'Dean');

        $this->actingAs($this->registrar)->remove($this->citHead)->assertOk();

        $this->actingAs($this->instructor)->postJson('/program-head-name/1')
            ->assertOk()->assertExactJson(['title' => 'Dean']);
    }

    public function test_the_grade_sheet_names_the_dean_of_the_instructors_own_department(): void
    {
        // A BSIT class of CIT, taught by someone from CBA: their own dean verifies the grades.
        DB::table('year_section')->insert(['id' => 1, 'course_id' => 1]);
        $teacher = $this->user('faculty', self::CBA, 'Tessa', 'Torres');
        DB::table('year_section_subjects')->insert(['id' => 1, 'year_section_id' => 1, 'faculty_id' => $teacher->id]);

        DB::table('user_information')->where('user_id', $this->cbaHead->id)->update(['post_nominals' => 'LPT, MIT']);
        $this->actingAs($teacher)->postJson('/program-head-name/1')->assertOk()
            ->assertJsonPath('last_name', 'Bautista')->assertJsonPath('post_nominals', 'LPT, MIT');

        // Without a dean there the line stays empty. CIT's dean never saw these grades.
        $this->cbaHead->update(['user_role' => 'faculty']);
        $this->postJson('/program-head-name/1')->assertOk()->assertExactJson(['title' => 'Dean']);

        // The same for an instructor without a department, even when a dean has none either.
        $this->user('program_head', null, 'Nobody', 'Special');
        DB::table('faculty')->where('faculty_id', $teacher->id)->update(['department_id' => null]);
        $this->postJson('/program-head-name/1')->assertOk()->assertExactJson(['title' => 'Dean']);

        $this->postJson('/program-head-name/99')->assertNotFound();
    }

    public function test_the_grade_sheet_names_the_office_the_instructor_belongs_to(): void
    {
        DB::table('year_section')->insert(['id' => 1, 'course_id' => 1]);

        foreach (['gened' => ['GenEd Coordinator', 'gened_coordinator'], 'nstp' => ['NSTP Director', 'nstp_director']] as $group => [$title, $office]) {
            $teacher = $this->user("{$group}_faculty", self::CIT, "Some {$group}", 'Teacher');
            $class = DB::table('year_section_subjects')->insertGetId(['year_section_id' => 1, 'faculty_id' => $teacher->id]);

            $this->actingAs($teacher)->postJson("/program-head-name/{$class}")->assertOk()->assertExactJson(['title' => $title]);

            $this->user($office, self::CIT, "Office {$group}", ucfirst($group));
            $this->postJson("/program-head-name/{$class}")->assertOk()->assertJsonPath('last_name', ucfirst($group))->assertJsonPath('title', $title);
        }
    }
}
