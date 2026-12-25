<?php

namespace Tests\Unit;

use App\Services\ClassAnnouncements;
use App\Services\StudentDashboard;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The student's dashboard. In-memory SQLite only, never the real database.
 *
 * "Now" is Tuesday, Dec 8, 2026, 10:00 in Manila. Student 7 is enrolled in
 * school year 5 (the current one).
 */
class StudentDashboardTest extends TestCase
{
    private const STUDENT = 7;

    private int $section;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.timezone' => 'Asia/Manila',
            'database.default' => 'sqlite',
            'database.connections.sqlite' => [
                'driver' => 'sqlite', 'url' => null, 'database' => ':memory:',
                'prefix' => '', 'foreign_key_constraints' => false,
            ],
        ]);
        DB::purge('sqlite');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        $schema = DB::getSchemaBuilder();
        $schema->create('semesters', function (Blueprint $table) {
            $table->id();
            $table->string('semester_name');
        });
        $schema->create('school_years', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('semester_id');
            $table->integer('start_year');
            $table->integer('end_year');
            $table->boolean('is_current')->default(false);
        });
        $schema->create('user_information', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('first_name')->nullable();
            $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable();
        });
        $schema->create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('subject_code');
            $table->string('descriptive_title');
            $table->string('type')->nullable();
        });
        $schema->create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('room_name');
        });
        $schema->create('year_section', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_year_id');
        });
        $schema->create('year_section_subjects', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('year_section_id');
            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('faculty_id')->nullable();
            $table->unsignedBigInteger('room_id')->nullable();
            $table->string('day')->default('TBA');
            $table->string('start_time')->default('TBA');
            $table->string('end_time')->default('TBA');
        });
        $schema->create('subject_secondary_schedule', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('year_section_subjects_id');
            $table->unsignedBigInteger('room_id')->nullable();
            $table->string('day');
            $table->string('start_time');
            $table->string('end_time');
        });
        $schema->create('enrolled_students', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('year_section_id');
        });
        $schema->create('student_subjects', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('enrolled_students_id');
            $table->unsignedBigInteger('year_section_subjects_id');
            $table->boolean('dropped')->nullable();
        });
        $schema->create('attendance_sessions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('year_section_subject_id');
            $table->date('attendance_date');
            $table->integer('session_number')->default(1);
            $table->string('status')->default('open');
        });
        $schema->create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('attendance_session_id');
            $table->unsignedBigInteger('student_subject_id');
            $table->string('status')->nullable();
        });
        $schema->create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->string('notifiable_type');
            $table->unsignedBigInteger('notifiable_id');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->text('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        $schema->create('class_announcements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('year_section_subject_id');
            $table->unsignedBigInteger('author_id')->nullable();
            $table->text('body');
            $table->boolean('published')->default(true);
            $table->timestamp('posted_at')->nullable();
        });
        $schema->create('grade_submissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('year_section_subjects_id');
            $table->boolean('is_deployed')->default(false);
            $table->dateTime('deployed_at')->nullable();
            $table->string('midterm_status')->default('draft');
            $table->dateTime('midterm_deployed_at')->nullable();
            $table->string('final_status')->default('draft');
            $table->dateTime('final_deployed_at')->nullable();
        });
        $schema->create('student_answers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('student_subject_id');
        });
        $schema->create('evaluation', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_year_id');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status')->default('pending');
            $table->softDeletes();
        });
        $schema->create('evaluation_feedback', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('evaluation_session_id');
            $table->unsignedBigInteger('student_subject_id');
            $table->unsignedBigInteger('student_id');
        });

        DB::table('semesters')->insert([['id' => 1, 'semester_name' => 'First'], ['id' => 3, 'semester_name' => 'Summer']]);
        DB::table('school_years')->insert([
            ['id' => 4, 'semester_id' => 1, 'start_year' => 2025, 'end_year' => 2026, 'is_current' => false],
            ['id' => 5, 'semester_id' => 1, 'start_year' => 2026, 'end_year' => 2027, 'is_current' => true],
        ]);
        DB::table('user_information')->insert([
            ['user_id' => self::STUDENT, 'first_name' => 'Juan', 'middle_name' => null, 'last_name' => 'Cruz'],
            ['user_id' => 50, 'first_name' => 'maria', 'middle_name' => 'lopez', 'last_name' => 'santos'],
        ]);
        DB::table('rooms')->insert(['id' => 1, 'room_name' => '201']);

        $this->section = DB::table('year_section')->insertGetId(['school_year_id' => 5]);
        DB::table('enrolled_students')->insert(['id' => 1, 'student_id' => self::STUDENT, 'year_section_id' => $this->section]);
    }

    /** A class the student takes; returns [class id, student_subjects id]. */
    private function takeClass(string $code, array $class = [], array $studentSubject = [], int $enrollment = 1): array
    {
        $subject = DB::table('subjects')->insertGetId(['subject_code' => $code, 'descriptive_title' => "$code title"]);
        $id = DB::table('year_section_subjects')->insertGetId([
            'year_section_id' => $this->section,
            'subject_id' => $subject,
            'faculty_id' => 50,
            'room_id' => 1,
            ...$class,
        ]);
        $studentSubjectId = DB::table('student_subjects')->insertGetId([
            'enrolled_students_id' => $enrollment,
            'year_section_subjects_id' => $id,
            ...$studentSubject,
        ]);

        return [$id, $studentSubjectId];
    }

    private function build(string $time = '2026-12-08 10:00'): array
    {
        return (new StudentDashboard(new ClassAnnouncements()))
            ->build(self::STUDENT, CarbonImmutable::parse($time, 'Asia/Manila'));
    }

    private function mark(int $classId, int $studentSubjectId, string $date, ?string $status, string $sessionStatus = 'open'): void
    {
        $session = DB::table('attendance_sessions')->insertGetId(['year_section_subject_id' => $classId, 'attendance_date' => $date, 'status' => $sessionStatus]);
        DB::table('attendance_records')->insert(['attendance_session_id' => $session, 'student_subject_id' => $studentSubjectId, 'status' => $status]);
    }

    public function test_todays_classes_in_order_with_their_state(): void
    {
        $this->takeClass('MATH', ['day' => 'Mon,Wed', 'start_time' => '08:00', 'end_time' => '09:00']);
        $this->takeClass('IT101', ['day' => 'Tuesday', 'start_time' => '8:00 AM', 'end_time' => '9:30 AM']);
        $this->takeClass('IT102', ['day' => 'Tuesday', 'start_time' => '13:00', 'end_time' => '14:00']);
        [$english] = $this->takeClass('ENG', ['day' => 'Friday', 'start_time' => '08:00', 'end_time' => '09:00']);
        DB::table('subject_secondary_schedule')->insert(['year_section_subjects_id' => $english, 'day' => 'Tue', 'start_time' => '09:30', 'end_time' => '11:00']);

        $dashboard = $this->build();

        $this->assertTrue($dashboard['enrolled']);
        $this->assertSame('Juan', $dashboard['first_name']);
        $this->assertSame(['IT101', 'ENG', 'IT102'], array_map(fn($row) => $row['class']['code'], $dashboard['today']));
        $this->assertSame(['done', 'ongoing', 'upcoming'], array_column($dashboard['today'], 'state'));
        $this->assertSame('08:00', $dashboard['today'][0]['start']);
        $this->assertSame('201', $dashboard['today'][0]['room']);
        $this->assertSame('santos', $dashboard['today'][0]['instructor']['last_name']);
        $this->assertNull($dashboard['next'], 'Classes are still left today.');
    }

    public function test_next_class_day_when_nothing_is_left_today(): void
    {
        $this->takeClass('MATH', ['day' => 'Mon,Wed', 'start_time' => '08:00', 'end_time' => '09:00']);
        $this->takeClass('IT101', ['day' => 'Tuesday', 'start_time' => '08:00', 'end_time' => '09:30']);
        $this->takeClass('PE', ['day' => 'Wednesday', 'start_time' => '07:00', 'end_time' => '08:00']);

        $next = $this->build('2026-12-08 15:00')['next'];

        $this->assertSame('2026-12-09', $next['date']);
        $this->assertSame(['PE', 'MATH'], array_map(fn($row) => $row['class']['code'], $next['classes']));
    }

    public function test_dropped_and_other_semester_classes_are_left_out(): void
    {
        $this->takeClass('DROPPED', ['day' => 'Tuesday', 'start_time' => '13:00', 'end_time' => '14:00'], ['dropped' => 1]);
        $oldSection = DB::table('year_section')->insertGetId(['school_year_id' => 4]);
        DB::table('enrolled_students')->insert(['id' => 2, 'student_id' => self::STUDENT, 'year_section_id' => $oldSection]);
        $this->takeClass('OLD', ['day' => 'Tuesday', 'start_time' => '13:00', 'end_time' => '14:00'], [], 2);

        $dashboard = $this->build();

        $this->assertFalse($dashboard['enrolled']);
        $this->assertSame([], $dashboard['today']);
    }

    public function test_absences_in_a_row_are_flagged_one_before_the_limit(): void
    {
        [$warned, $warnedStudent] = $this->takeClass('IT101');
        [$limit, $limitStudent] = $this->takeClass('IT102');
        [$recovered, $recoveredStudent] = $this->takeClass('IT103');

        $this->mark($warned, $warnedStudent, '2026-12-01', 'present');
        $this->mark($warned, $warnedStudent, '2026-12-02', 'absent');
        $this->mark($warned, $warnedStudent, '2026-12-03', 'absent', 'cancelled');
        $this->mark($warned, $warnedStudent, '2026-12-04', null);
        $this->mark($warned, $warnedStudent, '2026-12-07', 'absent');
        $this->mark($warned, $warnedStudent, '2026-12-09', 'absent');

        foreach (['2026-12-01', '2026-12-02', '2026-12-03'] as $date) {
            $this->mark($limit, $limitStudent, $date, 'absent');
        }

        $this->mark($recovered, $recoveredStudent, '2026-12-01', 'absent');
        $this->mark($recovered, $recoveredStudent, '2026-12-02', 'absent');
        $this->mark($recovered, $recoveredStudent, '2026-12-03', 'late');

        $absences = $this->build()['absences'];

        $this->assertSame(['IT102', 'IT101'], array_map(fn($row) => $row['class']['code'], $absences));
        $this->assertSame([3, 2], array_column($absences, 'absences'));
        $this->assertSame([true, false], array_column($absences, 'reached_limit'));
        $this->assertSame(['2026-12-02', '2026-12-07'], $absences[1]['dates']);
    }

    public function test_unread_announcements_from_current_classes_newest_first(): void
    {
        [$class] = $this->takeClass('IT101');
        [$dropped] = $this->takeClass('IT102', [], ['dropped' => 1]);

        $post = function (int $classId, string $postedAt, array $extra = [], bool $read = false) {
            $id = DB::table('class_announcements')->insertGetId([
                'year_section_subject_id' => $classId,
                'author_id' => 50,
                'body' => '<p>Quiz moved to <strong>Friday</strong>.</p>',
                'posted_at' => $postedAt,
                ...$extra,
            ]);
            DB::table('notifications')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'type' => 'announcement.posted',
                'notifiable_type' => (new \App\Models\User())->getMorphClass(),
                'notifiable_id' => self::STUDENT,
                'subject_type' => ClassAnnouncements::SUBJECT,
                'subject_id' => $id,
                'read_at' => $read ? '2026-12-07 00:00:00' : null,
            ]);

            return $id;
        };

        $older = $post($class, '2026-12-05 00:00:00');
        $newer = $post($class, '2026-12-07 00:00:00');
        $post($class, '2026-12-06 00:00:00', [], true);
        $post($class, '2026-12-06 00:00:00', ['published' => false]);
        $post($dropped, '2026-12-06 00:00:00');

        $announcements = $this->build()['announcements'];

        $this->assertSame(2, $announcements['total']);
        $this->assertSame([$newer, $older], array_column($announcements['items'], 'id'));
        $this->assertSame('Maria L. Santos', $announcements['items'][0]['author']);
        $this->assertSame('Quiz moved to Friday.', $announcements['items'][0]['excerpt']);
        $this->assertSame('IT101', $announcements['items'][0]['class']['code']);
    }

    public function test_released_grades_say_whether_the_student_can_see_them(): void
    {
        [$evaluated, $evaluatedStudent] = $this->takeClass('IT101');
        [$notEvaluated] = $this->takeClass('IT102');
        [$old] = $this->takeClass('IT103');
        [$draft] = $this->takeClass('IT104');
        [$noTeacher] = $this->takeClass('NOTEACHER', ['faculty_id' => null]);

        DB::table('grade_submissions')->insert([
            ['year_section_subjects_id' => $evaluated, 'is_deployed' => false, 'deployed_at' => null, 'midterm_status' => 'deployed', 'midterm_deployed_at' => '2026-12-05 09:00:00', 'final_status' => 'verified', 'final_deployed_at' => null],
            ['year_section_subjects_id' => $notEvaluated, 'is_deployed' => false, 'deployed_at' => null, 'midterm_status' => 'deployed', 'midterm_deployed_at' => '2026-12-07 09:00:00', 'final_status' => 'draft', 'final_deployed_at' => null],
            ['year_section_subjects_id' => $old, 'is_deployed' => false, 'deployed_at' => null, 'midterm_status' => 'deployed', 'midterm_deployed_at' => '2026-11-20 09:00:00', 'final_status' => 'draft', 'final_deployed_at' => null],
            ['year_section_subjects_id' => $noTeacher, 'is_deployed' => false, 'deployed_at' => null, 'midterm_status' => 'deployed', 'midterm_deployed_at' => '2026-12-07 09:00:00', 'final_status' => 'draft', 'final_deployed_at' => null],
            ['year_section_subjects_id' => $draft, 'is_deployed' => false, 'deployed_at' => null, 'midterm_status' => 'submitted', 'midterm_deployed_at' => null, 'final_status' => 'draft', 'final_deployed_at' => null],
        ]);
        DB::table('student_answers')->insert(['student_id' => self::STUDENT, 'student_subject_id' => $evaluatedStudent]);

        $grades = $this->build()['grades'];

        $this->assertSame(['IT102', 'IT101'], array_map(fn($row) => $row['class']['code'], $grades));
        $this->assertSame(['midterm', 'midterm'], array_column($grades, 'period'));
        $this->assertSame([false, true], array_column($grades, 'visible'));
        $this->assertArrayNotHasKey('grade', $grades[0], 'Grade values are never sent.');
    }

    public function test_open_evaluation_counts_instructors_left(): void
    {
        [, $first] = $this->takeClass('IT101');
        $this->takeClass('IT102');
        $this->takeClass('NOTEACHER', ['faculty_id' => null]);

        $this->assertNull($this->build()['evaluation'], 'No evaluation is open yet.');

        DB::table('evaluation')->insert(['id' => 9, 'school_year_id' => 5, 'start_date' => '2026-12-01', 'end_date' => '2026-12-12', 'status' => 'active']);
        DB::table('evaluation_feedback')->insert(['evaluation_session_id' => 9, 'student_subject_id' => $first, 'student_id' => self::STUDENT]);

        $this->assertSame(['end_date' => '2026-12-12', 'total' => 2, 'done' => 1], $this->build()['evaluation']);
    }

    public function test_no_current_semester(): void
    {
        DB::table('school_years')->update(['is_current' => false]);

        $dashboard = $this->build();

        $this->assertNull($dashboard['school_year']);
        $this->assertFalse($dashboard['enrolled']);
    }
}
