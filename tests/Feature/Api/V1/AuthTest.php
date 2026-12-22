<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** Sign-in for the SIS mobile app: /api/v1/auth/*. */
class AuthTest extends TestCase
{
    use UsesAppDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->travelTo(now()->setDate(2026, 10, 26)->setTime(12, 0));
    }

    public function test_students_sign_in_and_get_their_details(): void
    {
        $user = $this->user();

        $this->postJson('/api/v1/auth/login', $this->credentials($user, ['device_name' => 'Pixel 8']))
            ->assertOk()
            ->assertJsonStructure(['token'])
            ->assertJsonPath('password_change_required', false)
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.user_id_no', $user->user_id_no)
            ->assertJsonPath('user.role', 'student')
            ->assertJsonPath('user.first_name', 'Ana')
            ->assertJsonPath('user.last_name', 'Reyes')
            ->assertJsonMissingPath('user.password');

        $this->assertSame('sis-app: Pixel 8', $user->tokens()->sole()->name);
        $this->assertNotNull($user->fresh()->first_login_at);
    }

    public function test_every_teaching_role_signs_in_as_an_instructor(): void
    {
        foreach (['faculty', 'evaluator', 'nstp_faculty', 'program_head'] as $role) {
            $user = $this->user(['user_role' => $role]);

            $this->postJson('/api/v1/auth/login', $this->credentials($user))
                ->assertOk()
                ->assertJsonPath('user.role', 'instructor')
                ->assertJsonPath('user.user_role', $role);
        }
    }

    public function test_an_unknown_id_and_a_wrong_password_get_the_same_answer(): void
    {
        $user = $this->user();

        foreach ([
            ['user_id_no' => $user->user_id_no, 'password' => 'WrongPassword1'],
            ['user_id_no' => 'NO-SUCH-ID', 'password' => 'OldPassword123'],
        ] as $credentials) {
            $this->postJson('/api/v1/auth/login', $credentials)
                ->assertUnprocessable()
                ->assertJsonPath('message', 'Your ID number or password is incorrect.')
                ->assertJsonValidationErrors('user_id_no');
        }

        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_missing_fields_are_reported(): void
    {
        $this->postJson('/api/v1/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id_no', 'password']);
    }

    public function test_other_roles_cannot_sign_in(): void
    {
        $user = $this->user(['user_role' => 'registrar']);

        $this->postJson('/api/v1/auth/login', $this->credentials($user))
            ->assertForbidden()
            ->assertJsonPath('code', 'ROLE_NOT_ALLOWED');

        $this->assertSame(0, $user->tokens()->count());
        $this->assertNull($user->fresh()->first_login_at);
    }

    public function test_sign_in_is_rate_limited(): void
    {
        $user = $this->user();

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/login', ['user_id_no' => $user->user_id_no, 'password' => 'WrongPassword1'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', $this->credentials($user))->assertTooManyRequests();
    }

    public function test_me_returns_the_signed_in_user(): void
    {
        $user = $this->user(['user_role' => 'faculty']);
        $token = $user->createToken('sis-app')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.role', 'instructor');
    }

    public function test_me_needs_a_token(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_me_tells_a_student_their_section_and_semesters(): void
    {
        $user = $this->user();
        [$lastYear, $thisYear] = $this->schoolYears();
        $this->enroll($user, $lastYear, 'B');
        $this->enroll($user, $thisYear, 'A');

        $this->withToken($user->createToken('sis-app')->plainTextToken)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('student', [
                'student_number' => $user->user_id_no,
                'enrolled' => true,
                'course' => 'BSIT',
                'year_level' => 3,
                'section' => 'BSIT-3A',
                'department' => 'CIT',
            ])
            ->assertJsonPath('instructor', null)
            ->assertJsonPath('terms.current', ['id' => $thisYear, 'semester' => 'First', 'start_year' => 2026, 'end_year' => 2027])
            // Newest first.
            ->assertJsonPath('terms.available.0.id', $thisYear)
            ->assertJsonPath('terms.available.1.id', $lastYear)
            ->assertJsonCount(2, 'terms.available');
    }

    public function test_a_student_not_enrolled_now_keeps_their_last_section(): void
    {
        $user = $this->user();
        [$lastYear] = $this->schoolYears();
        $this->enroll($user, $lastYear, 'B');

        $this->withToken($user->createToken('sis-app')->plainTextToken)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('student.enrolled', false)
            ->assertJsonPath('student.section', 'BSIT-3B')
            // The current semester is listed even without classes in it.
            ->assertJsonCount(2, 'terms.available');
    }

    public function test_me_tells_a_teacher_their_department(): void
    {
        $user = $this->user(['user_role' => 'faculty']);
        $this->schoolYears();
        $department = DB::table('department')->insertGetId(['department_name' => 'College of Information Technology', 'department_name_abbreviation' => 'CIT']);
        DB::table('faculty')->insert(['faculty_id' => $user->id, 'department_id' => $department]);

        $this->withToken($user->createToken('sis-app')->plainTextToken)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('instructor', ['department' => 'CIT'])
            ->assertJsonPath('student', null)
            ->assertJsonPath('terms.current.start_year', 2026)
            ->assertJsonCount(1, 'terms.available');
    }

    public function test_sign_in_returns_the_same_details_as_me(): void
    {
        $user = $this->user();
        [, $thisYear] = $this->schoolYears();
        $this->enroll($user, $thisYear, 'A');

        $this->postJson('/api/v1/auth/login', $this->credentials($user))
            ->assertOk()
            ->assertJsonPath('student.section', 'BSIT-3A')
            ->assertJsonPath('terms.current.id', $thisYear);
    }

    public function test_me_ends_the_sign_in_when_the_role_is_no_longer_allowed(): void
    {
        $user = $this->user();
        $token = $user->createToken('sis-app')->plainTextToken;
        DB::table('users')->where('id', $user->id)->update(['user_role' => 'registrar']);

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertForbidden()
            ->assertJsonPath('code', 'ROLE_NOT_ALLOWED');

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_logout_ends_only_this_sign_in(): void
    {
        $user = $this->user();
        $token = $user->createToken('sis-app: phone')->plainTextToken;
        $user->createToken('sis-app: tablet');

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->assertSame(['sis-app: tablet'], $user->tokens()->pluck('name')->all());
    }

    public function test_new_accounts_must_choose_a_password_before_anything_else(): void
    {
        $user = $this->user(['password_change' => false]);

        $token = $this->postJson('/api/v1/auth/login', $this->credentials($user))
            ->assertOk()
            ->assertJsonPath('password_change_required', true)
            ->json('token');
        $this->assertNull($user->fresh()->first_login_at);

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertForbidden()
            ->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');

        $user->createToken('sis-app: old phone');
        $this->withToken($token)->postJson('/api/v1/auth/password', [
            'password' => 'NewPassword456', 'password_confirmation' => 'NewPassword456',
        ])
            ->assertOk()
            ->assertJsonPath('password_change_required', false)
            ->assertJsonPath('user.id', $user->id);

        $this->assertTrue(Hash::check('NewPassword456', $user->fresh()->password));
        $this->assertNotNull($user->fresh()->first_login_at);
        // This sign-in stays, the account's others end.
        $this->assertSame(1, $user->tokens()->count());
        $this->app['auth']->forgetGuards(); // the guard still holds the user from before the change
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_the_new_password_follows_the_website_rules(): void
    {
        $user = $this->user(['password_change' => false]);
        $token = $user->createToken('sis-app')->plainTextToken;

        foreach ([
            ['password' => 'short1A', 'password_confirmation' => 'short1A'],
            ['password' => 'NewPassword456', 'password_confirmation' => 'NewPassword457'],
            ['password' => 'OldPassword123', 'password_confirmation' => 'OldPassword123'],
        ] as $payload) {
            $this->withToken($token)->postJson('/api/v1/auth/password', $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('password');
        }

        $this->assertTrue($user->fresh()->requiresPasswordChange());
    }

    public function test_accounts_that_must_change_their_password_can_still_log_out(): void
    {
        $user = $this->user(['password_change' => false]);
        $token = $user->createToken('sis-app')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_the_password_route_is_only_for_the_required_change(): void
    {
        $user = $this->user();
        $token = $user->createToken('sis-app')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/password', [
            'password' => 'NewPassword456', 'password_confirmation' => 'NewPassword456',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('general');

        $this->assertTrue(Hash::check('OldPassword123', $user->fresh()->password));
    }

    /** Last year's first semester and this year's (current); returns their ids. */
    private function schoolYears(): array
    {
        $semester = DB::table('semesters')->insertGetId(['semester_name' => 'First']);

        return [
            DB::table('school_years')->insertGetId(['semester_id' => $semester, 'start_year' => 2025, 'end_year' => 2026, 'is_current' => false]),
            DB::table('school_years')->insertGetId(['semester_id' => $semester, 'start_year' => 2026, 'end_year' => 2027, 'is_current' => true]),
        ];
    }

    /** Enrolls the student in third-year BSIT, in the given section letter. */
    private function enroll(User $student, int $schoolYear, string $section): void
    {
        $department = DB::table('department')->where('department_name_abbreviation', 'CIT')->value('id')
            ?? DB::table('department')->insertGetId(['department_name' => 'College of Information Technology', 'department_name_abbreviation' => 'CIT']);
        $course = DB::table('course')->where('course_name_abbreviation', 'BSIT')->value('id')
            ?? DB::table('course')->insertGetId(['department_id' => $department, 'course_name' => 'Bachelor of Science in Information Technology', 'course_name_abbreviation' => 'BSIT']);
        $yearSection = DB::table('year_section')->insertGetId([
            'school_year_id' => $schoolYear, 'course_id' => $course, 'year_level_id' => 3, 'section' => $section,
        ]);
        DB::table('enrolled_students')->insert(['student_id' => $student->id, 'year_section_id' => $yearSection]);
    }

    private function credentials(User $user, array $extra = []): array
    {
        return ['user_id_no' => $user->user_id_no, 'password' => 'OldPassword123', ...$extra];
    }

    /** A student with a settled password unless the overrides say otherwise. */
    private function user(array $overrides = []): User
    {
        $number = 'TEST-'.(DB::table('users')->count() + 1);
        $id = DB::table('users')->insertGetId([
            'user_id_no' => $number,
            'email' => strtolower($number).'@example.test',
            'password' => Hash::make('OldPassword123'),
            'user_role' => 'student', 'password_change' => true, 'first_login_at' => null,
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
