<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/**
 * The Regular Students page: who is regular, who has a failed or dropped subject, and the others.
 * And Subjects to Take Again: what those need, and whether a semester has a class for them, also
 * for one student on their own subjects page and while enrolling them.
 */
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
        $this->assertSame([['title' => 'Programming 2', 'status' => 'failed', 'term' => null, 'again' => false]], $this->open('Failed', $response));
        $this->assertSame('dropped', $this->of('Dropped', $response)['open'][0]['status']);
        $this->assertSame(['Programming 2'], $this->of('Midterm', $response)['failing_midterm']);
        $this->assertSame([['title' => 'Ethics', 'status' => 'failed', 'term' => '1st sem 2026–2027', 'again' => false]], $this->open('Before', $response));
        $this->assertSame([['title' => 'Programming 1', 'status' => 'dropped', 'term' => '1st sem 2026–2027', 'again' => true]], $this->open('Again', $response));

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

    public function test_subjects_to_take_again_are_listed_with_the_classes_of_the_next_semester(): void
    {
        $good = ['IT102 Programming 2' => [2.0, 2.0], 'GE2 Art Appreciation' => [2.0, 2.0]];
        foreach (['One', 'Two', 'Three'] as $name) {
            $this->earlier($this->person('student', $name)->id, 'IT101 Programming 1', [5.0, 5.0]);
        }
        $this->earlier($this->person('student', 'Ethic')->id, 'GE1 Ethics', [0, 0]);
        // Failed it too, but already has a class of it, or passed.
        $this->earlier($this->enroll('Placed', $good, ['2B IT101 Programming 1' => [null, null]]), 'IT101 Programming 1', [5.0, 5.0]);
        $this->earlier($this->person('student', 'Passed')->id, 'IT101 Programming 1', [1.0, 1.0]);

        $response = $this->retakes()->assertOk()
            ->assertJsonPath('from', ['start_year' => 2026, 'end_year' => 2027, 'semester_name' => 'First'])
            ->assertJsonPath('sections', ['all' => 2, 'without_classes' => 0])
            ->assertJsonCount(2, 'subjects');

        [$programming, $ethics] = $response->json('subjects');
        // BSIT-1B has 2 places and one is taken.
        $this->assertSame(['Programming 1', 'few', 1, 0], [$programming['title'], $programming['status'], $programming['places'], $programming['retaking']]);
        $this->assertSame([['code' => 'BSIT-1B', 'places' => 1, 'meets' => []]], array_map(fn ($class) => Arr::except($class, 'id'), $programming['classes']));
        $this->assertEqualsCanonicalizing(['One', 'Two', 'Three'], array_column($programming['students'], 'last_name'));
        $this->assertSame(['failed', '1st sem 2026–2027', 'BSIT-1A'], [$programming['students'][0]['status'], $programming['students'][0]['term'], $programming['students'][0]['section']]);
        $this->assertSame(['Ethics', 'none', [2], 'dropped'], [$ethics['title'], $ethics['status'], $ethics['usual'], $ethics['students'][0]['status']]);

        // More places, a schedule, and a subject that the program has in the other semester.
        DB::table('year_section')->update(['max_students' => 4]);
        DB::table('year_section_subjects')->where('id', $this->classes['2B IT101 Programming 1'])->update(['day' => 'Mon,Wed', 'start_time' => '08:00', 'end_time' => '09:30']);
        DB::table('curriculum_term')->update(['semester_id' => 1]);
        [$programming, $ethics] = $this->retakes()->json('subjects');
        $this->assertSame(['has', 3, [['days' => [1, 3], 'start' => '08:00', 'end' => '09:30']]], [$programming['status'], $programming['places'], $programming['classes'][0]['meets']]);
        $this->assertSame(['later', [1]], [$ethics['status'], $ethics['usual']]);

        $this->assertNull($this->retakes(self::BEFORE)->assertOk()->assertJsonCount(0, 'subjects')->json('from'));
    }

    public function test_a_summer_between_two_semesters_counts(): void
    {
        DB::table('semesters')->insert(['semester_name' => 'Summer']);
        DB::table('school_years')->insert([['semester_id' => 3, 'start_year' => 2026, 'end_year' => 2027], ['semester_id' => 1, 'start_year' => 2027, 'end_year' => 2028]]);
        $sectionId = DB::table('year_section')->insertGetId(['school_year_id' => 3, 'course_id' => self::BSIT, 'year_level_id' => 1, 'section' => 'A']);
        foreach (['IT102 Programming 2', 'GE1 Ethics'] as $subject) {
            $this->classes["3A {$subject}"] = $this->addClass($sectionId, $subject, 'BSIT-1A');
        }
        $failed = ['IT102 Programming 2' => [5.0, 5.0], 'GE2 Art Appreciation' => [2.0, 2.0]];

        $this->take($this->enroll('PassedInSummer', $failed), 3, ['3A IT102 Programming 2' => [2.0, 2.0]]);
        $this->take($this->enroll('FailedInSummer', ['IT102 Programming 2' => [2.0, 2.0]]), 3, ['3A GE1 Ethics' => [5.0, 5.0]]);
        $this->enroll('NoSummer', [...$failed, 'GE2 Art Appreciation' => [0, null]]);

        $subjects = collect($this->retakes(4)->assertOk()->assertJsonPath('from.semester_name', 'Second')->json('subjects'));

        $this->assertSame(['Art Appreciation' => ['NoSummer'], 'Ethics' => ['FailedInSummer'], 'Programming 2' => ['NoSummer']],
            $subjects->mapWithKeys(fn (array $subject) => [$subject['title'] => array_column($subject['students'], 'last_name')])->sortKeys()->all());
        $this->assertSame('Summer 2026–2027', $subjects->firstWhere('title', 'Ethics')['students'][0]['term']);
        $this->assertSame('2nd sem 2026–2027', $subjects->firstWhere('title', 'Programming 2')['students'][0]['term']);
    }

    public function test_subjects_to_take_again_are_only_of_your_own_department(): void
    {
        $this->earlier($this->person('student', 'Mine')->id, 'GE1 Ethics', [5.0, 5.0]);

        $this->actingAs($this->staff('evaluator'));
        $this->retakes()->assertOk()->assertJsonCount(1, 'subjects');
        $this->actingAs($this->staff('program_head', 2));
        $this->retakes()->assertOk()->assertJsonCount(0, 'subjects')->assertJsonPath('sections.all', 0);
        foreach (['student', 'faculty', 'registrar', 'gened_coordinator', 'nstp_director'] as $role) {
            $this->actingAs($this->staff($role));
            $this->assertContains($this->retakes()->assertDontSee('Mine')->status(), [403, 404], $role);
        }
    }

    public function test_one_student_sees_what_they_need_with_the_classes_of_the_semester(): void
    {
        $good = ['IT102 Programming 2' => [null, null], 'GE2 Art Appreciation' => [null, null]];
        $student = $this->enroll('Needs', $good);
        $this->take($student, self::BEFORE, ['1A IT101 Programming 1' => [5.0, 5.0], '1A GE1 Ethics' => [0, null]]);
        $fine = $this->enroll('Fine', $good);
        $this->earlier($fine, 'IT101 Programming 1', [2.0, 2.0]);
        DB::table('curriculum_term')->update(['semester_id' => 1]);

        $needs = $this->needs($student)->assertOk()->assertJsonCount(2)->json();

        $this->assertSame(['title' => 'Programming 1', 'status' => 'failed', 'term' => '1st sem 2026–2027', 'again' => false, 'usual' => [1]], Arr::except($needs[0], 'classes'));
        // With what the page needs to add it.
        $this->assertSame(
            ['id' => $this->classes['2B IT101 Programming 1'], 'class_code' => 'BSIT-1B', 'subject_code' => 'IT101', 'descriptive_title' => 'Programming 1', 'day' => 'TBA', 'start_time' => 'TBA', 'end_time' => 'TBA', 'credit_units' => 3, 'max_students' => 2, 'program' => 'BSIT', 'student_count' => 0, 'secondary_schedule' => null],
            $needs[0]['classes'][0],
        );
        $this->assertSame(['Ethics', 'dropped', []], [$needs[1]['title'], $needs[1]['status'], $needs[1]['classes']]);
        $this->needs($fine)->assertOk()->assertExactJson([]);
        // Nothing came before the first semester.
        $this->needs($student, self::BEFORE)->assertOk()->assertExactJson([]);
    }

    public function test_they_are_also_shown_before_the_student_is_enrolled(): void
    {
        $student = $this->person('student', 'NotYet')->id;
        $this->earlier($student, 'IT101 Programming 1', [5.0, 5.0]);
        $section = DB::table('year_section')->where('school_year_id', self::NOW)->where('section', 'A')->value('id');

        $this->needs($student)->assertUnprocessable();
        $this->needs($student, section: $section)->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.title', 'Programming 1')->assertJsonPath('0.classes.0.class_code', 'BSIT-1B');

        // Another program that doesn't have the subject.
        $course = DB::table('course')->insertGetId(['department_id' => 1, 'course_name' => 'CS', 'course_name_abbreviation' => 'BSCS']);
        $curriculum = DB::table('curriculum')->insertGetId(['course_id' => $course]);
        $term = DB::table('curriculum_term')->insertGetId(['curriculum_id' => $curriculum]);
        DB::table('curriculum_term_subjects')->insert(['curriculum_term_id' => $term, 'subject_id' => $this->subject('GE1 Ethics')]);
        $other = DB::table('year_section')->insertGetId(['school_year_id' => self::NOW, 'course_id' => $course, 'year_level_id' => 1, 'section' => 'A']);
        $this->needs($student, section: $other)->assertOk()->assertExactJson([]);

        $this->actingAs($this->staff('evaluator', 2));
        $this->needs($student, section: $section)->assertForbidden();
    }

    public function test_one_that_was_taken_again_waits_for_its_grade(): void
    {
        DB::table('school_years')->insert(['semester_id' => 1, 'start_year' => 2027, 'end_year' => 2028]);
        DB::table('year_section')->insert(['school_year_id' => 3, 'course_id' => self::BSIT, 'year_level_id' => 2, 'section' => 'A']);
        $student = $this->enroll('Waits', ['IT102 Programming 2' => [2.0, 2.0]], ['2B IT101 Programming 1' => [3.0, 5.0]]);
        $this->earlier($student, 'IT101 Programming 1', [5.0, 5.0]);
        $this->take($student, 3, []);
        // The instructor is still typing it, so it doesn't count yet.
        DB::table('grade_submissions')->insert(['year_section_subjects_id' => $this->classes['2B IT101 Programming 1'], 'midterm_status' => 'deployed', 'final_status' => 'draft']);

        $this->needs($student, 3)->assertOk()->assertJsonCount(1)->assertJsonPath('0.again', true)->assertJsonPath('0.term', '1st sem 2026–2027');

        DB::table('grade_submissions')->update(['final_status' => 'submitted']);
        $this->needs($student, 3)->assertOk()->assertJsonPath('0.again', false)->assertJsonPath('0.term', '2nd sem 2026–2027');
    }

    public function test_the_needs_of_a_student_are_only_for_those_who_can_open_their_subjects(): void
    {
        $student = $this->enroll('Private', ['IT102 Programming 2' => [null, null]]);

        foreach (['evaluator', 'registrar'] as $role) {
            $this->actingAs($this->staff($role));
            $this->needs($student)->assertOk();
        }
        foreach (['program_head', 'evaluator'] as $role) {
            $this->actingAs($this->staff($role, 2));
            $this->needs($student)->assertForbidden();
        }
        $this->actingAs(User::findOrFail($student));
        $this->assertContains($this->needs($student)->status(), [403, 404]);
    }

    private function needs(int $student, int $semester = self::NOW, ?int $section = null): TestResponse
    {
        return $this->postJson(route('enrollment.student-retakes'), [
            'student_id_no' => DB::table('users')->where('id', $student)->value('user_id_no'), ...($section ? ['year_section_id' => $section] : ['school_year_id' => $semester]),
        ]);
    }

    private function retakes(int $semester = self::NOW): TestResponse
    {
        return $this->getJson(route('enrollment.subjects-to-retake.subjects', $semester));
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

    /** Their failed and dropped subjects, as the page shows them. */
    private function open(string $lastName, TestResponse $response): array
    {
        return array_map(fn (array $subject) => Arr::only($subject, ['title', 'status', 'term', 'again']), $this->of($lastName, $response)['open']);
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
        Schema::table('year_section', fn (Blueprint $table) => $table->integer('max_students')->default(2));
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
            $table->foreignId('semester_id')->default(2);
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
