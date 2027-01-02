<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Services\HomePage;
use App\Services\OAuth\TokenRevoker;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** The GenEd coordinator's teachers: who is suggested, who can be moved, and that they can go back. */
class GenedFacultyTest extends TestCase
{
    use UsesAppDatabase;

    private const LAST = 1;

    private const NOW = 2;

    private const NEXT = 3;

    private const GENED = 1;

    private const MATH = 2;

    private const ART = 3;

    private User $coordinator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->withoutMiddleware([EnsurePasswordChanged::class, HandleInertiaRequests::class]);
        $this->withoutVite();
        $this->spy(TokenRevoker::class);

        Schema::create('grade_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subjects_id');
            $table->string('midterm_status')->default('draft');
            $table->string('final_status')->default('draft');
        });

        DB::table('semesters')->insert([['id' => 1, 'semester_name' => 'First'], ['id' => 2, 'semester_name' => 'Second']]);
        foreach ([self::LAST => [2025, 2], self::NOW => [2026, 1], self::NEXT => [2026, 2]] as $id => [$year, $semester]) {
            DB::table('school_years')->insert(['id' => $id, 'semester_id' => $semester, 'start_year' => $year, 'end_year' => $year + 1]);
            DB::table('year_section')->insert(['id' => $id, 'school_year_id' => $id, 'course_id' => 1, 'year_level_id' => 1, 'section' => 'A']);
        }
        DB::table('department')->insert(['id' => 1, 'department_name' => 'Education', 'department_name_abbreviation' => 'TED']);
        DB::table('course')->insert(['id' => 1, 'department_id' => 1, 'course_name' => 'Education', 'course_name_abbreviation' => 'BEED']);
        foreach ([self::GENED => ['gened', 'Ethics'], self::MATH => [null, 'Statistics'], self::ART => [null, 'Art']] as $id => [$type, $title]) {
            DB::table('subjects')->insert(['id' => $id, 'type' => $type, 'subject_code' => "S {$id}", 'descriptive_title' => $title]);
        }

        $this->coordinator = $this->person('gened_coordinator', 'Coordinator', false);
    }

    public function test_it_suggests_those_who_only_teach_gened_this_semester(): void
    {
        $this->teach($this->person('faculty', 'Abad'), [self::GENED, self::GENED]);
        $this->teach($this->person('faculty', 'Bravo'), [self::GENED, self::MATH]);
        $this->teach($this->person('faculty', 'Castro'), [self::MATH]);
        $this->person('faculty', 'Diaz');
        $was = $this->person('faculty', 'Estrada', active: false);
        $this->teach($was, [self::GENED]);
        $this->teach($was, [self::MATH, self::MATH, self::ART, self::GENED], self::LAST);
        // What comes later is not what they taught before.
        $this->teach($was, [self::MATH], self::NEXT);

        $others = $this->list()['others'];

        $this->assertSame([
            ['Abad', 2, 0, true, true], ['Bravo', 1, 1, false, true], ['Castro', 0, 1, false, true], ['Diaz', 0, 0, false, true], ['Estrada', 1, 0, true, false],
        ], array_map(fn ($one) => [$one['last_name'], $one['gened'], $one['other'], $one['suggested'], $one['active']], $others));
        $this->assertSame([[], [], [], []], array_column(array_slice($others, 0, 4), 'before'));
        $this->assertSame([
            ['title' => 'Art', 'semester_name' => 'Second', 'start_year' => 2025, 'end_year' => 2026],
            ['title' => 'Statistics', 'semester_name' => 'Second', 'start_year' => 2025, 'end_year' => 2026],
        ], $others[4]['before']);

        // Another semester has its own.
        $this->assertSame([false, false, false, false, false], array_column($this->list(self::NEXT)['others'], 'suggested'));
    }

    public function test_those_with_another_job_stay_where_they_are(): void
    {
        $evaluator = $this->person('evaluator', 'Flores');
        $registrar = $this->person('registrar', 'Garcia');
        $this->teach($evaluator, [self::GENED]);
        $this->teach($registrar, [self::GENED]);
        $this->teach($this->person('evaluator', 'Hernandez'), [self::GENED, self::MATH]);
        $this->teach($this->person('nstp_faculty', 'Ignacio', false), [self::GENED]);

        $list = $this->list();

        $this->assertSame([[], [], ['Flores', 'Garcia']], [$list['teachers'], $list['others'], array_column($list['staying'], 'last_name')]);

        $teacher = $this->person('faculty', 'Jimenez');
        foreach ([$evaluator, $registrar, $this->coordinator, $this->person('student', 'Katigbak', false)] as $person) {
            // All of them or none.
            $this->move($teacher->id, $person->id)->assertUnprocessable()->assertJsonValidationErrors('teachers');
        }
        $this->move($teacher->id, 9999)->assertUnprocessable();
        $this->move()->assertUnprocessable();
        $this->assertSame(0, User::where('user_role', 'gened_faculty')->count());
    }

    public function test_teachers_are_moved_and_go_back_to_their_department(): void
    {
        $one = $this->person('faculty', 'Lopez');
        $two = $this->person('faculty', 'Mendoza');
        $this->teach($one, [self::GENED, self::GENED, self::MATH], statuses: [['submitted', 'draft'], ['verified', 'submitted'], ['deployed', 'verified']]);

        $this->move($one->id, $two->id)->assertOk();

        $this->assertSame(['gened_faculty', 'gened_faculty'], [$one->fresh()->user_role, $two->fresh()->user_role]);
        $this->assertSame([1, 1], [$one->Faculty->department_id, $two->Faculty->department_id]);
        $list = $this->list();
        $this->assertSame([], $list['others']);
        $this->assertEquals([
            'id' => $one->id, 'user_id_no' => $one->user_id_no, 'user_role' => 'gened_faculty', 'first_name' => 'Juan', 'middle_name' => null, 'last_name' => 'Lopez',
            'department' => 'TED', 'active' => true, 'gened' => 2, 'other' => 1, 'waiting' => 2, 'midterm' => 2, 'final' => 1,
        ], $list['teachers'][0]);
        // Their sign-ins to the school apps are looked at again.
        app(TokenRevoker::class)->shouldHaveReceived('revokeWhereNoLongerAllowed')->twice();
        // They start where teachers start.
        $this->assertSame('/instructor/dashboard', app(HomePage::class)->addressFor($one->fresh()));

        // Moving them twice, from a page left open.
        $this->move($one->id)->assertUnprocessable();

        $this->back($one)->assertOk();
        $this->assertSame('faculty', $one->fresh()->user_role);
        $this->back($one)->assertUnprocessable();
        $this->assertSame('faculty', $one->fresh()->user_role);
    }

    public function test_someone_without_a_department_cannot_go_back(): void
    {
        $teacher = $this->person('gened_faculty', 'Navarro', null);

        $this->assertSame([null], array_column($this->list()['teachers'], 'department'));
        $this->back($teacher)->assertUnprocessable()->assertJsonValidationErrors(['teacher' => 'no department']);
        $this->back($this->coordinator)->assertUnprocessable();

        $this->assertSame('gened_faculty', $teacher->fresh()->user_role);
        $this->assertSame('gened_coordinator', $this->coordinator->fresh()->user_role);
    }

    public function test_only_the_coordinator_gets_it(): void
    {
        $teacher = $this->person('faculty', 'Ocampo');
        $moved = $this->person('gened_faculty', 'Perez');

        foreach (['registrar', 'program_head', 'nstp_director', 'academic_dean', 'evaluator', 'faculty', 'gened_faculty', 'student'] as $role) {
            $this->actingAs($this->person($role, 'Other'));
            $this->get('/gened-coordinator/faculty')->assertForbidden();
            $this->getJson('/gened-coordinator/faculty/'.self::NOW)->assertForbidden();
            $this->postJson('/gened-coordinator/faculty/transfer', ['teachers' => [$teacher->id]])->assertForbidden();
            $this->deleteJson("/gened-coordinator/faculty/{$moved->id}")->assertForbidden();
        }

        $this->assertSame(['faculty', 'gened_faculty'], [$teacher->fresh()->user_role, $moved->fresh()->user_role]);
        $this->actingAs($this->coordinator)->get('/gened-coordinator/faculty', ['X-Inertia' => 'true'])->assertOk()->assertJsonPath('component', 'GenedCoordinator/Faculty/Index');
    }

    private function list(int $semester = self::NOW): array
    {
        return $this->actingAs($this->coordinator)->getJson("/gened-coordinator/faculty/{$semester}")->assertOk()->json();
    }

    private function move(int ...$ids)
    {
        return $this->actingAs($this->coordinator)->postJson('/gened-coordinator/faculty/transfer', ['teachers' => $ids]);
    }

    private function back(User $teacher)
    {
        return $this->actingAs($this->coordinator)->deleteJson("/gened-coordinator/faculty/{$teacher->id}");
    }

    /** False as the department makes someone without a faculty record. */
    private function person(string $role, string $lastName, int|false|null $department = 1, bool $active = true): User
    {
        $id = DB::table('users')->insertGetId(['user_id_no' => uniqid('T-'), 'user_role' => $role, 'password' => 'not-a-real-password']);
        DB::table('user_information')->insert(['user_id' => $id, 'first_name' => 'Juan', 'last_name' => $lastName]);
        if ($department !== false) {
            DB::table('faculty')->insert(['faculty_id' => $id, 'department_id' => $department, 'active' => $active]);
        }

        return User::findOrFail($id);
    }

    /** Gives them a class of each subject, with the midterm and final status of its grades if there are any. */
    private function teach(User $teacher, array $subjects, int $semester = self::NOW, array $statuses = []): void
    {
        foreach ($subjects as $index => $subject) {
            $class = DB::table('year_section_subjects')->insertGetId([
                'year_section_id' => $semester, 'faculty_id' => $teacher->id, 'subject_id' => $subject, 'day' => 'TBA', 'start_time' => 'TBA', 'end_time' => 'TBA',
            ]);
            if ($grades = $statuses[$index] ?? null) {
                DB::table('grade_submissions')->insert(['year_section_subjects_id' => $class, 'midterm_status' => $grades[0], 'final_status' => $grades[1]]);
            }
        }
    }
}
