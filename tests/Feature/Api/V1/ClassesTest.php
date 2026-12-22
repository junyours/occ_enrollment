<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use App\Support\PublicClassId;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** The SIS mobile app's class list: GET /api/v1/classes. */
class ClassesTest extends TestCase
{
    private User $juan;      // student in BSIT-3A
    private User $pedro;     // his classmate
    private User $maria;     // enrolled last year only
    private User $ana;       // teaches Data Structures to 3A and 3B
    private User $rosa;      // teaches Ethics and Web Development
    private User $jose;      // NSTP instructor

    use UsesAppDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->travelTo(now()->setDate(2026, 10, 26)->setTime(12, 0));
        $this->seedSchool();
    }

    public function test_a_student_gets_the_classes_they_take_this_semester(): void
    {
        $response = $this->classes($this->juan)
            ->assertOk()
            ->assertJsonPath('term', ['semester' => 'First', 'start_year' => 2026, 'end_year' => 2027])
            ->assertJsonPath('section', 'BSIT-3A');

        $classes = collect($response->json('classes'))->keyBy('subject_code');

        // Web Development was dropped; Ana's 3B class and last year's aren't his.
        $this->assertEqualsCanonicalizing(['IT 201', 'GE 8', 'NSTP'], $classes->keys()->all());

        $this->assertSame([
            'id' => $classes['IT 201']['id'],
            'kind' => 'class',
            'subject_code' => 'IT 201',
            'title' => 'Data Structures',
            'section' => 'BSIT-3A',
            'teacher' => 'Ana Lopez',
            'meetings' => [
                ['days' => ['Monday'], 'start_time' => '07:30', 'end_time' => '09:00', 'room' => 'CL 2'],
                ['days' => ['Thursday'], 'start_time' => '13:00', 'end_time' => '14:30', 'room' => null],
            ],
            'student_count' => null,
            'new_announcements' => 1,
        ], $classes['IT 201']);
        $this->assertStringStartsWith('cls_', $classes['IT 201']['id']);
    }

    public function test_tba_schedules_come_out_as_null(): void
    {
        $ethics = collect($this->classes($this->juan)->json('classes'))->firstWhere('subject_code', 'GE 8');

        $this->assertSame([['days' => [], 'start_time' => null, 'end_time' => null, 'room' => null]], $ethics['meetings']);
        $this->assertSame('Rosa Mendoza', $ethics['teacher']);
        $this->assertSame(0, $ethics['new_announcements']);
    }

    public function test_days_and_times_are_read_however_the_schedule_writes_them(): void
    {
        // 3B meets "Tuesday-Thursday", "1:00 PM" to "2:30 PM".
        $threeB = collect($this->classes($this->ana)->json('classes'))->firstWhere('section', 'BSIT-3B');

        $this->assertSame([[
            'days' => ['Tuesday', 'Wednesday', 'Thursday'], 'start_time' => '13:00', 'end_time' => '14:30', 'room' => 'CL 2',
        ]], $threeB['meetings']);
    }

    public function test_a_students_nstp_class_is_the_nstp_schedule_they_are_assigned_to(): void
    {
        $nstp = collect($this->classes($this->juan)->json('classes'))->firstWhere('kind', 'nstp');

        $this->assertStringStartsWith('nstp_', $nstp['id']);
        $this->assertSame('NSTP – CWTS', $nstp['title']);
        $this->assertSame('CWTS-A', $nstp['section']);
        $this->assertSame('Jose Garcia', $nstp['teacher']);
        $this->assertSame([['days' => ['Saturday'], 'start_time' => '08:00', 'end_time' => '11:00', 'room' => null]], $nstp['meetings']);
        $this->assertSame(0, $nstp['new_announcements']);
    }

    public function test_a_teacher_gets_the_classes_they_teach_with_their_class_sizes(): void
    {
        $response = $this->classes($this->ana)
            ->assertOk()
            ->assertJsonPath('section', null)
            ->assertJsonPath('term.semester', 'First');

        $classes = collect($response->json('classes'))->keyBy('section');

        // Last year's class isn't listed, and dropped students don't count.
        $this->assertEqualsCanonicalizing(['BSIT-3A', 'BSIT-3B'], $classes->keys()->all());
        $this->assertSame(2, $classes['BSIT-3A']['student_count']);
        $this->assertSame(0, $classes['BSIT-3B']['student_count']);
        $this->assertNull($classes['BSIT-3A']['new_announcements']);
        $this->assertSame('Ana Lopez', $classes['BSIT-3A']['teacher']);
    }

    public function test_a_teacher_and_their_students_see_the_same_class_id(): void
    {
        $taught = collect($this->classes($this->ana)->json('classes'))->firstWhere('section', 'BSIT-3A');
        $taken = collect($this->classes($this->juan)->json('classes'))->firstWhere('subject_code', 'IT 201');

        $this->assertSame($taught['id'], $taken['id']);
    }

    public function test_nstp_instructors_get_their_nstp_classes(): void
    {
        $classes = $this->classes($this->jose)->assertOk()->json('classes');

        $this->assertCount(1, $classes);
        $this->assertSame('nstp', $classes[0]['kind']);
        $this->assertSame(1, $classes[0]['student_count']);
    }

    public function test_a_student_who_is_not_enrolled_this_semester_gets_an_empty_list(): void
    {
        $this->classes($this->maria)
            ->assertOk()
            ->assertJsonPath('classes', [])
            ->assertJsonPath('section', null)
            ->assertJsonPath('term.start_year', 2026);
    }

    public function test_the_list_needs_a_token(): void
    {
        $this->getJson('/api/v1/classes')->assertUnauthorized();
    }

    public function test_other_roles_are_turned_away_and_signed_out(): void
    {
        $registrar = $this->person('REG-0001', 'registrar', 'Liza', 'Garcia');
        $token = $registrar->createToken('sis-app')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/classes')
            ->assertForbidden()
            ->assertJsonPath('code', 'ROLE_NOT_ALLOWED');

        $this->assertSame(0, $registrar->tokens()->count());
    }

    public function test_accounts_that_must_change_their_password_get_no_list(): void
    {
        DB::table('users')->where('id', $this->juan->id)->update(['password_change' => false]);
        $token = $this->juan->createToken('sis-app')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/classes')
            ->assertForbidden()
            ->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
    }

    private function classes(User $user): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('sis-app')->plainTextToken)->getJson('/api/v1/classes');
    }

    private function person(string $idNo, string $role, string $first, string $last): User
    {
        $id = DB::table('users')->insertGetId([
            'user_id_no' => $idNo, 'user_role' => $role, 'email' => strtolower($idNo).'@example.test',
            'password' => Hash::make('OldPassword123'), 'password_change' => true, 'active' => true,
            'created_at' => '2026-10-26 09:00:00', 'updated_at' => '2026-10-26 09:00:00',
        ]);
        DB::table('user_information')->insert(['user_id' => $id, 'first_name' => $first, 'last_name' => $last]);

        return User::findOrFail($id);
    }

    private function seedSchool(): void
    {
        $this->juan = $this->person('2023-00123', 'student', 'Juan', 'Dela Cruz');
        $this->pedro = $this->person('2023-00124', 'student', 'Pedro', 'Cruz');
        $this->maria = $this->person('2022-00456', 'student', 'Maria', 'Reyes');
        $this->ana = $this->person('FAC-0042', 'faculty', 'Ana', 'Lopez');
        $this->rosa = $this->person('FAC-0043', 'faculty', 'Rosa', 'Mendoza');
        $this->jose = $this->person('NSTP-0001', 'nstp_faculty', 'Jose', 'Garcia');

        $semester = DB::table('semesters')->insertGetId(['semester_name' => 'First']);
        $lastYear = DB::table('school_years')->insertGetId(['semester_id' => $semester, 'start_year' => 2025, 'end_year' => 2026, 'is_current' => false]);
        $thisYear = DB::table('school_years')->insertGetId(['semester_id' => $semester, 'start_year' => 2026, 'end_year' => 2027, 'is_current' => true]);
        $course = DB::table('course')->insertGetId(['course_name' => 'Bachelor of Science in Information Technology', 'course_name_abbreviation' => 'BSIT']);

        $section = fn (int $schoolYear, string $letter) => DB::table('year_section')->insertGetId([
            'school_year_id' => $schoolYear, 'course_id' => $course, 'year_level_id' => 3, 'section' => $letter,
        ]);
        [$threeA, $threeB, $oldThreeA] = [$section($thisYear, 'A'), $section($thisYear, 'B'), $section($lastYear, 'A')];

        $enroll = fn (User $student, int $section) => DB::table('enrolled_students')->insertGetId([
            'student_id' => $student->id, 'year_section_id' => $section,
        ]);
        [$juan, $pedro, $maria] = [$enroll($this->juan, $threeA), $enroll($this->pedro, $threeA), $enroll($this->maria, $oldThreeA)];

        DB::table('subjects')->insert([
            ['id' => 1, 'type' => null, 'subject_code' => 'IT 201', 'descriptive_title' => 'Data Structures'],
            ['id' => 2, 'type' => null, 'subject_code' => 'IT 202', 'descriptive_title' => 'Web Development'],
            ['id' => 3, 'type' => 'gened', 'subject_code' => 'GE 8', 'descriptive_title' => 'Ethics'],
            ['id' => 4, 'type' => 'nstp', 'subject_code' => 'NSTP 1', 'descriptive_title' => 'National Service Training Program 1'],
        ]);
        DB::table('rooms')->insert(['id' => 1, 'room_name' => 'CL 2']);

        $class = fn (int $section, ?User $teacher, int $subject, string $day, string $start = '07:30', string $end = '09:00', ?int $room = 1) => DB::table('year_section_subjects')->insertGetId([
            'year_section_id' => $section, 'faculty_id' => $teacher?->id, 'room_id' => $room, 'subject_id' => $subject,
            'day' => $day, 'start_time' => $start, 'end_time' => $end,
        ]);
        $dataStructures = $class($threeA, $this->ana, 1, 'Monday');
        $dataStructuresB = $class($threeB, $this->ana, 1, 'Tuesday-Thursday', '1:00 PM', '2:30 PM');
        $webDevelopment = $class($threeA, $this->rosa, 2, 'Tuesday');
        $ethics = $class($threeA, $this->rosa, 3, 'TBA', 'TBA', 'TBA', null);
        $nstpSubject = $class($threeA, null, 4, 'TBA', 'TBA', 'TBA', null);
        $lastYearsEthics = $class($oldThreeA, $this->ana, 3, 'Friday');

        DB::table('subject_secondary_schedule')->insert([
            'year_section_subjects_id' => $dataStructures, 'room_id' => null, 'day' => 'Thursday', 'start_time' => '13:00', 'end_time' => '14:30',
        ]);

        $take = fn (int $enrollment, int $classId, bool $dropped = false) => DB::table('student_subjects')->insertGetId([
            'enrolled_students_id' => $enrollment, 'year_section_subjects_id' => $classId, 'dropped' => $dropped,
        ]);
        $take($juan, $dataStructures);
        $take($juan, $webDevelopment, dropped: true);
        $take($juan, $ethics);
        $juanNstp = $take($juan, $nstpSubject);
        $take($pedro, $dataStructures);
        $take($pedro, $dataStructuresB, dropped: true);
        $take($maria, $lastYearsEthics);

        // Stored in lowercase, as the NSTP migration seeds it.
        $component = DB::table('nstp_components')->insertGetId(['component_name' => 'cwts']);
        $nstpSection = DB::table('nstp_sections')->insertGetId(['nstp_component_id' => $component, 'school_year_id' => $thisYear, 'section' => 'A']);
        $schedule = DB::table('nstp_section_schedules')->insertGetId([
            'nstp_section_id' => $nstpSection, 'faculty_id' => $this->jose->id, 'day' => 'Saturday', 'start_time' => '08:00', 'end_time' => '11:00',
        ]);
        DB::table('student_subject_nstp_schedule')->insert(['student_subject_id' => $juanNstp, 'nstp_section_schedule_id' => $schedule]);

        // Two posts in Data Structures: Juan has seen one, Pedro neither.
        $post = fn () => DB::table('class_announcements')->insertGetId([
            'year_section_subject_id' => $dataStructures, 'author_id' => $this->ana->id, 'body' => '<p>Quiz on Monday.</p>',
            'published' => true, 'posted_at' => '2026-10-25 08:00:00',
        ]);
        [$first, $second] = [$post(), $post()];
        $tell = fn (User $student, int $postId, ?string $readAt) => DB::table('notifications')->insert([
            'id' => (string) Str::uuid(), 'type' => 'announcement.posted',
            'notifiable_type' => $this->juan->getMorphClass(), 'notifiable_id' => $student->id,
            'subject_type' => 'announcement', 'subject_id' => $postId, 'data' => '{}', 'read_at' => $readAt,
        ]);
        $tell($this->juan, $first, null);
        $tell($this->juan, $second, '2026-10-25 09:00:00');
        $tell($this->pedro, $first, null);
        $tell($this->pedro, $second, null);

        // Existing classes get their public IDs from the migration.
        (require database_path('migrations/2026_12_01_100000_add_public_id_to_classes.php'))->up();
        PublicClassId::flush();
    }
}
