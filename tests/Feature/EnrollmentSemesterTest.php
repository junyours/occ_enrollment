<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogNstpDirectorActivity;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/**
 * Which semester the enrollment pages show, and the menu that switches it. What a closed one
 * refuses is in ScheduleLocksTest and StudentPagesDepartmentTest, and the numbers of the
 * statistics page are in EnrollmentStatisticsTest.
 */
class EnrollmentSemesterTest extends TestCase
{
    use UsesAppDatabase;

    private const FIRST = 1;
    private const SECOND = 2;
    private const SUMMER = 3;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->withoutMiddleware([EnsurePasswordChanged::class, LogNstpDirectorActivity::class]);
        DB::connection()->getPdo()->sqliteCreateFunction('MD5', fn ($value) => md5((string) $value), 1);
        Schema::table('school_years', function (Blueprint $table) {
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('allow_enrollment')->default(true);
        });

        DB::table('semesters')->insert([
            ['id' => self::FIRST, 'semester_name' => 'First'],
            ['id' => self::SECOND, 'semester_name' => 'Second'],
            ['id' => self::SUMMER, 'semester_name' => 'Summer'],
        ]);
        foreach ([1 => 'BSIT', 2 => 'BSBA'] as $id => $program) {
            DB::table('department')->insert(['id' => $id, 'department_name' => $program, 'department_name_abbreviation' => $program]);
            DB::table('course')->insert(['id' => $id, 'department_id' => $id, 'course_name' => $program, 'course_name_abbreviation' => $program]);
        }

