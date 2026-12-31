<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\LogAuthenticatedUserActivity;
use App\Http\Middleware\LogNstpDirectorActivity;
use App\Models\User;
use App\Services\WrongPasswords;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** Too many wrong passwords from one address stop every sign-in from it, whichever accounts they were for. */
class WrongPasswordsTest extends TestCase
{
    use UsesAppDatabase;

    private const APPS = ['/api/v1/auth/login', '/api/mobile/login', '/api/csg-attendance/login'];

    private const HERE = '203.0.113.7';

    private const ELSEWHERE = '203.0.113.8';

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->withoutVite();
        $this->withoutMiddleware([LogAuthenticatedUserActivity::class, LogNstpDirectorActivity::class]);
        $this->travelTo('2027-01-11 09:00:00');
    }

    public function test_one_password_tried_on_many_accounts_is_stopped_everywhere(): void
    {
        $student = $this->student();

        // Another account every time, so no limit per account starts.
        foreach (range(1, 25) as $n) {
            $this->onWebsite("WEB-{$n}", 'password')->assertSessionHasErrors(['user_id_no' => 'This ID number does not exist in our records.']);

            foreach (self::APPS as $i => $app) {
                $this->inApp($app, "APP-{$i}-{$n}", 'password')->assertUnprocessable();
            }
        }

        // From here on the right password is refused too, so it can't be found this way.
        $message = 'Too many wrong passwords from this internet connection. Try again in 10 minutes, or use another connection.';
        $this->onWebsite($student->user_id_no)->assertSessionHasErrors(['user_id_no' => $message]);
        $this->assertGuest();

        foreach (self::APPS as $app) {
            $this->inApp($app, $student->user_id_no)
                ->assertTooManyRequests()->assertHeader('Retry-After', 600)->assertJsonPath('message', $message);
        }

        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_other_addresses_are_not_stopped(): void
    {
        $student = $this->student();
        $this->wrongPasswords(WrongPasswords::LIMIT);

        foreach (self::APPS as $app) {
            $this->inApp($app, $student->user_id_no, address: self::ELSEWHERE)->assertOk();
        }

        $this->onWebsite($student->user_id_no, address: self::ELSEWHERE)->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($student);
    }

    public function test_the_wait_ends_ten_minutes_after_the_first_wrong_password(): void
    {
        $student = $this->student();
        $this->wrongPasswords(1);
        $this->travel(4)->minutes();
        $this->wrongPasswords(WrongPasswords::LIMIT - 1);

        $this->onWebsite($student->user_id_no)->assertSessionHasErrors(['user_id_no' => 'Too many wrong passwords from this internet connection. Try again in 6 minutes, or use another connection.']);

        $this->travel(330)->seconds();
        $this->onWebsite($student->user_id_no)->assertSessionHasErrors(['user_id_no' => 'Too many wrong passwords from this internet connection. Try again in 1 minute, or use another connection.']);
        $this->inApp(self::APPS[0], $student->user_id_no)->assertTooManyRequests()->assertHeader('Retry-After', 30);

        $this->travel(31)->seconds();
        $this->inApp(self::APPS[0], $student->user_id_no)->assertOk();
        $this->onWebsite($student->user_id_no)->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($student);
    }

    public function test_right_passwords_never_count_and_never_clear_the_count(): void
    {
        $student = $this->student();
        $this->wrongPasswords(WrongPasswords::LIMIT - 1);

        // Someone with an account of their own can't start over by signing in to it.
        foreach (range(1, 3) as $ignored) {
            $this->onWebsite($student->user_id_no)->assertSessionHasNoErrors();
            $this->assertAuthenticatedAs($student);
            $this->post('/logout');
            $this->inApp(self::APPS[0], $student->user_id_no)->assertOk();
        }

        $this->onWebsite($this->student()->user_id_no, 'one more wrong password')->assertSessionHasErrors(['password' => 'The password you entered is incorrect.']);
        $this->onWebsite($student->user_id_no)->assertSessionHasErrors('user_id_no');
        $this->assertGuest();
    }

    public function test_one_person_who_keeps_getting_it_wrong_only_stops_themselves(): void
    {
        [$forgetful, $student] = [$this->student(), $this->student()];

        foreach (range(1, 5) as $ignored) {
            $this->onWebsite($forgetful->user_id_no, 'not the password')->assertSessionHasErrors('password');
        }

        foreach (range(1, 200) as $ignored) {
            $this->onWebsite($forgetful->user_id_no)->assertSessionHasErrors(['user_id_no' => 'Too many login attempts. Please try again in 60 seconds.']);
        }

        $this->onWebsite($student->user_id_no)->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($student);
    }

    /** A phone changes its IPv6 address often, but the first half stays the same. */
    public function test_the_ipv6_addresses_of_one_home_or_phone_count_together(): void
    {
        $student = $this->student();

        foreach (range(1, WrongPasswords::LIMIT) as $n) {
            $this->wrongPasswords(1, '2001:db8:1:2:'.dechex($n).'::'.dechex($n));
        }

        $this->inApp(self::APPS[0], $student->user_id_no, address: '2001:db8:1:2:ffff::1')->assertTooManyRequests();
        $this->inApp(self::APPS[0], $student->user_id_no, address: '2001:db8:1:3::1')->assertOk();
    }

    /** Some servers write 203.0.113.7 as ::ffff:203.0.113.7. All of those share a first half. */
    public function test_ipv4_addresses_written_as_ipv6_stay_apart(): void
    {
        $student = $this->student();
        $this->wrongPasswords(WrongPasswords::LIMIT, '::ffff:'.self::HERE);

        $this->inApp(self::APPS[0], $student->user_id_no, address: '::ffff:'.self::HERE)->assertTooManyRequests();
        $this->inApp(self::APPS[0], $student->user_id_no, address: '::ffff:'.self::ELSEWHERE)->assertOk();
    }

    public function test_the_log_file_says_which_address_once(): void
    {
        Log::shouldReceive('warning')->once()->withArgs(fn (string $message, array $context) => $context === ['address' => self::HERE]);

        $this->wrongPasswords(WrongPasswords::LIMIT + 5);
    }

    private function wrongPasswords(int $times, string $address = self::HERE): void
    {
        foreach (range(1, $times) as $ignored) {
            app(WrongPasswords::class)->add($address);
        }
    }

    private function onWebsite(string $idNumber, string $password = 'a-made-up-password', string $address = self::HERE): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $address])
            ->post('/login', ['user_id_no' => $idNumber, 'password' => $password]);
    }

    private function inApp(string $app, string $idNumber, string $password = 'a-made-up-password', string $address = self::HERE): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $address])
            ->postJson($app, ['user_id_no' => $idNumber, 'password' => $password]);
    }

    private function student(): User
    {
        $id = DB::table('users')->insertGetId([
            'user_id_no' => uniqid('TEST-'), 'user_role' => 'student', 'password' => Hash::make('a-made-up-password'), 'password_change' => true,
        ]);

        return User::findOrFail($id);
    }
}
