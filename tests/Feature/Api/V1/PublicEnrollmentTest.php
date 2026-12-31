<?php

namespace Tests\Feature\Api\V1;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** The enrollment totals that the school website asks for. */
class PublicEnrollmentTest extends TestCase
{
    use UsesAppDatabase;

    private const ADDRESS = '/api/v1/public/enrollment';

    // The semesters of these tests, by their id.
    private const SUMMER = 1;
    private const FIRST = 2;
    private const SECOND = 3;

    // The programs, by their id.
    private const BSIT = 1;
    private const FINANCE = 2;
    private const FINANCE_OFF_SEMESTER = 3;
    private const PROFESSIONAL = 4;

    private int $students = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        Schema::table('school_years', function (Blueprint $table) {
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('allow_enrollment')->default(true);
        });
        Schema::table('course', fn (Blueprint $table) => $table->string('major')->nullable());
        Schema::create('year_level', function (Blueprint $table) {
            $table->id();
            $table->string('year_level_name');
        });

        DB::table('semesters')->insert([
            ['id' => 1, 'semester_name' => 'First'], ['id' => 2, 'semester_name' => 'Second'], ['id' => 3, 'semester_name' => 'Summer'],
        ]);
        foreach (['First Year', 'Second Year', 'Third Year', 'Fourth Year'] as $name) {
            DB::table('year_level')->insert(['year_level_name' => $name]);
        }
        DB::table('department')->insert([
            ['id' => 1, 'department_name' => 'College of Information Technology', 'department_name_abbreviation' => 'CIT'],
            ['id' => 2, 'department_name' => 'College of Business Administration', 'department_name_abbreviation' => 'CBA'],
        ]);
        foreach ([
            self::BSIT => [1, 'BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY', 'BSIT', null],
            self::FINANCE => [2, 'BACHELOR OF SCIENCE IN BUSINESS ADMINISTRATION', 'BSBA-FM', 'FINANCIAL MANAGEMENT'],
            self::FINANCE_OFF_SEMESTER => [2, 'BACHELOR OF SCIENCE IN BUSINESS ADMINISTRATION', 'BSBA-FM (OS)', 'FINANCIAL MANAGEMENT (OS)'],
            self::PROFESSIONAL => [null, 'Professional Education', 'PROF-ED', null],
        ] as $id => [$department, $name, $code, $major]) {
            DB::table('course')->insert([
                'id' => $id, 'department_id' => $department, 'course_name' => $name, 'course_name_abbreviation' => $code, 'major' => $major,
            ]);
        }

