<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Services\ScheduleLocks;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** What the registrar's dashboard counts, and what it says needs their attention. */
class RegistrarDashboardTest extends TestCase
{
    use UsesAppDatabase;

    // The semesters of these tests, by their id.
    private const LAST_SECOND = 1;
    private const LAST_SUMMER = 2;
    private const FIRST = 3;
    private const SECOND = 4;

    private const BUSINESS = 1;
    private const COMPUTING = 2;

    private int $classes = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->withoutMiddleware(EnsurePasswordChanged::class);
        DB::connection()->getPdo()->sqliteCreateFunction('MD5', fn ($value) => md5((string) $value), 1);
        $this->createDashboardTables();

        DB::table('semesters')->insert([
            ['id' => 1, 'semester_name' => 'First'], ['id' => 2, 'semester_name' => 'Second'], ['id' => 3, 'semester_name' => 'Summer'],
        ]);
        foreach ([
            self::LAST_SECOND => [2025, 2, '2026-01-05', '2026-02-15'],
            self::LAST_SUMMER => [2025, 3, '2026-06-01', '2026-06-10'],
            self::FIRST => [2026, 1, '2026-07-01', '2026-08-15'],
        ] as $id => [$startYear, $semester, $starts, $ends]) {
            $this->semester($id, $startYear, $semester, $starts, $ends);
        }
        $this->makeCurrent(self::FIRST);

        foreach ([self::BUSINESS => 'CBA', self::COMPUTING => 'CIT'] as $id => $name) {
            DB::table('department')->insert(['id' => $id, 'department_name' => $name, 'department_name_abbreviation' => $name]);
            DB::table('course')->insert(['id' => $id, 'department_id' => $id, 'course_name' => "BS {$name}", 'course_name_abbreviation' => "BS{$name}"]);
            $this->person('program_head', $id);
        }
        DB::table('subjects')->insert([
            ['id' => 1, 'type' => null, 'subject_code' => 'IT 1', 'descriptive_title' => 'Computing'],
            ['id' => 2, 'type' => 'gened', 'subject_code' => 'GE 1', 'descriptive_title' => 'Ethics'],
            ['id' => 3, 'type' => 'nstp', 'subject_code' => 'NSTP 1', 'descriptive_title' => 'NSTP'],
        ]);

        $this->travelTo('2026-10-12 09:00:00');
        $this->actingAs($this->person('registrar'));

