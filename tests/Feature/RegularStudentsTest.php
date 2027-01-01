<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** The Regular Students page: who is regular, who has a failed or dropped subject, and the others. */
class RegularStudentsTest extends TestCase
{
    use UsesAppDatabase;

    // Semesters: the one before, and the one that the page shows.
    private const BEFORE = 1;

    private const NOW = 2;

    private const BSIT = 1;

    private array $classes = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->withoutMiddleware([EnsurePasswordChanged::class, HandleInertiaRequests::class]);
        $this->addMissingTables();

        DB::table('semesters')->insert([['semester_name' => 'First'], ['semester_name' => 'Second']]);
        DB::table('school_years')->insert([
            ['semester_id' => 1, 'start_year' => 2026, 'end_year' => 2027],
            ['semester_id' => 2, 'start_year' => 2026, 'end_year' => 2027],
        ]);
        DB::table('department')->insert([['department_name' => 'IT', 'department_name_abbreviation' => 'CIT'], ['department_name' => 'Business', 'department_name_abbreviation' => 'CBA']]);
        DB::table('course')->insert(['department_id' => 1, 'course_name' => 'IT', 'course_name_abbreviation' => 'BSIT']);
        DB::table('year_level')->insert(['year_level_name' => 'First Year']);

        foreach ([[self::BEFORE, 'A', ['IT101 Programming 1', 'GE1 Ethics']], [self::NOW, 'A', ['IT102 Programming 2', 'GE2 Art Appreciation']], [self::NOW, 'B', ['IT101 Programming 1']]] as [$semester, $section, $subjects]) {
            $sectionId = DB::table('year_section')->insertGetId(['school_year_id' => $semester, 'course_id' => self::BSIT, 'year_level_id' => 1, 'section' => $section]);
            foreach ($subjects as $subject) {
                $this->classes["{$semester}{$section} {$subject}"] = $this->addClass($sectionId, $subject, "BSIT-1{$section}");
            }
        }
        // The program has the subjects of both semesters, and nothing else.
        DB::table('curriculum')->insert(['course_id' => self::BSIT]);
        DB::table('curriculum_term')->insert(['curriculum_id' => 1]);
        foreach (['IT101 Programming 1', 'IT102 Programming 2', 'GE1 Ethics', 'GE2 Art Appreciation'] as $subject) {
            DB::table('curriculum_term_subjects')->insert(['curriculum_term_id' => 1, 'subject_id' => $this->subject($subject)]);
        }

