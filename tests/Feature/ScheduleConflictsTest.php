<?php

namespace Tests\Feature;

use App\Http\Middleware\DatabaseBasedMaintenance;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogAuthenticatedUserActivity;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ScheduleConflictsTest extends TestCase
{
    private const SCHOOL_YEAR = 1;
    private const PAST_SCHOOL_YEAR = 2;

    private const ONLINE = 3;

    // Rooms 1 and 2, instructors 50 and 51.
    private const FREE = ['day' => 'Monday', 'start_time' => '07:30', 'end_time' => '10:30', 'room_id' => null, 'faculty_id' => null];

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

        $this->createTables();
        $this->actingAs($this->person('program_head'));
    }

    public function test_a_taken_room_instructor_or_section_is_refused_and_named(): void
    {
        $taken = $this->schedule('B', ['room_id' => 1, 'faculty_id' => 50, 'day' => 'Wednesday', 'start_time' => '12:08', 'end_time' => '13:38']);
        $class = $this->schedule('A');
        $wednesday = ['day' => 'Wednesday', 'start_time' => '13:00', 'end_time' => '14:30'];
        $what = 'Subject 1 (BSIT-1B) on Wednesday, 12:08 PM to 1:38 PM. Nothing was saved.';

        $this->refused($this->save($class, [...$wednesday, 'room_id' => 1]), "The room is already used by {$what}");
        $this->refused($this->save($class, [...$wednesday, 'faculty_id' => 50]), "The instructor already teaches {$what}");
        $this->assertDatabaseHas('year_section_subjects', ['id' => $class, ...self::FREE]);

        // Another class of the same section, in another room with another instructor.
        $sameSection = $this->schedule('B', ['room_id' => 2, 'faculty_id' => 51]);
        $this->refused($this->save($sameSection, [...$wednesday, 'room_id' => 2, 'faculty_id' => 51]), "This section already has {$what}");

        // Free once the other class has moved.
        DB::table('year_section_subjects')->where('id', $taken)->update(['day' => 'Friday']);
        $this->save($class, [...$wednesday, 'room_id' => 1, 'faculty_id' => 50])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('year_section_subjects', ['id' => $class, ...$wednesday, 'room_id' => 1, 'faculty_id' => 50]);
    }

    public function test_only_times_that_overlap_on_a_shared_day_clash(): void
    {
        $other = $this->schedule('B', ['room_id' => 1]);
        $class = $this->schedule('A', ['room_id' => 1, 'day' => 'Sunday']);

        foreach ([
            // The other class, this class, and whether they clash.
            [['Monday', '07:30', '10:30'], ['Monday', '10:30', '12:00'], false],
            [['Monday', '07:30', '10:30'], ['Monday', '06:00', '07:30'], false],
            [['Monday', '07:30', '10:30'], ['Monday', '10:00', '11:30'], true],
            [['Monday', '07:30', '10:30'], ['Monday', '08:00', '09:00'], true],
            [['Monday', '7:30', '10:30'], ['Monday', '10:00', '11:00'], true],
            [['Monday', '7:30', '10:30'], ['Monday', '13:00', '14:00'], false],
            [['Mon-Fri', '07:30', '08:30'], ['Wednesday', '08:00', '09:00'], true],
            [['Mon-Fri', '07:30', '08:30'], ['Saturday', '08:00', '09:00'], false],
            [['Mon,Wed,Fri', '07:30', '08:30'], ['Tue,Thu', '07:30', '08:30'], false],
            [['Mon,Wed,Fri', '07:30', '08:30'], ['Tue,Fri', '07:30', '08:30'], true],
            [['Mon,Wed,Fri', '07:30', '08:30'], ['Tue-Thu', '07:30', '08:30'], true],
            [['TBA', 'TBA', 'TBA'], ['Monday', '07:30', '08:30'], false],
            [['TBA', '07:30', '08:30'], ['Monday', '07:30', '08:30'], false],
            [['Monday', 'TBA', 'TBA'], ['Monday', '07:30', '08:30'], false],
            [['Monday', '07:30', '08:30'], ['TBA', 'TBA', 'TBA'], false],
        ] as [$theirs, $mine, $clash]) {
            $columns = ['day', 'start_time', 'end_time'];
            DB::table('year_section_subjects')->where('id', $other)->update(array_combine($columns, $theirs));

            $response = $this->save($class, [...array_combine($columns, $mine), 'room_id' => 1]);
            $case = implode(' ', $theirs).' and '.implode(' ', $mine);
            $this->assertSame($clash, session()->has('errors'), $case);
            $response->assertStatus($clash ? 302 : 200);
            $this->flushSession();
        }
    }

    public function test_a_class_does_not_clash_with_itself_or_with_another_semester(): void
    {
        $this->schedule('B', ['room_id' => 1, 'faculty_id' => 50], self::PAST_SCHOOL_YEAR);
        $class = $this->schedule('A', ['room_id' => 1, 'faculty_id' => 50]);

        $this->save($class, ['room_id' => 1, 'faculty_id' => 50, 'start_time' => '08:00', 'end_time' => '11:00'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('year_section_subjects', ['id' => $class, 'start_time' => '08:00', 'end_time' => '11:00']);
    }

    public function test_classes_without_a_room_or_an_instructor_do_not_clash_over_them(): void
    {
        $this->schedule('B');
        $class = $this->schedule('A', ['day' => 'TBA', 'start_time' => 'TBA', 'end_time' => 'TBA']);

        $this->save($class, [])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('year_section_subjects', ['id' => $class, ...self::FREE]);
    }

    public function test_second_schedules_are_checked_too(): void
    {
        $taken = $this->schedule('B', ['room_id' => 1, 'faculty_id' => 50]);
        $this->secondSchedule($taken, ['room_id' => 2, 'day' => 'Friday']);
        $class = $this->schedule('A', ['day' => 'Tuesday', 'faculty_id' => 50]);
        // The first class and the first second schedule can have the same number: they are still two schedules.
        $second = $this->secondSchedule($class, ['day' => 'Saturday']);
        $friday = 'Subject 1 (BSIT-1B) on Friday, 7:30 AM to 10:30 AM. Nothing was saved.';
        $monday = 'Subject 1 (BSIT-1B) on Monday, 7:30 AM to 10:30 AM. Nothing was saved.';

        // A class against a second schedule, by room and by instructor.
        $this->refused($this->save($class, ['day' => 'Friday', 'room_id' => 2]), "The room is already used by {$friday}");
        $this->refused($this->save($class, ['day' => 'Friday', 'faculty_id' => 50]), "The instructor already teaches {$friday}");
        // A second schedule against a class and another second schedule. Its instructor is its class's.
        $this->refused($this->saveSecond($second, ['day' => 'Monday']), "The instructor already teaches {$monday}");
        $this->refused($this->saveSecond($second, ['day' => 'Friday', 'room_id' => 2]), "The room is already used by {$friday}");
        // And against its own class.
        $this->refused(
            $this->saveSecond($second, ['day' => 'Tuesday']),
            'This section already has Subject 2 (BSIT-1A) on Tuesday, 7:30 AM to 10:30 AM. Nothing was saved.',
        );
        $this->assertDatabaseHas('subject_secondary_schedule', ['id' => $second, 'day' => 'Saturday', 'room_id' => null]);

        $this->saveSecond($second, ['day' => 'Thursday', 'room_id' => 2])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('subject_secondary_schedule', ['id' => $second, 'day' => 'Thursday', 'room_id' => 2]);
    }

    public function test_a_new_instructor_must_be_free_for_the_second_schedule_as_well(): void
    {
        $this->schedule('B', ['faculty_id' => 50, 'day' => 'Friday']);
        $class = $this->schedule('A', ['day' => 'Tuesday']);
        $second = $this->secondSchedule($class, ['day' => 'Friday']);

        $this->refused(
            $this->save($class, ['day' => 'Tuesday', 'faculty_id' => 50]),
            'The instructor already teaches Subject 1 (BSIT-1B) on Friday, 7:30 AM to 10:30 AM. Nothing was saved.',
        );
        $this->save($class, ['day' => 'Tuesday', 'faculty_id' => 51])->assertSessionHasNoErrors();

        DB::table('subject_secondary_schedule')->where('id', $second)->update(['day' => 'Thursday']);
        $this->save($class, ['day' => 'Tuesday', 'faculty_id' => 50])->assertSessionHasNoErrors();
    }

    public function test_the_classes_of_a_section_can_trade_times_in_one_save(): void
    {
        $morning = ['day' => 'Mon,Wed', 'start_time' => '07:30', 'end_time' => '09:00'];
        $noon = ['day' => 'Tue,Thu', 'start_time' => '10:30', 'end_time' => '12:00'];
        $one = $this->schedule('A', [...$morning, 'room_id' => 1, 'faculty_id' => 50]);
        $two = $this->schedule('A', [...$noon, 'room_id' => 1, 'faculty_id' => 50]);
        $new = $this->schedule('A', ['day' => 'TBA', 'start_time' => 'TBA', 'end_time' => 'TBA']);
        $second = $this->secondSchedule($two, ['day' => 'Friday']);

        $this->saveSection($one, [
            ['type' => 'main', 'id' => $one, ...$noon],
            ['type' => 'main', 'id' => $two, ...$morning, 'room_id' => 2, 'faculty_id' => 51],
            ['type' => 'main', 'id' => $new, ...self::FREE, 'day' => 'Friday', 'faculty_id' => 50],
            ['type' => 'second', 'id' => $second, 'day' => 'Saturday', 'room_id' => 1],
        ])->assertOk();

        $this->assertDatabaseHas('year_section_subjects', ['id' => $one, ...$noon, 'room_id' => 1, 'faculty_id' => 50]);
        $this->assertDatabaseHas('year_section_subjects', ['id' => $two, ...$morning, 'room_id' => 2, 'faculty_id' => 51]);
        $this->assertDatabaseHas('year_section_subjects', ['id' => $new, ...self::FREE, 'day' => 'Friday', 'faculty_id' => 50]);
        $this->assertDatabaseHas('subject_secondary_schedule', ['id' => $second, 'day' => 'Saturday', 'start_time' => '07:30', 'room_id' => 1]);
    }

    public function test_a_section_is_saved_as_a_whole_or_not_at_all(): void
    {
        $this->schedule('B', ['room_id' => 1, 'faculty_id' => 50]);
        $one = $this->schedule('A', ['day' => 'Tuesday']);
        $two = $this->schedule('A', ['day' => 'Wednesday']);
        $second = $this->secondSchedule($two, ['day' => 'Friday']);
        $before = $this->rows();
        $refused = function (array $schedules, string $message) use ($one, $before) {
            $this->saveSection($one, $schedules)->assertJsonValidationErrors(['schedule_conflict' => $message]);
            $this->assertEquals($before, $this->rows());
        };

        // The first change alone could be saved.
        $thursday = ['type' => 'main', 'id' => $one, 'day' => 'Thursday'];
        $refused(
            [$thursday, ['type' => 'main', 'id' => $two, 'day' => 'Monday', 'room_id' => 1]],
            'Subject 3 (BSIT-1A): The room is already used by Subject 1 (BSIT-1B) on Monday, 7:30 AM to 10:30 AM. Nothing was saved.',
        );
        $refused(
            [$thursday, ['type' => 'main', 'id' => $two, 'day' => 'Thursday']],
            'Subject 2 (BSIT-1A): This section already has Subject 3 (BSIT-1A) on Thursday, 7:30 AM to 10:30 AM. Nothing was saved.',
        );
        // A new instructor must be free for the second schedule too, where that is after the save.
        $refused(
            [['type' => 'second', 'id' => $second, 'day' => 'Monday'], ['type' => 'main', 'id' => $two, 'faculty_id' => 50]],
            'Subject 3 (BSIT-1A): The instructor already teaches Subject 1 (BSIT-1B) on Monday, 7:30 AM to 10:30 AM. Nothing was saved.',
        );
        // With one class, the message doesn't have to say which.
        $refused(
            [['type' => 'main', 'id' => $two, 'day' => 'Monday', 'faculty_id' => 50]],
            'The instructor already teaches Subject 1 (BSIT-1B) on Monday, 7:30 AM to 10:30 AM. Nothing was saved.',
        );
        // A class of another section, or one that was deleted.
        $other = $this->schedule('C');
        $before = $this->rows();
        foreach ([$other, 999] as $id) {
            $this->saveSection($one, [$thursday, ['type' => 'main', 'id' => $id, 'day' => 'Friday']])
                ->assertJsonValidationErrors(['schedule_conflict' => 'One of these classes is no longer in this section. Nothing was saved.']);
            $this->assertEquals($before, $this->rows());
        }
    }

    public function test_only_the_changed_parts_of_a_section_are_saved(): void
    {
        $class = $this->schedule('A', ['room_id' => 1, 'faculty_id' => 50]);

        // Saved by someone else while the week was open.
        DB::table('year_section_subjects')->where('id', $class)->update(['day' => 'Friday', 'faculty_id' => 51]);
        $this->saveSection($class, [['type' => 'main', 'id' => $class, 'room_id' => 2]])->assertOk();
        $this->assertDatabaseHas('year_section_subjects', ['id' => $class, ...self::FREE, 'day' => 'Friday', 'room_id' => 2, 'faculty_id' => 51]);

        // Taken off is a change as well.
        $this->saveSection($class, [['type' => 'main', 'id' => $class, 'day' => 'TBA', 'start_time' => 'TBA', 'end_time' => 'TBA', 'room_id' => null]])->assertOk();
        $this->assertDatabaseHas('year_section_subjects', ['id' => $class, 'day' => 'TBA', 'start_time' => 'TBA', 'end_time' => 'TBA', 'room_id' => null, 'faculty_id' => 51]);

        // Nothing else can be written this way.
        foreach ([['start_time' => '7 o clock'], ['end_time' => '25:00'], ['room_id' => 99], ['faculty_id' => 99], ['type' => 'other'], ['day' => ['Monday']]] as $wrong) {
            $this->saveSection($class, [['type' => 'main', 'id' => $class, ...$wrong]])->assertUnprocessable();
        }
        $this->saveSection($class, [])->assertUnprocessable();
        $this->saveSection($class, [['type' => 'main', 'id' => $class, 'day' => 'Monday', 'class_code' => 'X', 'subject_id' => 99]])->assertOk();
        $this->assertDatabaseHas('year_section_subjects', ['id' => $class, 'day' => 'Monday', 'class_code' => 'BSIT-1A']);
    }

    public function test_the_gened_coordinators_page_is_held_to_the_same(): void
    {
        $this->schedule('B', ['room_id' => 1]);
        $class = $this->schedule('A', ['day' => 'Tuesday']);
        $this->markAsGened($class);
        $this->actingAs($this->person('gened_coordinator'));
        $save = fn (array $changes) => $this->post(route('gened-coordinator.update.class'), ['id' => $class, ...self::FREE, ...$changes]);

        $this->refused($save(['room_id' => 1]), 'The room is already used by Subject 1 (BSIT-1B) on Monday, 7:30 AM to 10:30 AM. Nothing was saved.');
        $this->assertDatabaseHas('year_section_subjects', ['id' => $class, 'day' => 'Tuesday', 'room_id' => null]);
        $save(['room_id' => 2])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('year_section_subjects', ['id' => $class, 'day' => 'Monday', 'room_id' => 2]);
    }

    public function test_the_gened_coordinator_can_only_change_gened_classes(): void
    {
        $class = $this->schedule('A', ['day' => 'Tuesday']);
        $this->actingAs($this->person('gened_coordinator'));
        $save = fn () => $this->post(route('gened-coordinator.update.class'), ['id' => $class, ...self::FREE, 'room_id' => 2]);

        foreach ([null, 'nstp'] as $type) {
            DB::table('subjects')->update(['type' => $type]);
            $save()->assertNotFound();
            $this->assertDatabaseHas('year_section_subjects', ['id' => $class, 'day' => 'Tuesday', 'room_id' => null]);
        }

        $this->markAsGened($class);
        $save()->assertOk();
        $this->assertDatabaseHas('year_section_subjects', ['id' => $class, 'day' => 'Monday', 'room_id' => 2]);
    }

    public function test_the_form_gets_every_busy_time_of_the_semester(): void
    {
        $class = $this->schedule('A', ['room_id' => 1, 'faculty_id' => 50, 'day' => 'Mon,Wed']);
        $second = $this->secondSchedule($class, ['room_id' => 2, 'day' => 'Friday', 'start_time' => '1:00 PM', 'end_time' => '14:30:00']);
        $this->schedule('B', ['day' => 'TBA']);
        $this->schedule('B', ['start_time' => 'TBA', 'end_time' => 'TBA']);
        $this->schedule('B', [], self::PAST_SCHOOL_YEAR);
        $nstp = $this->nstpSchedule(self::SCHOOL_YEAR, ['room_id' => 1, 'faculty_id' => 51]);
        $this->nstpSchedule(self::SCHOOL_YEAR, ['day' => 'TBA']);
        $this->nstpSchedule(self::PAST_SCHOOL_YEAR);

        $class1 = ['class_id' => $class, 'section' => DB::table('year_section_subjects')->where('id', $class)->value('year_section_id'), 'instructor' => 50, 'what' => 'Subject 1 (BSIT-1A)', 'nstp' => false];
        $expected = [
            ['id' => "class-{$class}", 'room' => 1, 'days' => [1, 3], 'start' => '07:30', 'end' => '10:30', ...$class1],
            ['id' => "second-{$second}", 'room' => 2, 'days' => [5], 'start' => '13:00', 'end' => '14:30', ...$class1],
            ['id' => "nstp-{$nstp}", 'class_id' => null, 'section' => 'nstp-7', 'room' => 1, 'instructor' => 51, 'days' => [6], 'start' => '07:30', 'end' => '10:30', 'what' => 'CWTS section A', 'nstp' => true],
        ];

        foreach (['program_head', 'gened_coordinator', 'nstp_director'] as $role) {
            $this->actingAs($this->person($role))->getJson(route('schedules.busy-times', self::SCHOOL_YEAR))->assertOk()->assertExactJson($expected);
        }
    }

    public function test_other_roles_do_not_get_the_busy_times(): void
    {
        $this->schedule('A');

        foreach (['student', 'faculty', 'evaluator', 'registrar', 'nstp_faculty'] as $role) {
            $this->actingAs($this->person($role))->get(route('schedules.busy-times', self::SCHOOL_YEAR))->assertNotFound()->assertDontSee('BSIT-1A');
        }
    }

    public function test_the_form_gets_what_else_the_students_of_a_section_have(): void
    {
        $class = $this->schedule('A');
        $sameSection = $this->schedule('A', ['day' => 'Tuesday']);
        $other = $this->schedule('B', ['day' => 'Wednesday']);
        $second = $this->secondSchedule($other, ['day' => 'Friday']);
        $tba = $this->schedule('B', ['start_time' => 'TBA', 'end_time' => 'TBA']);
        $nstp = $this->nstpSchedule(self::SCHOOL_YEAR);

        $juan = $this->enroll('Juan', 'Dela Cruz', [$class, $sameSection, $other]);
        $ana = $this->enroll('Ana', 'Abad', [$class, $tba], nstp: $nstp);
        // Without anything else, with a class that they dropped, and who dropped this one.
        $this->enroll('Pedro', 'Ramos', [$class, $sameSection]);
        $this->enroll('Maria', 'Santos', [$class, $other], dropped: [$other]);
        $this->enroll('Jose', 'Torres', [$class, $other], dropped: [$class]);

        $this->students($class)->assertOk()->assertExactJson([
            'counts' => [$class => 4, $sameSection => 2],
            'students' => [
                ['id' => $ana, 'user_id_no' => 'FAKE-Abad', 'section' => 'BSIT-1A', 'first_name' => 'Ana', 'middle_name' => null, 'last_name' => 'Abad', 'classes' => [$class], 'busy' => ["nstp-{$nstp}"], 'nstp_class' => null],
                ['id' => $juan, 'user_id_no' => 'FAKE-Dela Cruz', 'section' => 'BSIT-1A', 'first_name' => 'Juan', 'middle_name' => null, 'last_name' => 'Dela Cruz',
                    'classes' => [$class, $sameSection], 'busy' => ["class-{$other}", "second-{$second}"], 'nstp_class' => null],
            ],
        ]);

        // An NSTP section is one class with the subject it is for.
        $this->enroll('Ben', 'Cruz', [$class], nstp: $nstp);
        $this->students($class)->assertOk()->assertJsonPath('students.1.nstp_class', $class);

        // The GenEd office only gets the students of its own classes.
        $this->markAsGened($sameSection);
        $this->actingAs($this->person('gened_coordinator'));
        $this->students($class)->assertOk()->assertJsonPath('counts', [$sameSection => 2])
            ->assertJsonCount(1, 'students')->assertJsonPath('students.0.classes', [$sameSection]);
    }

    public function test_only_those_who_schedule_a_section_get_its_students(): void
    {
        $class = $this->schedule('A');
        $this->enroll('Juan', 'Dela Cruz', [$class, $this->schedule('B')]);

        foreach (['student', 'faculty', 'evaluator', 'registrar', 'nstp_director'] as $role) {
            $this->actingAs($this->person($role));
            $this->students($class)->assertNotFound()->assertDontSee('Dela Cruz');
        }

        $dean = $this->person('program_head');
        DB::table('department')->insert(['id' => 99]);
        DB::table('faculty')->where('faculty_id', $dean->id)->update(['department_id' => 99]);
        $this->actingAs($dean);
        $this->students($class)->assertForbidden()->assertDontSee('Dela Cruz');
    }

    public function test_the_nstp_form_gets_what_else_the_students_of_its_section_have(): void
    {
        $nstp = $this->nstpSchedule(self::SCHOOL_YEAR);
        $otherNstp = $this->nstpSchedule(self::SCHOOL_YEAR, ['day' => 'Sunday']);
        // The subject that the NSTP section is for, in a section of its own students and in another.
        $subjectA = $this->schedule('A', ['day' => 'Friday']);
        $subjectB = $this->schedule('B', ['day' => 'Friday']);
        $class = $this->schedule('A');
        $other = $this->schedule('B', ['day' => 'Wednesday']);
        $second = $this->secondSchedule($other, ['day' => 'Thursday']);
        $tba = $this->schedule('B', ['start_time' => 'TBA', 'end_time' => 'TBA']);

        $juan = $this->enroll('Juan', 'Dela Cruz', [$class, $subjectA], nstp: $nstp);
        $ana = $this->enroll('Ana', 'Abad', [$other, $tba, $subjectB], nstp: $nstp);
        // With nothing else, with a class that they dropped, who dropped NSTP, and who is in another NSTP section.
        $this->enroll('Pedro', 'Ramos', [$subjectA], nstp: $nstp);
        $this->enroll('Maria', 'Santos', [$class, $subjectA], dropped: [$class], nstp: $nstp);
        $this->enroll('Jose', 'Torres', [$class, $subjectA], dropped: [$subjectA], nstp: $nstp);
        $this->enroll('Liza', 'Uy', [$class, $subjectA], nstp: $otherNstp);

        $this->actingAs($this->person('nstp_director'));
        $this->getJson(route('nstp-director.schedule-students', $nstp))->assertOk()->assertExactJson([
            'counts' => ["nstp-{$nstp}" => 4],
            'students' => [
                ['id' => $ana, 'user_id_no' => 'FAKE-Abad', 'section' => 'BSIT-1B', 'first_name' => 'Ana', 'middle_name' => null, 'last_name' => 'Abad',
                    'classes' => ["nstp-{$nstp}"], 'busy' => ["class-{$other}", "second-{$second}"], 'nstp_class' => null],
                ['id' => $juan, 'user_id_no' => 'FAKE-Dela Cruz', 'section' => 'BSIT-1A', 'first_name' => 'Juan', 'middle_name' => null, 'last_name' => 'Dela Cruz',
                    'classes' => ["nstp-{$nstp}"], 'busy' => ["class-{$class}"], 'nstp_class' => null],
            ],
        ]);

        // A new section has none yet.
        $empty = $this->nstpSchedule(self::SCHOOL_YEAR);
        $this->getJson(route('nstp-director.schedule-students', $empty))->assertOk()->assertExactJson(['counts' => ["nstp-{$empty}" => 0], 'students' => []]);
    }

    public function test_only_the_nstp_director_gets_the_students_of_an_nstp_section(): void
    {
        $nstp = $this->nstpSchedule(self::SCHOOL_YEAR);
        $this->enroll('Juan', 'Dela Cruz', [$this->schedule('A'), $this->schedule('A')], nstp: $nstp);

        foreach (['student', 'faculty', 'evaluator', 'registrar', 'program_head', 'gened_coordinator', 'cwts_evaluator', 'nstp_faculty'] as $role) {
            $this->actingAs($this->person($role));
            $this->getJson(route('nstp-director.schedule-students', $nstp))->assertNotFound()->assertDontSee('Dela Cruz');
        }
    }

    public function test_a_student_with_two_classes_does_not_stop_a_save(): void
    {
        $class = $this->schedule('A', ['day' => 'Tuesday']);
        $this->enroll('Juan', 'Dela Cruz', [$class, $this->schedule('B')]);

        $this->save($class, [])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('year_section_subjects', ['id' => $class, 'day' => 'Monday']);
    }

    public function test_the_list_has_everyone_with_two_classes_at_once(): void
    {
        $class = $this->schedule('A');
        $sameTime = $this->schedule('B', ['day' => 'Mon,Wed', 'start_time' => '09:00', 'end_time' => '12:00']);
        $rightAfter = $this->schedule('B', ['start_time' => '10:30', 'end_time' => '12:00']);
        $tuesday = $this->schedule('B', ['day' => 'Tuesday']);
        $second = $this->secondSchedule($tuesday, ['day' => 'Friday']);
        $friday = $this->schedule('A', ['day' => 'Friday']);
        $saturday = $this->schedule('A', ['day' => 'Saturday']);
        $nstpSubject = $this->schedule('A', ['day' => 'Saturday']);
        $nstp = $this->nstpSchedule(self::SCHOOL_YEAR, ['day' => 'Saturday', 'start_time' => '08:00', 'end_time' => '11:00']);

        $this->enroll('Juan', 'Dela Cruz', [$class, $sameTime]);
        $this->enroll('Ana', 'Abad', [$friday, $tuesday]);
        $this->enroll('Pedro', 'Ramos', [$saturday, $class], nstp: $nstp);
        // One class right after another, a class they dropped, and an NSTP section at the time of its own subject.
        $this->enroll('Maria', 'Santos', [$class, $rightAfter, $tuesday]);
        $this->enroll('Jose', 'Torres', [$class, $sameTime], dropped: [$sameTime]);
        $this->enroll('Liza', 'Uy', [$nstpSubject], nstp: $nstp);
        $past = $this->schedule('A', [], self::PAST_SCHOOL_YEAR);
        $this->enroll('Rosa', 'Vega', [$past, $this->schedule('B', [], self::PAST_SCHOOL_YEAR)]);

        $response = $this->overlapping()->assertOk()->assertJsonPath('checked', 6)->assertJsonCount(3, 'students');

        $this->assertSame([
            'Abad' => [["class-{$friday}", "second-{$second}"]],
            'Dela Cruz' => [["class-{$class}", "class-{$sameTime}"]],
            'Ramos' => [["class-{$saturday}", "nstp-{$nstp}"]],
        ], collect($response->json('students'))->mapWithKeys(fn (array $student) => [
            $student['last_name'] => array_map(fn (array $pair) => collect($pair)->pluck('id')->sort()->values()->all(), $student['pairs']),
        ])->all());
        $response->assertJsonPath('students.1.section', 'BSIT-1A')->assertJsonPath('students.1.pairs.0.1.days', [1, 3])
            ->assertJsonPath('students.1.pairs.0.1.start', '09:00')->assertJsonPath('students.2.pairs.0.1.nstp', true);
        $this->assertStringContainsString('/students/First-Year/subjects?id-no=FAKE-Dela%20Cruz&section=A&semester=1', $response->json('students.1.subjects_url'));

        $this->overlapping(self::PAST_SCHOOL_YEAR)->assertOk()->assertJsonPath('checked', 1)->assertJsonPath('students.0.last_name', 'Vega');
    }

    public function test_the_list_is_of_your_own_department(): void
    {
        $this->enroll('Juan', 'Dela Cruz', [$this->schedule('A'), $this->schedule('B')]);

        foreach (['registrar' => 1, 'evaluator' => 1, 'program_head' => 1] as $role => $count) {
            $this->actingAs($this->person($role));
            $this->overlapping()->assertOk()->assertJsonCount($count, 'students');
        }

        DB::table('department')->insert(['id' => 99]);
        foreach (['registrar' => 1, 'evaluator' => 0, 'program_head' => 0] as $role => $count) {
            $person = $this->person($role);
            DB::table('faculty')->where('faculty_id', $person->id)->update(['department_id' => 99]);
            $this->actingAs($person);
            $this->overlapping()->assertOk()->assertJsonCount($count, 'students')->assertJsonPath('checked', $count);
        }

        foreach (['student', 'faculty', 'gened_coordinator', 'nstp_director'] as $role) {
            $this->actingAs($this->person($role));
            $this->assertContains($this->overlapping()->assertDontSee('Dela Cruz')->status(), [403, 404], $role);
        }
    }

    public function test_an_nstp_section_in_the_room_does_not_stop_a_save(): void
    {
        $this->nstpSchedule(self::SCHOOL_YEAR, ['room_id' => 1, 'faculty_id' => 50]);
        $class = $this->schedule('A');

        $this->save($class, ['day' => 'Saturday', 'room_id' => 1, 'faculty_id' => 50])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('year_section_subjects', ['id' => $class, 'day' => 'Saturday', 'room_id' => 1, 'faculty_id' => 50]);
    }

    public function test_an_online_room_is_never_full(): void
    {
        $taken = $this->schedule('B', ['room_id' => self::ONLINE, 'faculty_id' => 50]);
        $this->secondSchedule($taken, ['room_id' => self::ONLINE, 'day' => 'Friday']);
        $this->nstpSchedule(self::SCHOOL_YEAR, ['room_id' => self::ONLINE, 'day' => 'Monday']);
        $class = $this->schedule('A');
        $second = $this->secondSchedule($class, ['day' => 'Saturday']);

        $this->save($class, ['room_id' => self::ONLINE])->assertSessionHasNoErrors();
        $this->saveSecond($second, ['day' => 'Friday', 'room_id' => self::ONLINE])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('year_section_subjects', ['id' => $class, 'day' => 'Monday', 'room_id' => self::ONLINE]);
        $this->assertDatabaseHas('subject_secondary_schedule', ['id' => $second, 'day' => 'Friday', 'room_id' => self::ONLINE]);

        // Online too, nobody teaches or takes two classes at once.
        $what = 'Subject 1 (BSIT-1B) on Monday, 7:30 AM to 10:30 AM. Nothing was saved.';
        $this->refused($this->save($class, ['room_id' => self::ONLINE, 'faculty_id' => 50]), "The instructor already teaches {$what}");
        $sameSection = $this->schedule('B', ['day' => 'Tuesday']);
        $this->refused($this->save($sameSection, ['room_id' => self::ONLINE]), "This section already has {$what}");

        // So the form doesn't say that it is taken.
        $busy = $this->getJson(route('schedules.busy-times', self::SCHOOL_YEAR))->assertOk()->json();
        $this->assertCount(6, $busy);
        $this->assertSame([null], array_unique(array_column($busy, 'room')));
    }

    private function overlapping(int $schoolYearId = self::SCHOOL_YEAR): TestResponse
    {
        return $this->getJson(route('enrollment.overlapping-classes.students', $schoolYearId));
    }

    /** What the form gets about the students of the section that this class is in. */
    private function students(int $classId): TestResponse
    {
        return $this->getJson(route('schedules.students', DB::table('year_section_subjects')->where('id', $classId)->value('year_section_id')));
    }

    /** A student who takes these classes, the last of them in this NSTP schedule. */
    private function enroll(string $first, string $last, array $classes, array $dropped = [], ?int $nstp = null): int
    {
        $student = User::forceCreate(['user_id_no' => "FAKE-{$last}", 'user_role' => 'student', 'password' => 'not-a-real-password'])->id;
        DB::table('user_information')->insert(['user_id' => $student, 'first_name' => $first, 'last_name' => $last]);
        $enrolled = DB::table('enrolled_students')->insertGetId(['student_id' => $student, 'year_section_id' => DB::table('year_section_subjects')->where('id', $classes[0])->value('year_section_id')]);

        foreach ($classes as $class) {
            $taking = DB::table('student_subjects')->insertGetId(['enrolled_students_id' => $enrolled, 'year_section_subjects_id' => $class, 'dropped' => in_array($class, $dropped)]);
        }
        if ($nstp) {
            DB::table('student_subject_nstp_schedule')->insert(['student_subject_id' => $taking, 'nstp_section_schedule_id' => $nstp]);
        }

        return $enrolled;
    }

    private function refused(TestResponse $response, string $message): void
    {
        $response->assertSessionHasErrors(['schedule_conflict' => $message]);
    }

    /** Saves the edit form of a class: Monday morning without a room or instructor, with these changes. */
    private function save(int $id, array $changes): TestResponse
    {
        return $this->post(route('enrollment.update.main.class'), ['id' => $id, ...self::FREE, ...$changes]);
    }

    private function saveSecond(int $id, array $changes): TestResponse
    {
        return $this->post(route('enrollment.update.second.class'), ['id' => $id, ...self::FREE, ...$changes]);
    }

    /** Saves the week of the section that this class is in. */
    private function saveSection(int $classId, array $schedules): TestResponse
    {
        $section = DB::table('year_section_subjects')->where('id', $classId)->value('year_section_id');

        return $this->postJson(route('enrollment.update.section', $section), ['schedules' => $schedules]);
    }

    private function rows(): array
    {
        return array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->toArray(), ['year_section_subjects', 'subject_secondary_schedule']);
    }

    private function schedule(string $section, array $values = [], int $schoolYearId = self::SCHOOL_YEAR): int
    {
        $of = ['school_year_id' => $schoolYearId, 'course_id' => 1, 'section' => $section];
        $sectionId = DB::table('year_section')->where($of)->value('id') ?? DB::table('year_section')->insertGetId($of);
        $subject = DB::table('subjects')->insertGetId(['descriptive_title' => 'Subject '.(DB::table('subjects')->count() + 1)]);

        return DB::table('year_section_subjects')->insertGetId([
            'year_section_id' => $sectionId, 'subject_id' => $subject, 'class_code' => "BSIT-1{$section}",
            ...self::FREE, ...$values,
        ]);
    }

    private function markAsGened(int $classId): void
    {
        $subject = DB::table('year_section_subjects')->where('id', $classId)->value('subject_id');
        DB::table('subjects')->where('id', $subject)->update(['type' => 'gened']);
    }

    private function secondSchedule(int $classId, array $values): int
    {
        return DB::table('subject_secondary_schedule')->insertGetId([
            'year_section_subjects_id' => $classId, 'start_time' => '07:30', 'end_time' => '10:30', ...$values,
        ]);
    }

    private function nstpSchedule(int $schoolYearId, array $values = []): int
    {
        $section = DB::table('nstp_sections')->insertGetId(['nstp_component_id' => 7, 'school_year_id' => $schoolYearId, 'section' => 'A']);

        return DB::table('nstp_section_schedules')->insertGetId([
            'nstp_section_id' => $section, 'day' => 'Saturday', 'start_time' => '07:30', 'end_time' => '10:30', ...$values,
        ]);
    }

    private function person(string $role): User
    {
        $person = User::forceCreate(['user_id_no' => uniqid($role), 'user_role' => $role, 'password' => 'not-a-real-password']);
        DB::table('faculty')->insert(['faculty_id' => $person->id, 'department_id' => 1]);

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
        Schema::create('department', function (Blueprint $table) {
            $table->id();
        });
        Schema::create('course', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained('department');
            $table->string('course_name_abbreviation')->default('BSIT');
        });
        Schema::create('faculty', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faculty_id')->constrained('users');
            $table->foreignId('department_id')->constrained('department');
        });
        Schema::create('school_years', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('semester_id');
            $table->date('start_date');
            $table->date('end_date');
            $table->timestamps();
        });
        Schema::create('year_level', function (Blueprint $table) {
            $table->id();
            $table->string('year_level_name');
        });
        DB::table('year_level')->insert(['year_level_name' => 'First Year']);
        Schema::create('year_section', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id')->constrained('school_years');
            $table->foreignId('course_id')->constrained('course');
            $table->unsignedTinyInteger('year_level_id')->default(1);
            $table->string('section');
        });
        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('descriptive_title');
            $table->string('type')->nullable();
        });
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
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
        Schema::create('user_information', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->string('first_name');
            $table->string('middle_name')->nullable();
            $table->string('last_name');
        });
        Schema::create('enrolled_students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users');
            $table->foreignId('year_section_id')->constrained('year_section');
        });
        Schema::create('student_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrolled_students_id')->constrained('enrolled_students');
            $table->foreignId('year_section_subjects_id')->constrained('year_section_subjects');
            $table->boolean('dropped')->nullable();
        });
        Schema::create('student_subject_nstp_schedule', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_subject_id')->constrained('student_subjects');
            $table->foreignId('nstp_section_schedule_id');
        });
        Schema::create('nstp_components', function (Blueprint $table) {
            $table->id();
            $table->string('component_name');
        });
        Schema::create('nstp_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nstp_component_id')->constrained('nstp_components');
            $table->foreignId('school_year_id')->constrained('school_years');
            $table->string('section');
        });
        Schema::create('nstp_section_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nstp_section_id')->constrained('nstp_sections');
            $table->foreignId('faculty_id')->nullable()->constrained('users');
            $table->foreignId('room_id')->nullable()->constrained('rooms');
            $table->string('day');
            $table->string('start_time');
            $table->string('end_time');
        });
        (require database_path('migrations/2026_12_24_100000_create_schedule_locks_table.php'))->up();
        DB::table('nstp_components')->insert(['id' => 7, 'component_name' => 'cwts']);

        foreach ([50, 51] as $id) {
            DB::table('users')->insert(['id' => $id, 'user_id_no' => "teacher-{$id}", 'user_role' => 'faculty', 'password' => 'x']);
        }
        DB::table('department')->insert(['id' => 1]);
        DB::table('course')->insert(['id' => 1, 'department_id' => 1]);
        DB::table('rooms')->insert([['id' => 1, 'is_online' => false], ['id' => 2, 'is_online' => false], ['id' => self::ONLINE, 'is_online' => true]]);
        DB::table('school_years')->insert([
            ['id' => self::SCHOOL_YEAR, 'semester_id' => 1, 'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addDay()->toDateString()],
            ['id' => self::PAST_SCHOOL_YEAR, 'semester_id' => 2, 'start_date' => '2020-01-01', 'end_date' => '2020-01-31'],
        ]);
    }
}
