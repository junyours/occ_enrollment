<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** The students who keep a class or a section from being deleted: where they are enrolled and what they have in it. */
class ClassStudentsTest extends TestCase
{
    use UsesAppDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        DB::connection()->getPdo()->sqliteCreateFunction('MD5', fn ($value) => md5((string) $value), 1);
        $this->withoutMiddleware([EnsurePasswordChanged::class, HandleInertiaRequests::class]);
        $this->addMissingTables();

        DB::table('semesters')->insert(['id' => 1, 'semester_name' => 'First']);
        DB::table('school_years')->insert([
            'id' => 1, 'semester_id' => 1, 'start_year' => 2026, 'end_year' => 2027,
            'start_date' => now()->subMonth()->toDateString(), 'end_date' => now()->addDay()->toDateString(),
        ]);
        DB::table('year_level')->insert(['id' => 2, 'year_level_name' => 'Second Year']);
        DB::table('course')->insert(['id' => 1, 'department_id' => 1, 'course_name' => 'Information Technology', 'course_name_abbreviation' => 'BSIT']);
        DB::table('subjects')->insert([
            ['id' => 1, 'subject_code' => 'IT 201', 'descriptive_title' => 'Data Structures', 'type' => null],
            ['id' => 2, 'subject_code' => 'NSTP 1', 'descriptive_title' => 'National Service Training', 'type' => 'nstp'],
        ]);
        foreach ([1 => 'A', 2 => 'B', 3 => 'C'] as $id => $section) {
            DB::table('year_section')->insert(['id' => $id, 'school_year_id' => 1, 'course_id' => 1, 'year_level_id' => 2, 'section' => $section, 'max_students' => 50]);
        }
        // Class 1 is Data Structures of section A. Section B has the classes 2 and 3, and nobody is enrolled in it.
        foreach ([1 => [1, 1], 2 => [2, 1], 3 => [2, 2]] as $id => [$section, $subject]) {
            DB::table('year_section_subjects')->insert(['id' => $id, 'year_section_id' => $section, 'subject_id' => $subject, 'day' => 'TBA', 'start_time' => 'TBA', 'end_time' => 'TBA']);
        }

