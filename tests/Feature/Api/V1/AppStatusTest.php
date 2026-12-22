<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/**
 * What the SIS mobile app checks besides sign-in: GET /api/v1/app/config,
 * the oldest build still allowed (426), and maintenance mode (503).
 */
class AppStatusTest extends TestCase
{
    use UsesAppDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->travelTo(now()->setDate(2026, 10, 26)->setTime(12, 0));
        config([
            'mobile_app.latest_build' => 7,
            'mobile_app.minimum_build' => 5,
            'mobile_app.update_url' => 'https://example.test/app',
            'mobile_app.update_message' => 'A new version of the SIS app is out.',
            'mobile_app.links.help' => 'https://example.test/help',
            'mobile_app.links.privacy_policy' => null,
            'mobile_app.links.terms' => null,
        ]);
    }

    public function test_the_config_needs_no_sign_in(): void
    {
        $this->getJson('/api/v1/app/config')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('timezone', 'Asia/Manila')
            ->assertJsonPath('server_time', '2026-10-26T12:00:00+08:00')
            ->assertJsonPath('update', [
                'latest_build' => 7,
                'minimum_supported_build' => 5,
                'url' => 'https://example.test/app',
                'message' => 'A new version of the SIS app is out.',
            ])
            ->assertJsonPath('maintenance', ['enabled' => false, 'roles' => []])
            ->assertJsonPath('links', ['help' => 'https://example.test/help', 'privacy_policy' => null, 'terms' => null]);
    }

    public function test_the_config_says_which_app_roles_maintenance_keeps_out(): void
    {
        $this->maintenance(['student', 'registrar']);
        $this->getJson('/api/v1/app/config')->assertJsonPath('maintenance', ['enabled' => true, 'roles' => ['student']]);

        $this->maintenance(['faculty']);
        $this->getJson('/api/v1/app/config')->assertJsonPath('maintenance', ['enabled' => true, 'roles' => ['instructor']]);

        // Only roles that can't use the app: nothing for the app to show.
        $this->maintenance(['registrar']);
        $this->getJson('/api/v1/app/config')->assertJsonPath('maintenance', ['enabled' => false, 'roles' => []]);
    }

    public function test_a_build_older_than_the_minimum_is_asked_to_update(): void
    {
        $user = $this->user();
        $credentials = ['user_id_no' => $user->user_id_no, 'password' => 'OldPassword123'];

        $this->postJson('/api/v1/auth/login', $credentials, ['X-App-Build' => '4'])
            ->assertStatus(426)
            ->assertJsonPath('code', 'APP_UPDATE_REQUIRED')
            ->assertJsonPath('update_url', 'https://example.test/app');
        $this->assertSame(0, $user->tokens()->count());

        $this->postJson('/api/v1/auth/login', $credentials, ['X-App-Build' => '5'])->assertOk();
        // Without the header (a browser, a script) nothing is checked.
        $this->postJson('/api/v1/auth/login', $credentials)->assertOk();
        // The config still answers, so the app can say where to get the update.
        $this->getJson('/api/v1/app/config', ['X-App-Build' => '1'])->assertOk();
    }

    public function test_an_old_build_that_is_still_signed_in_is_asked_to_update_too(): void
    {
        $token = $this->user()->createToken('sis-app')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/classes', ['X-App-Build' => '2'])
            ->assertStatus(426)
            ->assertJsonPath('code', 'APP_UPDATE_REQUIRED');
    }

    public function test_maintenance_keeps_blocked_roles_out_of_the_app(): void
    {
        $student = $this->user();
        $teacher = $this->user(['user_role' => 'faculty']);
        $token = $student->createToken('sis-app')->plainTextToken;
        $this->maintenance(['student']);

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertStatus(503)
            ->assertJsonPath('code', 'MAINTENANCE');
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/classes')
            ->assertStatus(503)
            ->assertJsonPath('code', 'MAINTENANCE');

        // Maintenance doesn't end the sign-in: it works again afterwards.
        $this->assertSame(1, $student->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->withToken($teacher->createToken('sis-app')->plainTextToken)->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_blocked_roles_cannot_sign_in_during_maintenance(): void
    {
        $student = $this->user();
        $this->maintenance(['student']);

        $this->postJson('/api/v1/auth/login', ['user_id_no' => $student->user_id_no, 'password' => 'OldPassword123'])
            ->assertStatus(503)
            ->assertJsonPath('code', 'MAINTENANCE');

        $this->assertSame(0, $student->tokens()->count());
    }

    private function maintenance(array $blockedRoles): void
    {
        DB::table('site_settings')->delete();
        DB::table('site_settings')->insert(['maintenance_mode' => true, 'blocked_roles' => json_encode($blockedRoles)]);
    }

    private function user(array $overrides = []): User
    {
        $number = 'TEST-'.(DB::table('users')->count() + 1);
        $id = DB::table('users')->insertGetId([
            'user_id_no' => $number,
            'email' => strtolower($number).'@example.test',
            'password' => Hash::make('OldPassword123'),
            'user_role' => 'student', 'password_change' => true,
            'created_at' => '2026-10-26 09:00:00', 'updated_at' => '2026-10-26 10:00:00',
            ...$overrides,
        ]);
        DB::table('user_information')->insert(['user_id' => $id, 'first_name' => 'Ana', 'last_name' => 'Reyes']);

        return User::findOrFail($id);
    }
}
