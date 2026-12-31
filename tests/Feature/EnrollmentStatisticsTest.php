<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** The numbers behind the Enrollment Statistics page. */
class EnrollmentStatisticsTest extends TestCase
{
    use UsesAppDatabase;

    // The semesters of these tests, by their id.
    private const LAST_FIRST = 1;
    private const LAST_SECOND = 2;
    private const LAST_SUMMER = 3;
    private const FIRST = 4;
    private const SECOND = 5;

    private const FRESHMAN = 1;
    private const OLD = 3;

    private int $students = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->withoutMiddleware(EnsurePasswordChanged::class);
        Schema::table('school_years', function (Blueprint $table) {
            $table->date('start_date');
            $table->date('end_date');
        });
        Schema::table('year_section', fn (Blueprint $table) => $table->integer('max_students')->default(40));
        Schema::table('user_information', fn (Blueprint $table) => $table->string('gender')->nullable());
        Schema::table('enrolled_students', function (Blueprint $table) {
            $table->foreignId('student_type_id');
            $table->date('date_enrolled');
        });

        DB::table('semesters')->insert([
            ['id' => 1, 'semester_name' => 'First'], ['id' => 2, 'semester_name' => 'Second'], ['id' => 3, 'semester_name' => 'Summer'],
        ]);
        foreach ([
            self::LAST_FIRST => [2025, 1, '2025-07-01', '2025-08-15'],
            self::LAST_SECOND => [2025, 2, '2026-01-05', '2026-02-15'],
            self::LAST_SUMMER => [2025, 3, '2026-06-01', '2026-06-10'],
            self::FIRST => [2026, 1, '2026-07-01', '2026-08-15'],
            self::SECOND => [2026, 2, '2027-01-05', '2027-02-15'],
        ] as $id => [$startYear, $semester, $starts, $ends]) {
            DB::table('school_years')->insert([
                'id' => $id, 'semester_id' => $semester, 'start_year' => $startYear, 'end_year' => $startYear + 1,
                'start_date' => $starts, 'end_date' => $ends, 'is_current' => $id === self::FIRST,
            ]);
        }
        foreach ([1 => 'CIT', 2 => 'CBA'] as $id => $department) {
            DB::table('department')->insert(['id' => $id, 'department_name' => $department, 'department_name_abbreviation' => $department]);
        }
        foreach ([1 => [2, 'BSBA'], 2 => [1, 'BSIT'], 3 => [2, 'BSA']] as $id => [$department, $program]) {
            DB::table('course')->insert(['id' => $id, 'department_id' => $department, 'course_name' => "Bachelor {$program}", 'course_name_abbreviation' => $program]);
        }

