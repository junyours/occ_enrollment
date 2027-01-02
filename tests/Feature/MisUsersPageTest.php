<?php

namespace Tests\Feature;

use App\Http\Middleware\DatabaseBasedMaintenance;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogAuthenticatedUserActivity;
use App\Models\User;
use App\Models\UserInformation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MisUsersPageTest extends TestCase
{
    private const PROFILE = [
        'first_name', 'last_name', 'middle_name', 'gender', 'birthday',
        'civil_status', 'contact_number', 'present_address', 'zip_code',
    ];

    private User $mis;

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

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('user_id_no')->unique();
            $table->string('user_role');
            $table->string('email')->nullable();
            $table->string('password');
            $table->boolean('password_change')->default(true);
            $table->timestamp('temporary_password_at')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamp('first_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('user_information', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('middle_name')->nullable();
            $table->string('gender')->nullable();
            $table->date('birthday')->nullable();
            foreach (['post_nominals', 'civil_status', 'contact_number', 'email_address', 'present_address', 'zip_code'] as $column) {
                $table->string($column)->nullable();
            }
            $table->timestamps();
        });

        Schema::create('user_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->timestamp('created_at')->nullable();
        });

        $this->mis = $this->person('mis');
        $this->actingAs($this->mis);
    }

    public function test_the_list_shows_and_finds_the_login_email(): void
    {
        $this->person('faculty', ['email_address' => 'old@example.test'], 'login@example.test');
        $this->person('faculty');

        foreach (['all', 'email'] as $field) {
            $found = $this->rows(['search' => 'login@example', 'searchField' => $field]);
            $this->assertCount(1, $found);
            $this->assertSame('login@example.test', $found[0]['email']);
            $this->assertSame('old@example.test', $found[0]['profile_email']);
        }

        $this->person('super_admin');
        $this->assertCount(2, $this->rows());
    }

    public function test_saving_something_else_leaves_both_emails_alone(): void
    {
        $changedTheirOwn = $this->person('faculty', ['email_address' => 'old@example.test'], 'new@example.test');
        $noProfileEmail = $this->person('student', ['email_address' => null], 'login@example.test');
        $noLoginEmail = $this->person('student', ['email_address' => 'profile@example.test']);

        foreach ([$changedTheirOwn, $noProfileEmail, $noLoginEmail] as $user) {
            $before = [$user->email, $user->information->email_address];

            // With the email the list showed, and without sending one at all.
            $this->save($user, ['zip_code' => '9016'])->assertSessionHasNoErrors();
            $this->save($user, ['zip_code' => '9017'], ['email'])->assertSessionHasNoErrors();

            $user = $user->fresh('information');
            $this->assertSame('9017', $user->information->zip_code);
            $this->assertSame($before, [$user->email, $user->information->email_address]);
        }
    }

    public function test_the_letters_after_a_name_are_shown_and_saved(): void
    {
        $user = $this->person('nstp_director');

        $this->save($user, ['post_nominals' => 'LPT,  MAEd,'])->assertSessionHasNoErrors();
        $this->assertSame('LPT, MAEd', $this->rows()[0]['post_nominals']);

        // A save that does not send them, from a page that was open before, leaves them alone.
        $this->save($user, ['zip_code' => '9016'])->assertSessionHasNoErrors();
        $this->assertSame('LPT, MAEd', $user->fresh()->information->post_nominals);

        $this->save($user, ['post_nominals' => null])->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->information->post_nominals);
    }

    public function test_the_list_says_how_signing_in_stands(): void
    {
        $new = $this->person('student');
        $given = $this->person('faculty');
        $given->forceFill(['password_change' => false, 'temporary_password_at' => '2027-01-02 10:00:00', 'created_at' => '2024-08-01 08:00:00'])->save();
        $off = $this->person('registrar');
        $off->forceFill(['active' => false, 'first_login_at' => '2026-06-01 08:00:00'])->save();
        foreach ([[$given, '2026-12-01 08:00:00'], [$off, '2026-12-03 08:00:00'], [$given, '2026-12-02 08:00:00']] as [$person, $date]) {
            DB::table('user_logs')->insert(['user_id' => $person->id, 'created_at' => $date]);
        }

        $rows = collect($this->rows())->keyBy('id');
        $utc = fn (string $date) => Carbon::parse($date, config('app.timezone'))->toISOString();

        $this->assertSame([true, false, null, null, null], $this->signingIn($rows[$new->id]));
        $this->assertSame([true, true, $utc('2027-01-02 10:00:00'), null, $utc('2026-12-02 08:00:00')], $this->signingIn($rows[$given->id]));
        $this->assertSame([false, false, null, $utc('2026-06-01 08:00:00'), $utc('2026-12-03 08:00:00')], $this->signingIn($rows[$off->id]));
        foreach (['password', 'active', 'password_change'] as $private) {
            $this->assertArrayNotHasKey($private, $rows[$given->id]);
        }
    }

    public function test_changing_the_email_updates_both_copies(): void
    {
        $user = $this->person('faculty', ['email_address' => 'old@example.test'], 'login@example.test');

        $this->save($user, ['email' => 'fixed@example.test'])->assertSessionHasNoErrors();

        $user = $user->fresh('information');
        $this->assertSame('fixed@example.test', $user->email);
        $this->assertSame('fixed@example.test', $user->information->email_address);
    }

    public function test_an_email_that_someone_else_uses_is_refused(): void
    {
        $this->person('faculty', [], 'taken@example.test');
        $user = $this->person('faculty', [], 'mine@example.test');

        $this->save($user, ['email' => 'taken@example.test', 'zip_code' => '9016'])
            ->assertSessionHasErrors(['email' => 'Another account already uses this email.']);
        $this->assertSame('mine@example.test', $user->fresh()->email);
        $this->assertNull($user->fresh()->information->zip_code);

        // Two accounts that already share one can still be edited.
        $twin = $this->person('faculty', [], 'taken@example.test');
        $this->save($twin, ['zip_code' => '9016'])->assertSessionHasNoErrors();
        $this->assertSame('9016', $twin->fresh()->information->zip_code);
    }

    public function test_a_profile_without_gender_or_contact_number_can_be_saved(): void
    {
        $user = $this->person('student', ['gender' => null, 'contact_number' => null]);

        $this->save($user, ['email' => 'fixed@example.test'])->assertSessionHasNoErrors();

        $this->assertSame('fixed@example.test', $user->fresh()->email);
    }

    public function test_people_with_every_listed_role_can_be_saved_and_keep_it(): void
    {
        $roles = [
            'academic_dean', 'nstp_faculty', 'cwts_evaluator', 'rotc_evaluator', 'lts_evaluator',
            'announcement_admin', 'student', 'registrar', 'cashier',
        ];

        foreach ($roles as $role) {
            $user = $this->person($role);

            // The page only shows the role, so one sent anyway changes nothing.
            $this->save($user, ['zip_code' => '9016', 'user_role' => 'mis'])->assertSessionHasNoErrors();

            $this->assertSame($role, $user->fresh()->user_role);
            $this->assertSame('9016', $user->fresh()->information->zip_code);
        }
    }

    public function test_hidden_accounts_cannot_be_changed(): void
    {
        foreach (['super_admin', 'mis'] as $role) {
            $user = $this->person($role, [], "{$role}@example.test");

            $this->save($user, ['email' => 'taken-over@example.test', 'user_role' => 'faculty', 'user_id_no' => 'X-1'])
                ->assertNotFound();

            $this->assertSame($user->only(['user_id_no', 'user_role', 'email']), $user->fresh()->only(['user_id_no', 'user_role', 'email']));
        }

        $this->put('/mis/users/999999', ['user_id_no' => 'X-1'])->assertNotFound();
    }

    public function test_an_account_without_a_profile_can_get_an_email_first(): void
    {
        $user = $this->person('faculty', null);

        $this->save($user, ['email' => 'new@example.test'])->assertSessionHasNoErrors();
        $this->assertSame('new@example.test', $user->fresh()->email);
        $this->assertNull($user->fresh()->information);

        // Any personal detail needs a name to go with it, and nothing is saved without one.
        $this->save($user, ['contact_number' => '09170000000', 'email' => 'other@example.test'])
            ->assertSessionHasErrors(['first_name' => 'First name is required.', 'last_name']);
        $this->assertSame('new@example.test', $user->fresh()->email);

        $this->save($user->fresh(), ['first_name' => 'Ana', 'last_name' => 'Cruz'])->assertSessionHasNoErrors();
        $this->assertSame('Cruz', $user->fresh()->information->last_name);
    }

    public function test_a_cleared_field_is_really_cleared_but_a_name_is_required(): void
    {
        $user = $this->person('faculty', ['middle_name' => 'Reyes', 'contact_number' => '09170000000']);

        $this->save($user, ['middle_name' => '', 'contact_number' => ''])->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->information->middle_name);
        $this->assertNull($user->fresh()->information->contact_number);

        $this->save($user, ['last_name' => ''])->assertSessionHasErrors(['last_name' => 'Last name is required.']);
        $this->assertSame('Cruz', $user->fresh()->information->last_name);
    }

    public function test_saving_returns_to_the_same_page_of_the_list(): void
    {
        $user = $this->person('faculty');
        $list = url('/mis-users?role=faculty&page=2');

        $this->from($list)->save($user, ['zip_code' => '9016'])->assertRedirect($list);
    }

    public function test_a_new_account_needs_an_allowed_role_and_a_real_password(): void
    {
        $this->add('NEW-1', 'announcement_admin', 'password123')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['user_id_no' => 'NEW-1', 'user_role' => 'announcement_admin']);

        $this->add('NEW-2', 'faculty', 'a')
            ->assertSessionHasErrors(['password' => 'Password must be at least 8 characters.']);

        foreach (['mis', 'super_admin', 'nobody'] as $role) {
            $this->add('NEW-2', $role, 'password123')->assertSessionHasErrors('user_role');
        }

        $this->assertDatabaseMissing('users', ['user_id_no' => 'NEW-2']);
    }

    public function test_only_mis_can_use_these_addresses(): void
    {
        $user = $this->person('faculty');

        foreach (['registrar', 'program_head', 'faculty', 'student', 'super_admin'] as $role) {
            $this->actingAs($this->person($role));
            $this->save($user, ['zip_code' => '9016'])->assertForbidden();
            $this->add('NEW-3', 'faculty', 'password123')->assertForbidden();
            $this->postJson("/mis/users/{$user->id}/temporary-password")->assertForbidden();
            $this->patchJson("/mis/users/{$user->id}/sign-in", ['can_sign_in' => false])->assertForbidden();
        }

        $this->assertNull($user->fresh()->information->zip_code);
        $this->assertDatabaseMissing('users', ['user_id_no' => 'NEW-3']);
    }

    private function person(string $role, ?array $profile = [], ?string $email = null): User
    {
        static $number = 0;
        $number++;

        $user = User::forceCreate([
            'user_id_no' => "T-{$number}", 'user_role' => $role, 'email' => $email, 'password' => 'secret',
        ]);

        if ($profile !== null) {
            UserInformation::create($profile + [
                'user_id' => $user->id, 'first_name' => 'Ana', 'last_name' => 'Cruz',
                'gender' => 'Female', 'contact_number' => '09170000000', 'email_address' => $email,
            ]);
        }

        return $user;
    }

    /** Sends what the form sends: everything the list showed, with these changes. */
    private function save(User $user, array $changes, array $without = []): TestResponse
    {
        $user = $user->fresh('information');
        $form = ['user_id_no' => $user->user_id_no, 'email' => $user->email ?? ''];
        foreach (self::PROFILE as $field) {
            $form[$field] = $user->information?->{$field} ?? '';
        }

        // Errors from an earlier request in the same test must not count for this one.
        session()->forget('errors');

        return $this->put("/mis/users/{$user->id}", array_diff_key($changes + $form, array_flip($without)));
    }

    private function add(string $number, string $role, string $password): TestResponse
    {
        session()->forget('errors');

        return $this->post('/mis/users', [
            'user_id_no' => $number, 'user_role' => $role,
            'password' => $password, 'password_confirmation' => $password,
        ]);
    }

    private function signingIn(array $row): array
    {
        return array_map(fn ($field) => $row[$field], ['can_sign_in', 'must_change_password', 'temporary_password_at', 'first_login_at', 'last_seen_at']);
    }

    private function rows(array $query = []): array
    {
        return $this->get('/mis-users?'.http_build_query($query), ['X-Inertia' => 'true'])
            ->assertOk()->json('props.users.data');
    }
}