        $this->travelTo('2026-07-20 09:00:00');
        $this->semester(self::SUMMER, 3, 2025, '2026-06-01', '2026-06-10');
        $this->semester(self::FIRST, 1, 2026, '2026-07-01', '2026-08-15', current: true);
    }

    public function test_it_gives_the_totals_of_the_semester_and_nothing_else(): void
    {
        $this->enroll(3, self::BSIT, 1);
        $this->enroll(2, self::BSIT, 2);
        $this->enroll(4, self::FINANCE, 1);
        $this->enroll(2, self::FINANCE_OFF_SEMESTER, 4);
        // A section without students, a program without a department, and another semester.
        $this->enroll(0, self::BSIT, 3);
        $this->enroll(1, self::PROFESSIONAL, 1);
        $this->enroll(9, self::BSIT, 1, self::SUMMER);

        // A new field fails this test on purpose: everyone can read it, so think twice.
        $this->getJson(self::ADDRESS)->assertOk()->assertExactJson([
            'semester' => 'First Semester 2026–2027',
            'status' => 'open',
            'starts' => '2026-07-01',
            'ends' => '2026-08-15',
            'students' => 12,
            'departments' => [
                ['code' => 'CBA', 'name' => 'College of Business Administration', 'students' => 6],
                ['code' => 'CIT', 'name' => 'College of Information Technology', 'students' => 5],
            ],
            'programs' => [
                ['code' => 'BSBA-FM', 'name' => 'Bachelor of Science in Business Administration', 'major' => 'Financial Management', 'department' => 'CBA', 'students' => 6],
                ['code' => 'BSIT', 'name' => 'Bachelor of Science in Information Technology', 'major' => null, 'department' => 'CIT', 'students' => 5],
                ['code' => 'PROF-ED', 'name' => 'Professional Education', 'major' => null, 'department' => null, 'students' => 1],
            ],
            'year_levels' => [
                ['name' => 'First Year', 'students' => 8],
                ['name' => 'Second Year', 'students' => 2],
                ['name' => 'Fourth Year', 'students' => 2],
            ],
            'counted_at' => '2026-07-20T09:00:00+08:00',
        ]);
    }

    public function test_any_website_can_read_it_without_signing_in(): void
    {
        $response = $this->get(self::ADDRESS, ['Origin' => 'https://school.example'])->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeader('Access-Control-Allow-Origin', '*');

        // Browsers keep it for a minute, so going back and forth on the website doesn't ask again.
        $this->assertSame('max-age=60, public', $response->headers->get('Cache-Control'));
        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_the_students_are_counted_once_in_ten_minutes(): void
    {
        $this->enroll(2, self::BSIT, 1);
        $this->assertStudents(2, '09:00');
        $this->enroll(1, self::BSIT, 1);

        DB::enableQueryLog();
        $this->travel(9)->minutes();
        $this->assertStudents(2, '09:00');
        $this->assertSame([], DB::getQueryLog());

        $this->travel(2)->minutes();
        $this->assertStudents(3, '09:11');
    }

    public function test_it_shows_the_semester_open_for_enrollment_or_else_the_current_one(): void
    {
        $this->semester(self::SECOND, 2, 2026, '2026-12-01', '2027-01-15');

        foreach ([
            // The first semester, while its enrollment is on and after it.
            '2026-06-30' => ['First Semester 2026–2027', 'scheduled'],
            '2026-07-01' => ['First Semester 2026–2027', 'open'],
            '2026-08-15' => ['First Semester 2026–2027', 'open'],
            '2026-08-16' => ['First Semester 2026–2027', 'closed'],
            // Not before it opens: the website would show 0 students until then.
            '2026-11-30' => ['First Semester 2026–2027', 'closed'],
            '2026-12-01' => ['Second Semester 2026–2027', 'open'],
        ] as $day => $expected) {
            $this->assertSame($expected, $this->shown("{$day} 12:00:00"), $day);
        }

        // Within its dates, but the registrar switched it off.
        $this->change(self::SECOND, ['allow_enrollment' => false]);
        $this->assertSame(['First Semester 2026–2027', 'closed'], $this->shown('2026-12-02 12:00:00'));
        $this->change(self::FIRST, ['is_current' => false]);
        $this->change(self::SECOND, ['is_current' => true]);
        $this->assertSame(['Second Semester 2026–2027', 'paused'], $this->shown('2026-12-02 12:00:00'));

        // Two are open: the current one.
        $this->change(self::SECOND, ['allow_enrollment' => true]);
        $this->change(self::SUMMER, ['start_date' => '2026-12-01', 'end_date' => '2026-12-31']);
        $this->assertSame(['Second Semester 2026–2027', 'open'], $this->shown('2026-12-02 12:00:00'));
        $this->change(self::SECOND, ['is_current' => false, 'allow_enrollment' => false]);
        $this->assertSame(['Summer 2025–2026', 'open'], $this->shown('2026-12-02 12:00:00'));
    }

    public function test_an_enrollment_without_students_or_a_school_without_semesters_is_no_problem(): void
    {
        $nothing = ['students' => 0, 'departments' => [], 'programs' => [], 'year_levels' => []];
        $this->getJson(self::ADDRESS)->assertOk()->assertJson(['status' => 'open'] + $nothing);

        DB::table('school_years')->delete();
        $this->travel(11)->minutes();
        $this->getJson(self::ADDRESS)->assertOk()
            ->assertJson(['semester' => null, 'status' => 'closed', 'starts' => null, 'ends' => null] + $nothing);
    }

    public function test_one_address_that_asks_too_often_has_to_wait(): void
    {
        $from = fn (string $address) => $this->withServerVariables(['REMOTE_ADDR' => $address]);

        for ($request = 1; $request <= 120; $request++) {
            $from('203.0.113.7')->getJson(self::ADDRESS)->assertOk();
        }
        // The website still has to be able to read that it was refused.
        $from('203.0.113.7')->getJson(self::ADDRESS, ['Origin' => 'https://school.example'])
            ->assertTooManyRequests()->assertHeader('Retry-After')->assertHeader('Access-Control-Allow-Origin', '*');

        $from('203.0.113.7')->getJson('/api/v1/app/config')->assertOk();
        $from('203.0.113.8')->getJson(self::ADDRESS)->assertOk();
    }

    public function test_the_guide_shows_the_same_fields(): void
    {
        $this->enroll(1, self::BSIT, 1);
        preg_match_all('/^```json\R(.*?)^```/ms', File::get(base_path('docs/public-api.md')), $examples);
        $this->assertCount(1, $examples[1]);
        $example = json_decode($examples[1][0], true, flags: JSON_THROW_ON_ERROR);
        $answer = $this->getJson(self::ADDRESS)->json();

        $this->assertSame(array_keys($answer), array_keys($example));
        foreach (['departments', 'programs', 'year_levels'] as $list) {
            foreach ($example[$list] as $row) {
                $this->assertSame(array_keys($answer[$list][0]), array_keys($row), $list);
            }
            $this->assertSame($example['students'], array_sum(array_column($example[$list], 'students')), "The {$list} of the example don't add up.");
        }
    }

    private function semester(int $id, int $term, int $startYear, string $starts, string $ends, bool $current = false): void
    {
        DB::table('school_years')->insert([
            'id' => $id, 'semester_id' => $term, 'start_year' => $startYear, 'end_year' => $startYear + 1,
            'start_date' => $starts, 'end_date' => $ends, 'is_current' => $current,
        ]);
    }

    private function change(int $semester, array $values): void
    {
        DB::table('school_years')->where('id', $semester)->update($values);
    }

    /** A new section with this many students. */
    private function enroll(int $students, int $program, int $yearLevel, int $semester = self::FIRST): void
    {
        $section = DB::table('year_section')->insertGetId([
            'school_year_id' => $semester, 'course_id' => $program, 'year_level_id' => $yearLevel, 'section' => 'A',
        ]);
        for ($i = 0; $i < $students; $i++) {
            DB::table('enrolled_students')->insert(['student_id' => ++$this->students, 'year_section_id' => $section]);
        }
    }

    /** @return array{string, string} the semester and its status on a day, counted anew */
    private function shown(string $time): array
    {
        $this->travelTo($time);
        $this->app['cache']->flush();
        $answer = $this->getJson(self::ADDRESS)->assertOk();

        return [$answer->json('semester'), $answer->json('status')];
    }

    private function assertStudents(int $students, string $countedAt): void
    {
        $this->getJson(self::ADDRESS)->assertOk()->assertJson([
            'students' => $students, 'counted_at' => "2026-07-20T{$countedAt}:00+08:00",
        ]);
    }
}
