<?php

namespace Tests\Feature;

use App\Http\Middleware\DatabaseBasedMaintenance;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogAuthenticatedUserActivity;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** A class or section with students can't be deleted, and nothing in it is lost by trying. */
class DeletingClassesTest extends TestCase
{
    // Section 1 has the classes 1 (Data Structures, with a second schedule) and 2 (Networking), section 2 has class 3.
    private const TABLES = [
        'year_section', 'year_section_subjects', 'subject_secondary_schedule', 'enrolled_students', 'student_subjects', 'grade_submissions', 'attendance_sessions',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // Only in-memory tables, linked the way the real ones are; never the application's database.
        config([
            'app.key' => str_repeat('a', 32),
            'database.default' => 'sqlite',
            'database.connections.sqlite' => [
                'driver' => 'sqlite', 'url' => null, 'database' => ':memory:',
                'prefix' => '', 'foreign_key_constraints' => true,
            ],
            'session.driver' => 'array', 'cache.default' => 'array',
        ]);
        DB::purge('sqlite');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->withoutMiddleware([
            DatabaseBasedMaintenance::class, EnsurePasswordChanged::class,
            HandleInertiaRequests::class, LogAuthenticatedUserActivity::class,
        ]);
        $this->createTables();

        $dean = User::forceCreate(['user_id_no' => 'FAC-12345', 'user_role' => 'program_head', 'password' => 'not-a-real-password']);
        DB::table('faculty')->insert(['faculty_id' => $dean->id, 'department_id' => 1]);
        $this->actingAs($dean);
    }

    public function test_a_class_with_students_stays_and_keeps_its_grade_record(): void
    {
        $this->enroll(1, [1]);
        $this->enroll(2, [1]);
        $before = $this->rows();

        $this->postJson(route('delete-main-class', 1))
            ->assertJsonValidationErrors(['schedule_lock' => 'This class has 2 students, so it can’t be deleted.']);

        $this->assertEquals($before, $this->rows());
    }

    public function test_a_class_without_students_is_deleted_with_what_is_in_it(): void
    {
        $this->enroll(1, [2]);

        $this->postJson(route('delete-main-class', 1))->assertOk();

        $this->assertSame([2, 3], $this->ids('year_section_subjects'));
        $this->assertSame([], $this->ids('subject_secondary_schedule'));
        $this->assertSame([2, 3], $this->ids('grade_submissions', 'year_section_subjects_id'));
        $this->assertSame([1], $this->ids('student_subjects'));
    }

    public function test_a_second_schedule_can_be_deleted_while_the_class_has_students(): void
    {
        $this->enroll(1, [1]);

        $this->postJson(route('delete-second-class', 1))->assertOk();

        $this->assertSame([], $this->ids('subject_secondary_schedule'));
        $this->assertSame([1, 2, 3], $this->ids('year_section_subjects'));
    }

    /** The database would delete their enrollment together with the section. */
    public function test_a_section_with_students_stays_even_when_they_have_no_classes_yet(): void
    {
        $this->enroll(1, []);
        $before = $this->rows();

        $this->postJson(route('delete.section', 1))
            ->assertJsonValidationErrors(['schedule_lock' => 'This section has 1 student, so it can’t be deleted.']);

        $this->assertEquals($before, $this->rows());
    }

    public function test_a_section_whose_classes_have_students_of_other_sections_stays(): void
    {
        $this->enroll(2, [1, 2, 3]);
        $this->enroll(2, [2]);
        $before = $this->rows();

        $this->from('/sections')->post(route('delete.section', 1))
            ->assertRedirect('/sections')
            ->assertSessionHasErrors(['schedule_lock' => 'This section has 2 students from other sections in Data Structures and Networking, so it can’t be deleted.']);

        $this->assertEquals($before, $this->rows());
    }

    public function test_an_empty_section_is_deleted_with_its_classes(): void
    {
        $this->enroll(2, [3]);

        $this->postJson(route('delete.section', 1))->assertOk();

        $this->assertSame([2], $this->ids('year_section'));
        $this->assertSame([3], $this->ids('year_section_subjects'));
        $this->assertSame([3], $this->ids('grade_submissions', 'year_section_subjects_id'));
        $this->assertSame([1], $this->ids('enrolled_students'));
    }

    public function test_nothing_is_deleted_when_the_database_refuses_a_part_of_it(): void
    {
        DB::table('attendance_sessions')->insert(['year_section_subject_id' => 2]);
        $before = $this->rows();

        $this->postJson(route('delete-main-class', 2))->assertServerError();
        $this->postJson(route('delete.section', 1))->assertServerError();

        $this->assertEquals($before, $this->rows());
    }

    /** Someone enrolled in a section, who takes these classes. */
    private function enroll(int $section, array $classes): void
    {
        $enrollment = DB::table('enrolled_students')->insertGetId(['year_section_id' => $section]);

        foreach ($classes as $class) {
            DB::table('student_subjects')->insert(['enrolled_students_id' => $enrollment, 'year_section_subjects_id' => $class]);
        }
    }

    private function rows(): array
    {
        return array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->toArray(), self::TABLES);
    }

    private function ids(string $table, string $column = 'id'): array
    {
        return DB::table($table)->orderBy($column)->pluck($column)->all();
    }

    private function createTables(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('user_id_no');
            $table->string('user_role');
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('faculty', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faculty_id');
            $table->foreignId('department_id');
        });
        Schema::create('course', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id');
        });
        Schema::create('school_years', function (Blueprint $table) {
            $table->id();
            $table->date('start_date');
            $table->date('end_date');
        });
        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('descriptive_title');
        });
        Schema::create('year_section', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id');
            $table->foreignId('course_id');
        });
        Schema::create('year_section_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_id')->constrained('year_section')->cascadeOnDelete();
            $table->foreignId('subject_id');
        });
        Schema::create('subject_secondary_schedule', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subjects_id')->constrained('year_section_subjects')->cascadeOnDelete();
        });
        Schema::create('enrolled_students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_id')->constrained('year_section')->cascadeOnDelete();
        });
        Schema::create('student_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrolled_students_id')->constrained('enrolled_students')->restrictOnDelete();
            $table->foreignId('year_section_subjects_id')->constrained('year_section_subjects')->restrictOnDelete();
        });
        Schema::create('grade_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subjects_id')->constrained('year_section_subjects')->restrictOnDelete();
        });
        Schema::create('attendance_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subject_id')->constrained('year_section_subjects')->restrictOnDelete();
        });
        (require database_path('migrations/2026_12_24_100000_create_schedule_locks_table.php'))->up();

        DB::table('course')->insert(['id' => 1, 'department_id' => 1]);
        DB::table('school_years')->insert(['id' => 1, 'start_date' => today()->subDay(), 'end_date' => today()->addDay()]);
        DB::table('subjects')->insert([['id' => 1, 'descriptive_title' => 'Data Structures'], ['id' => 2, 'descriptive_title' => 'Networking']]);
        DB::table('year_section')->insert([['id' => 1, 'school_year_id' => 1, 'course_id' => 1], ['id' => 2, 'school_year_id' => 1, 'course_id' => 1]]);
        foreach ([1 => [1, 1], 2 => [1, 2], 3 => [2, 1]] as $id => [$section, $subject]) {
            DB::table('year_section_subjects')->insert(['id' => $id, 'year_section_id' => $section, 'subject_id' => $subject]);
            // The instructor has opened each class, which makes this record.
            DB::table('grade_submissions')->insert(['year_section_subjects_id' => $id]);
        }
        DB::table('subject_secondary_schedule')->insert(['year_section_subjects_id' => 1]);
    }
}