        $this->actingAs($this->staff('program_head', 1));
    }

    public function test_the_students_of_a_class_with_their_section_and_what_they_have_in_it(): void
    {
        $ana = $this->enroll('Ana', 'Abad', section: 1, classes: [1])[1];
        $this->enroll('Maria', 'Cruz', section: 1, classes: [1]);
        $this->enroll('Pedro', 'Bautista', section: 1, classes: [1]);
        $juan = $this->enroll('Juan', 'Dela Cruz', section: 3, classes: [1, 2])[1];
        DB::table('student_subjects')->where('id', $juan)->update(['midterm_grade' => 1.75]);
        foreach (['exam_scores', 'assessment_scores', 'student_answers', 'attendance_records', 'attendance_records', 'class_submissions'] as $table) {
            DB::table($table)->insert(['student_subject_id' => $ana]);
        }

        $students = $this->getJson(route('enrollment.class-students', 1))->assertOk()->json('students');

        // First the one whose records stay, then the one from another section, then by last name.
        $this->assertSame([
            ['Abad', 'BSIT-2A', false, 2, true, ['attendance records', 'classwork']],
            [
                'id' => $juan, 'user_id_no' => 'Juan-Dela Cruz', 'first_name' => 'Juan', 'middle_name' => 'Tan', 'last_name' => 'Dela Cruz',
                'section' => 'BSIT-2C', 'from_other_section' => true,
                'subjects_url' => '/enrollment/'.md5('1').'/students/Second-Year/subjects?id-no=Juan-Dela%20Cruz&section=C&semester=1',
                'class_id' => 1, 'class' => 'Data Structures', 'is_nstp' => false,
                'midterm' => 1.75, 'final' => null, 'scores' => 0, 'evaluated' => false, 'kept' => [],
            ],
            ['Bautista', 'BSIT-2A', false, 0, false, []],
            ['Cruz', 'BSIT-2A', false, 0, false, []],
        ], array_map(fn ($student) => $student['id'] === $juan ? $student : [
            $student['last_name'], $student['section'], $student['from_other_section'], $student['scores'], $student['evaluated'], $student['kept'],
        ], $students));
    }

    public function test_a_section_lists_the_students_of_other_sections_by_class(): void
    {
        $this->enroll('Pedro', 'Bautista', section: 2, classes: [2, 3]);
        $juan = $this->enroll('Juan', 'Dela Cruz', section: 3, classes: [3, 2, 1])[3];
        $this->enroll('Ana', 'Abad', section: 1, classes: [1, 3]);
        DB::table('student_subject_nstp_schedule')->insert(['student_subject_id' => $juan, 'nstp_section_schedule_id' => 1]);

        $students = $this->getJson(route('enrollment.section-class-students', 2))->assertOk()->json('students');

        $this->assertSame([
            ['Data Structures', false, 'Dela Cruz', 'BSIT-2C', []],
            ['National Service Training', true, 'Dela Cruz', 'BSIT-2C', ['an NSTP section']],
            ['National Service Training', true, 'Abad', 'BSIT-2A', []],
        ], array_map(fn ($student) => [$student['class'], $student['is_nstp'], $student['last_name'], $student['section'], $student['kept']], $students));
    }

    public function test_a_student_links_to_their_subjects_unless_they_are_in_another_department(): void
    {
        DB::table('course')->insert(['id' => 2, 'department_id' => 2, 'course_name' => 'Business Administration', 'course_name_abbreviation' => 'BSBA']);
        DB::table('year_section')->insert(['id' => 4, 'school_year_id' => 1, 'course_id' => 2, 'year_level_id' => 2, 'section' => 'A', 'max_students' => 50]);
        $this->enroll('Maria', 'Cruz', section: 4, classes: [1]);
        $this->enroll('Juan', 'Dela Cruz', section: 3, classes: [1]);

        [$maria, $juan] = $this->getJson(route('enrollment.class-students', 1))->assertOk()->json('students');

        $this->assertSame(['BSBA-2A', null], [$maria['section'], $maria['subjects_url']]);
        $this->get($juan['subjects_url'], ['X-Inertia' => 'true'])->assertOk()->assertJson([
            'component' => 'Enrollment/StudentSubjects',
            'url' => $juan['subjects_url'], // the same, or a new tab gets a Back button that leads nowhere
            'props' => ['courseName' => 'BSIT', 'yearlevel' => '2', 'section' => 'C', 'schoolYear' => ['id' => 1], 'student' => ['user_id_no' => 'Juan-Dela Cruz']],
        ]);
    }

    public function test_it_tells_when_the_semester_is_closed(): void
    {
        $this->enroll('Juan', 'Dela Cruz', section: 3, classes: [1, 2]);

        foreach ([[now()->addDay(), false], [now()->subDay(), true]] as [$end, $closed]) {
            DB::table('school_years')->update(['end_date' => $end->toDateString()]);

            foreach (['enrollment.class-students' => 1, 'enrollment.section-class-students' => 2] as $route => $id) {
                $this->assertSame($closed, $this->getJson(route($route, $id))->assertOk()->json('closed'), $route);
            }
        }
    }

    public function test_the_sections_page_counts_each_student_of_another_section_once(): void
    {
        $this->enroll('Juan', 'Dela Cruz', section: 3, classes: [2, 3]);
        $this->enroll('Ana', 'Abad', section: 1, classes: [1, 3]);

        $sections = $this->postJson(route('get.enrollment.course.section', [md5('1'), 1]))->assertOk()->json('year_levels.0.year_section');

        $this->assertSame(
            [['A', 1, 0], ['B', 0, 2], ['C', 1, 0]],
            array_map(fn ($section) => [$section['section'], $section['student_count'], $section['other_student_count']], $sections),
        );
    }

    public function test_only_a_program_head_of_the_department_can_open_them(): void
    {
        foreach ([['program_head', 2], ['registrar', 1], ['student', null]] as [$role, $department]) {
            $this->actingAs($this->staff($role, $department));

            $this->getJson(route('enrollment.class-students', 1))->assertForbidden();
            $this->getJson(route('enrollment.section-class-students', 2))->assertForbidden();
        }
    }

    /** @return array<int, int> student subject by class */
    private function enroll(string $firstName, string $lastName, int $section, array $classes): array
    {
        $student = DB::table('users')->insertGetId(['user_id_no' => "{$firstName}-{$lastName}", 'user_role' => 'student', 'password' => 'x']);
        DB::table('user_information')->insert(['user_id' => $student, 'first_name' => $firstName, 'middle_name' => 'Tan', 'last_name' => $lastName]);
        $enrollment = DB::table('enrolled_students')->insertGetId(['student_id' => $student, 'year_section_id' => $section]);

        return array_combine($classes, array_map(
            fn ($class) => DB::table('student_subjects')->insertGetId(['enrolled_students_id' => $enrollment, 'year_section_subjects_id' => $class]),
            $classes,
        ));
    }

    private function staff(string $role, ?int $department): User
    {
        $person = User::forceCreate(['user_id_no' => uniqid($role), 'user_role' => $role, 'password' => 'x']);
        DB::table('faculty')->insert(['faculty_id' => $person->id, 'department_id' => $department]);

        return $person;
    }

    private function addMissingTables(): void
    {
        Schema::table('school_years', function (Blueprint $table) {
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
        });
        Schema::table('year_section', fn (Blueprint $table) => $table->integer('max_students'));
        Schema::table('student_subjects', function (Blueprint $table) {
            $table->double('midterm_grade')->nullable();
            $table->double('final_grade')->nullable();
        });
        Schema::table('attendance_records', fn (Blueprint $table) => $table->foreignId('attendance_session_id')->nullable()->change());
        Schema::create('year_level', function (Blueprint $table) {
            $table->id();
            $table->string('year_level_name');
        });
        foreach (['exam_scores', 'assessment_scores', 'class_submissions', 'student_answers'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->foreignId('student_subject_id');
            });
        }
        (require database_path('migrations/2026_12_24_100000_create_schedule_locks_table.php'))->up();
    }
}