        $this->travelTo('2026-12-31 09:00:00');
        $this->actingAs($this->person('registrar'));
    }

    public function test_people_start_on_the_semester_that_is_open(): void
    {
        $closed = ['2026-06-01', '2026-07-15'];
        $open = ['2026-12-01', '2027-01-15'];

        foreach ([
            'the open one' => [[1 => [...$closed, true], 2 => [...$open, false]], 2],
            'the current one of two that are open' => [[1 => [...$open, false], 2 => [...$open, true]], 2],
            'the first of two that are open' => [[1 => [...$closed, true], 2 => [...$open, false], 3 => [...$open, false]], 2],
            'the one on its last day' => [[1 => [...$closed, true], 2 => ['2026-12-01', '2026-12-31', false]], 2],
            'the one that opens in two weeks' => [[1 => [...$closed, true], 2 => ['2027-01-14', '2027-02-14', false]], 2],
            'the current one when none is open' => [[1 => [...$closed, true], 2 => ['2027-01-15', '2027-02-15', false], 3 => [...$closed, false]], 1],
            'the newest when none is open or current' => [[1 => [...$closed, false], 2 => [...$closed, false]], 2],
        ] as $name => [$semesters, $expected]) {
            DB::table('school_years')->delete();
            foreach ($semesters as $id => [$starts, $ends, $current]) {
                $this->semester($id, 2026, $id, $starts, $ends, $current);
            }

            $this->assertSame($expected, $this->open('/enrollment-statistics')->json('props.schoolYear.id'), $name);
        }
    }

    public function test_the_picked_semester_stays_until_another_is_picked(): void
    {
        $this->threeSemesters();

        $this->open('/enrollment-statistics?semester=1')->assertJsonPath('props.schoolYear.id', 1)->assertJsonPath('props.viewOnly', true);
        $this->open('/enrollment/'.md5('1'))
            ->assertJsonPath('props.schoolYearId', 1)
            ->assertJsonPath('props.viewOnly', true)
            ->assertJsonPath('props.auth.semester.id', 1);

        $this->open('/enrollment/'.md5('1').'?semester=3')
            ->assertJsonPath('props.schoolYearId', 3)
            ->assertJsonPath('props.viewOnly', false);
        $this->open('/enrollment-statistics')->assertJsonPath('props.schoolYear.id', 3)->assertJsonMissingPath('props.viewOnly');
    }

    public function test_people_who_stay_on_the_open_semester_get_the_next_one_when_it_closes(): void
    {
        $this->threeSemesters();
        $this->open('/enrollment-statistics?semester=1')->assertJsonPath('props.schoolYear.id', 1);
        $this->open('/enrollment-statistics?semester=2')->assertJsonPath('props.schoolYear.id', 2);

        $this->travelTo('2027-01-16 09:00:00');
        $this->open('/enrollment-statistics')->assertJsonPath('props.schoolYear.id', 3);
    }

    public function test_an_unknown_semester_is_ignored(): void
    {
        $this->threeSemesters();

        // Other pages have a "semester" of their own in their address, by name.
        foreach (['semester=First', 'semester=99', 'semester=', 'semester=1abc', 'semester[]=1'] as $query) {
            $this->open("/enrollment-statistics?{$query}")->assertOk()->assertJsonPath('props.schoolYear.id', 2);
        }
    }

    public function test_the_menu_lists_every_semester_also_when_enrollment_is_closed(): void
    {
        $this->threeSemesters();
        $semesters = fn ($response) => collect($response->json('props.auth.semesters'))
            ->map(fn ($semester) => "{$semester['id']}: {$semester['start_year']}-{$semester['end_year']} {$semester['semester_name']}, {$semester['status']}")
            ->all();

        foreach (['registrar' => ['BSIT', 'BSBA'], 'program_head' => ['BSIT'], 'evaluator' => ['BSIT']] as $role => $programs) {
            $this->travelTo('2026-12-31 09:00:00');
            $this->actingAs($this->person($role, 1));

            $response = $this->open('/enrollment-statistics')->assertJsonPath('props.auth.semester.status', 'ongoing');
            $this->assertSame([
                '3: 2026-2027 Second, preparing',
                '2: 2026-2027 First, ongoing',
                '1: 2025-2026 Summer, closed',
            ], $semesters($response), $role);
            $this->assertSame($programs, array_column($response->json('props.auth.courses'), 'course_name_abbreviation'), $role);

            $this->travelTo('2027-06-01 09:00:00');
            $response = $this->open('/enrollment-statistics')
                ->assertJsonPath('props.auth.semester.id', 2)
                ->assertJsonPath('props.auth.semester.status', 'closed')
                ->assertJsonPath('props.viewOnly', true);
            $this->assertCount(3, $semesters($response), $role);
        }

        // The NSTP director has a dashboard and a menu of their own.
        $this->actingAs($this->person('nstp_director'));
        $this->open('/enrollment-statistics')->assertNotFound()->assertJsonMissingPath('props.auth.semesters');
    }

    public function test_the_menu_says_when_enrollment_is_paused(): void
    {
        $this->threeSemesters();
        DB::table('school_years')->update(['allow_enrollment' => false]);

        // Also one that is not open yet, because it won't open on its first day. A closed one stays closed.
        $response = $this->open('/enrollment-statistics')->assertJsonPath('props.auth.semester.status', 'paused');
        $this->assertSame(['paused', 'paused', 'closed'], array_column($response->json('props.auth.semesters'), 'status'));

        // It stays the semester that people start on, and its sections can still be changed.
        $this->open('/enrollment/'.md5('1'))
            ->assertJsonPath('props.schoolYearId', 2)
            ->assertJsonPath('props.allowEnrollment', false)
            ->assertJsonPath('props.viewOnly', false);
    }

    public function test_enrollment_opens_and_closes_by_its_dates(): void
    {
        $this->threeSemesters();
        DB::table('year_section')->insert(['id' => 3, 'school_year_id' => 3, 'course_id' => 1, 'year_level_id' => 1, 'section' => 'A']);
        $program = '/enrollment/'.md5('1');

        foreach ([
            '2027-01-04 23:59:59' => false,
            '2027-01-05 00:00:00' => true,
            '2027-01-31 23:59:59' => true,
            '2027-02-01 00:00:00' => false,
        ] as $at => $isOpen) {
            $this->travelTo($at);
            $this->open("{$program}?semester=3")
                ->assertJsonPath('props.enrollmentStarts', '2027-01-05')
                ->assertJsonPath('props.allowEnrollment', $isOpen);

            $page = $this->open("{$program}/enroll-student/First-Year?section=A&semester=3");
            $isOpen ? $page->assertOk() : $page->assertRedirect("{$program}?semester=3");
        }
    }

    public function test_the_old_address_leads_to_the_statistics(): void
    {
        $this->threeSemesters();

        // The registrar has a dashboard of their own there now.
        $this->actingAs($this->person('program_head', 1));

        $this->get('/dashboard')->assertRedirect('/enrollment-statistics');
        $this->get('/dashboard?semester=1')->assertRedirect('/enrollment-statistics?semester=1');
    }

    public function test_there_are_no_statistics_before_the_first_semester(): void
    {
        $this->open('/enrollment-statistics')->assertNotFound();
    }

    public function test_the_pages_of_a_section_stay_in_their_semester(): void
    {
        $this->threeSemesters();
        DB::table('year_section')->insert([
            ['id' => 1, 'school_year_id' => 1, 'course_id' => 1, 'year_level_id' => 1, 'section' => 'A'],
            ['id' => 2, 'school_year_id' => 2, 'course_id' => 1, 'year_level_id' => 1, 'section' => 'A'],
            ['id' => 3, 'school_year_id' => 2, 'course_id' => 1, 'year_level_id' => 1, 'section' => 'B'],
        ]);
        $program = '/enrollment/'.md5('1');

        foreach (['class', 'students'] as $page) {
            foreach ([1 => true, 2 => false] as $semester => $viewOnly) {
                $this->open("{$program}/{$page}/First-Year?section=A&semester={$semester}")
                    ->assertJsonPath('props.yearSectionId', $semester)
                    ->assertJsonPath('props.viewOnly', $viewOnly);
            }
        }

        // Nobody can be enrolled in a closed semester, and section B is only in the open one.
        $this->open("{$program}/enroll-student/First-Year?section=A&semester=2")->assertOk();
        $this->open("{$program}/enroll-student/First-Year?section=A&semester=1")->assertRedirect("{$program}?semester=1");
        $this->open("{$program}/students/First-Year?section=B&semester=1")->assertNotFound();
    }

    /** Summer 2025-2026 is closed, the current First of 2026-2027 is open, and its Second opens on January 5. */
    private function threeSemesters(): void
    {
        $this->semester(1, 2025, self::SUMMER, '2026-06-01', '2026-06-30');
        $this->semester(2, 2026, self::FIRST, '2026-12-01', '2027-01-15', true);
        $this->semester(3, 2026, self::SECOND, '2027-01-05', '2027-01-31');
    }

    private function semester(int $id, int $startYear, int $semesterId, string $starts, string $ends, bool $current = false): void
    {
        DB::table('school_years')->insert([
            'id' => $id, 'semester_id' => $semesterId, 'start_year' => $startYear, 'end_year' => $startYear + 1,
            'start_date' => $starts, 'end_date' => $ends, 'is_current' => $current,
        ]);
    }

    /** Opens a page the way Inertia does, so no built assets are needed. */
    private function open(string $url): TestResponse
    {
        return $this->get($url, [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        ]);
    }

    private function person(string $role, ?int $departmentId = null): User
    {
        $id = DB::table('users')->insertGetId(['user_id_no' => uniqid($role), 'user_role' => $role, 'password' => 'not-a-real-password']);
        DB::table('faculty')->insert(['faculty_id' => $id, 'department_id' => $departmentId]);

        return User::findOrFail($id);
    }
}
