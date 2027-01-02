<?php

namespace Tests\Feature;

use App\Http\Middleware\DatabaseBasedMaintenance;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogAuthenticatedUserActivity;
use App\Models\Department;
use App\Models\User;
use App\Models\UserInformation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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

        Schema::create('department', function (Blueprint $table) {
            $table->id();
            $table->string('department_name');
            $table->string('department_name_abbreviation');
            $table->timestamps();
        });
        Schema::create('faculty', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faculty_id')->constrained('users');
            $table->foreignId('department_id')->nullable()->constrained('department');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('school_years', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_current');
        });
        Schema::create('year_section', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id');
        });
        Schema::create('enrolled_students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id');
            $table->foreignId('year_section_id');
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
        $this->save($user, ['email' => 'juan@example'])->assertSessionHasErrors('email');
        $this->assertSame('mine@example.test', $user->fresh()->email);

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

    public function test_a_new_account_has_a_name_and_a_temporary_password_that_is_shown_once(): void
    {
        $answer = $this->add(['user_id_no' => 'fac-0042', 'email' => 'juan@example.test', 'middle_name' => 'Dizon'])->assertCreated();
        $this->assertStringContainsString('no-store', $answer->headers->get('Cache-Control'));

        $user = User::with('information')->where('user_id_no', 'FAC-0042')->sole();
        $this->assertSame(['librarian', 'juan@example.test'], [$user->user_role, $user->email]);
        $this->assertSame(
            ['Juan', 'Dizon', 'Dela Cruz', 'juan@example.test'],
            array_map(fn ($field) => $user->information->{$field}, ['first_name', 'middle_name', 'last_name', 'email_address']),
        );

        // It is a real password, and they must choose their own.
        $this->assertTrue(Hash::check($answer->json('password'), $user->password));
        $this->assertTrue($user->requiresPasswordChange());
        $this->assertNotNull($user->temporary_password_at);

        // The panel shows the same as the list, and the list never has the password.
        $row = collect($this->rows())->firstWhere('id', $user->id);
        $this->assertSame($row, $answer->json('user'));
        $this->assertSame([true, true, null, null], [$row['can_sign_in'], $row['must_change_password'], $row['first_login_at'], $row['last_seen_at']]);
        $this->assertStringNotContainsString($answer->json('password'), json_encode($row));
        $this->assertDatabaseCount('faculty', 0);
    }

    public function test_an_email_can_be_left_out_of_a_new_account(): void
    {
        $this->add(['email' => '', 'middle_name' => ''])->assertCreated()->assertJsonPath('user.email', null);
        $this->add(['user_id_no' => 'NEW-2', 'email' => ''])->assertCreated();
    }

    public function test_a_new_teacher_evaluator_or_program_head_belongs_to_a_department(): void
    {
        $department = Department::create(['department_name' => 'Information Technology', 'department_name_abbreviation' => 'IT']);

        foreach (['faculty', 'evaluator', 'program_head'] as $role) {
            foreach (['', 999] as $none) {
                $this->add(['user_id_no' => $role, 'user_role' => $role, 'department_id' => $none])->assertJsonValidationErrorFor('department_id');
            }
            $id = $this->add(['user_id_no' => $role, 'user_role' => $role, 'department_id' => $department->id])->assertCreated()->json('user.id');
            $this->assertDatabaseHas('faculty', ['faculty_id' => $id, 'department_id' => $department->id, 'active' => true]);
        }
    }

    public function test_a_wrong_form_makes_no_account(): void
    {
        $this->person('faculty', [], 'taken@example.test');
        $wrong = [
            'user_id_no' => ['', User::first()->user_id_no],
            'user_role' => ['', 'mis', 'super_admin', 'gened_faculty', 'nobody'],
            'first_name' => ['', ' '],
            'last_name' => [''],
            'email' => ['null', 'juan@example', 'taken@example.test'],
        ];
        $before = User::count();

        foreach ($wrong as $field => $values) {
            foreach ($values as $value) {
                $this->add([$field => $value])->assertJsonValidationErrorFor($field);
            }
        }

        $this->assertSame([$before, $before], [User::count(), UserInformation::count()]);
    }

    public function test_the_accounts_to_check_are_counted_and_listed(): void
    {
        DB::table('school_years')->insert([['id' => 1, 'is_current' => false], ['id' => 2, 'is_current' => true]]);
        DB::table('year_section')->insert([['id' => 1, 'school_year_id' => 1], ['id' => 2, 'school_year_id' => 2]]);
        $seen = ['first_login_at' => '2026-06-01 08:00:00'];
        $make = function (string $role, ?string $email, array $account = [], ?array $profile = [], ?int $section = null) {
            $user = $this->person($role, $profile, $email);
            $user->forceFill($account)->save();
            if ($section) {
                DB::table('enrolled_students')->insert(['student_id' => $user->id, 'year_section_id' => $section]);
            }

            return $user->id;
        };

        $fine = $make('faculty', 'fine@example.test', $seen);
        $noEmail = $make('faculty', null, $seen);
        $word = $make('student', 'null', $seen, [], 2);
        $sameWord = $make('student', 'null', $seen, [], 2);
        $noName = $make('librarian', 'librarian@example.test', $seen, null);
        $emptyName = $make('guidance', 'guidance@example.test', $seen, ['first_name' => '', 'last_name' => '']);
        $shares = $make('faculty', 'same@example.test', $seen);
        $oldShares = $make('student', 'same@example.test', [], [], 1);
        $never = $make('student', 'never@example.test', [], [], 2);
        $stopped = $make('faculty', 'stopped@example.test');
        DB::table('user_logs')->insert(['user_id' => $stopped, 'created_at' => '2026-12-01 08:00:00']);
        $temporary = $make('faculty', 'temporary@example.test', $seen + ['password_change' => false, 'temporary_password_at' => '2027-01-02 10:00:00']);
        $chose = $make('faculty', 'chose@example.test', $seen + ['temporary_password_at' => '2027-01-02 10:00:00']);
        $off = $make('registrar', 'off@example.test', $seen + ['active' => false]);
        // Nobody needs to look at the account of somebody who left, nor at those the page hides.
        $left = $make('student', null, [], null, 1);
        $make('super_admin', null, ['active' => false], null);

        $expected = [
            'no-email' => [$noEmail, $word, $sameWord],
            'no-name' => [$noName, $emptyName],
            'shared-email' => [$shares, $oldShares],
            'never-signed-in' => [$never],
            'temporary-password' => [$temporary],
            'switched-off' => [$off],
        ];

        $page = $this->get('/mis-users', ['X-Inertia' => 'true'])->assertOk();
        $this->assertSame(array_map(count(...), $expected), $page->json('props.toFix'));
        $this->assertNull($page->json('props.filters.fix'));
        foreach ($expected as $kind => $people) {
            $this->assertEqualsCanonicalizing($people, array_column($this->rows(['fix' => $kind]), 'id'), $kind);
        }

        // Together with the role and the search, and something unknown shows everybody.
        $this->assertSame([$shares], array_column($this->rows(['fix' => 'shared-email', 'role' => 'faculty']), 'id'));
        $this->assertSame([], $this->rows(['fix' => 'switched-off', 'search' => 'never@', 'searchField' => 'email']));
        $this->assertCount(10, $this->rows(['fix' => 'nothing']));

        $rows = collect([...$this->rows(), ...$this->rows(['page' => 2])])->keyBy('id');
        $email = fn (int $id) => [$rows[$id]['email_works'], $rows[$id]['shares_email']];
        $this->assertSame([[true, false], [false, false], [false, false], [true, true], [true, true]], array_map($email, [$fine, $noEmail, $word, $shares, $oldShares]));
        $this->assertSame([[true, false], [false, false]], array_map($email, [$chose, $left]));
    }

    public function test_the_empty_pages_are_gone(): void
    {
        foreach (['/mis-faculty-list', '/mis-student-list', '/recycle-bin'] as $address) {
            $this->get($address)->assertNotFound();
        }
    }

    public function test_only_mis_can_use_these_addresses(): void
    {
        $user = $this->person('faculty');

        foreach (['registrar', 'program_head', 'faculty', 'student', 'super_admin'] as $role) {
            $this->actingAs($this->person($role));
            $this->save($user, ['zip_code' => '9016'])->assertForbidden();
            $this->add(['user_id_no' => 'NEW-3'])->assertForbidden();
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

    /** Sends what the form for a new account sends, with these changes. */
    private function add(array $changes): TestResponse
    {
        return $this->postJson('/mis/users', $changes + [
            'user_id_no' => 'NEW-1', 'user_role' => 'librarian', 'department_id' => '',
            'first_name' => 'Juan', 'middle_name' => '', 'last_name' => 'Dela Cruz', 'email' => '',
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