        $this->actingAs($this->staff('program_head'));
    }

    public function test_a_student_is_regular_with_every_subject_of_the_section_and_no_failure(): void
    {
        $this->enroll('Regular', ['IT102 Programming 2' => [1.5, 2.0], 'GE2 Art Appreciation' => [2.0, null]]);
        $this->enroll('Part', ['IT102 Programming 2' => [1.5, 2.0]]);
        $this->enroll('Elsewhere', ['IT102 Programming 2' => [1.5, 2.0], 'GE2 Art Appreciation' => [2.0, 2.0]], ['2B IT101 Programming 1' => [2.0, 2.0]]);

        $response = $this->lists()->assertOk()->assertJsonPath('waiting', 1);

        $this->assertSame(['Elsewhere' => 'other', 'Part' => 'other', 'Regular' => 'regular'], $this->names($response));
        $part = $this->of('Part', $response);
        $this->assertSame([1, 2, ['Art Appreciation'], []], [$part['taken'], $part['of'], $part['missing'], $part['outside']]);
        $this->assertSame(['Programming 1 (BSIT-1B)'], $this->of('Elsewhere', $response)['outside']);
        $this->assertSame('BSIT-1A', $part['section']);
    }

    public function test_a_failed_or_dropped_subject_counts_until_it_is_passed(): void
    {
        $all = ['IT102 Programming 2' => [2.0, 2.0], 'GE2 Art Appreciation' => [2.0, 2.0]];
        $this->enroll('Failed', ['IT102 Programming 2' => [3.0, 5.0], ...array_slice($all, 1)]);
        $this->enroll('Dropped', ['IT102 Programming 2' => [0, null], ...array_slice($all, 1)]);
        // Failing only the midterm is not failing the subject.
        $this->enroll('Midterm', ['IT102 Programming 2' => [5.0, null], ...array_slice($all, 1)]);

        $before = $this->enroll('Before', $all);
        $this->earlier($before, 'GE1 Ethics', [3.5, 3.5]);
        $again = $this->enroll('Again', $all, ['2B IT101 Programming 1' => [2.0, null]]);
        $this->earlier($again, 'IT101 Programming 1', [0, 0]);
        $passed = $this->enroll('Passed', ['IT102 Programming 2' => [2.0, 2.0], 'GE2 Art Appreciation' => [2.0, 2.0]], ['2B IT101 Programming 1' => [2.0, 2.0]]);
        $this->earlier($passed, 'IT101 Programming 1', [5.0, 5.0]);

        $response = $this->lists()->assertOk();

        $this->assertSame(['Again' => 'failed', 'Before' => 'failed', 'Dropped' => 'failed', 'Failed' => 'failed', 'Midterm' => 'regular', 'Passed' => 'other'], $this->names($response));
        $this->assertSame([['title' => 'Programming 2', 'status' => 'failed', 'term' => null, 'again' => false]], $this->of('Failed', $response)['open']);
        $this->assertSame('dropped', $this->of('Dropped', $response)['open'][0]['status']);
        $this->assertSame(['Programming 2'], $this->of('Midterm', $response)['failing_midterm']);
        $this->assertSame([['title' => 'Ethics', 'status' => 'failed', 'term' => '1st sem 2026–2027', 'again' => false]], $this->of('Before', $response)['open']);
        $this->assertSame([['title' => 'Programming 1', 'status' => 'dropped', 'term' => '1st sem 2026–2027', 'again' => true]], $this->of('Again', $response)['open']);

        // Looking back at the earlier semester, what came later doesn't count yet.
        $this->assertSame('failed', $this->names($this->lists(self::BEFORE))['Passed']);
    }

    public function test_grades_that_are_still_typed_do_not_count(): void
    {
        $this->enroll('Typed', ['IT102 Programming 2' => [0, null], 'GE2 Art Appreciation' => [2.0, 5.0]]);
        DB::table('grade_submissions')->insert([
            ['year_section_subjects_id' => $this->classes['2A IT102 Programming 2'], 'midterm_status' => 'draft', 'final_status' => 'draft'],
            ['year_section_subjects_id' => $this->classes['2A GE2 Art Appreciation'], 'midterm_status' => 'verified', 'final_status' => 'draft'],
        ]);

        $this->assertSame(['Typed' => 'regular'], $this->names($this->lists()->assertJsonPath('waiting', 1)));

        DB::table('grade_submissions')->update(['midterm_status' => 'submitted', 'final_status' => 'submitted']);
        $this->assertCount(2, $this->of('Typed', $this->lists())['open']);
    }

    public function test_old_grades_count_for_what_the_program_has(): void
    {
        $all = ['IT102 Programming 2' => [2.0, 2.0], 'GE2 Art Appreciation' => [2.0, 2.0]];
        $old = fn (int $student, string $code, string $title, string $grade, string $year = '2023-2024') => DB::table('student_grades')->insert([
            'id_no' => DB::table('users')->where('id', $student)->value('user_id_no'), 'school_year' => $year, 'semester' => 'first', 'subject_code' => $code, 'subject' => $title, 'grade' => $grade,
        ]);

        $old($this->enroll('OldFail', $all), 'GE-1', 'Ethics', '5.0');
        $old($this->enroll('Shifted', $all), 'BA1', 'Basic Accounting', '5.0');
        // Passed later under another code, and with a typo in the title.
        $later = $this->enroll('OtherCode', $all);
        $old($later, 'IT-90', 'Programming 1', '0');
        $old($later, 'IT101', 'Programing 1', '2.0', '2024-2025');
        // Passing Programming 2 is not passing Programming 1.
        $number = $this->enroll('OtherNumber', $all);
        $old($number, 'IT101', 'Programming 1', '5.0');

        $this->assertSame(['OldFail' => 'failed', 'OtherCode' => 'regular', 'OtherNumber' => 'failed', 'Shifted' => 'regular'], $this->names($this->lists()));

        // A grade that was marked as not counting, by hand.
        $id = DB::table('student_grades')->where('subject_code', 'GE-1')->value('id');
        DB::table('student_grade_matches')->insert([
            'student_id' => DB::table('user_information')->where('last_name', 'OldFail')->value('user_id'), 'course_id' => self::BSIT, 'source_type' => 'old', 'source_id' => $id, 'status' => 'approved',
        ]);
        $this->assertSame('regular', $this->names($this->lists())['OldFail']);
    }

    public function test_only_your_own_department_and_only_these_roles(): void
    {
        $this->enroll('Mine', ['IT102 Programming 2' => [2.0, 2.0]]);

        $this->actingAs($this->staff('evaluator'));
        $this->lists()->assertOk()->assertJsonCount(1, 'students');
        foreach (['program_head', 'evaluator'] as $role) {
            $this->actingAs($this->staff($role, 2));
            $this->lists()->assertOk()->assertJsonCount(0, 'students');
        }
        foreach (['student', 'faculty', 'registrar', 'gened_coordinator', 'nstp_director'] as $role) {
            $this->actingAs($this->staff($role));
            $this->assertContains($this->lists()->assertDontSee('Mine')->status(), [403, 404], $role);
        }
    }

    private function lists(int $semester = self::NOW): TestResponse
    {
        return $this->getJson(route('enrollment.regular-students.students', $semester));
    }

    /** last name => list, by last name */
    private function names(TestResponse $response): array
    {
        return collect($response->json('students'))->pluck('list', 'last_name')->sortKeys()->all();
    }

    private function of(string $lastName, TestResponse $response): array
    {
        return collect($response->json('students'))->firstWhere('last_name', $lastName);
    }

    /** Enrolls someone new in BSIT-1A of the shown semester, with a midterm and a final grade for each subject. */
    private function enroll(string $lastName, array $own, array $outside = []): int
    {
        $student = $this->person('student', $lastName)->id;
        $grades = collect($own)->keyBy(fn ($grades, $subject) => "2A {$subject}")->merge($outside);
        $this->take($student, self::NOW, $grades->all());

        return $student;
    }

    private function earlier(int $student, string $subject, array $grades): void
    {
        $this->take($student, self::BEFORE, ["1A {$subject}" => $grades]);
    }

    private function take(int $student, int $semester, array $subjects): void
    {
        $section = DB::table('year_section')->where('school_year_id', $semester)->where('section', 'A')->value('id');
        $enrolled = DB::table('enrolled_students')->insertGetId(['student_id' => $student, 'year_section_id' => $section]);

        foreach ($subjects as $subject => [$midterm, $final]) {
            DB::table('student_subjects')->insert(['enrolled_students_id' => $enrolled, 'year_section_subjects_id' => $this->classes[$subject], 'midterm_grade' => $midterm, 'final_grade' => $final]);
        }
    }

    private function subject(string $name): int
    {
        [$code, $title] = explode(' ', $name, 2);

        return DB::table('subjects')->where('subject_code', $code)->value('id')
            ?? DB::table('subjects')->insertGetId(['subject_code' => $code, 'descriptive_title' => $title, 'credit_units' => 3]);
    }

    private function addClass(int $sectionId, string $subject, string $code): int
    {
        return DB::table('year_section_subjects')->insertGetId([
            'year_section_id' => $sectionId, 'subject_id' => $this->subject($subject), 'class_code' => $code, 'day' => 'TBA', 'start_time' => 'TBA', 'end_time' => 'TBA',
        ]);
    }

    private function staff(string $role, int $departmentId = 1): User
    {
        $person = $this->person($role, 'Staff');
        DB::table('faculty')->insert(['faculty_id' => $person->id, 'department_id' => $departmentId]);

        return $person;
    }

    private function person(string $role, string $lastName): User
    {
        $id = DB::table('users')->insertGetId(['user_id_no' => uniqid('FAKE-'), 'user_role' => $role, 'password' => 'not-a-real-password']);
        DB::table('user_information')->insert(['user_id' => $id, 'first_name' => 'Some', 'last_name' => $lastName]);

        return User::findOrFail($id);
    }

    private function addMissingTables(): void
    {
        Schema::create('year_level', function (Blueprint $table) {
            $table->id();
            $table->string('year_level_name');
        });
        Schema::table('subjects', fn (Blueprint $table) => $table->integer('credit_units')->nullable());
        Schema::table('year_section_subjects', fn (Blueprint $table) => $table->string('class_code')->nullable());
        Schema::table('student_subjects', function (Blueprint $table) {
            foreach (['midterm_grade', 'final_grade', 'final_rating'] as $column) {
                $table->decimal($column, 3, 1)->nullable();
            }
        });
        Schema::create('grade_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subjects_id');
            $table->string('midterm_status')->nullable();
            $table->string('final_status')->nullable();
        });
        Schema::create('student_grades', function (Blueprint $table) {
            $table->id();
            foreach (['id_no', 'school_year', 'semester', 'subject_code', 'subject', 'grade'] as $column) {
                $table->string($column)->nullable();
            }
            $table->integer('units')->nullable();
        });
        Schema::create('fes_student_grades', function (Blueprint $table) {
            $table->id();
            foreach (['id_no', 'school_year', 'semester', 'subject_code', 'subject', 'midterm', 'final', 'finalGrade'] as $column) {
                $table->string($column)->nullable();
            }
        });
        Schema::create('curriculum', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id');
        });
        Schema::create('curriculum_term', function (Blueprint $table) {
            $table->id();
            $table->foreignId('curriculum_id');
        });
        Schema::create('curriculum_term_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('curriculum_term_id');
            $table->foreignId('subject_id');
        });
        Schema::create('student_grade_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id');
            $table->foreignId('course_id');
            $table->string('source_type');
            $table->unsignedBigInteger('source_id');
            $table->foreignId('subject_id')->nullable();
            $table->string('status');
        });
        (require database_path('migrations/2026_07_01_232629_create_academic_records_table.php'))->up();
        (require database_path('migrations/2026_07_01_232715_create_academic_record_subjects_table.php'))->up();
    }
}
