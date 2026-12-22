<?php

namespace Tests\Feature\Api\V1;

use App\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** "Forgot password?" for the SIS mobile app: /api/v1/auth/forgot-password/*. */
class ForgotPasswordTest extends TestCase
{
    use UsesAppDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        (require database_path('migrations/2026_10_26_000000_create_password_reset_otps_table.php'))->up();
        $this->travelTo(now()->setDate(2026, 10, 26)->setTime(12, 0));
        Mail::fake();
    }

    public function test_it_finds_the_account_and_shows_where_the_code_goes(): void
    {
        $user = $this->user();

        $this->postJson('/api/v1/auth/forgot-password/find', ['user_id_no' => " {$user->user_id_no} "])
            ->assertOk()
            ->assertJsonPath('account.user_id_no', $user->user_id_no)
            ->assertJsonPath('account.masked_email', 't****1@example.test')
            ->assertJsonPath('account.name', 'A** R****')
            ->assertJsonPath('expires_in_minutes', 10)
            ->assertJsonPath('max_attempts', 5)
            ->assertJson(fn ($json) => $json->whereType('ticket', 'string')->etc());
    }

    public function test_unknown_ids_and_accounts_without_an_email_get_the_websites_answer(): void
    {
        $noEmail = $this->user(['email' => null]);

        foreach (['NOBODY-1', $noEmail->user_id_no] as $id) {
            $this->postJson('/api/v1/auth/forgot-password/find', ['user_id_no' => $id])
                ->assertUnprocessable()
                ->assertJsonPath('errors.user_id_no.0', 'We could not find an account with a registered email. Check your ID or contact MIS for help.');
        }
    }

    public function test_the_whole_reset_changes_the_password_and_signs_out_everywhere(): void
    {
        $user = $this->user();
        $user->createToken('sis-app: Pixel 8');
        $ticket = $this->find($user);

        $this->postJson('/api/v1/auth/forgot-password/code', ['ticket' => $ticket])
            ->assertOk()
            ->assertJsonPath('otp_sent', true)
            ->assertJsonPath('account.masked_email', 't****1@example.test');
        $code = $this->sentCode($user);

        $verified = $this->postJson('/api/v1/auth/forgot-password/verify', ['ticket' => $ticket, 'otp' => $code])->assertOk();
        $next = $verified->json('ticket');
        $this->assertNotSame($ticket, $next, 'a checked code gets a fresh ticket');

        // The old ticket no longer works.
        $this->postJson('/api/v1/auth/forgot-password/reset', ['ticket' => $ticket, 'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123'])
            ->assertStatus(410)->assertJsonPath('code', 'RECOVERY_EXPIRED');

        $this->postJson('/api/v1/auth/forgot-password/reset', ['ticket' => $next, 'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123'])
            ->assertOk()
            ->assertJsonPath('message', 'Your password has been changed. Sign in with your new password.');

        $this->assertTrue(Hash::check('NewPassword123', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count(), 'every app sign-in ends');

        // Used once: the ticket is gone.
        $this->postJson('/api/v1/auth/forgot-password/reset', ['ticket' => $next, 'password' => 'OtherPassword123', 'password_confirmation' => 'OtherPassword123'])
            ->assertStatus(410);
        $this->postJson('/api/v1/auth/login', ['user_id_no' => $user->user_id_no, 'password' => 'NewPassword123'])->assertOk();
    }

    public function test_a_wrong_code_counts_down_and_then_locks(): void
    {
        $user = $this->user();
        $ticket = $this->find($user);
        $this->postJson('/api/v1/auth/forgot-password/code', ['ticket' => $ticket])->assertOk();
        $wrong = $this->sentCode($user) === '000000' ? '111111' : '000000';

        $this->postJson('/api/v1/auth/forgot-password/verify', ['ticket' => $ticket, 'otp' => $wrong])
            ->assertUnprocessable()
            ->assertJsonPath('errors.otp.0', 'Incorrect code. 4 attempts remaining.');
        foreach (range(2, 5) as $_) {
            $this->postJson('/api/v1/auth/forgot-password/verify', ['ticket' => $ticket, 'otp' => $wrong])->assertUnprocessable();
        }

        // Even the right code is refused now.
        $this->postJson('/api/v1/auth/forgot-password/verify', ['ticket' => $ticket, 'otp' => $this->sentCode($user)])
            ->assertUnprocessable()
            ->assertJsonPath('errors.otp.0', 'Too many incorrect codes. Request a new code before trying again.');

        $this->postJson('/api/v1/auth/forgot-password/verify', ['ticket' => $ticket, 'otp' => '12ab'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.otp.0', 'Enter the six-digit code from your email.');
    }

    public function test_a_new_code_waits_a_minute(): void
    {
        $user = $this->user();
        $ticket = $this->find($user);
        $this->postJson('/api/v1/auth/forgot-password/code', ['ticket' => $ticket])->assertOk();

        $this->postJson('/api/v1/auth/forgot-password/code', ['ticket' => $ticket])
            ->assertUnprocessable()
            ->assertJsonPath('errors.general.0', 'Please wait 60 seconds before requesting another code.');

        $this->travel(61)->seconds();
        $this->postJson('/api/v1/auth/forgot-password/code', ['ticket' => $ticket])->assertOk();
        Mail::assertSent(PasswordResetMail::class, 2);
    }

    public function test_no_new_password_without_a_checked_code(): void
    {
        $user = $this->user();
        $ticket = $this->find($user);
        $this->postJson('/api/v1/auth/forgot-password/code', ['ticket' => $ticket])->assertOk();

        $this->postJson('/api/v1/auth/forgot-password/reset', ['ticket' => $ticket, 'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.otp.0', 'Verify your email code before choosing a new password.');
        $this->assertTrue(Hash::check('OldPassword123', $user->fresh()->password));
    }

    public function test_the_new_password_follows_the_websites_rules(): void
    {
        $user = $this->user();
        $ticket = $this->verifiedTicket($user);

        foreach ([['short1A', 'short1A'], ['alllowercase1', 'alllowercase1'], ['NoNumbersHere', 'NoNumbersHere'], ['NewPassword123', 'Different123']] as [$password, $confirmation]) {
            $this->postJson('/api/v1/auth/forgot-password/reset', ['ticket' => $ticket, 'password' => $password, 'password_confirmation' => $confirmation])
                ->assertUnprocessable()->assertJsonValidationErrors('password');
        }

        $this->postJson('/api/v1/auth/forgot-password/reset', ['ticket' => $ticket, 'password' => 'OldPassword123', 'password_confirmation' => 'OldPassword123'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'Choose a different password from your current password.');
    }

    public function test_tickets_expire_after_thirty_minutes_and_must_be_real(): void
    {
        $user = $this->user();
        $ticket = $this->find($user);

        $this->postJson('/api/v1/auth/forgot-password/code', ['ticket' => str_repeat('x', 64)])
            ->assertStatus(410)->assertJsonPath('code', 'RECOVERY_EXPIRED');
        $this->postJson('/api/v1/auth/forgot-password/code', ['ticket' => 'short'])
            ->assertUnprocessable()->assertJsonValidationErrors('ticket');

        $this->travel(31)->minutes();
        $this->postJson('/api/v1/auth/forgot-password/code', ['ticket' => $ticket])
            ->assertStatus(410)->assertJsonPath('code', 'RECOVERY_EXPIRED');
        Mail::assertNothingSent();
    }

    private function find(User $user): string
    {
        return $this->postJson('/api/v1/auth/forgot-password/find', ['user_id_no' => $user->user_id_no])->assertOk()->json('ticket');
    }

    private function verifiedTicket(User $user): string
    {
        $ticket = $this->find($user);
        $this->postJson('/api/v1/auth/forgot-password/code', ['ticket' => $ticket])->assertOk();

        return $this->postJson('/api/v1/auth/forgot-password/verify', ['ticket' => $ticket, 'otp' => $this->sentCode($user)])->assertOk()->json('ticket');
    }

    /** The code in the last email sent to the account. */
    private function sentCode(User $user): string
    {
        $mails = Mail::sent(PasswordResetMail::class, fn (PasswordResetMail $mail) => $mail->hasTo($user->email));
        $this->assertNotEmpty($mails, 'a code was emailed to the account');

        return $mails->last()->code;
    }

    private function user(array $overrides = []): User
    {
        $number = 'TEST-'.(DB::table('users')->count() + 1);
        $id = DB::table('users')->insertGetId([
            'user_id_no' => $number,
            'email' => strtolower($number).'@example.test',
            'password' => Hash::make('OldPassword123'),
            'user_role' => 'student', 'password_change' => false, 'first_login_at' => '2026-09-01 08:00:00',
            'active' => true, 'remember_token' => 'remember-token',
            'created_at' => '2026-10-26 09:00:00', 'updated_at' => '2026-10-26 10:00:00',
            ...$overrides,
        ]);
        DB::table('user_information')->insert([
            'user_id' => $id, 'first_name' => 'Ana', 'last_name' => 'Reyes',
        ]);

        return User::findOrFail($id);
    }
}
