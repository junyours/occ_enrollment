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

/** What the sections page says the schedule of each section still needs. */
class ScheduleProgressTest extends TestCase
{
    use UsesAppDatabase;

    private const DATA_STRUCTURES = 1;

    private const NETWORKING = 2;

    private const ETHICS = 3; // GenEd

    private const NSTP = 4;

    private const THESIS = 5;

    private const DONE = ['day' => 'Mon,Wed', 'start_time' => '07:30', 'end_time' => '09:00', 'room_id' => 1, 'faculty_id' => 50];

    private const NOTHING = ['day' => 'TBA', 'start_time' => 'TBA', 'end_time' => 'TBA', 'room_id' => null, 'faculty_id' => null];

    private const ZERO = ['total' => 0, 'done' => 0, 'time' => 0, 'room' => 0, 'instructor' => 0, 'started' => false];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        DB::connection()->getPdo()->sqliteCreateFunction('MD5', fn ($value) => md5((string) $value), 1);
        $this->withoutMiddleware([EnsurePasswordChanged::class, HandleInertiaRequests::class]);

        Schema::table('year_section', fn (Blueprint $table) => $table->integer('max_students'));
        Schema::create('year_level', function (Blueprint $table) {
            $table->id();
            $table->string('year_level_name');
        });
        (require database_path('migrations/2026_12_24_100000_create_schedule_locks_table.php'))->up();

        DB::table('year_level')->insert([['id' => 1, 'year_level_name' => 'First Year'], ['id' => 2, 'year_level_name' => 'Second Year']]);
        DB::table('course')->insert([
            ['id' => 1, 'department_id' => 1, 'course_name' => 'Information Technology', 'course_name_abbreviation' => 'BSIT'],
            ['id' => 2, 'department_id' => 1, 'course_name' => 'Computer Science', 'course_name_abbreviation' => 'BSCS'],
        ]);
        DB::table('subjects')->insert([
            ['id' => self::DATA_STRUCTURES, 'subject_code' => 'IT 201', 'descriptive_title' => 'Data Structures', 'type' => null],
            ['id' => self::NETWORKING, 'subject_code' => 'IT 202', 'descriptive_title' => 'Networking', 'type' => null],
            ['id' => self::ETHICS, 'subject_code' => 'GE 8', 'descriptive_title' => 'Ethics', 'type' => 'gened'],
            ['id' => self::NSTP, 'subject_code' => 'NSTP 1', 'descriptive_title' => 'National Service Training', 'type' => 'nstp'],
            ['id' => self::THESIS, 'subject_code' => 'IT 401', 'descriptive_title' => 'Thesis', 'type' => 'major'],
        ]);

