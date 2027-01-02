<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Auth\Concerns\UsesSeveralBrowsers;
use Tests\TestCase;

/**
 * A new password signs the person out everywhere else: other browsers, also those with
 * "Keep me logged in", and phones.
 */
class PasswordChangeSignsOutTest extends TestCase
{
    use UsesSeveralBrowsers;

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
}
