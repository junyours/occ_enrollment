<?php

namespace Tests\Feature;

use App\Http\Middleware\LogAuthenticatedUserActivity;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** The President has one page, the enrollment of the semester, and starts there. */
class PresidentPageTest extends TestCase
{
    use UsesAppDatabase;

    private const PAGE = '/president/ongoing-enrollment';

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->withoutVite();
        $this->withoutMiddleware([LogAuthenticatedUserActivity::class]);
        Schema::table('school_years', function (Blueprint $table) {
            $table->date('start_date');
            $table->date('end_date');
        });

        DB::table('semesters')->insert([
            ['id' => 1, 'semester_name' => 'First'],
            ['id' => 2, 'semester_name' => 'Second'],
        ]);
        DB::table('school_years')->insert([
            ['id' => 1, 'semester_id' => 1, 'start_year' => 2026, 'end_year' => 2027, 'start_date' => '2026-12-01', 'end_date' => '2027-01-15', 'is_current' => true],
            ['id' => 2, 'semester_id' => 2, 'start_year' => 2026, 'end_year' => 2027, 'start_date' => '2027-02-01', 'end_date' => '2027-02-28', 'is_current' => false],
        ]);
        $this->travelTo('2026-12-31 09:00:00');
    }

    public function test_the_president_lands_on_their_page(): void
    {
        $president = $this->person('president');

        foreach (['2026-12-31' => 'open', '2027-06-01' => 'closed'] as $day => $enrollment) {
            $this->travelTo("{$day} 09:00:00");

            $this->post('/login', ['user_id_no' => $president->user_id_no, 'password' => 'a-made-up-password'])->assertRedirect(self::PAGE);
            $this->assertAuthenticatedAs($president);
            $this->get('/')->assertRedirect(self::PAGE);
            $this->post('/logout');
            $this->assertGuest();

            // The super admin opens their account.
            $this->actingAs($this->person('super_admin'))->post("/impersonate/{$president->id}")->assertRedirect(self::PAGE);
            $this->assertAuthenticatedAs($president);
            $this->post('/logout');
        }
    }

    public function test_the_page_opens_whether_enrollment_is_open_or_not(): void
    {
        $this->actingAs($this->person('president'));
        // component() also fails when the page's file is missing.
        $opens = fn () => $this->get(self::PAGE)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('President/EnrollmentDashboard'));

        $opens();
        // The list the page picks its semester from.
        $this->post('/school-years')->assertOk()->assertJsonCount(2)->assertJsonFragment(['id' => 1, 'is_current' => 1]);

        $this->travelTo('2027-06-01 09:00:00');
        $opens();

        DB::table('school_years')->delete();
        $opens();
    }

    public function test_others_cannot_open_it(): void
    {
        $this->actingAs($this->person('faculty'))->get(self::PAGE)->assertForbidden();
    }

    private function person(string $role): User
    {
        $id = DB::table('users')->insertGetId([
            'user_id_no' => uniqid($role), 'user_role' => $role, 'password' => Hash::make('a-made-up-password'), 'password_change' => true,
        ]);

        return User::findOrFail($id);
    }
}
