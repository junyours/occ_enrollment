<?php

namespace Tests\Feature;

use App\Http\Middleware\DatabaseBasedMaintenance;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogAuthenticatedUserActivity;
use App\Http\Middleware\LogNstpDirectorActivity;
use App\Mail\EvaluatorCredentialsMail;
use App\Models\User;
use App\Services\OAuth\TokenRevoker;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** The NSTP director's Evaluators page: it manages NSTP evaluators, and nobody else's account. */
class NstpEvaluatorPermissionsTest extends TestCase
{
    private const OTHER_ROLES = [
        'registrar', 'program_head', 'faculty', 'evaluator', 'nstp_faculty', 'nstp_director', 'mis', 'super_admin', 'student',
    ];

    private User $director;
    private User $evaluator;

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
            LogNstpDirectorActivity::class,
        ]);
        $this->withoutVite();
        Mail::fake();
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
            $table->string('first_name')->nullable();
            $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email_address')->nullable();
            $table->timestamps();
        });
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->text('description')->nullable();
            $table->json('properties')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });
        (require database_path('migrations/2019_12_14_000001_create_personal_access_tokens_table.php'))->up();

        $this->director = $this->user('nstp_director');
        $this->evaluator = $this->user('cwts_evaluator');
    }

    private function user(string $role): User
    {
        static $number = 0;

        $user = User::create([
            'user_id_no' => 'TEST-'.++$number, 'user_role' => $role, 'email' => "person{$number}@example.test",
            'password' => Hash::make('original-test-password'), 'password_change' => true, 'active' => true,
        ]);
        DB::table('user_information')->insert([
            'user_id' => $user->id, 'first_name' => 'First'.$number, 'last_name' => 'Last'.$number, 'email_address' => $user->email,
        ]);

        return $user->fresh();
    }

    private function details(array $changes = []): array
    {
        return array_merge([
            'user_role' => 'rotc_evaluator', 'first_name' => 'Edited', 'last_name' => 'Person', 'email' => 'edited@example.test',
        ], $changes);
    }

    private function updateDetails(mixed $id, array $changes = [])
    {
        return $this->postJson('/nstp-director/update-nstp-evaluator', $this->details(['id' => $id] + $changes));
    }

    private function changePassword(mixed $id)
    {
        return $this->postJson('/nstp-director/change-evaluator-password', [
            'evaluator_id' => $id, 'password' => 'changed-test-password', 'password_confirmation' => 'changed-test-password',
        ]);
    }

    private function toggle(mixed $id)
    {
        return $this->postJson('/nstp-director/toggle-active', ['id' => $id]);
    }

    private function assertUntouched(User $person): void
    {
        $this->assertSame($person->getAttributes(), $person->fresh()->getAttributes());
        $this->assertDatabaseMissing('user_information', ['user_id' => $person->id, 'first_name' => 'Edited']);
    }

    public function test_the_director_manages_every_kind_of_nstp_evaluator(): void
    {
        $this->actingAs($this->director);

        foreach (['cwts_evaluator', 'rotc_evaluator', 'lts_evaluator'] as $number => $role) {
            $person = $this->user($role);

            $this->updateDetails($person->id, ['email' => "edited{$number}@example.test"])
                ->assertOk()->assertJsonPath('success', 'Evaluator updated successfully!');
            $this->assertSame('rotc_evaluator', $person->fresh()->user_role);
            $this->assertSame("edited{$number}@example.test", $person->fresh()->email);
            $this->assertDatabaseHas('user_information', ['user_id' => $person->id, 'first_name' => 'Edited']);

            $this->changePassword($person->id)->assertOk()->assertJsonPath('success', 'Password changed successfully');
            $this->assertTrue(Hash::check('changed-test-password', $person->fresh()->password));

            $this->toggle($person->id)->assertOk();
            $this->assertFalse((bool) $person->fresh()->active);
            $this->toggle($person->id)->assertOk();
            $this->assertTrue((bool) $person->fresh()->active);
        }
    }

    public function test_an_email_that_someone_else_uses_is_refused(): void
    {
        $this->actingAs($this->director);

        $this->updateDetails($this->evaluator->id, ['email' => $this->director->email])
            ->assertJsonValidationErrors(['email' => 'Email already exists.']);
        $this->assertUntouched($this->evaluator);

        // Their own email is not "someone else's".
        $this->updateDetails($this->evaluator->id, ['email' => $this->evaluator->email])->assertOk();
        $this->assertSame('rotc_evaluator', $this->evaluator->fresh()->user_role);
    }

    public function test_nobody_elses_account_can_be_changed(): void
    {
        $this->actingAs($this->director);

        foreach (self::OTHER_ROLES as $role) {
            $person = $this->user($role);

            $this->updateDetails($person->id)->assertNotFound()->assertJsonPath('message', 'NSTP evaluator not found.');
            $this->changePassword($person->id)->assertNotFound()->assertJsonPath('message', 'NSTP evaluator not found.');
            $this->toggle($person->id)->assertNotFound()->assertJsonPath('message', 'NSTP evaluator not found.');

            $this->assertUntouched($person);
        }

        // Not the director's own account either.
        $this->updateDetails($this->director->id, ['user_role' => 'cwts_evaluator'])->assertNotFound();
        $this->assertUntouched($this->director);
        $this->assertDatabaseCount('activity_logs', 0);
    }

    public function test_an_id_must_be_one_whole_number(): void
    {
        $this->actingAs($this->director);
        $registrar = $this->user('registrar');

        foreach ([$registrar->id.'x', [$this->evaluator->id, $registrar->id], 9999, null, ''] as $id) {
            $this->updateDetails($id)->assertNotFound();
            $this->toggle($id)->assertNotFound();
            $this->assertContains($this->changePassword($id)->status(), [404, 422]);
        }

        $this->assertUntouched($registrar);
        $this->assertUntouched($this->evaluator);
    }

    public function test_an_evaluator_can_only_be_given_an_nstp_evaluator_role(): void
    {
        $this->actingAs($this->director);

        foreach (self::OTHER_ROLES as $role) {
            $this->updateDetails($this->evaluator->id, ['user_role' => $role])->assertJsonValidationErrors('user_role');
        }

        $this->assertUntouched($this->evaluator);
    }

    public function test_a_new_account_can_only_be_an_nstp_evaluator(): void
    {
        $this->actingAs($this->director);
        $before = User::count();

        foreach (self::OTHER_ROLES as $role) {
            $this->postJson('/nstp-director/create-nstp-evaluator', $this->details(['user_role' => $role]))
                ->assertJsonValidationErrors('user_role');
        }
        $this->assertSame($before, User::count());
        Mail::assertNothingSent();

        $this->postJson('/nstp-director/create-nstp-evaluator', $this->details(['user_role' => 'lts_evaluator']))
            ->assertOk()->assertJsonPath('credentials.user_id_no', 'LTS001');
        $this->assertDatabaseHas('users', ['user_id_no' => 'LTS001', 'user_role' => 'lts_evaluator', 'email' => 'edited@example.test']);
        Mail::assertSent(EvaluatorCredentialsMail::class, 1);
    }

    public function test_only_the_director_can_use_these_addresses(): void
    {
        $this->updateDetails($this->evaluator->id)->assertUnauthorized();
        $this->changePassword($this->evaluator->id)->assertUnauthorized();
        $this->toggle($this->evaluator->id)->assertUnauthorized();

        foreach (['cwts_evaluator', 'registrar', 'program_head', 'nstp_faculty', 'student'] as $role) {
            $this->actingAs($this->user($role));
            // CheckRole shows the "not allowed" page with a 404 status.
            $this->updateDetails($this->evaluator->id)->assertNotFound();
            $this->changePassword($this->evaluator->id)->assertNotFound();
            $this->toggle($this->evaluator->id)->assertNotFound();
        }

        $this->assertUntouched($this->evaluator);
    }
}