        // Turns scheduling off in these three, because their enrollment has ended.
        foreach (['2026_12_24_100000_create_schedule_locks_table', '2027_01_01_100000_add_scheduling_switch_to_schedule_locks'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
    }

    public function test_nothing_waits_on_a_quiet_day(): void
    {
        $this->class(self::FIRST, ['midterm_status' => 'deployed', 'final_status' => 'deployed']);

        $dashboard = $this->dashboard();

        $this->assertSame([], $dashboard['attention']);
        $this->assertSame([], $dashboard['coming_up']);
        $this->assertSame('First', $dashboard['semester']['semester_name']);
        $this->assertStringStartsWith('2026-10-12T09:00:00', $dashboard['now']);
    }

    public function test_it_shows_where_the_grades_of_each_department_are(): void
    {
        $this->class(self::FIRST, null, department: self::COMPUTING);
        $this->class(self::FIRST, ['midterm_status' => 'rejected'], department: self::COMPUTING);
        $this->class(self::FIRST, ['midterm_status' => 'submitted'], department: self::COMPUTING);
        $this->class(self::FIRST, ['midterm_status' => 'verified', 'midterm_deploy_at' => '2026-10-20 08:00:00']);
        $this->class(self::FIRST, ['midterm_status' => 'deployed']);
        $this->class(self::FIRST, ['midterm_status' => 'submitted'], department: null);
        // Nobody teaches these, and this one is of another semester.
        $this->class(self::FIRST, null, taught: false);
        $this->nstp(self::FIRST, null, taught: false);
        $this->class(self::LAST_SUMMER, ['midterm_status' => 'submitted']);
        $this->nstp(self::FIRST, ['midterm_status' => 'verified', 'midterm_deploy_at' => '2026-10-20 08:00:00']);

        $grades = $this->dashboard()['grades'];

        $this->assertSame([
            ['CBA', 2, [0, 0, 1, 1]],
            ['CIT', 3, [2, 1, 0, 0]],
            // The teacher without a department is after the ones with one, and NSTP is last.
            [null, 1, [0, 1, 0, 0]],
            ['NSTP', 1, [0, 0, 1, 0]],
        ], array_map(fn ($row) => [$row['name'], $row['classes'], array_values($row['midterm'])], $grades['departments']));
        $this->assertSame(['not_submitted' => 3, 'submitted' => 0, 'ready' => 0, 'deployed' => 0], $grades['departments'][1]['final']);
        $this->assertSame(2, $grades['dated']);
        $this->assertSame('midterm', $grades['period']);

        $this->class(self::FIRST, ['midterm_status' => 'deployed', 'final_status' => 'submitted']);
        $this->assertSame('final', $this->dashboard()['grades']['period']);
    }

    public function test_teachers_who_belong_to_an_office_are_counted_there(): void
    {
        $belongs = fn (int $class, string $role) => DB::table('users')->where('id', DB::table('year_section_subjects')->where('id', $class)->value('faculty_id'))->update(['user_role' => $role]);
        $this->class(self::FIRST, ['midterm_status' => 'submitted']);
        $this->class(self::FIRST, ['midterm_status' => 'submitted'], department: null);
        // They keep the department they came from, or never had one.
        $belongs($this->class(self::FIRST, ['midterm_status' => 'submitted']), 'gened_faculty');
        $belongs($this->class(self::FIRST, ['midterm_status' => 'verified'], department: null), 'gened_faculty');
        $this->nstp(self::FIRST, ['midterm_status' => 'verified']);
        $other = $this->class(self::FIRST, ['midterm_status' => 'submitted'], department: null);
        $belongs($other, 'nstp_faculty');
        DB::table('faculty')->where('faculty_id', DB::table('year_section_subjects')->where('id', $other)->value('faculty_id'))->delete();
        // Nobody checks the grades of this department, but the GenEd faculty from it don't wait for that.
        DB::table('users')->where('user_role', 'program_head')->delete();

        $dashboard = $this->dashboard();

        $this->assertSame(
            [['CBA', 1, [0, 1, 0, 0]], ['GenEd', 2, [0, 1, 1, 0]], [null, 1, [0, 1, 0, 0]], ['NSTP', 2, [0, 1, 1, 0]]],
            array_map(fn ($row) => [$row['name'], $row['classes'], array_values($row['midterm'])], $dashboard['grades']['departments'])
        );
        $this->assertSame([['name' => 'CBA', 'classes' => 1]], $this->only('no_dean', $dashboard)['departments']);
    }

    public function test_grades_that_only_the_registrar_can_deploy_need_attention(): void
    {
        $verified = fn (string $at) => ['midterm_status' => 'verified', 'midterm_verified_at' => $at];
        $this->class(self::FIRST, $verified('2026-10-08 10:00:00'));
        $this->class(self::FIRST, $verified('2026-10-05 10:00:00'));
        $this->nstp(self::FIRST, $verified('2026-10-09 10:00:00'));
        $this->class(self::FIRST, $verified('2026-10-01 10:00:00') + ['midterm_held' => true]);
        $this->class(self::FIRST, $verified('2026-10-02 10:00:00'), grade: null);
        // Goes out by itself, so only the date is shown.
        $this->class(self::FIRST, $verified('2026-10-03 10:00:00') + ['midterm_deploy_at' => '2026-10-21 08:00:00']);
        $this->class(self::FIRST, $verified('2026-10-03 10:00:00') + ['midterm_deploy_at' => '2026-10-22 08:00:00']);

        $dashboard = $this->dashboard();

        $row = $this->only('deploy', $dashboard);
        $this->assertSame(['midterm', 3, 1, 1, '2026-10-05 10:00:00'], [$row['period'], $row['ready'], $row['held'], $row['missing'], $row['since']]);
        $this->assertSame(self::FIRST, $row['semester']['id']);
        $this->assertSame(['midterms_deploy', '2026-10-21', null, 1], array_map(fn ($key) => $dashboard['coming_up'][0][$key], ['what', 'date', 'time', 'classes']));
    }

    public function test_a_grade_upload_needs_attention_when_it_closes_soon_or_closed_without_every_grade(): void
    {
        $this->class(self::FIRST, null);
        $this->class(self::FIRST, null, department: self::COMPUTING);
        $this->nstp(self::FIRST, null);
        $upload = fn () => $this->only('upload', $this->dashboard());
        $closes = fn (?string $at) => $this->upload(self::FIRST, 'final', '2026-10-01 08:00:00', $at);

        $closes('2026-10-15 09:00:00');
        $this->assertSame(['final', 'open', 2, 1, true], $this->pick($upload(), 'period', 'upload.status', 'missing', 'missing_nstp', 'none_submitted'));

        DB::table('grade_submissions')->insert(['year_section_subjects_id' => 1, 'final_status' => 'submitted']);
        $closes('2026-10-12 08:59:00');
        $this->assertSame(['final', 'closed', 1, 1, false], $this->pick($upload(), 'period', 'upload.status', 'missing', 'missing_nstp', 'none_submitted'));

        // Still days away, or without an end.
        $closes('2026-10-15 09:01:00');
        $this->assertNull($upload());
        $closes(null);
        $this->assertNull($upload());

        // Everyone is done.
        $closes('2026-10-13 09:00:00');
        DB::table('grade_submissions')->delete();
        DB::table('grade_submissions')->insert(array_map(fn ($id) => ['year_section_subjects_id' => $id, 'final_status' => 'submitted'], [1, 2]));
        DB::table('nstp_grade_submissions')->insert(['nstp_section_id' => 1, 'final_status' => 'verified']);
        $this->assertNull($upload());

        // None of them has a midterm grade, but their final grades are in. A class without both still counts.
        $closes(null);
        $this->upload(self::FIRST, 'midterm', '2026-09-01 08:00:00', '2026-09-20 17:00:00');
        $this->assertNull($upload());
        $this->class(self::FIRST, null);
        $this->assertSame(['midterm', 'closed', 1, 0], $this->pick($upload(), 'period', 'upload.status', 'missing', 'missing_nstp'));
    }

    public function test_a_department_without_a_dean_needs_attention_while_it_has_grades_to_check(): void
    {
        $this->class(self::FIRST, ['midterm_status' => 'deployed', 'final_status' => 'draft']);
        $this->class(self::FIRST, ['midterm_status' => 'deployed', 'final_status' => 'submitted']);
        $this->class(self::FIRST, ['midterm_status' => 'deployed', 'final_status' => 'verified']);
        $this->class(self::FIRST, null, department: null);
        $this->assertNull($this->only('no_dean', $this->dashboard()));

        // One who can't sign in can't check anything either.
        DB::table('users')->where('user_role', 'program_head')->update(['active' => false]);
        $this->assertSame([['name' => 'CBA', 'classes' => 2]], $this->only('no_dean', $this->dashboard())['departments']);

        DB::table('grade_submissions')->update(['final_status' => 'verified']);
        $this->assertNull($this->only('no_dean', $this->dashboard()));
    }

    public function test_requests_to_correct_grades_need_attention_by_semester(): void
    {
        $now = $this->class(self::FIRST, ['midterm_status' => 'deployed', 'final_status' => 'deployed']);
        $other = $this->class(self::FIRST, ['midterm_status' => 'deployed', 'final_status' => 'deployed']);
        $past = $this->class(self::LAST_SUMMER, ['midterm_status' => 'deployed', 'final_status' => 'deployed']);
        foreach ([[$now, 'pending', '2026-10-10'], [$now, 'pending', '2026-10-09'], [$other, 'pending', '2026-10-11'], [$past, 'pending', '2026-10-01'], [$other, 'approved', '2026-09-01']] as [$class, $status, $date]) {
            DB::table('grade_edit_requests')->insert(['year_section_subjects_id' => $class, 'period' => 'midterm', 'status' => $status, 'request_date' => "{$date} 10:00:00"]);
        }

        $rows = collect($this->dashboard()['attention'])->where('type', 'requests');

        // The oldest first.
        $this->assertSame([
            [self::LAST_SUMMER, 1, '2026-10-01 10:00:00'],
            [self::FIRST, 2, '2026-10-09 10:00:00'],
        ], $rows->map(fn ($row) => [$row['semester']['id'], $row['teachers'], $row['oldest']])->values()->all());
    }

    public function test_classes_with_students_but_no_teacher_need_attention(): void
    {
        $this->class(self::FIRST, null, department: self::COMPUTING, taught: false, students: 3);
        $this->class(self::FIRST, null, taught: false, students: 2, subject: 2);
        // These need no teacher: nobody takes them, everyone dropped, it is NSTP, or it is over.
        $this->class(self::FIRST, null, taught: false, students: 0);
        $dropped = $this->class(self::FIRST, null, taught: false);
        DB::table('student_subjects')->where('year_section_subjects_id', $dropped)->update(['dropped' => 1]);
        $this->class(self::FIRST, null, taught: false, subject: 3);
        $this->class(self::LAST_SUMMER, null, taught: false);

        $this->assertSame(['type' => 'no_teacher', 'classes' => 2, 'students' => 5], $this->only('no_teacher', $this->dashboard()));

        $list = $this->getJson('/api/dashboard/classes-without-teacher')->assertOk()->json();
        $this->assertSame([
            ['BSCBA', 1, 'GE 1', 'Ethics', 'gened', 'CBA', 2],
            ['BSCIT', 1, 'IT 1', 'Computing', null, 'CIT', 3],
        ], array_map(fn ($row) => $this->pick($row, 'program', 'year', 'code', 'title', 'type', 'department', 'students'), $list));
    }

    public function test_scheduling_that_is_still_on_needs_attention_around_enrollment(): void
    {
        $this->semester(self::SECOND, 2026, 2, '2026-10-20', '2026-11-26');
        $locks = app(ScheduleLocks::class);
        $row = function (string $day) {
            $this->travelTo("{$day} 09:00:00");
            $row = $this->only('scheduling', $this->dashboard());

            return $row ? $this->pick($row, 'semester.id', 'opens', 'departments', 'all') : null;
        };

        // From a week before the first day.
        $this->assertNull($row('2026-10-12'));
        $this->assertSame([self::SECOND, '2026-10-20', ['CBA', 'CIT'], true], $row('2026-10-13'));
        $locks->turn(false, self::SECOND, self::COMPUTING, null);
        $this->assertSame([self::SECOND, '2026-10-20', ['CBA'], false], $row('2026-10-19'));

        // One that is paused doesn't open then.
        DB::table('school_years')->where('id', self::SECOND)->update(['allow_enrollment' => false]);
        $this->assertNull($row('2026-10-19'));
        DB::table('school_years')->where('id', self::SECOND)->update(['allow_enrollment' => true]);

        // Not while students enroll: then sections are still opened and moved.
        $this->assertNull($row('2026-10-20'));
        $this->assertNull($row('2026-11-26'));
        $this->assertSame([self::SECOND, null, ['CBA'], false], $row('2026-11-27'));

        $locks->turn(false, self::SECOND, null, null);
        $this->assertNull($row('2026-11-27'));

        // Also an old one that was opened for a correction.
        $locks->turn(true, self::LAST_SUMMER, self::COMPUTING, null);
        $this->assertSame([self::LAST_SUMMER, null, ['CIT'], false], $row('2026-11-27'));
    }

    public function test_classes_of_past_semesters_that_are_not_finished_need_attention(): void
    {
        $done = ['midterm_status' => 'deployed', 'final_status' => 'deployed'];
        $this->class(self::FIRST, $done);
        // Finished: the final grades are out, also when the midterm grades were never sent.
        $this->class(self::LAST_SUMMER, $done);
        $this->class(self::LAST_SUMMER, ['midterm_status' => 'draft', 'final_status' => 'deployed']);
        // Not theirs to finish: nobody takes it, or nobody teaches it.
        $this->class(self::LAST_SUMMER, null, students: 0);
        $this->class(self::LAST_SUMMER, null, taught: false);

        $unfinished = [
            $this->class(self::LAST_SUMMER, null),
            $this->class(self::LAST_SUMMER, ['midterm_status' => 'verified', 'final_status' => 'verified']),
            $this->class(self::LAST_SUMMER, ['midterm_status' => 'submitted', 'final_status' => 'deployed']),
        ];
        $section = $this->nstp(self::LAST_SUMMER, ['midterm_status' => 'deployed', 'final_status' => 'submitted']);
        $this->nstp(self::LAST_SUMMER, $done);
        // Nobody submitted grades here in this one.
        $this->class(self::LAST_SECOND, null);

        $row = $this->only('unfinished', $this->dashboard());
        $this->assertSame(4, $row['classes']);
        $this->assertSame([['Summer', 4]], array_map(fn ($semester) => [$semester['semester_name'], $semester['classes']], $row['semesters']));

        $list = collect($this->getJson('/api/dashboard/unfinished-classes')->assertOk()->json());
        $this->assertSame([...array_map(fn ($id) => "class {$id}", $unfinished), "nstp {$section}"], $list->map(fn ($row) => "{$row['kind']} {$row['id']}")->all());
        $this->assertSame([null, null], [$list[0]['midterm'], $list[0]['final']]);
        $this->assertSame(['cwts', 'NSTP', null, 'submitted'], [$list[3]['program'], $list[3]['title'], $list[3]['year'], $list[3]['final']]);
        $this->assertStringStartsWith('T-', $list[1]['teacher_id']);

        // Their semester counts as past only after someone submits grades in the one that follows it.
        DB::table('grade_submissions')->where('year_section_subjects_id', 1)->delete();
        $this->assertNull($this->only('unfinished', $this->dashboard()));
        $this->getJson('/api/dashboard/unfinished-classes')->assertExactJson([]);
    }

    public function test_a_new_semester_still_shows_the_grades_of_the_one_before(): void
    {
        $this->semester(self::SECOND, 2026, 2, '2026-12-01', '2027-01-31');
        $final = $this->class(self::FIRST, ['midterm_status' => 'deployed', 'final_status' => 'verified', 'final_verified_at' => '2026-10-10 10:00:00']);
        $new = $this->class(self::SECOND, null);
        $this->makeCurrent(self::SECOND);
        $shown = fn () => $this->dashboard()['grades']['semester']['id'];

        $dashboard = $this->dashboard();
        $this->assertSame([self::SECOND, self::FIRST, 'final'], [$dashboard['semester']['id'], $dashboard['grades']['semester']['id'], $dashboard['grades']['period']]);
        $this->assertSame([self::FIRST, 'final', 1], $this->pick($this->only('deploy', $dashboard), 'semester.id', 'period', 'ready'));

        // All of its grades are out.
        DB::table('grade_submissions')->where('year_section_subjects_id', $final)->update(['final_status' => 'deployed']);
        $this->assertSame(self::SECOND, $shown());

        // Or the new one has grades of its own; what is left of the old one is then a past semester's.
        DB::table('grade_submissions')->where('year_section_subjects_id', $final)->update(['final_status' => 'verified']);
        DB::table('grade_submissions')->insert(['year_section_subjects_id' => $new, 'midterm_status' => 'submitted']);
        $this->assertSame(self::SECOND, $shown());
        $this->assertSame(1, $this->only('unfinished', $this->dashboard())['classes']);
    }

    public function test_the_enrollment_card_has_the_numbers_of_the_statistics_page(): void
    {
        $full = $this->section(self::FIRST, places: 1);
        $this->section(self::FIRST, places: 30);
        $before = $this->section(self::LAST_SECOND);
        foreach ([11, 12, 13] as $student) {
            $this->enroll($before, $student);
        }
        $this->enroll($full, 11);
        $this->enroll($full, 14);

        $this->travelTo('2026-07-20 09:00:00');
        $this->assertSame(
            [self::FIRST, 'open', 2, 30, 2],
            $this->pick($this->dashboard()['enrollment'], 'id', 'enrollment_status', 'students', 'places_left', 'not_back')
        );

        DB::table('school_years')->update(['allow_enrollment' => false]);
        $this->assertSame('paused', $this->dashboard()['enrollment']['enrollment_status']);
        $this->travelTo('2026-10-12 09:00:00');
        $this->assertSame('closed', $this->dashboard()['enrollment']['enrollment_status']);
    }

    public function test_it_compares_the_next_semester_with_one_like_it(): void
    {
        $this->assertNull($this->dashboard()['next']);

        $this->semester(self::SECOND, 2026, 2, '2026-12-01', '2027-01-31');
        $this->section(self::FIRST);
        $this->section(self::FIRST, department: self::COMPUTING);
        $this->section(self::FIRST, department: self::COMPUTING);
        $made = $this->section(self::SECOND, department: self::COMPUTING);
        $this->enroll($made, 11);
        $this->class(self::SECOND, null, section: $made, students: 0);
        $this->class(self::SECOND, null, section: $made, students: 0, taught: false);
        // An NSTP class never gets a teacher here.
        $this->class(self::SECOND, null, section: $made, students: 0, taught: false, subject: 3);

        $next = $this->dashboard()['next'];
        $this->assertSame([self::SECOND, 'scheduled', self::FIRST, 2, 1], $this->pick($next, 'id', 'enrollment_status', 'like.id', 'classes', 'with_teacher'));
        $this->assertSame([['name' => 'CBA', 'sections' => 0, 'before' => 1], ['name' => 'CIT', 'sections' => 1, 'before' => 2]], $next['departments']);
        $this->assertSame(1, $next['students']);

        // A First Semester starts anew, so it is compared with last year's, if there is one.
        $this->semester(5, 2027, 1, '2027-07-01', '2027-08-15');
        $this->makeCurrent(self::SECOND);
        $this->assertSame([5, self::FIRST], $this->pick($this->dashboard()['next'], 'id', 'like.id'));
        $this->semester(6, 2027, 2, '2027-12-01', '2028-01-31');
        DB::table('school_years')->where('id', 5)->delete();
        $this->assertSame([6, null], $this->pick($this->dashboard()['next'], 'id', 'like'));
    }

    public function test_the_settings_say_what_is_not_ready_in_a_semester(): void
    {
        $this->semester(self::SECOND, 2026, 2, '2026-12-01', '2027-01-31');
        $ready = fn (int $id = self::SECOND) => $this->getJson("/api/school-year/{$id}/readiness")->assertOk()->json();
        $this->section(self::FIRST);
        $this->assertSame([self::FIRST, 0, 1, 0, 0, 0], $this->pick($ready(), 'like.id', 'sections', 'sections_before', 'classes', 'timed', 'with_teacher'));

        $made = $this->section(self::SECOND);
        $done = $this->class(self::SECOND, null, section: $made);
        $this->class(self::SECOND, null, section: $made, taught: false);
        $noDay = $this->class(self::SECOND, null, section: $made);
        $noTime = $this->class(self::SECOND, null, section: $made, subject: 2);
        DB::table('year_section_subjects')->where('id', $noDay)->update(['day' => 'TBA']);
        DB::table('year_section_subjects')->where('id', $noTime)->update(['start_time' => 'TBA']);
        // NSTP has schedules of its own.
        $this->class(self::SECOND, null, section: $made, taught: false, subject: 3);
        $this->assertSame([1, 4, 2, 3], $this->pick($ready(), 'sections', 'classes', 'timed', 'with_teacher'));

        // A class with a second schedule is one class, and needs a time for both.
        DB::table('subject_secondary_schedule')->insert(['year_section_subjects_id' => $done, 'day' => 'Friday', 'start_time' => '07:30', 'end_time' => '09:00']);
        $this->assertSame([4, 2], $this->pick($ready(), 'classes', 'timed'));
        DB::table('subject_secondary_schedule')->update(['day' => 'TBA']);
        $this->assertSame([4, 1, 3], $this->pick($ready(), 'classes', 'timed', 'with_teacher'));

        // Nothing to compare the first semester of a new SIS with.
        $this->assertSame([null, null], $this->pick($ready(self::LAST_SECOND), 'like', 'sections_before'));

        $this->getJson('/api/school-year/99/readiness')->assertNotFound();
        $this->actingAs($this->person('program_head', self::BUSINESS));
        $this->getJson('/api/school-year/'.self::SECOND.'/readiness')->assertForbidden();
    }

    public function test_it_lists_the_dates_that_are_near(): void
    {
        $this->semester(self::SECOND, 2026, 2, '2026-10-20', '2026-11-26');
        $this->upload(self::FIRST, 'midterm', '2026-09-01 08:00:00', '2026-10-12 08:00:00');
        $this->upload(self::FIRST, 'final', '2026-10-12 17:00:00', '2026-10-30 23:59:00');
        foreach (['active' => '2026-10-14', 'closed' => '2026-10-15'] as $status => $ends) {
            DB::table('evaluation')->insert(['school_year_id' => self::FIRST, 'start_date' => '2026-10-01', 'end_date' => $ends, 'status' => $status]);
        }
        $dates = fn () => array_map(fn ($row) => implode(' ', array_filter([$row['date'], $row['time'], $row['what'], $row['semester']['semester_name']])), $this->dashboard()['coming_up']);

        // Not what is over, and not what is more than 45 days away.
        $this->assertSame([
            '2026-10-12 17:00 final_upload_opens First',
            '2026-10-14 evaluation_closes First',
            '2026-10-20 enrollment_opens Second',
            '2026-10-30 23:59 final_upload_closes First',
            '2026-11-26 enrollment_closes Second',
        ], $dates());

        // The nearest five.
        DB::table('evaluation')->insert(['school_year_id' => self::FIRST, 'start_date' => '2026-10-16', 'end_date' => '2026-12-24', 'status' => 'pending']);
        $this->assertSame('2026-10-16 evaluation_opens First', $dates()[2]);
        $this->assertCount(5, $dates());
        DB::table('evaluation')->update(['deleted_at' => now()]);
        $this->assertCount(4, $dates());

        // A paused one doesn't open by itself.
        DB::table('school_years')->where('id', self::SECOND)->update(['allow_enrollment' => false]);
        $this->assertSame(['final_upload_opens', 'final_upload_closes', 'enrollment_closes'], array_column($this->dashboard()['coming_up'], 'what'));
    }

    public function test_a_new_sis_without_a_current_semester_still_opens(): void
    {
        DB::table('school_years')->delete();

        $this->assertNull($this->dashboard()['semester']);
        $this->getJson('/api/dashboard/classes-without-teacher')->assertExactJson([]);
        $this->getJson('/api/dashboard/unfinished-classes')->assertExactJson([]);
    }

    public function test_only_the_registrar_gets_it(): void
    {
        foreach (['program_head', 'evaluator'] as $role) {
            $this->actingAs($this->person($role, self::BUSINESS));
            $this->get('/dashboard')->assertRedirect('/enrollment-statistics');
        }

        foreach (['program_head', 'evaluator', 'faculty', 'nstp_director', 'student'] as $role) {
            $this->actingAs($this->person($role));
            foreach (['classes-without-teacher', 'unfinished-classes'] as $list) {
                $this->getJson("/api/dashboard/{$list}")->assertForbidden();
            }
        }
    }

    private function dashboard(): array
    {
        // The way Inertia opens it, so no built assets are needed.
        return $this->get('/dashboard', [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        ])->assertOk()->assertJsonPath('component', 'RegistrarDashboard/Dashboard')->json('props.dashboard');
    }

    private function only(string $type, array $dashboard): ?array
    {
        $rows = collect($dashboard['attention'])->where('type', $type);
        $this->assertLessThan(2, $rows->count());

        return $rows->first();
    }

    private function pick(array $row, string ...$keys): array
    {
        return array_map(fn (string $key) => data_get($row, $key), $keys);
    }

    private function semester(int $id, int $startYear, int $semesterId, string $starts, string $ends): void
    {
        DB::table('school_years')->insert([
            'id' => $id, 'semester_id' => $semesterId, 'start_year' => $startYear, 'end_year' => $startYear + 1, 'start_date' => $starts, 'end_date' => $ends,
        ]);
    }

    private function makeCurrent(int $id): void
    {
        DB::table('school_years')->update(['is_current' => DB::raw("id = {$id}")]);
    }

    private function upload(int $schoolYear, string $period, string $opens, ?string $closes): void
    {
        DB::table('school_years')->where('id', $schoolYear)->update(["{$period}_upload_opens_at" => $opens, "{$period}_upload_closes_at" => $closes]);
    }

    private function section(int $schoolYear, int $department = self::BUSINESS, int $places = 40): int
    {
        return DB::table('year_section')->insertGetId([
            'school_year_id' => $schoolYear, 'course_id' => $department, 'year_level_id' => 1, 'section' => 'A', 'max_students' => $places,
        ]);
    }

    private function enroll(int $section, int $student): int
    {
        return DB::table('enrolled_students')->insertGetId(['student_id' => $student, 'year_section_id' => $section]);
    }

    /** A class with a teacher of this department and its grades at these steps, or null for never opened. */
    private function class(int $schoolYear, ?array $grades, ?int $department = self::BUSINESS, bool $taught = true, int $students = 1, int $subject = 1, ?float $grade = 1.5, ?int $section = null): int
    {
        $id = ++$this->classes;
        $section ??= $this->section($schoolYear, $department ?? self::BUSINESS);
        DB::table('year_section_subjects')->insert([
            'id' => $id, 'year_section_id' => $section, 'subject_id' => $subject,
            'faculty_id' => $taught ? $this->person('faculty', $department)->id : null,
            'day' => 'Monday', 'start_time' => '07:30', 'end_time' => '09:00',
        ]);
        for ($number = 1; $number <= $students; $number++) {
            DB::table('student_subjects')->insert([
                'enrolled_students_id' => $this->enroll($section, $id * 100 + $number), 'year_section_subjects_id' => $id, 'midterm_grade' => $grade, 'final_grade' => $grade,
            ]);
        }
        if ($grades !== null) {
            DB::table('grade_submissions')->insert(['year_section_subjects_id' => $id, ...$grades]);
        }

        return $id;
    }

    /** An NSTP section, whose one schedule has the same id. */
    private function nstp(int $schoolYear, ?array $grades, bool $taught = true): int
    {
        $id = DB::table('nstp_sections')->insertGetId(['nstp_component_id' => 1, 'school_year_id' => $schoolYear, 'section' => 'B']);
        DB::table('nstp_section_schedules')->insert(['id' => $id, 'nstp_section_id' => $id, 'faculty_id' => $taught ? $this->person('nstp_faculty')->id : null]);
        $taking = DB::table('student_subjects')->insertGetId(['enrolled_students_id' => 1, 'year_section_subjects_id' => 900 + $id, 'midterm_grade' => 1.0, 'final_grade' => 1.0]);
        DB::table('student_subject_nstp_schedule')->insert(['student_subject_id' => $taking, 'nstp_section_schedule_id' => $id]);
        if ($grades !== null) {
            DB::table('nstp_grade_submissions')->insert(['nstp_section_id' => $id, ...$grades]);
        }

        return $id;
    }

    private function person(string $role, ?int $departmentId = null): User
    {
        $id = DB::table('users')->insertGetId(['user_id_no' => uniqid('T-'), 'user_role' => $role, 'password' => 'not-a-real-password']);
        DB::table('user_information')->insert(['user_id' => $id, 'first_name' => 'Juan', 'last_name' => 'Cruz']);
        if ($role !== 'registrar') {
            DB::table('faculty')->insert(['faculty_id' => $id, 'department_id' => $departmentId]);
        }

        return User::findOrFail($id);
    }

    private function createDashboardTables(): void
    {
        Schema::table('school_years', function (Blueprint $table) {
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('allow_enrollment')->default(true);
            foreach (['midterm', 'final'] as $period) {
                $table->dateTime("{$period}_upload_opens_at")->nullable();
                $table->dateTime("{$period}_upload_closes_at")->nullable();
            }
        });
        Schema::table('year_section', fn (Blueprint $table) => $table->integer('max_students')->default(40));
        Schema::table('student_subjects', function (Blueprint $table) {
            $table->double('midterm_grade')->nullable();
            $table->double('final_grade')->nullable();
        });
        foreach (['grade_submissions' => 'year_section_subjects_id', 'nstp_grade_submissions' => 'nstp_section_id'] as $name => $class) {
            Schema::create($name, function (Blueprint $table) use ($class) {
                $table->id();
                $table->foreignId($class);
                foreach (['midterm', 'final'] as $period) {
                    $table->string("{$period}_status")->default('draft');
                    $table->dateTime("{$period}_verified_at")->nullable();
                    $table->boolean("{$period}_held")->default(false);
                }
                $table->dateTime('midterm_deploy_at')->nullable();
            });
        }
        Schema::create('grade_edit_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subjects_id');
            $table->string('period');
            $table->string('status');
            $table->dateTime('request_date');
        });
        Schema::create('evaluation', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status');
            $table->softDeletes();
        });
        DB::table('nstp_components')->insert(['id' => 1, 'component_name' => 'cwts']);
    }
}
