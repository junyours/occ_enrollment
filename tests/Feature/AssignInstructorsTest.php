<?php

namespace Tests\Feature;

use App\Http\Middleware\DatabaseBasedMaintenance;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogAuthenticatedUserActivity;
use App\Models\User;
use App\Services\ScheduleLocks;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AssignInstructorsTest extends TestCase
{
    // The semesters: last year's second, this year's first, and this year's second.
    private const LAST_YEAR = 1;

    private const FIRST = 2;

    private const NOW = 3;

    // Programs 1 and 2 are of department 1, program 3 is of department 2.
    private const PROGRAMS = [1 => ['BSIT', 1], 2 => ['BSCS', 1], 3 => ['BEED', 2]];

    // Instructors of department 1, and one who has left.
    private const RAMOS = 50;

    private const SANTOS = 51;

    private const CRUZ = 52;

    private const LEFT = 53;

    protected function setUp(): void
    {
        parent::setUp();

        // Build only isolated in-memory tables; never run production migrations.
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

        $this->travelTo('2027-01-04');
        $this->createTables();
        $this->actingAs($this->person('program_head'));
    }

    public function test_the_classes_of_the_department_are_listed_by_subject(): void
    {
        $networking = $this->subject('NETWORKING', ['subject_code' => 'IT 301', 'lecture_hours' => 2, 'laboratory_hours' => 3]);
        $ethics = $this->subject('ETHICS ', ['subject_code' => 'GE 8', 'type' => 'gened']);
        // The same subject under another number and code, for the other program.
        $sameEthics = $this->subject('Ethics', ['subject_code' => 'GEC 8', 'type' => 'gened']);
        $this->schedule($this->subject('Algorithms'), 1, 3, 'A');

        $third = $this->schedule($networking, 1, 3, 'A');
        $b = $this->schedule($ethics, 1, 1, 'B', ['faculty_id' => self::RAMOS, 'day' => 'Mon,Wed', 'start_time' => '08:00', 'end_time' => '09:30', 'room_id' => 1]);
        $a = $this->schedule($ethics, 1, 1, 'A');
        $other = $this->schedule($sameEthics, 2, 1, 'A', ['faculty_id' => self::LEFT]);
        DB::table('subject_secondary_schedule')->insert(['year_section_subjects_id' => $b, 'day' => 'Friday', 'start_time' => 'TBA', 'end_time' => 'TBA', 'room_id' => 2]);

        // Not theirs to give: NSTP, another department and another semester.
        $this->schedule($this->subject('CWTS 1', ['type' => 'nstp']), 1, 1, 'A');
        $this->schedule($ethics, 3, 1, 'A', ['faculty_id' => self::RAMOS]);
        $this->schedule($ethics, 1, 1, 'A', [], self::FIRST);

        $response = $this->subjects()->assertOk()->assertJsonPath('locked', false);
        $this->assertSame(['Ethics', 'Algorithms', 'NETWORKING'], array_column($response->json('subjects'), 'title'));
        $this->assertSame(['GEC 8, GE 8', 'S 1', 'IT 301'], array_column($response->json('subjects'), 'code'));
        $this->assertSame([1, 3, 3], array_column($response->json('subjects'), 'year'));

        $classes = $response->json('subjects.0.classes');
        $this->assertSame([$other, $a, $b], array_column($classes, 'id'));
        $this->assertSame(['BSCS-1A', 'BSIT-1A', 'BSIT-1B'], array_column($classes, 'section'));
        $this->assertSame([self::LEFT, null, self::RAMOS], array_column($classes, 'instructor'));
        $this->assertSame(['id' => self::LEFT, 'first_name' => 'Ana', 'middle_name' => null, 'last_name' => 'Left'], $classes[0]['instructor_name']);
        $this->assertNull($classes[1]['instructor_name']);
        $this->assertSame([
            ['day' => 'Mon,Wed', 'start_time' => '08:00', 'end_time' => '09:30', 'room' => 'Room 1'],
            ['day' => 'Friday', 'start_time' => 'TBA', 'end_time' => 'TBA', 'room' => 'Room 2'],
        ], $classes[2]['schedules']);

        $this->assertSame([['id' => $third, 'hours' => 5]], [array_intersect_key($response->json('subjects.2.classes.0'), ['id' => 1, 'hours' => 1])]);
        // The hours are of all departments. Some subjects have no laboratory hours.
        $this->assertSame([self::LEFT => 3, self::RAMOS => 6], collect($response->json('hours'))->sortKeysDesc()->all());
    }

    public function test_who_taught_a_subject_before_comes_with_it(): void
    {
        $ethics = $this->subject('Ethics');
        $this->schedule($ethics, 1, 1, 'A');
        $this->schedule($this->subject('Networking'), 1, 1, 'A');

        // Two years of it under another number, and by someone of another department's sections only.
        $old = $this->subject('ethics');
        $this->schedule($old, 1, 1, 'A', ['faculty_id' => self::CRUZ], self::LAST_YEAR);
        $this->schedule($old, 1, 1, 'B', ['faculty_id' => self::CRUZ], self::LAST_YEAR);
        $this->schedule($old, 1, 1, 'C', ['faculty_id' => self::SANTOS], self::LAST_YEAR);
        $this->schedule($ethics, 3, 1, 'A', ['faculty_id' => self::LEFT], self::FIRST);
        $this->schedule($ethics, 1, 1, 'A', ['faculty_id' => self::RAMOS], self::FIRST);
        $this->schedule($ethics, 1, 1, 'B', ['faculty_id' => null], self::FIRST);

        $subjects = $this->subjects()->json('subjects');
        $this->assertSame([self::RAMOS, self::CRUZ, self::SANTOS, self::LEFT], $subjects[0]['before']);
        $this->assertSame([], $subjects[1]['before']);

        // Nobody of a later semester, nor of this one.
        $this->assertSame([self::CRUZ, self::SANTOS], $this->subjects(self::FIRST)->json('subjects.0.before'));
        $this->assertSame([], $this->subjects(self::LAST_YEAR)->json('subjects.0.before'));
    }

    public function test_the_schedule_pages_know_who_teaches_and_taught_a_subject(): void
    {
        $ethics = $this->subject('Ethics', ['laboratory_hours' => 2]);
        // The same subject under another number.
        $same = $this->subject(' ETHICS');
        $networking = $this->subject('Networking');
        $this->schedule($ethics, 1, 1, 'A', ['faculty_id' => self::SANTOS]);
        $this->schedule($ethics, 1, 1, 'B', ['faculty_id' => self::RAMOS]);
        $this->schedule($same, 3, 1, 'A', ['faculty_id' => self::RAMOS]);
        $this->schedule($ethics, 1, 1, 'C');
        $this->schedule($networking, 1, 1, 'A');

        $this->schedule($ethics, 1, 1, 'A', ['faculty_id' => self::CRUZ], self::LAST_YEAR);
        $this->schedule($ethics, 1, 1, 'B', ['faculty_id' => self::RAMOS], self::LAST_YEAR);
        $this->schedule($ethics, 3, 1, 'A', ['faculty_id' => self::LEFT], self::FIRST);
        $this->schedule($this->subject('Algorithms'), 1, 1, 'A', ['faculty_id' => self::CRUZ], self::FIRST);

        $now = [['id' => self::RAMOS, 'sections' => 2], ['id' => self::SANTOS, 'sections' => 1]];
        $of = fn (array $before) => [
            $ethics => ['now' => $now, 'before' => $before],
            $same => ['now' => $now, 'before' => $before],
            $networking => ['now' => [], 'before' => []],
        ];
        $hours = [self::SANTOS => 5, self::RAMOS => 8];

        // Who taught it in the department comes first, and for the GenEd office who taught it last.
        $this->history()->assertOk()->assertExactJson(['department' => 1, 'hours' => $hours, 'subjects' => $of([self::CRUZ, self::LEFT])]);
        $this->actingAs($this->person('gened_coordinator'));
        $this->history()->assertOk()->assertExactJson(['department' => null, 'hours' => $hours, 'subjects' => $of([self::LEFT, self::CRUZ])]);
    }

    public function test_only_who_makes_schedules_gets_that(): void
    {
        $this->assertSame('{"department":1,"hours":{},"subjects":{}}', $this->history()->getContent());
        $this->history(999)->assertNotFound();

        foreach (['student', 'faculty', 'evaluator', 'registrar', 'nstp_director'] as $role) {
            $this->actingAs($this->person($role));
            $this->assertContains($this->history()->status(), [403, 404], $role);
        }
    }

    public function test_one_instructor_gets_several_sections_at_once(): void
    {
        $ethics = $this->subject('Ethics');
        $morning = ['day' => 'Monday', 'start_time' => '07:30', 'end_time' => '09:00', 'room_id' => 1];
        $a = $this->schedule($ethics, 1, 1, 'A', $morning);
        $b = $this->schedule($ethics, 1, 1, 'B');
        $c = $this->schedule($ethics, 2, 1, 'A', ['faculty_id' => self::SANTOS]);
        $d = $this->schedule($ethics, 1, 1, 'D', ['faculty_id' => self::SANTOS]);

        $this->save([$a => self::RAMOS, $b => self::RAMOS, $c => self::RAMOS, $d => null])->assertOk();

        $this->assertSame([$a => self::RAMOS, $b => self::RAMOS, $c => self::RAMOS, $d => null], $this->instructors());
        $this->assertDatabaseHas('year_section_subjects', ['id' => $a, ...$morning]);
    }

    public function test_an_instructor_with_another_class_then_is_refused_and_nothing_is_saved(): void
    {
        $ethics = $this->subject('Ethics');
        $monday = ['day' => 'Monday', 'start_time' => '07:30', 'end_time' => '09:00'];
        $this->schedule($this->subject('Networking'), 1, 3, 'A', [...$monday, 'faculty_id' => self::RAMOS]);
        $a = $this->schedule($ethics, 1, 1, 'A', [...$monday, 'day' => 'Tuesday']);
        $b = $this->schedule($ethics, 1, 1, 'B', [...$monday, 'day' => 'Mon,Wed']);
        $c = $this->schedule($ethics, 1, 1, 'C', [...$monday, 'day' => 'Tuesday']);
        $d = $this->schedule($ethics, 1, 1, 'D', [...$monday, 'day' => 'Friday']);
        DB::table('subject_secondary_schedule')->insert(['year_section_subjects_id' => $d, ...$monday]);
        $before = $this->instructors();

        foreach ([
            'Ethics (BSIT-1B): The instructor already teaches Networking (BSIT-3A) on Monday, 7:30 AM to 9:00 AM. Nothing was saved.' => [$a => self::RAMOS, $b => self::RAMOS],
            'Ethics (BSIT-1A): The instructor already teaches Ethics (BSIT-1C) on Tuesday, 7:30 AM to 9:00 AM. Nothing was saved.' => [$a => self::RAMOS, $c => self::RAMOS],
            'Ethics (BSIT-1D): The instructor already teaches Networking (BSIT-3A) on Monday, 7:30 AM to 9:00 AM. Nothing was saved.' => [$a => self::RAMOS, $d => self::RAMOS],
        ] as $message => $changes) {
            $this->save($changes)->assertJsonValidationErrors(['schedule_conflict' => $message]);
            $this->assertSame($before, $this->instructors());
        }

        // Somebody who is free can have them.
        $this->save([$a => self::SANTOS, $b => self::SANTOS])->assertOk();
    }

    public function test_only_classes_of_the_semester_and_the_department_can_be_changed(): void
    {
        $ethics = $this->subject('Ethics');
        $own = $this->schedule($ethics, 1, 1, 'A');
        $otherDepartment = $this->schedule($ethics, 3, 1, 'A');
        $otherSemester = $this->schedule($ethics, 1, 1, 'A', [], self::FIRST);
        $before = $this->instructors();

        $this->save([$own => self::RAMOS, $otherDepartment => self::RAMOS])->assertForbidden();
        foreach ([$otherSemester, 999] as $id) {
            $this->save([$own => self::RAMOS, $id => self::RAMOS])
                ->assertJsonValidationErrors(['schedule_conflict' => 'One of these classes no longer exists. Nothing was saved.']);
        }
        // Somebody who has left, who is no instructor, or nobody by that number.
        foreach ([self::LEFT, $this->person('student', null)->id, 999] as $id) {
            $this->save([$own => $id])->assertJsonValidationErrors('classes.0.instructor');
        }
        $this->save([])->assertJsonValidationErrors('classes');
        $this->postJson($this->address(), ['classes' => [['id' => $own]]])->assertJsonValidationErrors('classes.0.instructor');
        $this->assertSame($before, $this->instructors());
    }

    public function test_it_follows_the_scheduling_switch_also_in_a_closed_semester(): void
    {
        $class = $this->schedule($this->subject('Ethics'), 1, 1, 'A', [], self::FIRST);
        $locks = app(ScheduleLocks::class);

        $locks->turn(false, self::FIRST, 1, null);
        $this->subjects(self::FIRST)->assertOk()->assertJsonCount(1, 'subjects')->assertJsonPath('locked', true);
        $this->save([$class => self::RAMOS], self::FIRST)->assertJsonValidationErrors('schedule_lock');
        $this->assertSame([$class => null], $this->instructors());

        $locks->turn(true, self::FIRST, 1, null);
        $this->save([$class => self::RAMOS], self::FIRST)->assertOk();
        $this->assertSame([$class => self::RAMOS], $this->instructors());
    }

    public function test_locked_instructors_can_not_be_changed(): void
    {
        $class = $this->schedule($this->subject('Ethics'), 1, 1, 'A');

        app(ScheduleLocks::class)->set(self::NOW, 1, ['day', 'time', 'room'], true, null);
        $this->subjects()->assertJsonPath('locked', false);
        $this->save([$class => self::RAMOS])->assertOk();

        app(ScheduleLocks::class)->set(self::NOW, 1, ['instructor'], true, null);
        $this->subjects()->assertJsonPath('locked', true);
        $this->save([$class => self::SANTOS])->assertJsonValidationErrors(['schedule_lock' => 'This cannot be changed right now. Nothing was saved.']);
        $this->assertSame([$class => self::RAMOS], $this->instructors());
    }

    public function test_only_program_heads_with_a_department_can_open_it(): void
    {
        $class = $this->schedule($this->subject('Ethics'), 1, 1, 'A');

        foreach (['student', 'faculty', 'evaluator', 'registrar', 'gened_coordinator'] as $role) {
            $this->actingAs($this->person($role));
            foreach ([$this->get(route('enrollment.assign-instructors')), $this->subjects(), $this->save([$class => self::RAMOS])] as $response) {
                $response->assertForbidden();
            }
        }

        $this->actingAs($this->person('program_head', null));
        $this->subjects()->assertForbidden();
        $this->save([$class => self::RAMOS])->assertForbidden();

        $this->assertSame([$class => null], $this->instructors());
    }

    private function subjects(int $semester = self::NOW): TestResponse
    {
        return $this->getJson(route('enrollment.assign-instructors.subjects', $semester));
    }

    private function history(int $semester = self::NOW): TestResponse
    {
        return $this->getJson(route('schedules.teaching-history', $semester));
    }

    private function address(int $semester = self::NOW): string
    {
        return route('enrollment.assign-instructors.save', $semester);
    }

    /** @param  array<int, ?int>  $instructors  by the id of the class */
    private function save(array $instructors, int $semester = self::NOW): TestResponse
    {
        return $this->postJson($this->address($semester), [
            'classes' => array_map(fn ($id, $instructor) => compact('id', 'instructor'), array_keys($instructors), $instructors),
        ]);
    }

    private function instructors(): array
    {
        return DB::table('year_section_subjects')->orderBy('id')->pluck('faculty_id', 'id')->all();
    }

    private function subject(string $title, array $values = []): int
    {
        return DB::table('subjects')->insertGetId(['subject_code' => 'S 1', 'descriptive_title' => $title, 'lecture_hours' => 3, ...$values]);
    }

    private function schedule(int $subject, int $program, int $year, string $section, array $values = [], int $semester = self::NOW): int
    {
        $of = ['school_year_id' => $semester, 'course_id' => $program, 'year_level_id' => $year, 'section' => $section];

        return DB::table('year_section_subjects')->insertGetId([
            'year_section_id' => DB::table('year_section')->where($of)->value('id') ?? DB::table('year_section')->insertGetId($of),
            'subject_id' => $subject,
            'class_code' => self::PROGRAMS[$program][0]."-{$year}{$section}",
            'day' => 'TBA', 'start_time' => 'TBA', 'end_time' => 'TBA',
            ...$values,
        ]);
    }

    private function person(string $role, ?int $department = 1): User
    {
        $person = User::forceCreate(['user_id_no' => uniqid($role), 'user_role' => $role, 'password' => 'not-a-real-password']);
        if ($department) {
            DB::table('faculty')->insert(['faculty_id' => $person->id, 'department_id' => $department, 'active' => 1]);
        }

        return $person;
    }

    private function createTables(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('user_id_no')->unique();
            $table->string('user_role');
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('user_information', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->string('first_name');
            $table->string('middle_name')->nullable();
            $table->string('last_name');
        });
        Schema::create('department', function (Blueprint $table) {
            $table->id();
        });
        Schema::create('course', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained('department');
            $table->string('course_name_abbreviation');
        });
        Schema::create('faculty', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faculty_id')->constrained('users');
            $table->foreignId('department_id')->constrained('department');
            $table->boolean('active');
        });
        Schema::create('school_years', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('semester_id');
            $table->integer('start_year');
            $table->date('start_date');
            $table->date('end_date');
            $table->timestamps();
        });
        Schema::create('schedule_locks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id')->constrained('school_years');
            $table->foreignId('department_id')->constrained('department');
            $table->boolean('is_open')->default(true);
            $table->json('locked_parts');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
        Schema::create('year_section', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id')->constrained('school_years');
            $table->foreignId('course_id')->constrained('course');
            $table->unsignedBigInteger('year_level_id');
            $table->string('section');
        });
        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('type')->nullable();
            $table->string('subject_code');
            $table->string('descriptive_title');
            $table->integer('lecture_hours');
            $table->integer('laboratory_hours')->nullable();
        });
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('room_name');
            $table->boolean('is_online')->default(false);
        });
        Schema::create('year_section_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_id')->constrained('year_section');
            $table->foreignId('faculty_id')->nullable()->constrained('users');
            $table->foreignId('room_id')->nullable()->constrained('rooms');
            $table->foreignId('subject_id')->constrained('subjects');
            $table->string('class_code');
            $table->string('day');
            $table->string('start_time');
            $table->string('end_time');
            $table->timestamps();
        });
        Schema::create('subject_secondary_schedule', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subjects_id')->constrained('year_section_subjects');
            $table->foreignId('room_id')->nullable()->constrained('rooms');
            $table->string('day');
            $table->string('start_time');
            $table->string('end_time');
            $table->timestamps();
        });

        DB::table('department')->insert([['id' => 1], ['id' => 2]]);
        DB::table('rooms')->insert([['id' => 1, 'room_name' => 'Room 1'], ['id' => 2, 'room_name' => 'Room 2']]);
        foreach (self::PROGRAMS as $id => [$name, $department]) {
            DB::table('course')->insert(['id' => $id, 'department_id' => $department, 'course_name_abbreviation' => $name]);
        }
        foreach ([[self::LAST_YEAR, 2, 2025, '2026-01-05', '2026-01-31'], [self::FIRST, 1, 2026, '2026-08-01', '2026-08-31'], [self::NOW, 2, 2026, '2027-01-02', '2027-01-31']] as [$id, $semester, $year, $from, $to]) {
            DB::table('school_years')->insert(['id' => $id, 'semester_id' => $semester, 'start_year' => $year, 'start_date' => $from, 'end_date' => $to]);
        }
        foreach ([self::RAMOS => ['Jose', 'Ramos'], self::SANTOS => ['Bea', 'Santos'], self::CRUZ => ['Leo', 'Cruz'], self::LEFT => ['Ana', 'Left']] as $id => [$first, $last]) {
            DB::table('users')->insert(['id' => $id, 'user_id_no' => "FAC-{$id}", 'user_role' => 'faculty', 'password' => 'not-a-real-password']);
            DB::table('user_information')->insert(['user_id' => $id, 'first_name' => $first, 'last_name' => $last]);
            DB::table('faculty')->insert(['faculty_id' => $id, 'department_id' => 1, 'active' => $id !== self::LEFT]);
        }
    }
}
