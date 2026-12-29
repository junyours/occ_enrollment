<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use App\Support\PublicClassId;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** Taking attendance in the SIS mobile app: /api/v1/classes/{classId}/attendance/meetings. */
class AttendanceTest extends TestCase
{
    use UsesAppDatabase;

    private User $ana;    // teaches Data Structures
    private User $jose;   // teaches Web Development
    private User $juan;   // takes both
    private User $pedro;  // takes Data Structures; enrolled on Oct 20
    private string $class;
    private int $juanInData;
    private int $pedroInData;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->useRealAttendanceTables();
        $this->travelTo(now('Asia/Manila')->setDate(2026, 10, 26)->setTime(8, 0));
        $this->seedSchool();
    }

    public function test_a_teacher_takes_attendance_from_adding_the_meeting_to_locking_it(): void
    {
        $this->as($this->ana)->getJson($this->path())->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['meetings' => [], 'term' => null, 'web' => '/classes/classroom/'.hash('sha256', '1').'?tab=attendance']);

        $roll = $this->add()->assertOk()
            ->assertJsonPath('meeting.date', '2026-10-26')
            ->assertJsonPath('meeting.number', 1)
            ->assertJsonPath('meeting.period', 'midterm')
            ->assertJsonPath('meeting.state', 'open')
            ->assertJsonPath('meeting.counts', ['total' => 2, 'present' => 0, 'late' => 0, 'absent' => 0, 'excused' => 0, 'unmarked' => 2]);
        // By last name, with names as the app shows them. The dropped student isn't there.
        $this->assertSame([
            ['student_subject_id' => $this->pedroInData, 'id_number' => '2023-00124', 'name' => 'Pedro Cruz', 'first_name' => 'Pedro', 'middle_name' => null,
                'last_name' => 'Cruz Jr.', 'status' => null, 'remarks' => null, 'dropped' => false, 'attended' => 0, 'counted' => 0],
            ['student_subject_id' => $this->juanInData, 'id_number' => '2023-00123', 'name' => 'Juan P. Dela Cruz', 'first_name' => 'Juan', 'middle_name' => 'Perez',
                'last_name' => 'Dela Cruz', 'status' => null, 'remarks' => null, 'dropped' => false, 'attended' => 0, 'counted' => 0],
        ], $roll->json('students'));
        $id = $roll->json('meeting.id');

        // Not everyone is marked yet.
        $this->change('post', "/{$id}/lock", ['version' => $roll->json('meeting.version')])->assertUnprocessable();

        $saved = $this->mark($id, $roll->json('meeting.version'), [$this->juanInData => 'late', $this->pedroInData => 'absent'], 'Bus broke down')->assertOk()
            ->assertJsonPath('meeting.counts', ['total' => 2, 'present' => 0, 'late' => 1, 'absent' => 1, 'excused' => 0, 'unmarked' => 0])
            ->assertJsonPath('students.1.status', 'late')
            ->assertJsonPath('students.1.remarks', 'Bus broke down')
            ->assertJsonPath('students.1.attended', 1)
            ->assertJsonPath('students.1.counted', 1);

        // The student sees it in their own attendance.
        $this->as($this->juan)->getJson("/api/v1/classes/{$this->class}/attendance")->assertOk()
            ->assertJsonPath('periods.0.meetings.0.status', 'late');

        $this->change('post', "/{$id}/lock", ['version' => $saved->json('meeting.version')])->assertOk()->assertJsonPath('meeting.state', 'locked');
        $this->mark($id, $saved->json('meeting.version') + 1, [$this->juanInData => 'present'])->assertStatus(423);
        $this->as($this->ana)->getJson($this->path())->assertOk()
            ->assertJsonPath('meetings.0.state', 'locked')
            ->assertJsonPath('meetings.0.counts.late', 1);
    }

    public function test_adding_the_same_meeting_twice_opens_the_one_already_there(): void
    {
        $first = $this->add()->json('meeting.id');

        $this->assertSame($first, $this->add()->assertOk()->json('meeting.id'));
        $this->assertSame(1, DB::table('attendance_sessions')->count());
        $this->assertNotSame($first, $this->add(['number' => 2])->assertOk()->json('meeting.id'));
        // Before Pedro enrolled.
        $this->assertSame([$this->juanInData], array_column($this->add(['date' => '2026-10-19'])->json('students'), 'student_subject_id'));
        $this->add(['date' => 'yesterday'])->assertUnprocessable();
    }

    public function test_marks_sent_twice_are_saved_once_and_never_over_newer_ones(): void
    {
        $meeting = $this->add()->json('meeting');
        $request = (string) Str::uuid();

        // The answer got lost, so the phone sends the very same request again.
        $first = $this->mark($meeting['id'], $meeting['version'], [$this->juanInData => 'present'], requestId: $request)->assertOk();
        $again = $this->mark($meeting['id'], $meeting['version'], [$this->juanInData => 'present'], requestId: $request)->assertOk();
        $this->assertSame($first->json('meeting.version'), $again->json('meeting.version'));

        // Marks made on an older copy of the meeting are turned away.
        $this->mark($meeting['id'], $meeting['version'], [$this->juanInData => 'absent'])->assertConflict();
        $this->assertSame('present', DB::table('attendance_records')->where('student_subject_id', $this->juanInData)->value('status'));
    }

    public function test_a_meeting_can_be_cancelled_restored_and_moved_to_the_other_period(): void
    {
        $meeting = $this->add()->json('meeting');
        $id = $meeting['id'];

        $version = $this->change('patch', "/{$id}/status", ['version' => $meeting['version'], 'status' => 'cancelled'])
            ->assertOk()->assertJsonPath('meeting.state', 'cancelled')->json('meeting.version');
        $this->mark($id, $version, [$this->juanInData => 'present'])->assertUnprocessable();
        $version = $this->change('patch', "/{$id}/status", ['version' => $version, 'status' => 'open'])
            ->assertOk()->assertJsonPath('meeting.state', 'open')->json('meeting.version');
        $this->change('patch', "/{$id}/period", ['version' => $version, 'period' => 'final'])->assertOk()->assertJsonPath('meeting.period', 'final');
        $this->change('patch', "/{$id}/period", ['version' => $version, 'period' => 'midterm'])->assertConflict();
    }

    public function test_a_meeting_added_without_its_students_is_started(): void
    {
        $id = DB::table('attendance_sessions')->insertGetId(['year_section_subject_id' => 1, 'attendance_date' => '2026-10-26', 'period' => 'midterm']);

        $this->as($this->ana)->getJson($this->path("/{$id}"))->assertOk()->assertJsonPath('meeting.state', 'not_started')->assertJsonCount(0, 'students');
        $this->change('post', "/{$id}/start", ['version' => 0])->assertOk()->assertJsonPath('meeting.state', 'open')->assertJsonCount(2, 'students');
    }

    public function test_the_grading_period_last_picked_is_remembered_for_the_website_too(): void
    {
        $this->as($this->ana)->putJson("/api/v1/classes/{$this->class}/attendance/term", ['term' => 'final', 'actor_id' => $this->ana->id])
            ->assertOk()->assertExactJson(['term' => 'final']);
        $this->as($this->ana)->getJson($this->path())->assertJsonPath('term', 'final');
        $this->assertSame('final', DB::table('attendance_terms')->where('user_id', $this->ana->id)->value('term'));
    }

    public function test_only_the_classs_teacher_gets_in(): void
    {
        $meeting = $this->add()->json('meeting');

        $this->as($this->juan)->getJson($this->path())->assertForbidden();
        $this->as($this->juan)->getJson($this->path("/{$meeting['id']}"))->assertForbidden();
        $this->as($this->jose)->getJson($this->path())->assertNotFound();
        // Jose's own class doesn't open Ana's meeting.
        $josesClass = DB::table('year_section_subjects')->where('id', 2)->value('public_id');
        $this->as($this->jose)->getJson("/api/v1/classes/{$josesClass}/attendance/meetings/{$meeting['id']}")->assertNotFound();
        // Marks that waited on a phone don't go out under another account.
        $this->mark($meeting['id'], $meeting['version'], [$this->juanInData => 'absent'], actor: $this->jose)->assertForbidden();
        $this->assertNull(DB::table('attendance_records')->where('student_subject_id', $this->juanInData)->value('status'));
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->getJson($this->path())->assertUnauthorized();
    }

    // ------------------------------------------------------------------

    private function path(string $rest = ''): string
    {
        return "/api/v1/classes/{$this->class}/attendance/meetings{$rest}";
    }

    private function add(array $values = []): TestResponse
    {
        return $this->change('post', '', $values + ['date' => '2026-10-26', 'number' => 1, 'period' => 'midterm']);
    }

    /** A change by Ana to her class's meetings. */
    private function change(string $method, string $rest, array $values): TestResponse
    {
        return $this->as($this->ana)->json(strtoupper($method), $this->path($rest), $values + ['actor_id' => $this->ana->id]);
    }

    /** @param array<int, ?string> $marks  status by student_subject_id */
    private function mark(int $meetingId, int $version, array $marks, ?string $remarks = null, ?string $requestId = null, ?User $actor = null): TestResponse
    {
        return $this->change('put', "/{$meetingId}/marks", [
            'actor_id' => ($actor ?? $this->ana)->id,
            'request_id' => $requestId ?? (string) Str::uuid(),
            'version' => $version,
            'records' => collect($marks)->map(fn ($status, $id) => ['student_subject_id' => $id, 'status' => $status, 'remarks' => $remarks])->values()->all(),
        ]);
    }

    private function as(User $user): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('sis-app')->plainTextToken);
    }

    private function person(string $idNo, string $role, string $first, ?string $middle, string $last, ?string $suffix = null): User
    {
        $id = DB::table('users')->insertGetId([
            'user_id_no' => $idNo, 'user_role' => $role, 'password' => Hash::make('OldPassword123'), 'password_change' => true, 'active' => true,
            'created_at' => '2026-10-26 08:00:00', 'updated_at' => '2026-10-26 08:00:00',
        ]);
        DB::table('user_information')->insert(['user_id' => $id, 'first_name' => $first, 'middle_name' => $middle, 'last_name' => $last, 'suffix' => $suffix]);

        return User::findOrFail($id);
    }

    private function seedSchool(): void
    {
        $this->ana = $this->person('FAC-0042', 'faculty', 'Ana', null, 'Lopez');
        $this->jose = $this->person('FAC-0043', 'faculty', 'Jose', null, 'Ramos');
        // "None" is what the student information form used to save for no suffix.
        $this->juan = $this->person('2023-00123', 'student', 'JUAN', 'PEREZ', 'DELA CRUZ', 'None');
        $this->pedro = $this->person('2023-00124', 'student', 'Pedro', null, 'Cruz', 'jr');
        $dropped = $this->person('2023-00125', 'student', 'Luz', null, 'Abad');

        $semester = DB::table('semesters')->insertGetId(['semester_name' => 'First']);
        $year = DB::table('school_years')->insertGetId(['semester_id' => $semester, 'start_year' => 2026, 'end_year' => 2027, 'is_current' => true]);
        $course = DB::table('course')->insertGetId(['course_name' => 'Bachelor of Science in Information Technology', 'course_name_abbreviation' => 'BSIT']);
        $section = DB::table('year_section')->insertGetId(['school_year_id' => $year, 'course_id' => $course, 'year_level_id' => 3, 'section' => 'A']);
        DB::table('subjects')->insert([
            ['id' => 1, 'subject_code' => 'IT 201', 'descriptive_title' => 'Data Structures'],
            ['id' => 2, 'subject_code' => 'IT 202', 'descriptive_title' => 'Web Development'],
        ]);
        DB::table('year_section_subjects')->insert([
            ['id' => 1, 'year_section_id' => $section, 'faculty_id' => $this->ana->id, 'subject_id' => 1, 'day' => 'Monday', 'start_time' => '07:30', 'end_time' => '09:00'],
            ['id' => 2, 'year_section_id' => $section, 'faculty_id' => $this->jose->id, 'subject_id' => 2, 'day' => 'Tuesday', 'start_time' => '07:30', 'end_time' => '09:00'],
        ]);
        $enroll = fn (User $student, string $date) => DB::table('enrolled_students')->insertGetId(['student_id' => $student->id, 'year_section_id' => $section, 'date_enrolled' => $date]);
        $take = fn (int $enrollment, int $class, bool $isDropped = false) => DB::table('student_subjects')->insertGetId([
            'enrolled_students_id' => $enrollment, 'year_section_subjects_id' => $class, 'dropped' => $isDropped,
        ]);
        $juan = $enroll($this->juan, '2026-08-01');
        $this->juanInData = $take($juan, 1);
        $take($juan, 2);
        $this->pedroInData = $take($enroll($this->pedro, '2026-10-20'), 1);
        $take($enroll($dropped, '2026-08-01'), 1, true);

        (require database_path('migrations/2026_12_01_100000_add_public_id_to_classes.php'))->up();
        PublicClassId::flush();
        $this->class = DB::table('year_section_subjects')->where('id', 1)->value('public_id');
    }

    /** The website's attendance tables from their own migrations, in place of the shared trait's short ones. */
    private function useRealAttendanceTables(): void
    {
        Schema::drop('attendance_records');
        Schema::drop('attendance_sessions');
        foreach ([
            '2026_09_30_091600_create_attendance_tables', '2026_09_30_091717_add_attendance_editing_fields', '2026_09_30_113634_add_attendance_locks_and_sync_receipts',
            '2026_12_07_000001_create_attendance_points_table', '2026_12_07_000002_create_attendance_terms_table',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        Schema::table('user_information', fn (Blueprint $table) => $table->string('suffix')->nullable());
        Schema::table('enrolled_students', fn (Blueprint $table) => $table->date('date_enrolled')->nullable());
    }
}
