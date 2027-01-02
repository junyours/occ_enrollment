<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\OAuth\TokenRevoker;
use App\Services\SignInSwitch;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Auth\Concerns\UsesSeveralBrowsers;
use Tests\TestCase;

/** An account that is switched off (`users.active`) can't be used anywhere, whoever switched it off. */
class SignInSwitchTest extends TestCase
{
    use UsesSeveralBrowsers;

    private const APPS = ['/api/v1/auth/login', '/api/mobile/login', '/api/csg-attendance/login'];

    public function test_switching_off_signs_the_person_out_and_keeps_them_out(): void
    {
        $student = $this->person('student');
        $classmate = $this->person('student');
        $this->signIn('office', $mis = $this->person('mis'));
        $this->signIn('laptop', $student, remember: true);
        $this->signIn('classmate', $classmate);
        $phone = $student->createToken('sis-app')->plainTextToken;

        $this->turn($student, false)->assertOk()->assertExactJson(['can_sign_in' => false]);

        $this->assertSignedOut('laptop');
        $this->phone($phone)->assertUnauthorized();
        $this->app->make(TokenRevoker::class)->shouldHaveReceived('revokeForUser')->once();

        // The right password doesn't help, and only who knows it is told why.
        $this->in('laptop', 'POST', '/login', ['user_id_no' => $student->user_id_no, 'password' => self::OLD, 'remember' => true])
            ->assertSessionHasErrors(['user_id_no' => SignInSwitch::MESSAGE]);
        $this->assertSignedOut('laptop');
        $this->in('laptop', 'POST', '/login', ['user_id_no' => $student->user_id_no, 'password' => 'wrong'])
            ->assertSessionHasErrors(['password' => 'The password you entered is incorrect.']);

        foreach (self::APPS as $app) {
            $this->signInApp($app, $student)->assertForbidden()
                ->assertExactJson(['message' => SignInSwitch::MESSAGE, 'code' => 'ACCOUNT_SWITCHED_OFF']);
            $this->signInApp($app, $student, 'wrong')->assertUnprocessable()->assertDontSee(SignInSwitch::MESSAGE);
        }
        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Nobody else notices.
        $this->assertSignedIn('office', $mis);
        $this->assertSignedIn('classmate', $classmate);
    }

    public function test_switching_on_lets_them_in_again_with_the_same_password(): void
    {
        $student = $this->person('student', ['active' => false]);
        $this->signIn('office', $this->person('mis'));

        $this->turn($student, true)->assertOk()->assertExactJson(['can_sign_in' => true]);

        $this->signIn('laptop', $student);
        $this->signInApp('/api/mobile/login', $student)->assertOk();
    }

    /** However it was switched off, also straight in the database. */
    public function test_a_sign_in_that_is_still_open_ends_at_the_next_page(): void
    {
        $student = $this->person('student');
        $this->signIn('laptop', $student, remember: true);
        $this->signIn('lab computer', $student);
        $phone = $student->createToken('sis-app')->plainTextToken;
        User::whereKey($student->id)->update(['active' => false]);

        $this->in('laptop', 'GET', '/__test/me')->assertRedirect(route('login'))
            ->assertSessionHasErrors(['user_id_no' => SignInSwitch::MESSAGE]);
        $this->phone($phone)->assertUnauthorized()->assertJsonPath('code', 'ACCOUNT_SWITCHED_OFF');

        // Ended for good, also when the account is switched on again.
        User::whereKey($student->id)->update(['active' => true]);
        $this->assertSignedOut('laptop');
        $this->phone($phone)->assertUnauthorized();

        // A page that asks for data in the background gets the reason as data.
        User::whereKey($student->id)->update(['active' => false]);
        $this->forgetRequest();
        $this->call('GET', '/__test/me', [], $this->browsers['lab computer'], [], ['HTTP_ACCEPT' => 'application/json'])
            ->assertUnauthorized()->assertJsonPath('message', SignInSwitch::MESSAGE);
    }

    public function test_the_super_admin_can_still_look_as_this_person(): void
    {
        $student = $this->person('student', ['active' => false]);
        Route::middleware('web')->get('/__test/impersonate', fn () => tap('ok', fn () => session(['impersonator_id' => 1])));
        $this->signIn('office', $this->person('super_admin'));
        $this->in('office', 'GET', '/__test/impersonate');
        Route::middleware('web')->get('/__test/become', fn () => tap('ok', fn () => auth()->login($student)));
        $this->in('office', 'GET', '/__test/become');

        $this->assertSignedIn('office', $student);
    }

    public function test_they_cannot_get_a_password_code(): void
    {
        $student = $this->person('student', ['active' => false, 'email' => 'juan@example.test']);
        $this->browsers['laptop'] = [];

        $this->in('laptop', 'POST', route('password.find-user', absolute: false), ['user_id_no' => $student->user_id_no])
            ->assertSessionHasErrors(['user_id_no' => SignInSwitch::MESSAGE]);
        $this->forgetRequest();
        $this->postJson('/api/v1/auth/forgot-password/find', ['user_id_no' => $student->user_id_no])
            ->assertJsonValidationErrors(['user_id_no' => SignInSwitch::MESSAGE]);
    }

    public function test_the_active_switches_of_the_nstp_director_do_the_same(): void
    {
        foreach (['nstp_faculty' => '/nstp-director/toggle-faculty-active', 'rotc_evaluator' => '/nstp-director/toggle-active'] as $role => $address) {
            $person = $this->person($role);
            $this->signIn('office', $this->person('nstp_director'));
            $this->signIn('laptop', $person, remember: true);

            $this->in('office', 'POST', $address, ['id' => $person->id, 'value' => false])->assertOk();
            $this->assertFalse((bool) $person->fresh()->active, $role);
            $this->assertSignedOut('laptop');

            $this->in('office', 'POST', $address, ['id' => $person->id, 'value' => true])->assertOk();
            $this->signIn('laptop', $person);
        }
    }

    public function test_only_people_the_mis_sees_can_be_switched(): void
    {
        $this->signIn('office', $mis = $this->person('mis'));

        foreach ([$mis, $this->person('mis'), $this->person('super_admin')] as $person) {
            $this->turn($person, false)->assertNotFound();
            $this->assertTrue((bool) $person->fresh()->active);
        }

        $student = $this->person('student');
        $this->forgetRequest();
        $this->in('office', 'PATCH', "/mis/users/{$student->id}/sign-in", [])->assertSessionHasErrors('can_sign_in');
        $this->assertTrue((bool) $student->fresh()->active);
    }

    private function turn(User $person, bool $on)
    {
        return $this->in('office', 'PATCH', "/mis/users/{$person->id}/sign-in", ['can_sign_in' => $on]);
    }

    private function signInApp(string $app, User $person, string $password = self::OLD)
    {
        $this->forgetRequest();

        return $this->postJson($app, ['user_id_no' => $person->user_id_no, 'password' => $password]);
    }
}