        $this->actingAs($this->staff('program_head'));
    }

    public function test_it_counts_the_times_rooms_and_instructors_that_are_missing(): void
    {
        $this->section('A', [self::DATA_STRUCTURES => [], self::NETWORKING => []]);
        $this->section('B', [self::DATA_STRUCTURES => ['room_id' => null], self::NETWORKING => ['room_id' => null, 'faculty_id' => null]]);
        $this->section('C', [self::DATA_STRUCTURES => self::NOTHING, self::NETWORKING => self::NOTHING]);
        $this->section('D', [self::DATA_STRUCTURES => self::NOTHING, self::NETWORKING => ['faculty_id' => null]]);
        $this->section('E', []);

        $this->assertSame([
            'A' => ['total' => 2, 'done' => 2, 'time' => 0, 'room' => 0, 'instructor' => 0, 'started' => true],
            'B' => ['total' => 2, 'done' => 0, 'time' => 0, 'room' => 2, 'instructor' => 1, 'started' => true],
            'C' => ['total' => 2, 'done' => 0, 'time' => 2, 'room' => 2, 'instructor' => 2, 'started' => false],
            'D' => ['total' => 2, 'done' => 0, 'time' => 1, 'room' => 1, 'instructor' => 2, 'started' => true],
            'E' => self::ZERO,
        ], array_column($this->sections(), 'own', 'section'));
    }

    public function test_a_day_without_a_time_is_no_time_yet(): void
    {
        $this->section('A', [
            self::DATA_STRUCTURES => ['start_time' => 'TBA', 'end_time' => 'TBA'],
            self::NETWORKING => ['day' => 'TBA'],
        ]);

        $this->assertSame(['total' => 2, 'done' => 0, 'time' => 2, 'room' => 0, 'instructor' => 0, 'started' => true], $this->sections()[0]['own']);
    }

    public function test_gened_is_counted_apart_and_nstp_not_at_all(): void
    {
        $this->section('A', [self::DATA_STRUCTURES => [], self::ETHICS => ['room_id' => null], self::NSTP => self::NOTHING]);
        $this->section('B', [self::NSTP => self::NOTHING]);
        // Any other type is a subject of the program.
        $this->section('C', [self::THESIS => ['room_id' => null]]);

        [$a, $b, $c] = $this->sections();

        $this->assertSame(['total' => 1, 'done' => 1, 'time' => 0, 'room' => 0, 'instructor' => 0, 'started' => true], $a['own']);
        $this->assertSame(['total' => 1, 'done' => 0, 'time' => 0, 'room' => 1, 'instructor' => 0, 'started' => true], $a['gened']);
        $this->assertSame([self::ZERO, self::ZERO], [$b['own'], $b['gened']]);
        $this->assertSame([1, 1, 0], [$c['own']['total'], $c['own']['room'], $c['gened']['total']]);
    }

    public function test_a_second_schedule_counts_as_one_more_with_the_instructor_of_its_class(): void
    {
        $this->section('A', [self::DATA_STRUCTURES => []], ['room_id' => null]);
        $this->section('B', [self::DATA_STRUCTURES => ['faculty_id' => null]], []);

        $this->assertSame([
            ['total' => 2, 'done' => 1, 'time' => 0, 'room' => 1, 'instructor' => 0, 'started' => true],
            ['total' => 2, 'done' => 0, 'time' => 0, 'room' => 0, 'instructor' => 1, 'started' => true],
        ], array_column($this->sections(), 'own'));
    }

    public function test_each_section_has_only_its_own_numbers_also_for_the_registrar(): void
    {
        $this->section('A', [self::DATA_STRUCTURES => []], year: 2);
        $this->section('A', [self::DATA_STRUCTURES => self::NOTHING]);
        $this->section('A', [self::DATA_STRUCTURES => ['room_id' => null]], course: 2);
        $this->section('A', [self::DATA_STRUCTURES => ['room_id' => null]], semester: 2);
        $this->actingAs($this->staff('registrar'));

        $this->assertSame([[1, 0, 1], [2, 1, 0]], array_map(
            fn (array $section) => [$section['year_level_id'], $section['own']['done'], $section['own']['room']],
            $this->sections(),
        ));
    }

    public function test_the_classes_of_a_section_say_where_the_other_sections_are(): void
    {
        $section = $this->section('A', [self::DATA_STRUCTURES => []]);

        $classes = $this->postJson(route('enrollment.get.classes'), ['yearSectionId' => $section])
            ->assertOk()->assertJsonPath('school_year_id', 1)->assertJsonPath('course', md5('1'));
        $this->postJson(route('get.enrollment.course.section', [$classes['course'], $classes['school_year_id']]))
            ->assertOk()->assertJsonPath('year_levels.0.year_section.0.id', $section);

        $this->postJson(route('enrollment.get.classes'), ['yearSectionId' => 99])
            ->assertOk()->assertExactJson(['classes' => [], 'locked_parts' => [], 'school_year_id' => null, 'course' => null]);
    }

    /** The sections of BSIT the way their page gets them, with the numbers next to their name. */
    private function sections(): array
    {
        $yearLevels = $this->postJson(route('get.enrollment.course.section', [md5('1'), 1]))->assertOk()->json('year_levels');

        return array_map(fn (array $section) => [...$section, ...$section['schedule']], array_merge(...array_column($yearLevels, 'year_section')));
    }

    /** A section with these subjects, each set but for what is given. `$second` gives every class a second schedule. */
    private function section(string $name, array $classes, ?array $second = null, int $course = 1, int $year = 1, int $semester = 1): int
    {
        $id = DB::table('year_section')->insertGetId([
            'school_year_id' => $semester, 'course_id' => $course, 'year_level_id' => $year, 'section' => $name, 'max_students' => 50,
        ]);

        foreach ($classes as $subject => $values) {
            $class = DB::table('year_section_subjects')->insertGetId(['year_section_id' => $id, 'subject_id' => $subject, ...self::DONE, ...$values]);

            if ($second !== null) {
                $schedule = array_diff_key([...self::DONE, 'day' => 'Friday', ...$second], ['faculty_id' => null]);
                DB::table('subject_secondary_schedule')->insert(['year_section_subjects_id' => $class, ...$schedule]);
            }
        }

        return $id;
    }

    private function staff(string $role): User
    {
        $person = User::forceCreate(['user_id_no' => uniqid($role), 'user_role' => $role, 'password' => 'x']);
        DB::table('faculty')->insert(['faculty_id' => $person->id, 'department_id' => 1]);

        return $person;
    }
}
