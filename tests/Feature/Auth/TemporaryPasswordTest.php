<?php

namespace Tests\Feature\Auth;

use App\Services\TemporaryPassword;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Auth\Concerns\UsesSeveralBrowsers;
use Tests\TestCase;

/** The MIS gives somebody a temporary password. It is good for one thing: choosing their own. */
class TemporaryPasswordTest extends TestCase
{
    use UsesSeveralBrowsers;

    public function test_the_person_signs_in_with_it_and_must_choose_their_own(): void
    {
        // Older than the rule that new accounts choose their own password.
        $teacher = $this->person('faculty', ['created_at' => '2024-08-01 08:00:00', 'password_change' => null]);
        $this->signIn('laptop', $teacher, remember: true);
        $phone = $teacher->createToken('sis-app')->plainTextToken;
        $this->signIn('office', $mis = $this->person('mis'));

        $given = $this->in('office', 'POST', "/mis/users/{$teacher->id}/temporary-password")->assertOk();
        $password = $given->json('password');

        $this->assertStringContainsString('no-store', $given->headers->get('Cache-Control'));
        $this->assertTrue(Hash::check($password, $teacher->fresh()->password));
        $this->assertSignedOut('laptop');
        $this->phone($phone)->assertUnauthorized();
        $this->assertSignedIn('office', $mis);

        $this->in('laptop', 'POST', '/login', ['user_id_no' => $teacher->user_id_no, 'password' => self::OLD])->assertSessionHasErrors('password');
        $this->in('laptop', 'POST', '/login', ['user_id_no' => $teacher->user_id_no, 'password' => $password])
            ->assertRedirect(route('password.required'));
        $this->in('laptop', 'GET', '/__test/me')->assertRedirect(route('password.required'));

        // Not the temporary one again.
        $choose = fn (string $own) => $this->in('laptop', 'PUT', '/password/change-required', ['password' => $own, 'password_confirmation' => $own]);
        $choose($password)->assertSessionHasErrors('password');
        $choose(self::NEW)->assertSessionHasNoErrors();

        $this->assertSignedIn('laptop', $teacher);
        $this->assertFalse($teacher->fresh()->requiresPasswordChange());
        $this->in('laptop', 'GET', '/__test/me')->assertOk();
    }

    public function test_a_phone_app_asks_for_a_new_one_too(): void
    {
        $student = $this->person('student', ['created_at' => '2024-08-01 08:00:00']);
        $this->signIn('office', $this->person('mis'));
        $password = $this->in('office', 'POST', "/mis/users/{$student->id}/temporary-password")->json('password');

        $this->forgetRequest();
        $this->postJson('/api/mobile/login', ['user_id_no' => $student->user_id_no, 'password' => $password])
            ->assertJsonPath('password_change_required', true);
    }

    public function test_a_second_one_replaces_the_first(): void
    {
        $student = $this->person('student');
        $this->signIn('office', $this->person('mis'));

        $first = $this->in('office', 'POST', "/mis/users/{$student->id}/temporary-password")->json('password');
        $second = $this->in('office', 'POST', "/mis/users/{$student->id}/temporary-password")->json('password');

        $this->assertNotSame($first, $second);
        $this->assertTrue(Hash::check($second, $student->fresh()->password));
    }

    public function test_other_old_accounts_are_still_not_asked(): void
    {
        $teacher = $this->person('faculty', ['created_at' => '2024-08-01 08:00:00', 'password_change' => false]);

        $this->assertFalse($teacher->fresh()->requiresPasswordChange());
    }

    public function test_the_mis_and_the_super_admin_are_left_alone(): void
    {
        $this->signIn('office', $mis = $this->person('mis'));

        foreach ([$mis, $this->person('super_admin')] as $person) {
            $this->in('office', 'POST', "/mis/users/{$person->id}/temporary-password")->assertNotFound();
            $this->assertTrue(Hash::check(self::OLD, $person->fresh()->password));
        }
    }

    public function test_it_can_be_read_out_and_is_never_the_same(): void
    {
        $made = array_map(fn () => TemporaryPassword::make(), range(1, 200));

        $this->assertCount(200, array_unique($made));
        foreach ($made as $password) {
            $this->assertMatchesRegularExpression('/^[a-z]{4,8}-[1-9][0-9]{3}-[a-z]{4,8}$/', $password);
        }
    }
}
