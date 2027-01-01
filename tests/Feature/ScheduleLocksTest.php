<?php

namespace Tests\Feature;

use App\Http\Middleware\DatabaseBasedMaintenance;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogAuthenticatedUserActivity;
use App\Models\User;
use App\Services\ScheduleConflicts;
use App\Services\ScheduleLocks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ScheduleLocksTest extends TestCase
{
    // Department 1 has program 1, department 2 has program 2.
    private const SCHOOL_YEAR = 1;
    private const PAST_SCHOOL_YEAR = 2;

    private const SAVED = ['day' => 'Monday', 'start_time' => '07:30', 'end_time' => '10:30', 'room_id' => 1, 'faculty_id' => null];

    private const PARTS = [
        'day' => ['day' => 'Tuesday'],
        'time' => ['start_time' => '13:00', 'end_time' => '16:00'],
        'room' => ['room_id' => 2],
        'instructor' => ['faculty_id' => 50],
    ];

    private User $head;

    private User $registrar;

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
        DB::connection()->getPdo()->sqliteCreateFunction('MD5', fn ($value) => md5((string) $value), 1);
        $this->withoutMiddleware([
            DatabaseBasedMaintenance::class, EnsurePasswordChanged::class,
            HandleInertiaRequests::class, LogAuthenticatedUserActivity::class,
        ]);

        // The classes here all meet at one time in one room; clashes have a test of their own.
        $this->partialMock(ScheduleConflicts::class, fn ($mock) => $mock->shouldReceive('clashOf')->andReturnNull());

        $this->createTables();
        // The real migrations, so the tests also cover the table. The second one turns scheduling off in the past semester.
        (require database_path('migrations/2026_12_24_100000_create_schedule_locks_table.php'))->up();
        $this->switchMigration()->up();

        $this->head = $this->person('program_head', 1);
        $this->registrar = $this->person('registrar');
        $this->actingAs($this->head);
    }

    public function test_nothing_is_locked_until_the_registrar_locks_it(): void
    {
        $class = $this->schedule(1);
        $second = $this->secondSchedule($class);
        $everything = array_merge(...array_values(self::PARTS));

        $this->saveMain($class, $everything)->assertSessionHasNoErrors();
        $this->saveSecond($second, $everything)->assertSessionHasNoErrors();

        $this->assertDatabaseHas('year_section_subjects', ['id' => $class, ...$everything]);
        unset($everything['faculty_id']);
        $this->assertDatabaseHas('subject_secondary_schedule', ['id' => $second, ...$everything]);
        $this->getClasses($this->sectionOf($class))->assertJsonPath('locked_parts', []);
    }

    public function test_each_locked_part_stops_only_its_own_change(): void
    {
        foreach (array_keys(self::PARTS) as $locked) {
            $this->lock([$locked]);
            $class = $this->schedule(1);
            $second = $this->secondSchedule($class);
            $this->getClasses($this->sectionOf($class))->assertJsonPath('locked_parts', [$locked]);

            foreach (self::PARTS as $part => $change) {
                $response = $this->saveMain($class, $change);
                $part === $locked
                    ? $response->assertSessionHasErrors(['schedule_lock' => 'This cannot be changed right now. Nothing was saved.'])
                    : $response->assertSessionHasNoErrors();
                $this->assertDatabaseHas('year_section_subjects', [
                    'id' => $class, ...self::SAVED, ...($part === $locked ? [] : $change),
                ]);
                DB::table('year_section_subjects')->where('id', $class)->update(self::SAVED);

                // A second schedule keeps the class's instructor, so there is nothing to refuse.
                if ($part === 'instructor') {
                    continue;
                }
                $response = $this->saveSecond($second, $change);
                $part === $locked
                    ? $response->assertSessionHasErrors('schedule_lock')
                    : $response->assertSessionHasNoErrors();
                DB::table('subject_secondary_schedule')->where('id', $second)->update($this->withoutInstructor(self::SAVED));
            }
        }
    }

    public function test_a_save_that_touches_a_locked_part_changes_nothing_at_all(): void
    {
        $this->lock(['day', 'time']);
        $class = $this->schedule(1);

        $this->saveMain($class, [...self::PARTS['day'], ...self::PARTS['time'], ...self::PARTS['room']])
            ->assertSessionHasErrors(['schedule_lock' => 'This cannot be changed right now. Nothing was saved.']);

        $this->assertDatabaseHas('year_section_subjects', ['id' => $class, ...self::SAVED]);
    }

    public function test_a_locked_part_stops_the_save_of_a_whole_section(): void
    {
        $this->lock(['time']);
        $class = $this->schedule(1);
        $second = $this->secondSchedule($class);

        $this->saveSection($class, [
            ['type' => 'second', 'id' => $second, ...self::PARTS['room']],
            ['type' => 'main', 'id' => $class, ...self::PARTS['time']],
        ])->assertJsonValidationErrors(['schedule_lock' => 'This cannot be changed right now. Nothing was saved.']);
        $this->assertDatabaseHas('year_section_subjects', ['id' => $class, ...self::SAVED]);
        $this->assertDatabaseHas('subject_secondary_schedule', ['id' => $second, ...$this->withoutInstructor(self::SAVED)]);

        // The parts that are not locked can still be saved.
        $this->saveSection($class, [
            ['type' => 'second', 'id' => $second, ...self::PARTS['room']],
            ['type' => 'main', 'id' => $class, ...self::PARTS['day'], ...self::PARTS['instructor']],
        ])->assertOk();
        $this->assertDatabaseHas('year_section_subjects', ['id' => $class, ...self::SAVED, ...self::PARTS['day'], ...self::PARTS['instructor']]);
        $this->assertDatabaseHas('subject_secondary_schedule', ['id' => $second, ...$this->withoutInstructor(self::SAVED), ...self::PARTS['room']]);
    }

    public function test_clearing_a_locked_room_or_instructor_is_a_change(): void
    {
        $this->lock(['room', 'instructor']);
        $class = $this->schedule(1, ['faculty_id' => 50]);

        $this->saveMain($class, ['faculty_id' => 50, 'room_id' => null])->assertSessionHasErrors('schedule_lock');
        $this->saveMain($class, ['faculty_id' => null])->assertSessionHasErrors('schedule_lock');
        $this->assertDatabaseHas('year_section_subjects', ['id' => $class, ...self::SAVED, 'faculty_id' => 50]);

        // A day or time left out is not a change.
        $this->lock(['day', 'time']);
        $this->saveMain($class, ['faculty_id' => 50, 'day' => null, 'start_time' => null, 'end_time' => null])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('year_section_subjects', ['id' => $class, ...self::SAVED, 'faculty_id' => 50]);
    }

    public function test_adding_and_deleting_can_be_locked(): void
    {
        $class = $this->schedule(1);
        $second = $this->secondSchedule($class);
        $section = $this->sectionOf($class);
        $rows = fn () => [
            DB::table('year_section')->count(),
            DB::table('year_section_subjects')->count(),
            DB::table('subject_secondary_schedule')->count(),
        ];
        $before = $rows();
        $actions = [
            fn () => $this->postJson(route('delete-second-class', $second)),
            fn () => $this->postJson(route('add-second-class', $class)),
            fn () => $this->postJson(route('class.add.subject', [$section, 'NEW101'])),
            fn () => $this->postJson(route('delete-main-class', $class)),
            fn () => $this->postJson(route('delete.section', $section)),
            fn () => $this->postJson(route('add.new.section', self::SCHOOL_YEAR), [
                'course_id' => md5('1'), 'year_level_id' => 1, 'section' => 'B', 'max_students' => 50,
            ]),
        ];

        $this->lock(['classes']);
        foreach ($actions as $action) {
            $action()->assertUnprocessable()->assertJsonValidationErrors([
                'schedule_lock' => 'This cannot be changed right now. Nothing was saved.',
            ]);
            $this->assertSame($before, $rows());
        }
        // Everything else on the class is still open.
        $this->saveMain($class, self::PARTS['day'])->assertSessionHasNoErrors();

        $this->unlock(['classes']);
        foreach (array_slice($actions, 0, 5) as $action) {
            $action()->assertSuccessful();
        }
        $this->assertDatabaseMissing('year_section', ['id' => $section]);
    }

    public function test_a_lock_holds_for_its_own_department_and_semester_only(): void
    {
        $this->lock(array_keys(ScheduleLocks::PARTS), 1);
        $locked = $this->schedule(1);
        $otherDepartment = $this->schedule(2);
        $otherSemester = $this->schedule(1, [], self::PAST_SCHOOL_YEAR);

        $this->turn(true, 1, self::PAST_SCHOOL_YEAR);

        $this->saveMain($locked, self::PARTS['day'])->assertSessionHasErrors('schedule_lock');
        $this->saveMain($otherSemester, self::PARTS['day'])->assertSessionHasNoErrors();
        $this->post(route('get.enrollment.course.section', [md5('1'), self::SCHOOL_YEAR]))
            ->assertJsonPath('locked_parts', array_keys(ScheduleLocks::PARTS))
            ->assertJsonPath('year_levels.0.year_section.0.section', 'A');
        $this->post(route('get.enrollment.course.section', [md5('1'), self::PAST_SCHOOL_YEAR]))->assertJsonPath('locked_parts', []);

        $this->actingAs($this->person('program_head', 2));
        $this->saveMain($otherDepartment, self::PARTS['day'])->assertSessionHasNoErrors();
        $this->getClasses($this->sectionOf($otherDepartment))->assertJsonPath('locked_parts', []);
        $this->post(route('get.enrollment.course.section', [md5('2'), self::SCHOOL_YEAR]))->assertJsonPath('locked_parts', []);
    }

    public function test_the_switch_decides_whatever_the_enrollment_dates_are(): void
    {
        foreach (['before enrollment opens' => [3, 9], 'while it is open' => [-3, 3], 'after it ended' => [-9, -3]] as $when => [$starts, $ends]) {
            $this->enrollment($starts, $ends);
            $class = $this->schedule(1);
            $second = $this->secondSchedule($class);
            $before = $this->scheduleRows();

            $this->turn(false);
            foreach ($this->scheduleActions($class, $second) as $name => $action) {
                $refusal = $action()->exception;
                $this->assertInstanceOf(ValidationException::class, $refusal, "{$name} {$when}");
                $this->assertSame(['schedule_lock' => ['This cannot be changed right now. Nothing was saved.']], $refusal->errors(), "{$name} {$when}");
                $this->assertEquals($before, $this->scheduleRows(), "{$name} {$when}");
            }
            // The mark that lets students be moved in a closed semester does nothing here.
            $this->postJson(route('delete-main-class', [$class, 'correction' => 1]))->assertJsonValidationErrors('schedule_lock');

            $this->turn(true);
            foreach ($this->scheduleActions($class, $second) as $name => $action) {
                $this->assertNull($action()->exception, "{$name} {$when}");
                $this->assertNotEquals($before, $this->scheduleRows(), "{$name} {$when}");
                $before = $this->scheduleRows();
            }
        }
    }

    public function test_the_size_of_a_section_can_change_without_scheduling_until_enrollment_ends(): void
    {
        $section = $this->sectionOf($this->schedule(1));
        $save = fn (string $name, int $size) => $this->post(route('edit.section'), ['id' => $section, 'section' => $name, 'max_students' => $size]);
        $saved = fn () => (array) DB::table('year_section')->where('id', $section)->first(['section', 'max_students']);
        $this->turn(false);

        foreach ([60 => [3, 9], 70 => [-3, 3]] as $size => [$starts, $ends]) {
            $this->enrollment($starts, $ends);
            $save('A', $size)->assertSessionHasNoErrors();
            $save('B', 99)->assertSessionHasErrors('schedule_lock');
            $this->assertSame(['section' => 'A', 'max_students' => $size], $saved());
        }

        $this->enrollment(-9, -3);
        $save('A', 80)->assertSessionHasErrors('schedule_lock');
        $this->assertSame(['section' => 'A', 'max_students' => 70], $saved());

        $this->turn(true);
        $save('B', 80)->assertSessionHasNoErrors();
        $this->assertSame(['section' => 'B', 'max_students' => 80], $saved());
    }

    public function test_the_pages_of_a_closed_semester_are_view_only_while_scheduling_is_off(): void
    {
        $this->schedule(1);
        $this->schedule(1, [], self::PAST_SCHOOL_YEAR);
        $viewOnly = fn (int $semester) => [
            $this->open(route('enrollment.view', [md5('1'), 'semester' => $semester]))->json('props.viewOnly'),
            $this->open(route('enrollment.view.class', [md5('1'), 'First-Year', 'section' => 'A', 'semester' => $semester]))->json('props.viewOnly'),
        ];
        $rooms = fn (int $semester) => $this->open(route('enrollment.room-schedules', ['semester' => $semester]))->json('props.viewOnly');
        $schoolYearPages = fn (string $year, string $term) => [
            $this->open(route('school-year.course.view', [$year, $term, md5('1')]))->json('props.schedulesClosed'),
            $this->open(route('school-year.view.class', [$year, $term, md5('1'), 'First-Year', 'section' => 'A']))->json('props.schedulesClosed'),
        ];

        $this->assertSame([true, true], $viewOnly(self::PAST_SCHOOL_YEAR));
        $this->assertTrue($rooms(self::PAST_SCHOOL_YEAR));
        $this->assertSame([true, true], $schoolYearPages('2019-2020', 'Second'));

        $this->turn(true, 1, self::PAST_SCHOOL_YEAR);
        $this->assertSame([false, false], $viewOnly(self::PAST_SCHOOL_YEAR));
        $this->assertFalse($rooms(self::PAST_SCHOOL_YEAR));
        $this->assertSame([false, false], $schoolYearPages('2019-2020', 'Second'));

        // While enrollment is open or still to come, the locked parts are grey instead.
        $this->turn(false);
        $this->assertSame([false, false], $viewOnly(self::SCHOOL_YEAR));
        $this->assertFalse($rooms(self::SCHOOL_YEAR));
        $this->assertSame([false, false], $schoolYearPages('2026-2027', 'First'));
        $this->postJson(route('get.enrollment.course.section', [md5('1'), self::SCHOOL_YEAR]))
            ->assertJsonPath('scheduling', false)
            ->assertJsonPath('locked_parts', array_keys(ScheduleLocks::PARTS));

        // The others never change a schedule, so a closed semester stays view only for them.
        foreach ([$this->registrar, $this->person('evaluator', 1)] as $other) {
            $this->actingAs($other);
            $this->assertSame([true, true], $viewOnly(self::PAST_SCHOOL_YEAR));
        }
    }

    public function test_the_registrar_turns_scheduling_on_and_off_by_department_or_all_at_once(): void
    {
        $this->actingAs($this->registrar);
        $this->getJson($this->locksUrl())->assertOk()->assertJsonPath('departments.*.open', [true, true]);
        $this->getJson($this->locksUrl(self::PAST_SCHOOL_YEAR))->assertJsonPath('departments.*.open', [false, false]);

        $this->setLock(1, ['day'], true);
        $this->setScheduling(1, false)->assertJsonPath('departments.*.open', [false, true]);
        $this->setScheduling(null, false)->assertJsonPath('departments.*.open', [false, false]);
        $this->assertDatabaseHas('schedule_locks', ['school_year_id' => self::SCHOOL_YEAR, 'department_id' => 2, 'updated_by' => $this->registrar->id]);

        // The locked parts are still there when it is turned on again, and can change in between.
        $this->setLock(1, ['room'], true)->assertJsonPath('departments.*.open', [false, false]);
        $this->setScheduling(null, true)
            ->assertJsonPath('departments.*.open', [true, true])
            ->assertJsonPath('departments.*.locked_parts', [['day', 'room'], []]);

        $this->getJson($this->locksUrl(self::PAST_SCHOOL_YEAR))->assertJsonPath('departments.*.open', [false, false]);
    }

    public function test_a_new_department_starts_with_scheduling_off_in_past_semesters(): void
    {
        $this->actingAs($this->registrar);
        $this->post(route('department.add.department'), ['department_name' => 'Nursing', 'department_name_abbreviation' => 'CN'])->assertSuccessful();

        $this->getJson($this->locksUrl())->assertJsonPath('departments.*.open', [true, true, true]);
        $this->getJson($this->locksUrl(self::PAST_SCHOOL_YEAR))->assertJsonPath('departments.*.open', [false, false, false]);
    }

    public function test_the_migration_keeps_what_was_locked_and_turns_it_off_in_past_semesters(): void
    {
        $everything = array_keys(ScheduleLocks::PARTS);
        $migration = $this->switchMigration();
        $migration->down();
        DB::table('schedule_locks')->delete();
        DB::table('schedule_locks')->insert([
            ['school_year_id' => self::SCHOOL_YEAR, 'department_id' => 1, 'locked_parts' => json_encode($everything)],
            ['school_year_id' => self::SCHOOL_YEAR, 'department_id' => 2, 'locked_parts' => '["day","room"]'],
            ['school_year_id' => self::PAST_SCHOOL_YEAR, 'department_id' => 1, 'locked_parts' => '["time"]'],
        ]);
        DB::table('school_years')->update(['allow_enrollment' => false]);
        DB::table('school_years')->insert([
            'id' => 3, 'semester_id' => 2, 'start_year' => 2026, 'end_year' => 2027, 'allow_enrollment' => false,
            'start_date' => now()->addDay()->toDateString(), 'end_date' => now()->addDays(9)->toDateString(),
        ]);

        $migration->up();

        $rows = fn () => DB::table('schedule_locks')->orderBy('school_year_id')->orderBy('department_id')->get()
            ->map(fn ($lock) => [$lock->school_year_id, $lock->department_id, (bool) ($lock->is_open ?? true), json_decode($lock->locked_parts)])->all();
        $this->assertSame([
            [self::SCHOOL_YEAR, 1, false, []],
            [self::SCHOOL_YEAR, 2, true, ['day', 'room']],
            [self::PAST_SCHOOL_YEAR, 1, false, ['time']],
            [self::PAST_SCHOOL_YEAR, 2, false, []],
        ], $rows());
        // The semester to come opens by itself. One that is paused within its dates stays paused.
        $this->assertSame([1 => 0, 2 => 0, 3 => 1], DB::table('school_years')->orderBy('id')->pluck('allow_enrollment', 'id')->all());

        $migration->down();
        $this->assertSame([$everything, ['day', 'room'], $everything, $everything], array_column($rows(), 3));
    }

    public function test_a_program_head_cannot_change_another_departments_schedules(): void
    {
        $class = $this->schedule(1);
        $second = $this->secondSchedule($class);
        $before = $this->scheduleRows();
        $actions = $this->scheduleActions($class, $second);

        // Another department's program head, and one without a department.
        foreach ([$this->person('program_head', 2), $this->person('program_head')] as $stranger) {
            $this->actingAs($stranger);
            foreach ($actions as $name => $action) {
                $this->assertSame(403, $action()->status(), $name);
                $this->assertEquals($before, $this->scheduleRows(), $name);
            }
        }

        // The same actions all work for the department's own program head.
        $this->actingAs($this->head);
        foreach ($actions as $name => $action) {
            $this->assertLessThan(400, $action()->status(), $name);
            $this->assertNotEquals($before, $this->scheduleRows(), $name);
        }
        $this->assertDatabaseHas('year_section', ['course_id' => 1, 'section' => 'B']);
        $this->assertDatabaseMissing('year_section', ['id' => $before[0][0]->id]);
    }

    public function test_a_program_head_can_only_open_their_own_departments_sections(): void
    {
        $this->schedule(1);
        $this->schedule(2);
        $this->schedule(1, [], self::PAST_SCHOOL_YEAR);
        $this->schedule(2, [], self::PAST_SCHOOL_YEAR);
        $pages = fn (string $course) => [
            fn () => $this->open(route('enrollment.view', $course)),
            fn () => $this->open(route('enrollment.view.class', [$course, 'First-Year', 'section' => 'A'])),
            fn () => $this->postJson(route('get.enrollment.course.section', [$course, self::SCHOOL_YEAR])),
            fn () => $this->open(route('school-year.course.view', ['2019-2020', 'Second', $course])),
            fn () => $this->open(route('school-year.view.class', ['2019-2020', 'Second', $course, 'First-Year', 'section' => 'A'])),
        ];

        foreach ($pages(md5('1')) as $page) {
            $page()->assertOk();
        }
        foreach ($pages(md5('2')) as $page) {
            $page()->assertForbidden();
        }

        // The registrar opens every department's, and evaluators keep the pages they enroll from.
        $this->actingAs($this->registrar);
        foreach ([...$pages(md5('1')), ...$pages(md5('2'))] as $page) {
            $page()->assertOk();
        }
        $this->actingAs($this->person('evaluator', 1));
        foreach (array_slice($pages(md5('2')), 0, 3) as $page) {
            $page()->assertOk();
        }
    }

    public function test_a_program_without_a_department_belongs_to_no_program_head(): void
    {
        DB::table('course')->insert(['id' => 3, 'department_id' => null, 'course_name' => 'New', 'course_name_abbreviation' => 'NEW']);
        $class = $this->schedule(3);

        foreach ([$this->head, $this->person('program_head')] as $head) {
            $this->actingAs($head);
            $this->saveMain($class, self::PARTS['day'])->assertForbidden();
        }
        $this->assertDatabaseHas('year_section_subjects', ['id' => $class, ...self::SAVED]);
    }

    public function test_deleting_a_class_twice_is_not_refused(): void
    {
        $class = $this->schedule(1);
        $second = $this->secondSchedule($class);

        foreach ([1, 2] as $click) {
            $this->postJson(route('delete-second-class', $second))->assertOk();
            $this->postJson(route('delete-main-class', $class))->assertOk();
        }
    }

    public function test_the_registrar_locks_and_unlocks_by_department_or_all_at_once(): void
    {
        $this->actingAs($this->registrar);
        $this->getJson($this->locksUrl())->assertOk()
            ->assertJsonPath('departments.0.name', 'Computing')
            ->assertJsonPath('departments.*.locked_parts', [[], []]);

        // Kept in one order, whatever order they were locked in.
        $this->setLock(1, ['time'], true)->assertJsonPath('departments.*.locked_parts', [['time'], []]);
        $this->setLock(1, ['day'], true)->assertJsonPath('departments.*.locked_parts', [['day', 'time'], []]);
        // Locking twice changes nothing.
        $this->setLock(1, ['day'], true)->assertJsonPath('departments.*.locked_parts', [['day', 'time'], []]);

        $this->setLock(null, ['instructor'], true)
            ->assertJsonPath('departments.*.locked_parts', [['day', 'time', 'instructor'], ['instructor']]);
        $this->setLock(null, array_keys(ScheduleLocks::PARTS), true)
            ->assertJsonPath('departments.*.locked_parts', [array_keys(ScheduleLocks::PARTS), array_keys(ScheduleLocks::PARTS)]);
        $this->setLock(2, ['room'], false)
            ->assertJsonPath('departments.1.locked_parts', ['day', 'time', 'instructor', 'classes'])
            ->assertJsonPath('departments.0.locked_parts', array_keys(ScheduleLocks::PARTS));

        $this->assertSame(2, DB::table('schedule_locks')->where('school_year_id', self::SCHOOL_YEAR)->count());
        $this->assertDatabaseHas('schedule_locks', ['department_id' => 2, 'updated_by' => $this->registrar->id]);
        $this->getJson($this->locksUrl(self::PAST_SCHOOL_YEAR))->assertJsonPath('departments.*.locked_parts', [[], []]);
    }

    public function test_only_the_registrar_can_change_the_locks(): void
    {
        $before = DB::table('schedule_locks')->get();

        foreach (['program_head', 'evaluator', 'faculty', 'student'] as $role) {
            $this->actingAs($this->person($role));
            $this->getJson($this->locksUrl())->assertForbidden();
            $this->setLock(1, ['day'], false, 403);
            $this->setScheduling(1, false, 403);
        }

        $this->actingAs($this->registrar);
        $this->setLock(1, ['everything'], true, 422);
        $this->setLock(1, [], true, 422);
        $this->setLock(99, ['day'], true, 422);
        $this->patchJson($this->locksUrl(), ['parts' => ['day'], 'locked' => true])->assertJsonValidationErrors('department_id');
        $this->patchJson($this->locksUrl(99), ['department_id' => 1, 'parts' => ['day'], 'locked' => true])->assertNotFound();
        $this->setScheduling(99, false, 422);
        $this->patchJson(route('school-year.scheduling', self::SCHOOL_YEAR), ['on' => false])->assertJsonValidationErrors('department_id');
        $this->patchJson(route('school-year.scheduling', self::SCHOOL_YEAR), ['department_id' => 1])->assertJsonValidationErrors('on');
        $this->patchJson(route('school-year.scheduling', 99), ['department_id' => 1, 'on' => false])->assertNotFound();
        $this->assertEquals($before, DB::table('schedule_locks')->get());
    }

    private function switchMigration(): Migration
    {
        return require database_path('migrations/2027_01_01_100000_add_scheduling_switch_to_schedule_locks.php');
    }

    /** Moves the enrollment dates of the semester: days from today. */
    private function enrollment(int $starts, int $ends): void
    {
        DB::table('school_years')->where('id', self::SCHOOL_YEAR)
            ->update(['start_date' => now()->addDays($starts)->toDateString(), 'end_date' => now()->addDays($ends)->toDateString()]);
    }

    private function turn(bool $on, ?int $departmentId = 1, int $schoolYearId = self::SCHOOL_YEAR): void
    {
        app(ScheduleLocks::class)->turn($on, $schoolYearId, $departmentId, $this->registrar->id);
    }

    private function setScheduling(?int $departmentId, bool $on, int $status = 200): TestResponse
    {
        return $this->patchJson(route('school-year.scheduling', self::SCHOOL_YEAR), ['department_id' => $departmentId, 'on' => $on])->assertStatus($status);
    }

    private function lock(array $parts, ?int $departmentId = 1): void
    {
        $locks = app(ScheduleLocks::class);
        $locks->set(self::SCHOOL_YEAR, $departmentId, array_keys(ScheduleLocks::PARTS), false, null);
        $locks->set(self::SCHOOL_YEAR, $departmentId, $parts, true, $this->registrar->id);
    }

    private function unlock(array $parts): void
    {
        app(ScheduleLocks::class)->set(self::SCHOOL_YEAR, 1, $parts, false, $this->registrar->id);
    }

    private function locksUrl(int $schoolYearId = self::SCHOOL_YEAR): string
    {
        return route('school-year.schedule-locks', $schoolYearId);
    }

    private function setLock(?int $departmentId, array $parts, bool $locked, int $status = 200): TestResponse
    {
        return $this->patchJson(route('school-year.schedule-locks.update', self::SCHOOL_YEAR), [
            'department_id' => $departmentId, 'parts' => $parts, 'locked' => $locked,
        ])->assertStatus($status);
    }

    private function getClasses(int $sectionId): TestResponse
    {
        return $this->postJson(route('enrollment.get.classes'), ['yearSectionId' => $sectionId])->assertOk();
    }

    /** Saves the edit form: what was saved before, with these changes. */
    private function saveMain(int $id, array $changes): TestResponse
    {
        return $this->post(route('enrollment.update.main.class'), ['id' => $id, ...self::SAVED, ...$changes]);
    }

    private function saveSecond(int $id, array $changes): TestResponse
    {
        return $this->post(route('enrollment.update.second.class'), ['id' => $id, ...self::SAVED, ...$changes]);
    }

    /** Saves the week of a class's section. */
    private function saveSection(int $classId, array $schedules): TestResponse
    {
        return $this->postJson(route('enrollment.update.section', $this->sectionOf($classId)), ['schedules' => $schedules]);
    }

    private function withoutInstructor(array $values): array
    {
        unset($values['faculty_id']);

        return $values;
    }

    private function sectionOf(int $classId): int
    {
        return DB::table('year_section_subjects')->where('id', $classId)->value('year_section_id');
    }

    private function schedule(int $courseId, array $values = [], int $schoolYearId = self::SCHOOL_YEAR): int
    {
        $section = DB::table('year_section')->insertGetId([
            'school_year_id' => $schoolYearId, 'course_id' => $courseId, 'year_level_id' => 1,
            'section' => 'A', 'max_students' => 50,
        ]);

        return DB::table('year_section_subjects')->insertGetId([
            'year_section_id' => $section, 'subject_id' => 1, 'class_code' => 'BSIT-1A',
            ...self::SAVED, ...$values,
        ]);
    }

    private function secondSchedule(int $classId): int
    {
        return DB::table('subject_secondary_schedule')->insertGetId([
            'year_section_subjects_id' => $classId, ...$this->withoutInstructor(self::SAVED),
        ]);
    }

    private function person(string $role, ?int $departmentId = null): User
    {
        $person = User::forceCreate([
            'user_id_no' => uniqid($role), 'user_role' => $role, 'password' => 'not-a-real-password',
        ]);
        DB::table('faculty')->insert(['faculty_id' => $person->id, 'department_id' => $departmentId]);

        return $person;
    }

    /** Opens a page the way Inertia does, so no built assets are needed. */
    private function open(string $url): TestResponse
    {
        return $this->get($url, ['X-Inertia' => 'true']);
    }

    /** Everything a program head can do to a class and its section, deleting last. */
    private function scheduleActions(int $class, int $second): array
    {
        $section = $this->sectionOf($class);

        return [
            'edit class' => fn () => $this->saveMain($class, self::PARTS['day']),
            'edit second schedule' => fn () => $this->saveSecond($second, self::PARTS['day']),
            'edit week' => fn () => $this->saveSection($class, [['type' => 'main', 'id' => $class, ...self::PARTS['room']]]),
            'edit section' => fn () => $this->post(route('edit.section'), ['id' => $section, 'section' => 'Z', 'max_students' => 1]),
            'add subject' => fn () => $this->postJson(route('class.add.subject', [$section, 'NEW101'])),
            'add second schedule' => fn () => $this->postJson(route('add-second-class', $class)),
            'add section' => fn () => $this->post(route('add.new.section', self::SCHOOL_YEAR), [
                'course_id' => md5('1'), 'year_level_id' => 1, 'section' => 'B', 'max_students' => 50,
            ]),
            'delete second schedule' => fn () => $this->postJson(route('delete-second-class', $second)),
            'delete class' => fn () => $this->postJson(route('delete-main-class', $class)),
            'delete section' => fn () => $this->postJson(route('delete.section', $section)),
        ];
    }

    private function scheduleRows(): array
    {
        return array_map(
            fn ($table) => DB::table($table)->orderBy('id')->get()->toArray(),
            ['year_section', 'year_section_subjects', 'subject_secondary_schedule'],
        );
    }

    private function createTables(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('user_id_no')->unique();
            $table->string('user_role');
            $table->string('email')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('user_information', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
        });
        Schema::create('department', function (Blueprint $table) {
            $table->id();
            $table->string('department_name');
            $table->string('department_name_abbreviation');
            $table->timestamps();
        });
        Schema::create('course', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->nullable()->constrained('department');
            $table->string('course_name');
            $table->string('course_name_abbreviation');
            $table->timestamps();
        });
        Schema::create('faculty', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faculty_id')->constrained('users');
            $table->foreignId('department_id')->nullable()->constrained('department');
        });
        Schema::create('semesters', function (Blueprint $table) {
            $table->id();
            $table->string('semester_name');
        });
        Schema::create('school_years', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('semester_id');
            $table->integer('start_year');
            $table->integer('end_year');
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('allow_enrollment')->default(true);
            $table->timestamps();
        });
        Schema::create('year_level', function (Blueprint $table) {
            $table->id();
            $table->string('year_level');
            $table->string('year_level_name');
            $table->timestamps();
        });
        Schema::create('year_section', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id')->constrained('school_years');
            $table->foreignId('course_id')->constrained('course');
            $table->foreignId('year_level_id')->constrained('year_level');
            $table->string('section');
            $table->integer('max_students');
            $table->timestamps();
        });
        Schema::create('enrolled_students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_id')->constrained('year_section');
        });
        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('type')->nullable();
            $table->string('subject_code');
            $table->string('descriptive_title');
            $table->timestamps();
        });
        // What a new section of program 1 is filled from.
        Schema::create('curriculum', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('course');
        });
        Schema::create('curriculum_term', function (Blueprint $table) {
            $table->id();
            $table->foreignId('curriculum_id')->constrained('curriculum');
            $table->foreignId('year_level_id')->constrained('year_level');
            $table->foreignId('semester_id')->constrained('semesters');
            $table->boolean('active');
        });
        Schema::create('curriculum_term_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('curriculum_term_id')->constrained('curriculum_term');
            $table->foreignId('subject_id')->constrained('subjects');
        });
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('room_name');
            $table->boolean('is_online')->default(false);
            $table->timestamps();
        });
        Schema::create('year_section_subjects', function (Blueprint $table) {
            $table->id();
            $table->string('public_id')->nullable();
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
            $table->foreignId('year_section_subjects_id')->constrained('year_section_subjects')->cascadeOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('rooms');
            $table->string('day');
            $table->string('start_time');
            $table->string('end_time');
            $table->timestamps();
        });
        Schema::create('student_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrolled_students_id')->nullable()->constrained('enrolled_students');
            $table->foreignId('year_section_subjects_id')->constrained('year_section_subjects');
        });
        Schema::create('grade_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subjects_id')->constrained('year_section_subjects');
        });

        DB::table('users')->insert(['id' => 50, 'user_id_no' => 'teacher', 'user_role' => 'faculty', 'password' => 'x']);
        DB::table('department')->insert([
            ['id' => 1, 'department_name' => 'Computing', 'department_name_abbreviation' => 'CC'],
            ['id' => 2, 'department_name' => 'Education', 'department_name_abbreviation' => 'ED'],
        ]);
        DB::table('course')->insert([
            ['id' => 1, 'department_id' => 1, 'course_name' => 'Information Technology', 'course_name_abbreviation' => 'BSIT'],
            ['id' => 2, 'department_id' => 2, 'course_name' => 'Elementary Education', 'course_name_abbreviation' => 'BEED'],
        ]);
        DB::table('semesters')->insert([['id' => 1, 'semester_name' => 'First'], ['id' => 2, 'semester_name' => 'Second']]);
        DB::table('school_years')->insert([
            ['id' => self::SCHOOL_YEAR, 'semester_id' => 1, 'start_year' => 2026, 'end_year' => 2027, 'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addDay()->toDateString()],
            ['id' => self::PAST_SCHOOL_YEAR, 'semester_id' => 2, 'start_year' => 2019, 'end_year' => 2020, 'start_date' => '2020-01-01', 'end_date' => '2020-01-31'],
        ]);
        DB::table('year_level')->insert(['id' => 1, 'year_level' => '1', 'year_level_name' => 'First Year']);
        DB::table('subjects')->insert([
            ['id' => 1, 'subject_code' => 'OLD101', 'descriptive_title' => 'Old Subject'],
            ['id' => 2, 'subject_code' => 'NEW101', 'descriptive_title' => 'New Subject'],
        ]);
        DB::table('curriculum')->insert(['id' => 1, 'course_id' => 1]);
        DB::table('curriculum_term')->insert(['id' => 1, 'curriculum_id' => 1, 'year_level_id' => 1, 'semester_id' => 1, 'active' => true]);
        DB::table('curriculum_term_subjects')->insert(['curriculum_term_id' => 1, 'subject_id' => 1]);
        DB::table('rooms')->insert([['id' => 1, 'room_name' => 'Room 1'], ['id' => 2, 'room_name' => 'Room 2']]);
    }
}
