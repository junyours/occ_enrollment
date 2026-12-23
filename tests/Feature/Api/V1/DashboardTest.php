<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use App\Support\PublicClassId;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** The SIS mobile app's Dashboard for teachers: /api/v1/dashboard. */
class DashboardTest extends TestCase
{
    use UsesAppDatabase;

    private User $ana;     // teaches Data Structures, Web Development and an NSTP class
    private User $jose;    // teaches nothing
    private User $juan;    // two absences in a row in Data Structures
    private int $juanInData;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->createDashboardTables();
        // A Monday. Data Structures (7:30) is over, Web Development (11:30) is on.
        $this->travelTo(now('Asia/Manila')->setDate(2026, 10, 26)->setTime(12, 0));
        $this->seedSchool();
    }

    public function test_todays_attendance_and_class_figures_use_the_classes_tabs_ids(): void
    {
        $listed = collect($this->as($this->ana)->getJson('/api/v1/classes')->json('classes'))->keyBy('subject_code');
        $response = $this->as($this->ana)->getJson('/api/v1/dashboard')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('drop_after', 3);

        $data = ['id' => $listed['IT 201']['id'], 'subject_code' => 'IT 201', 'title' => 'Data Structures', 'section' => 'BSIT-3A'];
        $web = ['id' => $listed['IT 202']['id'], 'subject_code' => 'IT 202', 'title' => 'Web Development', 'section' => 'BSIT-3A'];
        $nstp = ['id' => $listed['NSTP']['id'], 'subject_code' => 'NSTP', 'title' => $listed['NSTP']['title'], 'section' => $listed['NSTP']['section']];

        $this->assertSame([
            ['class' => $data, 'start_time' => '07:30', 'attendance' => ['status' => 'not_taken', 'meeting_id' => null, 'unmarked' => 0, 'present' => 0, 'absent' => 0],
                'web' => $this->page(1, '?tab=attendance')],
            ['class' => $web, 'start_time' => '11:30', 'attendance' => ['status' => 'unmarked', 'meeting_id' => 3, 'unmarked' => 1, 'present' => 1, 'absent' => 0],
                'web' => $this->page(2, '?tab=attendance')],
            ['class' => $nstp, 'start_time' => '15:00', 'attendance' => null, 'web' => '/classes/nstp-classroom/'.hash('sha256', '1')],
        ], $response->json('today'));

        // Soonest next meeting first: NSTP later today, then next Monday's two.
        $this->assertSame([
            [...$nstp, 'students' => 0, 'attendance_rate' => null, 'to_grade' => 0, 'at_risk' => 0],
            [...$data, 'students' => 2, 'attendance_rate' => 50, 'to_grade' => 1, 'at_risk' => 1],
            [...$web, 'students' => 2, 'attendance_rate' => 100, 'to_grade' => 0, 'at_risk' => 0],
        ], $response->json('classes'));
    }

    public function test_what_is_waiting_comes_most_pressing_first_with_its_page_on_the_website(): void
    {
        $response = $this->as($this->ana)->getJson('/api/v1/dashboard')->assertOk();

        $this->assertSame(
            ['grades_returned', 'grades_late', 'grades_due', 'to_grade', 'attendance'],
            array_column($response->json('todo'), 'type'),
        );
        $response
            ->assertJsonPath('todo.0.period', 'midterm')
            ->assertJsonPath('todo.0.class.title', 'Web Development')
            ->assertJsonPath('todo.0.reason', 'One student has no grade.')
            ->assertJsonPath('todo.0.web', $this->page(2, '?tab=grades'))
            ->assertJsonPath('todo.1.period', 'midterm')
            ->assertJsonPath('todo.1.closed_at', '2026-10-20T17:00:00+08:00')
            ->assertJsonPath('todo.1.classes.0.title', 'Data Structures')
            ->assertJsonPath('todo.1.classes.0.web', $this->page(1, '?tab=grades'))
            ->assertJsonCount(1, 'todo.1.classes')
            ->assertJsonPath('todo.2.period', 'final')
            ->assertJsonPath('todo.2.closes_at', '2026-10-30T17:00:00+08:00')
            ->assertJsonPath('todo.2.submitted', 0)
            ->assertJsonPath('todo.2.total', 2)
            ->assertJsonPath('todo.3.title', 'Lab 1')
            ->assertJsonPath('todo.3.count', 1)
            ->assertJsonPath('todo.3.web', $this->page(1, '/assignments/1'))
            // Over today, with nobody marked. Web Development is still on, so it isn't here yet.
            ->assertJsonPath('todo.4.class.title', 'Data Structures')
            ->assertJsonPath('todo.4.date', '2026-10-26')
            ->assertJsonPath('todo.4.count', null)
            ->assertJsonPath('todo.4.meeting_id', null)
            ->assertJsonPath('todo.4.web', $this->page(1, '?tab=attendance'));

        // Once Web Development ends too, its unmarked student counts, once.
        $this->travelTo(now('Asia/Manila')->setTime(13, 30));
        $todo = $this->as($this->ana)->getJson('/api/v1/dashboard')->json('todo');
        $this->assertSame([['Data Structures', null, null], ['Web Development', 1, 3]], collect($todo)->where('type', 'attendance')
            ->map(fn ($item) => [$item['class']['title'], $item['count'], $item['meeting_id']])->values()->all());
    }

    public function test_a_class_without_students_has_no_attendance_to_take(): void
    {
        DB::table('student_subjects')->where('year_section_subjects_id', 1)->update(['dropped' => true]);

        $response = $this->as($this->ana)->getJson('/api/v1/dashboard')->assertOk()
            ->assertJsonPath('today.0.class.title', 'Data Structures')
            ->assertJsonPath('today.0.attendance', null);
        $this->assertNotContains('attendance', array_column($response->json('todo'), 'type'));
    }

    public function test_a_student_to_watch_is_told_once(): void
    {
        $this->as($this->ana)->getJson('/api/v1/dashboard')->assertOk()
            ->assertJsonCount(1, 'watch')
            ->assertJsonPath('watch.0.student_subject_id', $this->juanInData)
            // As the app shows names, however the SIS has it ("JUAN").
            ->assertJsonPath('watch.0.name', 'Juan P. Dela Cruz')
            ->assertJsonPath('watch.0.class.title', 'Data Structures')
            ->assertJsonPath('watch.0.dates', ['2026-10-12', '2026-10-19'])
            ->assertJsonPath('watch.0.reached_limit', false)
            ->assertJsonPath('watch.0.email', 'juan@example.test')
            ->assertJsonPath('watch.0.phone', '09170000000')
            ->assertJsonPath('watch.0.notified_at', null)
            ->assertJsonPath('watch.0.notice.title', 'Absences in Data Structures');

        $path = "/api/v1/dashboard/students/{$this->juanInData}/absence-notice";
        $this->as($this->juan)->postJson($path)->assertForbidden();
        $this->as($this->jose)->postJson($path)->assertForbidden();
        $this->as($this->ana)->postJson($path)->assertOk()->assertJsonPath('sent', true);
        $this->as($this->ana)->postJson($path)->assertOk()->assertJsonPath('sent', false);
        $this->assertSame(1, DB::table('notifications')->where('type', 'attendance.absence_notice')->where('notifiable_id', $this->juan->id)->count());

        $this->assertNotNull($this->as($this->ana)->getJson('/api/v1/dashboard')->json('watch.0.notified_at'));
    }

    public function test_only_teachers_have_a_dashboard_and_one_without_classes_gets_an_empty_one(): void
    {
        $this->getJson('/api/v1/dashboard')->assertUnauthorized();
        $this->as($this->juan)->getJson('/api/v1/dashboard')->assertForbidden();
        $this->as($this->jose)->getJson('/api/v1/dashboard')->assertOk()
            ->assertExactJson(['drop_after' => 3, 'today' => [], 'todo' => [], 'watch' => [], 'classes' => []]);
    }

    // ------------------------------------------------------------------

    /** A class's page on the website. */
    private function page(int $classId, string $rest): string
    {
        return '/classes/classroom/'.hash('sha256', (string) $classId).$rest;
    }

    private function as(User $user): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('sis-app')->plainTextToken);
    }

    private function person(string $idNo, string $role, string $first, ?string $middle, string $last, ?string $phone = null): User
    {
        $id = DB::table('users')->insertGetId([
            'user_id_no' => $idNo, 'user_role' => $role, 'email' => strtolower($first).'@example.test',
            'password' => Hash::make('OldPassword123'), 'password_change' => true, 'active' => true,
            'created_at' => '2026-10-26 09:00:00', 'updated_at' => '2026-10-26 09:00:00',
        ]);
        DB::table('user_information')->insert(['user_id' => $id, 'first_name' => $first, 'middle_name' => $middle, 'last_name' => $last, 'contact_number' => $phone]);

        return User::findOrFail($id);
    }

    private function seedSchool(): void
    {
        $this->ana = $this->person('FAC-0042', 'faculty', 'ANA', 'TORRES', 'LOPEZ');
        $this->jose = $this->person('FAC-0043', 'faculty', 'Jose', null, 'Ramos');
        $this->juan = $this->person('2023-00123', 'student', 'JUAN', 'PEREZ', 'DELA CRUZ', '09170000000');
        $pedro = $this->person('2023-00124', 'student', 'Pedro', null, 'Cruz');

        $semester = DB::table('semesters')->insertGetId(['semester_name' => 'First']);
        $course = DB::table('course')->insertGetId(['course_name' => 'Bachelor of Science in Information Technology', 'course_name_abbreviation' => 'BSIT']);
        $schoolYear = DB::table('school_years')->insertGetId([
            'semester_id' => $semester, 'start_year' => 2026, 'end_year' => 2027, 'is_current' => true,
            'midterm_upload_opens_at' => '2026-10-01 08:00:00', 'midterm_upload_closes_at' => '2026-10-20 17:00:00',
            'final_upload_opens_at' => '2026-10-21 08:00:00', 'final_upload_closes_at' => '2026-10-30 17:00:00',
        ]);
        $section = DB::table('year_section')->insertGetId(['school_year_id' => $schoolYear, 'course_id' => $course, 'year_level_id' => 3, 'section' => 'A']);
        DB::table('subjects')->insert([
            ['id' => 1, 'type' => null, 'subject_code' => 'IT 201', 'descriptive_title' => 'Data Structures'],
            ['id' => 2, 'type' => null, 'subject_code' => 'IT 202', 'descriptive_title' => 'Web Development'],
        ]);
        DB::table('year_section_subjects')->insert([
            ['id' => 1, 'year_section_id' => $section, 'faculty_id' => $this->ana->id, 'subject_id' => 1, 'day' => 'Monday', 'start_time' => '07:30', 'end_time' => '09:00'],
            ['id' => 2, 'year_section_id' => $section, 'faculty_id' => $this->ana->id, 'subject_id' => 2, 'day' => 'Monday', 'start_time' => '11:30', 'end_time' => '13:00'],
        ]);
        DB::table('nstp_components')->insert(['id' => 1, 'component_name' => 'cwts']);
        DB::table('nstp_sections')->insert(['id' => 1, 'nstp_component_id' => 1, 'school_year_id' => $schoolYear, 'section' => 'B']);
        // The same number as Data Structures, in its own table.
        DB::table('nstp_section_schedules')->insert(['id' => 1, 'nstp_section_id' => 1, 'faculty_id' => $this->ana->id, 'day' => 'Monday', 'start_time' => '15:00', 'end_time' => '16:00']);

        $takes = [];
        foreach ([$this->juan, $pedro] as $student) {
            $enrollment = DB::table('enrolled_students')->insertGetId(['student_id' => $student->id, 'year_section_id' => $section]);
            foreach ([1, 2] as $class) {
                $takes[$student->id][$class] = DB::table('student_subjects')->insertGetId(['enrolled_students_id' => $enrollment, 'year_section_subjects_id' => $class, 'dropped' => false]);
            }
        }
        $this->juanInData = $takes[$this->juan->id][1];

        $meeting = function (int $class, string $date, array $marks): void {
            $session = DB::table('attendance_sessions')->insertGetId(['year_section_subject_id' => $class, 'attendance_date' => $date, 'session_number' => 1, 'status' => 'open']);
            foreach ($marks as $studentSubject => $status) {
                DB::table('attendance_records')->insert(['attendance_session_id' => $session, 'student_subject_id' => $studentSubject, 'status' => $status]);
            }
        };
        $meeting(1, '2026-10-12', [$this->juanInData => 'absent', $takes[$pedro->id][1] => 'present']);
        $meeting(1, '2026-10-19', [$this->juanInData => 'absent', $takes[$pedro->id][1] => 'late']);
        $meeting(2, '2026-10-26', [$takes[$this->juan->id][2] => 'present', $takes[$pedro->id][2] => null]);

        DB::table('grade_submissions')->insert(['year_section_subjects_id' => 2, 'midterm_status' => 'rejected', 'final_status' => 'draft', 'midterm_rejection_message' => 'One student has no grade.']);

        DB::table('grading_categories')->insert(['id' => 1, 'year_section_subject_id' => 1, 'period' => 'final', 'name' => 'Labs']);
        DB::table('assessments')->insert(['id' => 1, 'grading_category_id' => 1, 'name' => 'Lab 1', 'max_score' => 10]);
        DB::table('class_assignments')->insert(['id' => 1, 'year_section_subject_id' => 1, 'assessment_id' => 1, 'title' => 'Lab 1']);
        DB::table('class_submissions')->insert(['assignment_id' => 1, 'student_subject_id' => $takes[$pedro->id][1], 'submitted_at' => '2026-10-25 08:00:00']);

        (require database_path('migrations/2026_12_01_100000_add_public_id_to_classes.php'))->up();
        PublicClassId::flush();
    }

    /** What the dashboard reads besides the shared tables. */
    private function createDashboardTables(): void
    {
        Schema::table('user_information', fn (Blueprint $table) => $table->string('contact_number')->nullable());
        Schema::table('school_years', function (Blueprint $table) {
            foreach (['midterm', 'final'] as $period) {
                $table->dateTime("{$period}_upload_opens_at")->nullable();
                $table->dateTime("{$period}_upload_closes_at")->nullable();
            }
        });
        foreach (['grade_submissions' => 'year_section_subjects_id', 'nstp_grade_submissions' => 'nstp_section_id'] as $name => $class) {
            Schema::create($name, function (Blueprint $table) use ($class) {
                $table->id();
                $table->foreignId($class);
                foreach (['midterm', 'final'] as $period) {
                    $table->string("{$period}_status")->default('draft');
                    $table->text("{$period}_rejection_message")->nullable();
                }
            });
        }
        Schema::create('grading_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subject_id');
            $table->string('period');
            $table->string('name');
            $table->softDeletes();
        });
        Schema::create('assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grading_category_id');
            $table->string('name');
            $table->integer('max_score');
            $table->softDeletes();
        });
        Schema::create('assessment_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id');
            $table->foreignId('student_subject_id');
            $table->integer('score')->nullable();
            $table->softDeletes();
        });
        Schema::create('class_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subject_id');
            $table->foreignId('assessment_id');
            $table->string('title');
        });
        Schema::create('class_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id');
            $table->foreignId('student_subject_id');
            $table->timestamp('submitted_at')->nullable();
        });
    }
}
