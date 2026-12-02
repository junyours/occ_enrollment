<?php

namespace Tests\Feature\OAuth;

use App\Http\Middleware\DatabaseBasedMaintenance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogAuthenticatedUserActivity;
use App\Models\ActivityLog;
use App\Models\NstpSectionSchedule;
use App\Models\OAuth\Client;
use App\Models\OAuth\ClientSetting;
use App\Models\User;
use App\Models\YearSectionSubjects;
use App\Services\OAuth\ClientRegistrar;
use App\Support\PublicClassId;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passport\Passport;
use phpseclib4\Crypt\RSA;
use Tests\TestCase;

/**
 * "Continue with SIS-OCC" end to end: authorize, token, /api/oauth/me, the
 * school's sign-in rules and revocation. Uses isolated in-memory tables only.
 */
class ContinueWithSisOccTest extends TestCase
{
    private const CALLBACK = 'https://vote.occ.test/auth/sis/callback';

    private static ?string $keyPath = null;

    private User $mis;
    private User $enrolledStudent;
    private User $unenrolledStudent;
    private User $faculty;
    private Client $election;
    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'database.default' => 'sqlite',
            'database.connections.sqlite' => [
                'driver' => 'sqlite', 'url' => null, 'database' => ':memory:',
                'prefix' => '', 'foreign_key_constraints' => true,
            ],
            'session.driver' => 'array', 'cache.default' => 'array',
            'mail.default' => 'array', 'hashing.bcrypt.rounds' => 4,
        ]);
        DB::purge('sqlite');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        $this->withoutMiddleware([
            DatabaseBasedMaintenance::class, HandleInertiaRequests::class, LogAuthenticatedUserActivity::class,
        ]);
        $this->withoutVite();

        Passport::loadKeysFrom(self::keyPath());

        PublicClassId::flush();
        $this->createSchoolTables();
        foreach (glob(database_path('migrations/2026_11_20_1702*_create_oauth_*.php')) as $file) {
            (require $file)->up();
        }
        (require database_path('migrations/2026_11_20_170300_create_oauth_client_settings_tables.php'))->up();
        (require database_path('migrations/2026_12_01_110000_add_role_names_to_oauth_client_settings.php'))->up();
        ClientSetting::flushColumnCache();

        $this->seedSchool();
    }

    public function test_an_enrolled_student_signs_in_and_the_app_reads_their_details(): void
    {
        $token = $this->signIn($this->enrolledStudent);

        $this->me($token)
            ->assertOk()
            ->assertJson([
                'sub' => (string) $this->enrolledStudent->id,
                'user_id_no' => '2023-00123',
                'name' => 'Juan Dela Cruz',
                'role' => 'student',
                'enrollment' => [
                    'currently_enrolled' => true,
                    'school_year' => '2026-2027',
                    'semester' => 'First',
                    'course' => 'Bachelor of Science in Information Technology',
                    'course_code' => 'BSIT',
                    'year_level' => 'Third Year',
                    'section' => 'A',
                ],
            ])
            ->assertJsonMissingPath('email');

        $this->assertDatabaseHas('activity_logs', ['action' => 'oauth.sign_in_allowed', 'user_id' => $this->enrolledStudent->id]);
    }

    public function test_a_student_who_is_not_enrolled_is_refused_before_any_code_is_issued(): void
    {
        $this->actingAs($this->unenrolledStudent)
            ->get($this->authorizeUrl())
            ->assertStatus(403)
            ->assertInertia(fn (Assert $page) => $page
                ->component('OAuth/Denied')
                ->where('appName', 'CSG Election')
                ->where('reasons', fn ($reasons) => str_contains($reasons[0], 'no enrollment record'))
                ->where('backUrl', fn (string $url) => str_starts_with($url, self::CALLBACK.'?')
                    && str_contains($url, 'error=access_denied')
                    && str_contains($url, 'state=state-123')));

        $this->assertSame(0, DB::table('oauth_auth_codes')->count());
        $log = ActivityLog::where('action', 'oauth.sign_in_blocked')->sole();
        $this->assertSame(['enrollment'], $log->properties['failed_checks']);
    }

    public function test_a_role_the_app_does_not_accept_is_refused(): void
    {
        $this->actingAs($this->faculty)
            ->get($this->authorizeUrl())
            ->assertStatus(403)
            ->assertInertia(fn (Assert $page) => $page
                ->component('OAuth/Denied')
                ->where('reasons', ['CSG Election is only for students.']));

        $this->assertSame(0, DB::table('oauth_auth_codes')->count());
    }

    public function test_a_switched_off_app_signs_nobody_in(): void
    {
        app(ClientRegistrar::class)->setStatus($this->election, 'suspended');

        $this->actingAs($this->enrolledStudent)
            ->get($this->authorizeUrl())
            ->assertStatus(403)
            ->assertInertia(fn (Assert $page) => $page->component('OAuth/Denied'));
    }

    public function test_guests_are_sent_to_the_sis_login_first(): void
    {
        $this->get($this->authorizeUrl())->assertRedirect(route('login'));
    }

    public function test_the_login_page_returning_through_inertia_gets_a_full_page_load(): void
    {
        $this->actingAs($this->enrolledStudent)
            ->get($this->authorizeUrl(), ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location');
    }

    public function test_deactivating_an_account_ends_its_app_sessions(): void
    {
        $token = $this->signIn($this->enrolledStudent);

        $this->enrolledStudent->update(['active' => false]);
        $this->app['auth']->forgetGuards();

        $this->me($token)->assertUnauthorized();
        $this->assertSame(0, DB::table('oauth_access_tokens')->where('revoked', false)->count());
        $this->assertSame(0, DB::table('oauth_refresh_tokens')->where('revoked', false)->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'oauth.tokens_revoked']);
    }

    public function test_the_rules_are_checked_again_on_every_userinfo_call(): void
    {
        $token = $this->signIn($this->enrolledStudent);

        // Removed outside Eloquent, so no model event revokes anything.
        DB::table('enrolled_students')->where('student_id', $this->enrolledStudent->id)->delete();
        $this->app['auth']->forgetGuards();

        $this->me($token)
            ->assertUnauthorized()
            ->assertJson(['error' => 'invalid_token', 'failed_checks' => ['enrollment']]);

        $this->assertSame(0, DB::table('oauth_access_tokens')->where('revoked', false)->count());
    }

    public function test_a_code_works_only_once(): void
    {
        $code = $this->authorizationCode($this->enrolledStudent);

        $this->exchange($code)->assertOk();
        $this->exchange($code)->assertStatus(400)->assertJson(['error' => 'invalid_grant']);
    }

    public function test_a_wrong_client_secret_is_refused(): void
    {
        $code = $this->authorizationCode($this->enrolledStudent);

        $this->post('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $this->election->getKey(),
            'client_secret' => 'not-the-secret',
            'redirect_uri' => self::CALLBACK,
            'code' => $code,
        ])->assertUnauthorized()->assertJson(['error' => 'invalid_client']);
    }

    public function test_an_unregistered_callback_url_is_refused(): void
    {
        $this->actingAs($this->enrolledStudent)
            ->get($this->authorizeUrl(['redirect_uri' => 'https://evil.example/steal']))
            ->assertStatus(401);

        $this->assertSame(0, DB::table('oauth_auth_codes')->count());
    }

    public function test_scopes_the_app_was_not_given_are_never_granted(): void
    {
        $token = $this->signIn($this->enrolledStudent, 'profile enrollment email');

        $this->me($token)->assertOk()->assertJsonMissingPath('email');
    }

    public function test_mis_registers_an_app_and_sees_its_secret_once(): void
    {
        $response = $this->actingAs($this->mis)->post(route('mis.oauth-apps.store'), [
            'name' => 'OCC Library',
            'redirect_uris' => ['https://library.occ.test/auth/sis/callback', ''],
            'confidential' => true,
            'scopes' => ['profile'],
            'allowed_roles' => ['student', 'faculty'],
            'requires_enrollment' => false,
            'skips_consent' => true,
        ]);

        $client = Client::where('name', 'OCC Library')->sole();
        $response->assertRedirect(route('mis.oauth-apps.show', $client))->assertSessionHas('oauth_new_secret');

        $plain = session('oauth_new_secret');
        $this->assertSame(40, strlen($plain));
        $this->assertNotSame($plain, $client->getAttributes()['secret']);
        $this->assertSame(['https://library.occ.test/auth/sis/callback'], $client->redirect_uris);
        $this->assertSame(['student', 'faculty'], $client->settings->allowed_roles);
        $this->assertDatabaseHas('activity_logs', ['action' => 'oauth.app_registered', 'user_id' => $this->mis->id]);
    }

    public function test_callback_urls_must_use_https_outside_local_development(): void
    {
        $this->actingAs($this->mis)->post(route('mis.oauth-apps.store'), [
            'name' => 'Canteen',
            'redirect_uris' => ['http://canteen.example.edu/callback'],
            'confidential' => true,
            'scopes' => ['profile'],
            'allowed_roles' => ['student'],
            'requires_enrollment' => false,
            'skips_consent' => true,
        ])->assertSessionHasErrors('redirect_uris.0');
    }

    public function test_only_mis_can_open_the_app_registry(): void
    {
        $this->actingAs($this->faculty)->get(route('mis.oauth-apps.index'))->assertForbidden();
    }

    public function test_tightening_an_apps_rules_ends_its_sessions(): void
    {
        $this->signIn($this->enrolledStudent);

        $this->actingAs($this->mis)->put(route('mis.oauth-apps.update', $this->election), [
            'name' => 'CSG Election',
            'redirect_uris' => [self::CALLBACK],
            'scopes' => ['profile'],
            'allowed_roles' => ['student'],
            'requires_enrollment' => true,
            'skips_consent' => true,
        ])->assertRedirect();

        $this->assertSame(0, DB::table('oauth_access_tokens')->where('revoked', false)->count());
    }

    public function test_a_maintainer_can_replace_only_their_own_apps_secret(): void
    {
        $registrar = app(ClientRegistrar::class);
        $registrar->addMaintainer($this->election, $this->faculty, $this->mis);
        $other = $registrar->register($this->appData('OCC Library'), $this->mis);

        $this->actingAs($this->faculty)
            ->post(route('oauth.my-apps.secret', $this->election))
            ->assertSessionHas('oauth_new_secret');

        $this->actingAs($this->faculty)
            ->post(route('oauth.my-apps.secret', $other))
            ->assertNotFound();
    }

    /* ------------------------------------------------------------ role names */

    public function test_mis_names_roles_for_an_app_and_the_app_gets_that_name(): void
    {
        $this->actingAs($this->mis)->put(route('mis.oauth-apps.update', $this->election), [
            'name' => 'CSG Election',
            'redirect_uris' => [self::CALLBACK],
            'scopes' => ['profile', 'enrollment'],
            'allowed_roles' => ['student', 'faculty', 'program_head'],
            // Cleaned up: lowercase and trimmed; blanks and roles the app doesn't allow are dropped.
            'role_names' => ['faculty' => 'Teacher', 'program_head' => ' teacher ', 'student' => '', 'registrar' => 'staff'],
            'requires_enrollment' => true,
            'skips_consent' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(['faculty' => 'teacher', 'program_head' => 'teacher'], $this->election->settings()->first()->role_names);

        $this->me($this->signIn($this->faculty, 'profile'))
            ->assertOk()
            ->assertJsonPath('role', 'faculty')
            ->assertJsonPath('app_role', 'teacher');

        // A role without a name is sent as itself.
        $this->me($this->signIn($this->enrolledStudent, 'profile'))
            ->assertOk()
            ->assertJsonPath('role', 'student')
            ->assertJsonPath('app_role', 'student');
    }

    public function test_renaming_a_role_reaches_the_app_without_signing_anyone_out(): void
    {
        $token = $this->signIn($this->enrolledStudent, 'profile');
        $this->me($token)->assertJsonPath('app_role', 'student');

        app(ClientRegistrar::class)->update($this->election, [
            'name' => 'CSG Election',
            'redirect_uris' => [self::CALLBACK],
            'scopes' => ['profile', 'enrollment'],
            'allowed_roles' => ['student'],
            'role_names' => ['student' => 'voter'],
            'requires_enrollment' => true,
            'skips_consent' => true,
        ]);
        $this->app['auth']->forgetGuards();

        $this->me($token)->assertOk()->assertJsonPath('app_role', 'voter');
        $this->assertDatabaseHas('activity_logs', ['action' => 'oauth.app_updated', 'description' => 'Changed CSG Election: role_names']);
    }

    public function test_a_role_name_must_be_one_lowercase_word(): void
    {
        $this->actingAs($this->mis)->post(route('mis.oauth-apps.store'), [
            'name' => 'Class Chat',
            'redirect_uris' => ['https://chat.occ.test/callback'],
            'confidential' => true,
            'scopes' => ['profile'],
            'allowed_roles' => ['faculty'],
            'role_names' => ['faculty' => 'head teacher!'],
            'requires_enrollment' => false,
            'skips_consent' => true,
        ])->assertSessionHasErrors('role_names.faculty');

        $this->assertSame(0, Client::where('name', 'Class Chat')->count());
    }

    /* ------------------------------------------------------ classes and rosters */

    public function test_a_teacher_and_their_students_see_the_same_class_ids(): void
    {
        $this->seedClasses();

        $teacher = $this->me($this->signIn($this->faculty, 'profile classes'))->assertOk()->json('classes');
        $this->assertCount(1, $teacher, 'Only this semester’s class; last year’s is left out.');
        $this->assertStringStartsWith('cls_', $teacher[0]['id']);
        $this->assertSame($this->classIds['data_structures'], $teacher[0]['id']);
        $this->assertSame(['teacher', 'IT 201', 'Data Structures', 'BSIT-3A', '2026-2027', 'First', 2], [
            $teacher[0]['role'], $teacher[0]['subject_code'], $teacher[0]['title'], $teacher[0]['section'],
            $teacher[0]['school_year'], $teacher[0]['semester'], $teacher[0]['student_count'],
        ]);
        $this->assertSame([
            ['day' => 'Monday', 'start_time' => '07:30', 'end_time' => '09:00', 'room' => 'CL 2'],
            ['day' => 'Thursday', 'start_time' => '07:30', 'end_time' => '09:00', 'room' => 'CL 2'],
        ], $teacher[0]['schedule']);

        $student = collect($this->me($this->signIn($this->enrolledStudent, 'profile classes'))->assertOk()->json('classes'))->keyBy('id');
        $this->assertEqualsCanonicalizing(
            [$this->classIds['data_structures'], $this->classIds['nstp']],
            $student->keys()->all(),
            'The dropped subject is left out, and the NSTP subject is the NSTP class.',
        );
        $this->assertSame('student', $student[$this->classIds['data_structures']]['role']);
        $this->assertSame(['sub' => (string) $this->faculty->id, 'name' => 'Ana Lopez'], $student[$this->classIds['data_structures']]['teacher']);
        $this->assertArrayNotHasKey('student_count', $student[$this->classIds['data_structures']]);

        $nstp = $student[$this->classIds['nstp']];
        $this->assertStringStartsWith('nstp_', $nstp['id']);
        $this->assertSame(['nstp', 'NSTP', 'NSTP – CWTS', 'CWTS-A'], [$nstp['kind'], $nstp['subject_code'], $nstp['title'], $nstp['section']]);
        $this->assertSame((string) $this->nstpTeacher->id, $nstp['teacher']['sub']);

        $nstpTeacher = $this->me($this->signIn($this->nstpTeacher, 'profile classes'))->assertOk()->json('classes');
        $this->assertSame([$this->classIds['nstp']], array_column($nstpTeacher, 'id'));
        $this->assertSame(1, $nstpTeacher[0]['student_count']);
    }

    public function test_without_the_classes_scope_there_is_no_class_list(): void
    {
        $this->seedClasses();

        $this->me($this->signIn($this->faculty, 'profile'))->assertOk()->assertJsonMissingPath('classes');
    }

    public function test_a_teacher_gets_the_students_of_their_class_matched_by_sub(): void
    {
        $this->seedClasses();
        $token = $this->signIn($this->faculty, 'profile classes rosters');

        $this->roster($token, $this->classIds['data_structures'])
            ->assertOk()
            ->assertJsonPath('class.id', $this->classIds['data_structures'])
            ->assertJsonPath('class.student_count', 2)
            ->assertJsonPath('students', [
                ['sub' => (string) $this->classmate->id, 'user_id_no' => '2023-00124', 'name' => 'Pedro Cruz', 'given_name' => 'Pedro', 'middle_name' => null, 'family_name' => 'Cruz'],
                ['sub' => (string) $this->enrolledStudent->id, 'user_id_no' => '2023-00123', 'name' => 'Juan Dela Cruz', 'given_name' => 'Juan', 'middle_name' => null, 'family_name' => 'Dela Cruz'],
            ]);

        $nstp = $this->signIn($this->nstpTeacher, 'profile classes rosters');
        $this->assertSame(
            [(string) $this->enrolledStudent->id],
            array_column($this->roster($nstp, $this->classIds['nstp'])->assertOk()->json('students'), 'sub'),
        );
    }

    public function test_class_lists_always_ask_the_teacher_first_even_for_a_school_app(): void
    {
        $this->seedClasses();
        $this->assertTrue($this->election->settings->skips_consent);

        $this->signIn($this->faculty, 'profile classes rosters');
        $this->assertTrue($this->consentShown, 'Asking for rosters shows the "allow access?" screen.');

        $this->signIn($this->faculty, 'profile classes');
        $this->assertFalse($this->consentShown, 'Without rosters, a school app skips it.');
    }

    public function test_class_lists_stay_with_the_teacher_and_the_scope(): void
    {
        $this->seedClasses();
        $teacher = $this->signIn($this->faculty, 'profile classes rosters');

        // Someone else's class, last year's class, and an ID that doesn't exist all look the same.
        $this->roster($teacher, $this->classIds['nstp'])->assertNotFound()->assertJsonPath('error', 'not_found');
        $this->roster($teacher, $this->classIds['web_development'])->assertNotFound();
        $this->roster($teacher, $this->classIds['last_year'])->assertNotFound();
        $this->roster($teacher, 'cls_'.str_repeat('0', 26))->assertNotFound();

        // A student can't list their classmates.
        $student = $this->signIn($this->enrolledStudent, 'profile classes rosters');
        $this->roster($student, $this->classIds['data_structures'])->assertNotFound();

        // Without the rosters scope.
        $this->roster($this->signIn($this->faculty, 'profile classes'), $this->classIds['data_structures'])
            ->assertForbidden()
            ->assertJsonPath('error', 'insufficient_scope');
    }

    public function test_class_lists_follow_the_apps_rules_like_me_does(): void
    {
        $this->seedClasses();
        $token = $this->signIn($this->faculty, 'profile classes rosters');

        // Moved to a role the app doesn't accept, outside Eloquent so no model event revokes anything.
        DB::table('users')->where('id', $this->faculty->id)->update(['user_role' => 'registrar']);

        $this->roster($token, $this->classIds['data_structures'])
            ->assertUnauthorized()
            ->assertJsonPath('error', 'invalid_token')
            ->assertJsonPath('failed_checks', ['role']);
    }

    public function test_mis_cannot_allow_class_lists_without_class_ids(): void
    {
        $this->actingAs($this->mis)->post(route('mis.oauth-apps.store'), [
            'name' => 'Class Chat',
            'redirect_uris' => ['https://chat.occ.test/callback'],
            'confidential' => true,
            'scopes' => ['profile', 'rosters'],
            'allowed_roles' => ['faculty'],
            'requires_enrollment' => false,
            'skips_consent' => true,
        ])->assertSessionHasErrors('scopes');
    }

    public function test_a_new_class_gets_a_public_id(): void
    {
        $this->seedClasses();

        $class = YearSectionSubjects::create([
            'year_section_id' => 1, 'faculty_id' => $this->faculty->id, 'room_id' => 1, 'subject_id' => 2,
            'class_code' => 'BSIT-3A', 'day' => 'Friday', 'start_time' => '13:00', 'end_time' => '14:30',
        ]);

        $this->assertMatchesRegularExpression('/^cls_[0-9a-z]{26}$/', $class->public_id);
        $this->assertNotContains($class->public_id, $this->classIds);

        $nstp = NstpSectionSchedule::create([
            'nstp_section_id' => 1, 'faculty_id' => $this->nstpTeacher->id, 'day' => 'Sunday', 'start_time' => '08:00', 'end_time' => '11:00',
        ]);

        $this->assertMatchesRegularExpression('/^nstp_[0-9a-z]{26}$/', $nstp->public_id);
        $this->assertSame($nstp->public_id, DB::table('nstp_section_schedules')->where('id', $nstp->id)->value('public_id'));
    }

    /* ---------------------------------------------------------------- helpers */

    /** Whether the last sign-in showed the "allow access?" screen. */
    private bool $consentShown = false;

    private User $classmate;
    private User $otherTeacher;
    private User $nstpTeacher;

    /** @var array<string, string> */
    private array $classIds = [];

    /**
     * Classes this semester and last, an NSTP class, and an app ("Class Hub")
     * for teachers and students with the classes and rosters scopes. The
     * election app's client is swapped for it, so signIn() uses it.
     */
    private function seedClasses(): void
    {
        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('type')->nullable();
            $table->string('subject_code');
            $table->string('descriptive_title');
        });
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('room_name');
        });
        Schema::create('year_section_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_id');
            $table->foreignId('faculty_id')->nullable();
            $table->foreignId('room_id')->nullable();
            $table->foreignId('subject_id');
            $table->string('class_code')->nullable();
            $table->string('day');
            $table->string('start_time');
            $table->string('end_time');
            $table->timestamps();
        });
        Schema::create('subject_secondary_schedule', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subjects_id');
            $table->foreignId('room_id')->nullable();
            $table->string('day');
            $table->string('start_time');
            $table->string('end_time');
        });
        Schema::create('student_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrolled_students_id');
            $table->foreignId('year_section_subjects_id');
            $table->boolean('dropped')->nullable()->default(0);
            $table->timestamps();
        });
        Schema::create('nstp_components', function (Blueprint $table) {
            $table->id();
            $table->string('component_name');
        });
        Schema::create('nstp_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nstp_component_id');
            $table->foreignId('school_year_id');
            $table->string('section');
        });
        Schema::create('nstp_section_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nstp_section_id');
            $table->foreignId('faculty_id')->nullable();
            $table->foreignId('room_id')->nullable();
            $table->string('day')->nullable();
            $table->string('start_time')->nullable();
            $table->string('end_time')->nullable();
            $table->timestamps();
        });
        Schema::create('student_subject_nstp_schedule', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_subject_id');
            $table->foreignId('nstp_section_schedule_id');
        });

        $this->classmate = $this->makePerson('2023-00124', 'student', 'Pedro', 'Cruz');
        $this->otherTeacher = $this->makePerson('FAC-0043', 'faculty', 'Rosa', 'Mendoza');
        $this->nstpTeacher = $this->makePerson('NSTP-0001', 'nstp_faculty', 'Jose', 'Garcia');

        // From seedSchool(): school year 2 is current, 1 last year; section 1 is
        // this year's BSIT 3A (Juan), section 2 last year's (Maria).
        [$thisYear, $lastYear] = [1, 2];
        $classmateEnrollment = DB::table('enrolled_students')->insertGetId(['student_id' => $this->classmate->id, 'year_section_id' => $thisYear]);
        [$juan, $maria] = [1, 2];

        DB::table('subjects')->insert([
            ['id' => 1, 'type' => null, 'subject_code' => 'IT 201', 'descriptive_title' => 'Data Structures'],
            ['id' => 2, 'type' => null, 'subject_code' => 'IT 202', 'descriptive_title' => 'Web Development'],
            ['id' => 3, 'type' => 'nstp', 'subject_code' => 'NSTP 1', 'descriptive_title' => 'National Service Training Program 1'],
            ['id' => 4, 'type' => 'gened', 'subject_code' => 'GE 1', 'descriptive_title' => 'Understanding the Self'],
        ]);
        DB::table('rooms')->insert(['id' => 1, 'room_name' => 'CL 2']);

        $class = fn (int $section, ?int $teacher, int $subject, string $day) => DB::table('year_section_subjects')->insertGetId([
            'year_section_id' => $section, 'faculty_id' => $teacher, 'room_id' => 1, 'subject_id' => $subject,
            'class_code' => 'BSIT-3A', 'day' => $day, 'start_time' => '07:30', 'end_time' => '09:00',
        ]);
        $dataStructures = $class($thisYear, $this->faculty->id, 1, 'Monday');
        $webDevelopment = $class($thisYear, $this->otherTeacher->id, 2, 'Tuesday');
        $nstpSubject = $class($thisYear, null, 3, 'TBA');
        $lastYearClass = $class($lastYear, $this->faculty->id, 4, 'Friday');
        DB::table('subject_secondary_schedule')->insert([
            'year_section_subjects_id' => $dataStructures, 'room_id' => 1, 'day' => 'Thursday', 'start_time' => '07:30', 'end_time' => '09:00',
        ]);

        $take = fn (int $enrollment, int $classId, bool $dropped = false) => DB::table('student_subjects')->insertGetId([
            'enrolled_students_id' => $enrollment, 'year_section_subjects_id' => $classId, 'dropped' => $dropped,
        ]);
        $take($juan, $dataStructures);
        $take($juan, $webDevelopment, dropped: true);
        $juanNstp = $take($juan, $nstpSubject);
        $take($classmateEnrollment, $dataStructures);
        $take($maria, $lastYearClass);

        $component = DB::table('nstp_components')->insertGetId(['component_name' => 'CWTS']);
        $currentSchoolYear = DB::table('school_years')->where('is_current', true)->value('id');
        $nstpSection = DB::table('nstp_sections')->insertGetId(['nstp_component_id' => $component, 'school_year_id' => $currentSchoolYear, 'section' => 'A']);
        $schedule = DB::table('nstp_section_schedules')->insertGetId([
            'nstp_section_id' => $nstpSection, 'faculty_id' => $this->nstpTeacher->id, 'day' => 'Saturday', 'start_time' => '08:00', 'end_time' => '11:00',
        ]);
        DB::table('student_subject_nstp_schedule')->insert(['student_subject_id' => $juanNstp, 'nstp_section_schedule_id' => $schedule]);

        // Existing classes get their public IDs from the migration.
        (require database_path('migrations/2026_12_01_100000_add_public_id_to_classes.php'))->up();

        $publicId = fn (string $table, int $id) => DB::table($table)->where('id', $id)->value('public_id');
        $this->classIds = [
            'data_structures' => $publicId('year_section_subjects', $dataStructures),
            'web_development' => $publicId('year_section_subjects', $webDevelopment),
            'last_year' => $publicId('year_section_subjects', $lastYearClass),
            'nstp' => $publicId('nstp_section_schedules', $schedule),
        ];

        $this->actingAs($this->mis);
        $this->election = app(ClientRegistrar::class)->register([
            'name' => 'Class Hub',
            'redirect_uris' => [self::CALLBACK],
            'confidential' => true,
            'scopes' => ['profile', 'email', 'classes', 'rosters'],
            'allowed_roles' => ['student', 'faculty', 'nstp_faculty'],
            'requires_enrollment' => false,
            'skips_consent' => true,
        ], $this->mis);
        $this->secret = $this->election->plainSecret;
        $this->app['auth']->forgetGuards();
    }

    private function roster(string $token, string $classId): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->getJson("/api/oauth/classes/{$classId}/students", ['Authorization' => 'Bearer '.$token]);
    }

    private function makePerson(string $idNo, string $role, string $first, string $last): User
    {
        $user = User::forceCreate(['user_id_no' => $idNo, 'user_role' => $role, 'password' => 'secret']);
        DB::table('user_information')->insert(['user_id' => $user->id, 'first_name' => $first, 'last_name' => $last]);

        // Load column defaults (active = true), as a signed-in user would have.
        return $user->refresh();
    }

    private function authorizeUrl(array $overrides = []): string
    {
        return '/oauth/authorize?'.http_build_query(array_merge([
            'client_id' => $this->election->getKey(),
            'redirect_uri' => self::CALLBACK,
            'response_type' => 'code',
            'scope' => 'profile enrollment',
            'state' => 'state-123',
        ], $overrides), '', '&', PHP_QUERY_RFC3986);
    }

    private function authorizationCode(User $user, string $scope = 'profile enrollment'): string
    {
        // An earlier API call in the same test leaves `api` as the default guard;
        // the browser sign-in is always the web one.
        // Routes also keep their controllers between requests, and Passport's
        // authorize controller holds on to the guard of the first sign-in.
        $this->app['auth']->shouldUse('web');
        foreach ($this->app['router']->getRoutes() as $route) {
            $route->flushController();
        }
        $response = $this->actingAs($user, 'web')->get($this->authorizeUrl(['scope' => $scope]));

        // The "allow access?" screen: press Allow, as the person would.
        $this->consentShown = $response->getStatusCode() === 200;
        if ($this->consentShown) {
            $response->assertInertia(fn (Assert $page) => $page->component('OAuth/Authorize'));
            $form = $response->viewData('page')['props']['form'];
            $response = $this->post('/oauth/authorize', [
                'state' => $form['state'], 'client_id' => $form['client_id'], 'auth_token' => $form['auth_token'],
            ]);
        }

        $response->assertRedirect();

        $location = $response->headers->get('Location');
        $this->assertStringStartsWith(self::CALLBACK.'?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('state-123', $query['state']);

        return $query['code'];
    }

    private function exchange(string $code): TestResponse
    {
        return $this->post('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $this->election->getKey(),
            'client_secret' => $this->secret,
            'redirect_uri' => self::CALLBACK,
            'code' => $code,
        ]);
    }

    private function signIn(User $user, string $scope = 'profile enrollment'): string
    {
        $response = $this->exchange($this->authorizationCode($user, $scope));
        $response->assertOk()->assertJsonStructure(['token_type', 'expires_in', 'access_token', 'refresh_token']);

        $this->app['auth']->forgetGuards();

        return $response->json('access_token');
    }

    private function me(string $token): TestResponse
    {
        return $this->getJson('/api/oauth/me', ['Authorization' => 'Bearer '.$token]);
    }

    private function appData(string $name): array
    {
        return [
            'name' => $name,
            'redirect_uris' => ['https://'.str($name)->slug().'.occ.test/callback'],
            'confidential' => true,
            'scopes' => ['profile', 'enrollment'],
            'allowed_roles' => ['student'],
            'requires_enrollment' => true,
            'skips_consent' => true,
        ];
    }

    private static function keyPath(): string
    {
        if (self::$keyPath) {
            return self::$keyPath;
        }

        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sis-occ-passport-test-keys';

        if (! is_file($dir.'/oauth-private.key')) {
            @mkdir($dir, 0700, true);
            $key = RSA::createKey(2048);
            file_put_contents($dir.'/oauth-private.key', (string) $key);
            file_put_contents($dir.'/oauth-public.key', (string) $key->getPublicKey());
        }

        return self::$keyPath = $dir;
    }

    private function createSchoolTables(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('user_id_no')->unique();
            $table->string('user_role');
            $table->string('email')->nullable();
            $table->string('password');
            $table->boolean('password_change')->default(true);
            $table->boolean('active')->default(true);
            $table->timestamp('first_login_at')->nullable();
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
        Schema::create('semesters', function (Blueprint $table) {
            $table->id();
            $table->string('semester_name');
            $table->timestamps();
        });
        Schema::create('school_years', function (Blueprint $table) {
            $table->id();
            $table->foreignId('semester_id');
            $table->integer('start_year');
            $table->integer('end_year');
            $table->boolean('is_current')->default(false);
            $table->timestamps();
        });
        Schema::create('course', function (Blueprint $table) {
            $table->id();
            $table->string('course_name');
            $table->string('major')->nullable();
            $table->string('course_name_abbreviation')->nullable();
            $table->timestamps();
        });
        Schema::create('year_level', function (Blueprint $table) {
            $table->id();
            $table->integer('year_level');
            $table->string('year_level_name');
            $table->timestamps();
        });
        Schema::create('year_section', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id');
            $table->foreignId('course_id');
            $table->foreignId('year_level_id');
            $table->string('section');
            $table->timestamps();
        });
        Schema::create('enrolled_students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id');
            $table->foreignId('year_section_id');
            $table->timestamps();
        });
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable();
            $table->string('action');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('target_type')->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->text('description')->nullable();
            $table->json('properties')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });
    }

    private function seedSchool(): void
    {
        $person = fn (string $idNo, string $role, string $first, string $last) => $this->makePerson($idNo, $role, $first, $last);

        $this->mis = $person('MIS-0001', 'mis', 'Mia', 'Santos');
        $this->enrolledStudent = $person('2023-00123', 'student', 'Juan', 'Dela Cruz');
        $this->unenrolledStudent = $person('2022-00456', 'student', 'Maria', 'Reyes');
        $this->faculty = $person('FAC-0042', 'faculty', 'Ana', 'Lopez');

        $semester = DB::table('semesters')->insertGetId(['semester_name' => 'First']);
        $previous = DB::table('school_years')->insertGetId(['semester_id' => $semester, 'start_year' => 2025, 'end_year' => 2026, 'is_current' => false]);
        $current = DB::table('school_years')->insertGetId(['semester_id' => $semester, 'start_year' => 2026, 'end_year' => 2027, 'is_current' => true]);
        $course = DB::table('course')->insertGetId(['course_name' => 'Bachelor of Science in Information Technology', 'course_name_abbreviation' => 'BSIT']);
        $level = DB::table('year_level')->insertGetId(['id' => 3, 'year_level' => 3, 'year_level_name' => 'Third Year']);

        $section = fn (int $schoolYear) => DB::table('year_section')->insertGetId([
            'school_year_id' => $schoolYear, 'course_id' => $course, 'year_level_id' => $level, 'section' => 'A',
        ]);

        DB::table('enrolled_students')->insert([
            ['student_id' => $this->enrolledStudent->id, 'year_section_id' => $section($current)],
            // Enrolled last year only.
            ['student_id' => $this->unenrolledStudent->id, 'year_section_id' => $section($previous)],
        ]);

        $this->actingAs($this->mis);
        $this->election = app(ClientRegistrar::class)->register([
            'name' => 'CSG Election',
            'description' => 'Vote for your student government officers.',
            'redirect_uris' => [self::CALLBACK],
            'confidential' => true,
            'scopes' => ['profile', 'enrollment'],
            'allowed_roles' => ['student'],
            'requires_enrollment' => true,
            'skips_consent' => true,
        ], $this->mis);
        $this->secret = $this->election->plainSecret;
        $this->app['auth']->forgetGuards();
    }
}