        $this->travelTo('2026-07-20 09:00:00');
        $this->actingAs($this->person('registrar'));
    }

    public function test_it_counts_the_sections_and_people_of_each_program(): void
    {
        $a = $this->section(self::FIRST, 'BSIT', 1, 'A', 2);
        $this->section(self::FIRST, 'BSIT', 2, 'B', 30);
        $marketing = $this->section(self::FIRST, 'BSBA', 1, 'A', 40);
        $this->enroll($a, self::FRESHMAN, 'Male', '2026-07-02');
        $this->enroll($a, self::FRESHMAN, 'Female', '2026-07-01');
        $this->enroll($marketing, self::OLD, 'Female', '2026-07-02');
        $this->enroll($marketing, self::OLD, 'Female', '2026-07-02');
        // Of another semester, so not counted.
        $this->enroll($this->section(self::LAST_SUMMER, 'BSIT', 1), self::OLD, 'Male', '2026-06-01');

        $statistics = $this->statistics(self::FIRST);

        $this->assertFalse($statistics['closed']);
        $this->assertSame('2026-07-20', $statistics['today']);
        $this->assertSame('2026-07-01', $statistics['first_day']);
        // By department; the program without sections or students is left out.
        $this->assertSame(['CIT BSIT', 'CBA BSBA'], array_map(fn ($program) => "{$program['department']} {$program['abbreviation']}", $statistics['programs']));

        [$it, $business] = $statistics['programs'];
        $this->assertSame('Bachelor BSIT', $it['name']);
        $this->assertSame([
            ['year' => 1, 'name' => 'A', 'places' => 2, 'students' => 2],
            ['year' => 2, 'name' => 'B', 'places' => 30, 'students' => 0],
        ], $it['sections']);
        $this->assertEqualsCanonicalizing([
            ['year' => 1, 'gender' => 'Male', 'type' => self::FRESHMAN, 'students' => 1],
            ['year' => 1, 'gender' => 'Female', 'type' => self::FRESHMAN, 'students' => 1],
        ], $it['people']);
        $this->assertSame([['date' => '2026-07-01', 'students' => 1], ['date' => '2026-07-02', 'students' => 1]], $it['days']);
        $this->assertSame([['year' => 1, 'gender' => 'Female', 'type' => self::OLD, 'students' => 2]], $business['people']);
        $this->assertSame([['date' => '2026-07-02', 'students' => 2]], $business['days']);
    }

    public function test_it_compares_with_the_same_semester_of_last_year(): void
    {
        $this->enroll($this->section(self::FIRST, 'BSIT', 1), self::FRESHMAN, 'Male', '2026-07-01');
        $lastYear = $this->section(self::LAST_FIRST, 'BSIT', 1);
        $this->enroll($lastYear, self::FRESHMAN, 'Male', '2025-07-08');
        $this->enroll($lastYear, self::FRESHMAN, 'Male', '2025-07-08');
        // Not offered this year, but it still belongs in the comparison.
        $this->enroll($this->section(self::LAST_FIRST, 'BSA', 1), self::FRESHMAN, 'Male', '2025-07-07');

        $statistics = $this->statistics(self::FIRST);

        $this->assertSame('2025-07-07', $statistics['last_year_first_day']);
        $this->assertSame([
            'BSIT' => [['date' => '2025-07-08', 'students' => 2]],
            'BSA' => [['date' => '2025-07-07', 'students' => 1]],
        ], array_column($statistics['programs'], 'last_year_days', 'abbreviation'));

        // The first year of the SIS has nothing before it.
        $this->assertNull($this->statistics(self::LAST_FIRST)['last_year_first_day']);
    }

    public function test_it_counts_who_came_back_from_last_semester(): void
    {
        [$first, $second, $fourth] = array_map(fn ($year) => $this->section(self::LAST_SECOND, 'BSIT', $year), [1, 2, 4]);
        $stays = $this->enroll($first, self::OLD, 'Male', '2026-01-05');
        $shifts = $this->enroll($second, self::OLD, 'Male', '2026-01-05');
        $this->enroll($second, self::OLD, 'Male', '2026-01-05'); // does not come back
        $graduates = $this->enroll($fourth, self::OLD, 'Male', '2026-01-05');

        $this->enroll($this->section(self::FIRST, 'BSIT', 2), self::OLD, 'Male', '2026-07-01', $stays);
        $this->enroll($this->section(self::FIRST, 'BSBA', 2), self::OLD, 'Male', '2026-07-01', $shifts);
        $this->enroll($this->section(self::FIRST, 'BSIT', 4), self::OLD, 'Male', '2026-07-01', $graduates);

        $returning = fn (int $semester) => array_column($this->statistics($semester)['programs'], 'returning', 'abbreviation');

        // The First Semester follows last year's Second, whatever Summer there was in between. The
        // one who shifted counts for their old program, and 4th years are never expected.
        $this->enroll($this->section(self::LAST_SUMMER, 'BSIT', 3), self::OLD, 'Male', '2026-06-01');
        $this->assertSame(['BSIT' => ['expected' => 3, 'back' => 2], 'BSBA' => null], $returning(self::FIRST));

        // The Second follows the First of the same year, and a Summer follows none.
        $this->assertSame(['BSIT' => ['expected' => 1, 'back' => 0], 'BSBA' => ['expected' => 1, 'back' => 0]], $returning(self::SECOND));
        $this->assertSame(['BSIT' => null], $returning(self::LAST_SUMMER));
    }

    public function test_it_names_the_ones_who_did_not_come_back(): void
    {
        $it = $this->section(self::LAST_SECOND, 'BSIT', 1, 'B');
        $second = $this->section(self::LAST_SECOND, 'BSIT', 2, 'A');
        $business = $this->section(self::LAST_SECOND, 'BSBA', 1, 'A');
        $people = [
            'Santos' => $this->enroll($second, self::OLD, 'Female', '2026-01-05'),
            'Reyes' => $this->enroll($it, self::OLD, 'Male', '2026-01-05'),
            'Dela Cruz' => $this->enroll($it, self::OLD, 'Male', '2026-01-05'),
            'Garcia' => $this->enroll($business, self::OLD, 'Male', '2026-01-05'),
            'Stays' => $this->enroll($it, self::OLD, 'Male', '2026-01-05'),
            'Shifts' => $this->enroll($it, self::OLD, 'Male', '2026-01-05'),
            'Graduates' => $this->enroll($this->section(self::LAST_SECOND, 'BSIT', 4), self::OLD, 'Male', '2026-01-05'),
        ];
        foreach ($people as $lastName => $id) {
            DB::table('users')->insert(['id' => $id, 'user_id_no' => "TEST-{$id}", 'user_role' => 'student', 'password' => 'not-a-real-password']);
            DB::table('user_information')->where('user_id', $id)->update(['first_name' => 'Juan', 'middle_name' => 'D', 'last_name' => $lastName]);
        }
        $this->enroll($this->section(self::FIRST, 'BSIT', 2), self::OLD, 'Male', '2026-07-01', $people['Stays']);
        $this->enroll($this->section(self::FIRST, 'BSBA', 2), self::OLD, 'Male', '2026-07-01', $people['Shifts']);

        // By program, year level and last name.
        $list = $this->notBack(self::FIRST);
        $this->assertSame(['Dela Cruz', 'Reyes', 'Santos', 'Garcia'], array_column($list, 'last_name'));
        // Nothing else about them, such as a contact number.
        $this->assertSame([
            'id' => $people['Dela Cruz'], 'user_id_no' => "TEST-{$people['Dela Cruz']}",
            'last_name' => 'Dela Cruz', 'first_name' => 'Juan', 'middle_name' => 'D',
            'program' => 2, 'year' => 1, 'section' => 'B',
        ], $list[0]);

        // As many names as the number on the page.
        $returning = array_filter(array_column($this->statistics(self::FIRST)['programs'], 'returning'));
        $this->assertCount(array_sum(array_column($returning, 'expected')) - array_sum(array_column($returning, 'back')), $list);

        // A Summer follows no semester, and the first year of the SIS has nothing before it.
        $this->assertSame([], $this->notBack(self::LAST_SUMMER));
        $this->assertSame([], $this->notBack(self::LAST_FIRST));

        foreach (['program_head', 'evaluator'] as $role) {
            $this->actingAs($this->person($role, 2));
            $this->assertSame(['Garcia'], array_column($this->notBack(self::FIRST), 'last_name'), $role);
            $this->actingAs($this->person($role));
            $this->assertSame([], $this->notBack(self::FIRST), $role);
        }
        foreach (['faculty', 'student', 'nstp_director'] as $role) {
            $this->actingAs($this->person($role, 1));
            $this->postJson('/api/enrollment-statistics/not-back', ['schoolYearId' => self::FIRST])->assertNotFound();
        }
    }

    public function test_program_heads_and_evaluators_only_get_their_own_department(): void
    {
        foreach (['BSIT', 'BSBA', 'BSA'] as $program) {
            $this->enroll($this->section(self::FIRST, $program, 1), self::FRESHMAN, 'Male', $program === 'BSIT' ? '2026-07-01' : '2026-07-03');
        }
        $programs = fn () => array_column($this->statistics(self::FIRST)['programs'], 'abbreviation');

        $this->assertSame(['BSIT', 'BSA', 'BSBA'], $programs());

        foreach (['program_head', 'evaluator'] as $role) {
            $this->actingAs($this->person($role, 2));
            $this->assertSame(['BSA', 'BSBA'], $programs(), $role);
            // The weeks are counted from the school's first day, not the department's.
            $this->assertSame('2026-07-01', $this->statistics(self::FIRST)['first_day'], $role);

            // Someone without a department gets no programs, not all of them.
            $this->actingAs($this->person($role));
            $this->assertSame([], $programs(), $role);
        }

        $this->actingAs($this->person('faculty', 1));
        $this->postJson('/api/get-enrollment-statistics', ['schoolYearId' => self::FIRST])->assertNotFound();
    }

    public function test_an_empty_or_unknown_semester(): void
    {
        $this->assertSame(
            ['closed' => false, 'today' => '2026-07-20', 'first_day' => null, 'last_year_first_day' => null, 'programs' => []],
            $this->statistics(self::SECOND)
        );
        $this->assertTrue($this->statistics(self::LAST_SECOND)['closed']);

        foreach (['/api/get-enrollment-statistics', '/api/enrollment-statistics/not-back'] as $address) {
            $this->postJson($address, ['schoolYearId' => 99])->assertNotFound();
            foreach ([null, 'First', [1]] as $wrong) {
                $this->postJson($address, ['schoolYearId' => $wrong])->assertUnprocessable();
            }
        }
    }

    private function statistics(int $semester): array
    {
        return $this->postJson('/api/get-enrollment-statistics', ['schoolYearId' => $semester])->assertOk()->json();
    }

    private function notBack(int $semester): array
    {
        return $this->postJson('/api/enrollment-statistics/not-back', ['schoolYearId' => $semester])->assertOk()->json();
    }

    private function section(int $semester, string $program, int $year, string $name = 'A', int $places = 40): int
    {
        return DB::table('year_section')->insertGetId([
            'school_year_id' => $semester, 'course_id' => DB::table('course')->where('course_name_abbreviation', $program)->value('id'),
            'year_level_id' => $year, 'section' => $name, 'max_students' => $places,
        ]);
    }

    /** Enrolls a new student, or the given one again. */
    private function enroll(int $section, int $type, string $gender, string $date, ?int $student = null): int
    {
        if (! $student) {
            $student = 1000 + ++$this->students;
            DB::table('user_information')->insert(['user_id' => $student, 'gender' => $gender]);
        }
        DB::table('enrolled_students')->insert([
            'student_id' => $student, 'year_section_id' => $section, 'student_type_id' => $type, 'date_enrolled' => $date,
        ]);

        return $student;
    }

    private function person(string $role, ?int $departmentId = null): User
    {
        $id = DB::table('users')->insertGetId(['user_id_no' => uniqid($role), 'user_role' => $role, 'password' => 'not-a-real-password']);
        DB::table('faculty')->insert(['faculty_id' => $id, 'department_id' => $departmentId]);

        return User::findOrFail($id);
    }
}
