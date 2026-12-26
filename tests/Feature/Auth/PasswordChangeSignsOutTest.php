<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\DatabaseBasedMaintenance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogAuthenticatedUserActivity;
use App\Http\Middleware\LogNstpDirectorActivity;
use App\Models\User;
use App\Services\OAuth\TokenRevoker;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * A new password signs the person out everywhere else: other browsers, also those with
 * "Keep me logged in", and phones. Each browser here keeps its own cookies, like a real one.
 */
class PasswordChangeSignsOutTest extends TestCase
{
    private const OLD = 'OldPassword123';

    private const NEW = 'NewPassword456';

    /** @var array<string, array<string, string>> The cookies of each browser. */
    private array $browsers = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Never run the legacy MySQL migrations or touch the application's database.
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'database.default' => 'sqlite',
            'database.connections.sqlite' => [
                'driver' => 'sqlite', 'url' => null, 'database' => ':memory:',
                'prefix' => '', 'foreign_key_constraints' => true,
            ],
            'session.driver' => 'database', 'session.connection' => 'sqlite', 'session.table' => 'sessions',
            'cache.default' => 'array', 'mail.default' => 'array', 'hashing.bcrypt.rounds' => 4,
        ]);
        DB::purge('sqlite');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        $this->withoutMiddleware([
            DatabaseBasedMaintenance::class, HandleInertiaRequests::class,
            LogAuthenticatedUserActivity::class, LogNstpDirectorActivity::class,
        ]);
        $this->withoutVite();
        Mail::fake();
        // School apps are signed out separately; see ContinueWithSisOccTest.
        $this->spy(TokenRevoker::class);

        $this->createTables();

        Route::middleware(['web', 'auth'])->get('/__test/me', fn (Request $request) => $request->user()->user_id_no);
        Route::middleware(['api', 'auth:sanctum'])->get('/api/__test/me', fn (Request $request) => $request->user()->user_id_no);
    }

    public function test_changing_your_own_password_signs_you_out_everywhere_else(): void
    {
        foreach (['/password', '/profile/password'] as $page) {
            $student = $this->person('student');
            $classmate = $this->person('student');
            $this->signIn('laptop', $student, remember: true);
            $this->signIn('lab computer', $student, remember: true);
            $this->signIn('classmate', $classmate, remember: true);
            $phone = $student->createToken('sis-app')->plainTextToken;
            $classmatesPhone = $classmate->createToken('sis-app')->plainTextToken;

            $this->in('laptop', 'PUT', $page, $this->newPassword())->assertRedirect()->assertSessionHasNoErrors();
            $this->assertTrue(Hash::check(self::NEW, $student->fresh()->password));

            $this->assertSignedOut('lab computer');
            $this->phone($phone)->assertUnauthorized();

            // The browser they changed it in stays signed in, and so does its "Keep me logged in".
            $this->assertSignedIn('laptop', $student);
            $this->endSession('laptop');
            $this->assertSignedIn('laptop', $student);

            // Only theirs.
            $this->assertSignedIn('classmate', $classmate);
            $this->phone($classmatesPhone)->assertOk();
        }
    }

    public function test_a_copy_of_this_browsers_cookies_stops_working_too(): void
    {
        $student = $this->person('student');
        $this->signIn('laptop', $student, remember: true);
        $this->browsers['copy'] = $this->browsers['laptop'];

        $this->in('laptop', 'PUT', '/profile/password', $this->newPassword())->assertSessionHasNoErrors();

        $this->assertSignedIn('laptop', $student);
        $this->assertSignedOut('copy');
    }

    public function test_choosing_a_first_password_does_the_same(): void
    {
        $student = $this->person('student');
        $this->signIn('laptop', $student);
        $this->signIn('lab computer', $student);
        $this->browsers['copy'] = $this->browsers['laptop'];
        $phone = $student->createToken('sis-app')->plainTextToken;
        $student->forceFill(['password_change' => false])->save();

        $this->in('laptop', 'PUT', '/password/change-required', ['password' => self::NEW, 'password_confirmation' => self::NEW])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSignedIn('laptop', $student);
        $this->assertSignedOut('lab computer');
        $this->assertSignedOut('copy');
        $this->phone($phone)->assertUnauthorized();
    }

    public function test_it_does_not_turn_on_keep_me_logged_in(): void
    {
        $student = $this->person('student');
        $this->browsers['laptop'] = [];

        // Someone who used the shared computer before left an old cookie of theirs behind.
        $before = $this->person('student');
        $this->signIn('shared computer', $before, remember: true);
        $before->forceFill(['remember_token' => 'changed'])->save();

        foreach (['laptop', 'shared computer'] as $browser) {
            $student->forceFill(['password' => Hash::make(self::OLD)])->save();
            $this->signInAgain($browser, $student);

            $this->in($browser, 'PUT', '/profile/password', $this->newPassword())->assertSessionHasNoErrors();

            $this->assertSignedIn($browser, $student);
            $this->endSession($browser);
            $this->assertSignedOut($browser);
        }
    }

    public function test_a_wrong_current_password_signs_nobody_out(): void
    {
        $student = $this->person('student');
        $this->signIn('laptop', $student);
        $this->signIn('lab computer', $student);
        $phone = $student->createToken('sis-app')->plainTextToken;

        $this->in('laptop', 'PUT', '/profile/password', ['current_password' => 'wrong'] + $this->newPassword())
            ->assertSessionHasErrors('current_password');

        $this->assertSignedIn('laptop', $student);
        $this->assertSignedIn('lab computer', $student);
        $this->phone($phone)->assertOk();
    }

    public function test_the_old_mobile_app_keeps_only_the_phone_it_was_changed_on(): void
    {
        $student = $this->person('student');
        $this->signIn('laptop', $student, remember: true);
        $thisPhone = $student->createToken('mobile-token')->plainTextToken;
        $oldPhone = $student->createToken('mobile-token')->plainTextToken;

        $this->forgetRequest();
        $this->postJson('/api/mobile/change-password', $this->newPassword(), ['Authorization' => 'Bearer '.$thisPhone])->assertOk();

        $this->phone($thisPhone)->assertOk();
        $this->phone($oldPhone)->assertUnauthorized();
        $this->assertSignedOut('laptop');
    }

    public function test_a_password_set_by_an_admin_signs_the_person_out_everywhere(): void
    {
        $password = ['password' => self::NEW, 'password_confirmation' => self::NEW];
        $changes = [
            ['super_admin', 'student', fn (User $person) => ['/super-admin/change-user-password', ['user_id' => $person->id] + $password]],
            ['super_admin', 'student', fn (User $person) => ['/super-admin/reset-user-credentials', ['user_id' => $person->id, 'email_address' => 'juan@example.test']]],
            ['nstp_director', 'nstp_faculty', fn (User $person) => ['/nstp-director/change-faculty-password', ['id' => $person->id] + $password]],
            ['nstp_director', 'cwts_evaluator', fn (User $person) => ['/nstp-director/change-evaluator-password', ['evaluator_id' => $person->id] + $password]],
        ];

        foreach ($changes as [$adminRole, $role, $request]) {
            $admin = $this->person($adminRole);
            $person = $this->person($role);
            $this->signIn('office', $admin);
            $this->signIn('laptop', $person, remember: true);
            $phone = $person->createToken('sis-app')->plainTextToken;
            [$address, $data] = $request($person);

            $response = $this->in('office', 'POST', $address, $data);

            $this->assertLessThan(400, $response->status(), "{$address}: {$response->status()}");
            $this->assertFalse(Hash::check(self::OLD, $person->fresh()->password), $address);
            $this->assertSignedOut('laptop');
            $this->phone($phone)->assertUnauthorized();
            $this->assertSignedIn('office', $admin);
        }
    }

    public function test_an_admin_cannot_set_an_empty_or_short_password(): void
    {
        $student = $this->person('student');
        $this->signIn('office', $this->person('super_admin'));
        $this->signIn('laptop', $student);

        foreach ([null, 'short'] as $password) {
            $this->in('office', 'POST', '/super-admin/change-user-password', ['user_id' => $student->id, 'password' => $password])
                ->assertSessionHasErrors('password');
        }

        $this->assertTrue(Hash::check(self::OLD, $student->fresh()->password));
        $this->assertSignedIn('laptop', $student);
    }

    public function test_a_reset_account_still_has_to_choose_its_own_password(): void
    {
        $student = $this->person('student', ['first_login_at' => now()]);
        $this->signIn('office', $this->person('super_admin'));

        $this->in('office', 'POST', '/super-admin/reset-user-credentials', ['user_id' => $student->id, 'email_address' => 'juan@example.test'])
            ->assertRedirect();

        $this->assertNull($student->fresh()->first_login_at);
        $this->assertFalse((bool) $student->fresh()->password_change);
    }

    public function test_an_admin_who_changes_their_own_there_stays_signed_in(): void
    {
        $admin = $this->person('super_admin');
        $this->signIn('office', $admin);
        $this->signIn('home', $admin, remember: true);

        $this->in('office', 'POST', '/super-admin/change-user-password', ['user_id' => $admin->id, 'password' => self::NEW])->assertOk();

        $this->assertSignedIn('office', $admin);
        $this->assertSignedOut('home');
    }

    public function test_signing_in_signs_nobody_out_when_an_old_password_is_stored_again(): void
    {
        // Laravel stores a password again when its hash is weaker than the current setting.
        $student = $this->person('student', ['password' => password_hash(self::OLD, PASSWORD_BCRYPT, ['cost' => 5])]);
        $stored = $student->password;
        $phone = $student->createToken('sis-app')->plainTextToken;

        $this->signIn('laptop', $student);

        $this->assertNotSame($stored, $student->fresh()->password);
        $this->phone($phone)->assertOk();
    }

    /* ---------------------------------------------------------------- helpers */

    private function person(string $role, array $attributes = []): User
    {
        static $number = 0;
        $number++;

        $person = new User;
        $person->forceFill([
            'user_id_no' => sprintf('2026-1-%05d', $number), 'user_role' => $role, 'password' => Hash::make(self::OLD),
            'password_change' => true, 'active' => true, ...$attributes,
        ])->save();
        DB::table('user_information')->insert(['user_id' => $person->id, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz']);

        return $person;
    }

    private function newPassword(): array
    {
        return ['current_password' => self::OLD, 'password' => self::NEW, 'password_confirmation' => self::NEW];
    }

    private function signIn(string $browser, User $person, bool $remember = false): void
    {
        $this->browsers[$browser] = [];
        $this->signInAgain($browser, $person, $remember);
    }

    /** Signs in without clearing the browser's cookies first. */
    private function signInAgain(string $browser, User $person, bool $remember = false): void
    {
        unset($this->browsers[$browser][config('session.cookie')]);
        $this->in($browser, 'POST', '/login', ['user_id_no' => $person->user_id_no, 'password' => self::OLD, 'remember' => $remember])
            ->assertSessionHasNoErrors();
        $this->assertSignedIn($browser, $person);
    }

    /** One request in a browser, which sends its own cookies and keeps the new ones. */
    private function in(string $browser, string $method, string $address, array $data = []): TestResponse
    {
        $this->forgetRequest();
        $response = $this->call($method, $address, $data, $this->browsers[$browser]);

        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->isCleared()) {
                unset($this->browsers[$browser][$cookie->getName()]);
            } else {
                $this->browsers[$browser][$cookie->getName()] = $cookie->getValue();
            }
        }

        return $response;
    }

    private function phone(string $token): TestResponse
    {
        $this->forgetRequest();

        return $this->getJson('/api/__test/me', ['Authorization' => 'Bearer '.$token]);
    }

    /** A server starts every request afresh, while the test client would remember who was signed in. */
    private function forgetRequest(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->app['session']->forgetDrivers();
        $this->app['cookie']->flushQueuedCookies();
        foreach (['auth.driver', 'session.store', 'redirect'] as $service) {
            $this->app->forgetInstance($service);
        }
    }

    /** The session ran out, so only "Keep me logged in" can bring the person back. */
    private function endSession(string $browser): void
    {
        unset($this->browsers[$browser][config('session.cookie')]);
    }

    private function assertSignedIn(string $browser, User $person): void
    {
        $this->in($browser, 'GET', '/__test/me')->assertOk()->assertSee($person->user_id_no);
    }

    private function assertSignedOut(string $browser): void
    {
        $this->in($browser, 'GET', '/__test/me')->assertRedirect(route('login'));
    }

    private function createTables(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('user_id_no')->unique();
            $table->string('user_role');
            $table->string('email')->nullable();
            $table->string('password');
            $table->boolean('password_change')->nullable()->default(false);
            $table->timestamp('first_login_at')->nullable();
            $table->boolean('active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('user_information', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('first_name')->nullable();
            $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email_address')->nullable();
            $table->timestamps();
        });
        Schema::create('school_years', function (Blueprint $table) {
            $table->id();
            $table->date('start_date');
            $table->date('end_date');
            $table->timestamps();
        });
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
        foreach ([
            '2019_12_14_000001_create_personal_access_tokens_table',
            '2026_01_06_162834_create_activity_logs_table',
            '2026_05_25_012950_add_extra_fields_to_activity_logs_table',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
    }
}
