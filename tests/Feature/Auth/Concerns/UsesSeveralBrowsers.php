<?php

namespace Tests\Feature\Auth\Concerns;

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

/**
 * For tests about who stays signed in where: several browsers, which each keep their own cookies like a
 * real one, and phones. With an in-memory database.
 */
trait UsesSeveralBrowsers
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
            $table->timestamp('temporary_password_at')->nullable();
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
