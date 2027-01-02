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

/**
 * The program head's Faculty List: whose details they see, and whose role, status and details they can change, and to what.
 * The GenEd coordinator manages the GenEd faculty the same way, but not their role.
 */
class FacultyListPermissionsTest extends TestCase
{
    private const CIT = 1;
    private const CBA = 2;

    private User $head;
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
            foreach (['first_name', 'middle_name', 'last_name', 'post_nominals', 'gender', 'birthday', 'contact_number', 'email_address', 'present_address', 'zip_code'] as $column) {
                $table->string($column)->nullable();
            }
            $table->timestamps();
        });
        Schema::create('faculty', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('faculty_id');
            $table->unsignedBigInteger('department_id')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        $this->head = $this->user('program_head', self::CIT);
        $this->instructor = $this->user('faculty', self::CIT);
    }

    /** False as the department makes someone with no faculty record, such as a student. */
    private function user(string $role, int|null|false $department): User
    {
        static $number = 0;

        $user = User::create([
            'user_id_no' => 'TEST-'.++$number, 'user_role' => $role, 'email' => "person{$number}@example.test",
            'password' => 'unused-test-password', 'password_change' => true,
        ]);
        DB::table('user_information')->insert([
            'user_id' => $user->id, 'first_name' => 'First'.$number, 'last_name' => 'Last'.$number, 'email_address' => $user->email,
            'birthday' => '1980-01-02', 'contact_number' => '09170000001', 'present_address' => 'Private Street',
        ]);
        if ($department !== false) {
            DB::table('faculty')->insert(['faculty_id' => $user->id, 'department_id' => $department]);
        }

        return $user;
    }

    private function setRole(User $person, string $role)
    {
        return $this->patchJson('/set-faculty-role', ['id' => $person->id, 'user_role' => $role]);
    }

    private function edit(User $person, array $changes = [])
    {
        return $this->postJson('/faculty/edit', array_merge([
            'id' => $person->id, 'first_name' => 'Edited', 'middle_name' => null, 'last_name' => 'Person'.$person->id,
            'gender' => 'Female', 'birthday' => '1990-01-01', 'contact_number' => '09123456789',
            'email_address' => "edited{$person->id}@example.test", 'present_address' => 'Opol', 'zip_code' => '9016',
            'department_id' => self::CIT,
        ], $changes));
    }

    private function assertDetails(User $person): void
    {
        $this->postJson("/api/faculty-info/{$person->user_id_no}")->assertOk()->assertJson([
            'id' => $person->id, 'email_address' => $person->email, 'birthday' => '1980-01-02',
            'contact_number' => '09170000001', 'present_address' => 'Private Street',
        ]);
    }

    private function assertNoDetails(User $person, string $reason): void
    {
        $response = $this->postJson("/api/faculty-info/{$person->user_id_no}")->assertJsonValidationErrors(['id' => $reason]);

        foreach (['1980-01-02', '09170000001', 'Private Street', $person->email] as $detail) {
            $this->assertStringNotContainsString($detail, $response->getContent());
        }
    }

    /** Nothing about the account may change: above all the email, where Forgot Password sends its code. */
    private function assertNotEdited(User $person): void
    {
        $this->assertSame($person->email, $person->fresh()->email);
        $this->assertDatabaseHas('user_information', ['user_id' => $person->id, 'email_address' => $person->email]);
        $this->assertDatabaseMissing('user_information', ['user_id' => $person->id, 'first_name' => 'Edited']);
    }

    private function setActive(User $person, int $active)
    {
        return $this->patchJson('/set-faculty-active-status', ['id' => $person->id, 'active' => $active]);
    }

    public function test_a_program_head_makes_their_instructor_an_evaluator_and_back(): void
    {
        $this->actingAs($this->head);

        $this->setRole($this->instructor, 'evaluator')->assertRedirect();
        $this->assertSame('evaluator', $this->instructor->fresh()->user_role);

        $this->setRole($this->instructor, 'faculty')->assertRedirect();
        $this->assertSame('faculty', $this->instructor->fresh()->user_role);

        // Each change also ends sign-ins to school apps they no longer qualify for.
        app(TokenRevoker::class)->shouldHaveReceived('revokeWhereNoLongerAllowed')->twice()
            ->withArgs(fn (User $user) => $user->is($this->instructor));
    }

    public function test_a_program_head_turns_their_instructor_off_and_on(): void
    {
        $this->actingAs($this->head);

        $this->setActive($this->instructor, 0)->assertRedirect();
        $this->assertDatabaseHas('faculty', ['faculty_id' => $this->instructor->id, 'active' => 0]);
        $this->assertDatabaseHas('faculty', ['faculty_id' => $this->head->id, 'active' => 1]);

        $this->setActive($this->instructor, 1)->assertRedirect();
        $this->assertDatabaseHas('faculty', ['faculty_id' => $this->instructor->id, 'active' => 1]);
    }

    public function test_nobody_can_be_given_another_role(): void
    {
        $this->actingAs($this->head);

        foreach (['registrar', 'program_head', 'super_admin', 'mis', 'student', ''] as $role) {
            $this->setRole($this->instructor, $role)->assertJsonValidationErrors('user_role');
            $this->setRole($this->head, $role)->assertJsonValidationErrors('user_role');
        }

        $this->assertSame('faculty', $this->instructor->fresh()->user_role);
        $this->assertSame('program_head', $this->head->fresh()->user_role);
    }

    public function test_the_role_of_a_registrar_or_program_head_in_the_department_cannot_be_changed(): void
    {
        $this->actingAs($this->head);

        foreach (['registrar', 'program_head', 'nstp_director', 'mis', 'super_admin'] as $role) {
            $person = $this->user($role, self::CIT);
            $this->setRole($person, 'faculty')
                ->assertJsonValidationErrors(['id' => 'You can only change instructors and evaluators.']);
            $this->assertSame($role, $person->fresh()->user_role);
        }

        $this->setRole($this->head, 'evaluator')->assertJsonValidationErrors('id');
        $this->assertSame('program_head', $this->head->fresh()->user_role);
    }

    public function test_people_outside_the_department_cannot_be_changed(): void
    {
        $this->actingAs($this->head);

        $outside = [
            $this->user('faculty', self::CBA),
            $this->user('evaluator', self::CBA),
            $this->user('faculty', null),
            $this->user('registrar', null),
            $this->user('student', false),
        ];
        foreach ($outside as $person) {
            $this->setRole($person, 'evaluator')
                ->assertJsonValidationErrors(['id' => 'This person is not in your department.']);
            $this->setActive($person, 0)
                ->assertJsonValidationErrors(['id' => 'This person is not in your department.']);
            $this->assertSame($person->user_role, $person->fresh()->user_role);
        }

        $this->assertDatabaseMissing('faculty', ['active' => 0]);

        // Nobody at all, and several people at once.
        $this->patchJson('/set-faculty-role', ['id' => 9999, 'user_role' => 'faculty'])->assertJsonValidationErrors('id');
        $this->patchJson('/set-faculty-role', ['id' => [$this->instructor->id], 'user_role' => 'evaluator'])->assertJsonValidationErrors('id');
        $this->patchJson('/set-faculty-role', ['user_role' => 'faculty'])->assertJsonValidationErrors('id');
    }

    public function test_a_program_head_without_a_department_can_change_nobody(): void
    {
        $unassigned = $this->user('faculty', null);

        foreach ([null, false] as $department) {
            $this->actingAs($this->user('program_head', $department));
            $this->setRole($unassigned, 'evaluator')->assertJsonValidationErrors('id');
            $this->setActive($unassigned, 0)->assertJsonValidationErrors('id');
        }

        $this->assertSame('faculty', $unassigned->fresh()->user_role);
    }

    public function test_only_program_heads_can_make_these_changes(): void
    {
        $this->setRole($this->instructor, 'evaluator')->assertUnauthorized();
        $this->setActive($this->instructor, 0)->assertUnauthorized();

        foreach (['student', 'faculty', 'evaluator', 'registrar', 'nstp_director', 'mis'] as $role) {
            $this->actingAs($this->user($role, self::CIT));
            $this->setRole($this->instructor, 'evaluator')->assertForbidden();
            // The role middleware shows its "no access" page with this status.
            $this->setActive($this->instructor, 0)->assertNotFound();
        }

        $this->assertSame('faculty', $this->instructor->fresh()->user_role);
        $this->assertDatabaseMissing('faculty', ['active' => 0]);
    }

    public function test_a_program_head_opens_the_details_of_the_people_they_edit(): void
    {
        $this->actingAs($this->head);

        foreach ([$this->instructor, $this->user('evaluator', self::CIT), $this->head] as $person) {
            $this->assertDetails($person);
        }
    }

    public function test_a_program_head_cannot_open_the_details_of_anyone_else(): void
    {
        $this->actingAs($this->head);

        foreach (['registrar', 'program_head', 'nstp_director', 'mis', 'super_admin'] as $role) {
            $this->assertNoDetails($this->user($role, self::CIT), 'You can only change instructors and evaluators.');
        }
        foreach ([$this->user('faculty', self::CBA), $this->user('evaluator', self::CBA), $this->user('faculty', null), $this->user('student', false)] as $person) {
            $this->assertNoDetails($person, 'This person is not in your department.');
        }
        $this->postJson('/api/faculty-info/NOBODY')->assertJsonValidationErrors('id');

        // Without a department, not even their own instructors.
        $this->actingAs($this->user('program_head', null));
        $this->assertNoDetails($this->instructor, 'This person is not in your department.');
    }

    public function test_the_registrar_still_opens_everyones_details(): void
    {
        $this->actingAs($this->user('registrar', null));

        foreach ([$this->instructor, $this->head, $this->user('faculty', self::CBA), $this->user('nstp_director', null)] as $person) {
            $this->assertDetails($person);
        }
    }

    public function test_nobody_else_can_open_an_instructors_details(): void
    {
        $this->postJson("/api/faculty-info/{$this->instructor->user_id_no}")->assertUnauthorized();

        foreach (['student', 'faculty', 'evaluator', 'nstp_director', 'mis'] as $role) {
            // CheckRole shows the "not allowed" page with a 404 status.
            $this->actingAs($this->user($role, self::CIT));
            $this->assertStringNotContainsString(
                'Private Street',
                $this->postJson("/api/faculty-info/{$this->instructor->user_id_no}")->assertNotFound()->getContent(),
            );
        }
    }

    public function test_a_program_head_edits_their_instructors_evaluators_and_themselves(): void
    {
        $this->actingAs($this->head);

        foreach ([$this->instructor, $this->user('evaluator', self::CIT), $this->head] as $person) {
            $this->edit($person)->assertSuccessful();
            $this->assertSame("edited{$person->id}@example.test", $person->fresh()->email);
            $this->assertDatabaseHas('user_information', ['user_id' => $person->id, 'first_name' => 'Edited']);
            $this->assertSame($person->user_role, $person->fresh()->user_role);
        }
    }

    public function test_a_program_head_cannot_edit_anyone_else(): void
    {
        $this->actingAs($this->head);

        foreach (['registrar', 'program_head', 'nstp_director', 'mis', 'super_admin'] as $role) {
            $person = $this->user($role, self::CIT);
            $this->edit($person)->assertJsonValidationErrors(['id' => 'You can only change instructors and evaluators.']);
            $this->assertNotEdited($person);
        }

        $outside = [
            $this->user('faculty', self::CBA),
            $this->user('registrar', self::CBA),
            $this->user('registrar', null),
            $this->user('registrar', false),
            $this->user('student', false),
        ];
        foreach ($outside as $person) {
            $this->edit($person)->assertJsonValidationErrors(['id' => 'This person is not in your department.']);
            $this->assertNotEdited($person);
        }

        // An id that is only partly a number, several ids, and none.
        $registrar = $outside[2];
        foreach ([$registrar->id.'x', [$this->instructor->id, $registrar->id], null] as $id) {
            $this->edit($registrar, ['id' => $id])->assertJsonValidationErrors('id');
        }
        $this->assertNotEdited($registrar);
        $this->assertNotEdited($this->instructor);
    }

    public function test_a_program_head_cannot_move_someone_to_another_department(): void
    {
        $this->actingAs($this->head)->edit($this->instructor, ['department_id' => self::CBA])->assertSuccessful();

        $this->assertDatabaseHas('faculty', ['faculty_id' => $this->instructor->id, 'department_id' => self::CIT]);
    }

    public function test_the_registrar_still_edits_everyone_and_their_department(): void
    {
        $registrar = $this->user('registrar', null);
        $this->actingAs($registrar);

        foreach ([$this->instructor, $this->head, $this->user('evaluator', self::CIT), $this->user('nstp_director', null)] as $person) {
            $this->edit($person, ['department_id' => self::CBA])->assertSuccessful();
            $this->assertSame("edited{$person->id}@example.test", $person->fresh()->email);
            $this->assertDatabaseHas('faculty', ['faculty_id' => $person->id, 'department_id' => self::CBA]);
        }
    }

    public function test_nobody_else_can_edit(): void
    {
        $this->edit($this->instructor)->assertUnauthorized();

        foreach (['student', 'faculty', 'evaluator', 'nstp_director', 'mis'] as $role) {
            // CheckRole shows the "not allowed" page with a 404 status.
            $this->actingAs($this->user($role, self::CIT))->edit($this->instructor)->assertNotFound();
        }

        $this->assertNotEdited($this->instructor);
    }

    public function test_the_gened_faculty_is_the_coordinators_to_manage_until_they_move_back(): void
    {
        $teacher = $this->user('gened_faculty', self::CIT);

        $this->actingAs($this->head);
        foreach ([$this->setActive($teacher, 0), $this->setRole($teacher, 'evaluator'), $this->edit($teacher), $this->postJson("/api/faculty-info/{$teacher->user_id_no}")] as $response) {
            $response->assertUnprocessable()->assertJsonValidationErrors(['id' => 'GenEd coordinator']);
        }
        $this->assertSame('gened_faculty', $teacher->fresh()->user_role);

        $this->actingAs($this->user('gened_coordinator', false));
        $this->assertDetails($teacher);
        $this->setActive($teacher, 0)->assertRedirect();
        $this->assertDatabaseHas('faculty', ['faculty_id' => $teacher->id, 'active' => 0]);
        $this->setRole($teacher, 'evaluator')->assertForbidden();

        // Their department stays what it was, whatever is sent.
        $this->edit($teacher, ['department_id' => self::CBA])->assertOk();
        $this->assertDatabaseHas('user_information', ['user_id' => $teacher->id, 'first_name' => 'Edited']);
        $this->assertDatabaseHas('faculty', ['faculty_id' => $teacher->id, 'department_id' => self::CIT]);

        foreach ([$this->instructor, $this->head, $this->user('evaluator', self::CIT), $this->user('registrar', self::CIT)] as $person) {
            $this->setActive($person, 0)->assertUnprocessable();
            $this->edit($person)->assertUnprocessable();
            $this->postJson("/api/faculty-info/{$person->user_id_no}")->assertUnprocessable()->assertDontSee('Private Street');
        }
    }

    public function test_the_letters_after_a_name_are_saved_apart_from_the_last_name(): void
    {
        $this->actingAs($this->head);
        $letters = fn (User $person) => DB::table('user_information')->where('user_id', $person->id)->value('post_nominals');

        // Typed in a hurry, printed the same way for everyone.
        $this->edit($this->instructor, ['post_nominals' => ' LPT,MIT, '])->assertSuccessful();
        $this->assertSame('LPT, MIT', $letters($this->instructor));
        $this->postJson("/api/faculty-info/{$this->instructor->user_id_no}")->assertOk()->assertJson(['post_nominals' => 'LPT, MIT', 'last_name' => "Person{$this->instructor->id}"]);

        $this->edit($this->instructor, ['post_nominals' => str_repeat('A', 101)])->assertJsonValidationErrors('post_nominals');
        $this->assertSame('LPT, MIT', $letters($this->instructor));

        $this->edit($this->instructor, ['post_nominals' => ''])->assertSuccessful();
        $this->assertNull($letters($this->instructor));
    }

    public function test_a_teacher_the_gened_coordinator_adds_is_in_the_gened_faculty(): void
    {
        $new = ['first_name' => 'New', 'last_name' => 'Teacher', 'gender' => 'Female', 'birthday' => '1990-01-01', 'contact_number' => '09123456789',
            'present_address' => 'Opol', 'zip_code' => '9016', 'department_id' => self::CBA];

        $this->actingAs($this->user('gened_coordinator', false))->postJson('/faculty/add', [...$new, 'post_nominals' => 'PhD', 'email_address' => 'gened@example.test'])->assertOk();
        $teacher = User::where('email', 'gened@example.test')->sole();
        $this->assertSame(['gened_faculty', null], [$teacher->user_role, $teacher->Faculty->department_id]);
        $this->assertDatabaseHas('user_information', ['user_id' => $teacher->id, 'last_name' => 'Teacher', 'post_nominals' => 'PhD']);

        // For a program head nothing changed.
        $this->actingAs($this->head)->postJson('/faculty/add', [...$new, 'last_name' => 'Instructor', 'email_address' => 'cit@example.test', 'department_id' => null])->assertOk();
        $instructor = User::where('email', 'cit@example.test')->sole();
        $this->assertSame(['faculty', self::CIT], [$instructor->user_role, (int) $instructor->Faculty->department_id]);
    }

    public function test_the_old_addresses_that_checked_nothing_are_gone(): void
    {
        $this->actingAs($this->head);

        $this->patchJson('/api/set-faculty-role', ['id' => $this->head->id, 'role' => 'registrar'])->assertNotFound();
        $this->patchJson('/api/set-faculty-active-status', ['id' => $this->instructor->id, 'active' => 0])->assertNotFound();
        // These two listed everyone's birthday, address and contact number.
        $this->postJson('/api/get/faculty-list')->assertNotFound();
        $this->postJson('/api/get/faculty-list-department')->assertNotFound();

        $this->assertSame('program_head', $this->head->fresh()->user_role);
        $this->assertDatabaseMissing('faculty', ['active' => 0]);
    }
}
