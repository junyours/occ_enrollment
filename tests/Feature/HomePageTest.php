<?php

namespace Tests\Feature;

use App\Http\Middleware\LogAuthenticatedUserActivity;
use App\Http\Middleware\LogNstpDirectorActivity;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** Everyone starts on a page that their role can open, whichever way they come in. */
class HomePageTest extends TestCase
{
    use UsesAppDatabase;

    /** While no enrollment is open. */
    private const PAGES = [
        'super_admin' => '/users',
        'mis' => '/mis-users',
        'president' => '/president/ongoing-enrollment',
        'vpaa' => '/vpaadashboard',
        'academic_dean' => '/faculty-schedules',
        'guidance' => '/guidance/dashboard',
        'librarian' => '/approval-sheets',
        'billing' => '/billing/student/balances',
        'nstp_director' => '/nstp-director/dashboard',
        'cwts_evaluator' => '/nstp-director/dashboard',
        'rotc_evaluator' => '/nstp-director/dashboard',
        'lts_evaluator' => '/nstp-director/dashboard',
        'student' => '/student/dashboard',
        'faculty' => '/instructor/dashboard',
        'nstp_faculty' => '/instructor/dashboard',
        'evaluator' => '/instructor/dashboard',
        'program_head' => '/instructor/dashboard',
        'registrar' => '/dashboard',
    ];

    private const ENROLLMENT_ROLES = ['program_head', 'evaluator'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->withoutVite();
        $this->withoutMiddleware([LogAuthenticatedUserActivity::class, LogNstpDirectorActivity::class]);
        Schema::table('school_years', function (Blueprint $table) {
            $table->date('start_date');
            $table->date('end_date');
        });

        DB::table('school_years')->insert([
            'id' => 1, 'semester_id' => 1, 'start_year' => 2026, 'end_year' => 2027, 'start_date' => '2026-12-01', 'end_date' => '2027-01-15', 'is_current' => true,
        ]);
        $this->travelTo('2027-06-01 09:00:00');
    }

    public function test_everyone_starts_on_their_own_page(): void
    {
        $superAdmin = $this->person('super_admin');
        $pages = [];

        foreach (array_keys(self::PAGES) as $role) {
            $person = $this->person($role);

            $pages['after signing in'][$role] = $this->leadsTo($this->post('/login', ['user_id_no' => $person->user_id_no, 'password' => 'a-made-up-password']));
            $this->assertAuthenticatedAs($person);
            $pages['at the home address'][$role] = $this->leadsTo($this->get('/'));
            // Opening the sign-in page again, for example from a bookmark.
            $this->get('/login')->assertRedirect('/');
            $this->post('/logout');
            $this->assertGuest();

            $pages['opened by the super admin'][$role] = $this->leadsTo($this->actingAs($superAdmin)->post("/impersonate/{$person->id}"));
            $this->assertAuthenticatedAs($person);
            $this->post('/logout');
        }

        $this->assertSame([
            'after signing in' => self::PAGES,
            'at the home address' => self::PAGES,
            'opened by the super admin' => self::PAGES,
        ], $pages);
    }

    public function test_their_role_can_open_it(): void
    {
        foreach (self::PAGES as $role => $page) {
            $this->assertTrue($this->canOpen($role, $page), "{$role} cannot open {$page}");
        }

        foreach (self::ENROLLMENT_ROLES as $role) {
            $this->assertTrue($this->canOpen($role, '/enrollment-statistics'), "{$role} cannot open /enrollment-statistics");
        }

        // The check does notice a page that is not theirs.
        $this->assertFalse($this->canOpen('vpaa', '/classes'));
    }

    public function test_enrollment_comes_first_while_it_is_open_or_about_to_open(): void
    {
        $days = ['2026-11-16' => false, '2026-11-17' => true, '2026-12-01' => true, '2027-01-15' => true, '2027-01-16' => false];

        foreach ($days as $day => $isOn) {
            $this->travelTo("{$day} 09:00:00");

            foreach (self::ENROLLMENT_ROLES as $role) {
                $this->actingAs($this->person($role))->get('/')->assertRedirect($isOn ? '/enrollment-statistics' : self::PAGES[$role]);
            }

            // The registrar's dashboard has the enrollment on it, all year.
            foreach (['faculty', 'registrar'] as $role) {
                $this->actingAs($this->person($role))->get('/')->assertRedirect(self::PAGES[$role]);
            }
        }
    }

    public function test_visitors_are_asked_to_sign_in(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk();
    }

    /** Runs the checks of the page on an empty one, so the page itself needs no data. */
    private function canOpen(string $role, string $page): bool
    {
        $checks = Route::getRoutes()->match(Request::create($page))->gatherMiddleware();
        Route::middleware($checks)->get("/__test/{$role}{$page}", fn () => 'opened');

        return $this->actingAs($this->person($role))->get("/__test/{$role}{$page}")->getContent() === 'opened';
    }

    private function leadsTo(TestResponse $response): string
    {
        return parse_url($response->assertRedirect()->headers->get('Location'), PHP_URL_PATH) ?? '/';
    }

    private function person(string $role): User
    {
        $id = DB::table('users')->insertGetId([
            'user_id_no' => uniqid($role), 'user_role' => $role, 'password' => Hash::make('a-made-up-password'), 'password_change' => true,
        ]);

        return User::findOrFail($id);
    }
}
