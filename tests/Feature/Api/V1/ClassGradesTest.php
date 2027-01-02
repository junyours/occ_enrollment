<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use App\Services\GradeUploadGate;
use App\Support\PublicClassId;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** A teacher's grades for a class in the SIS mobile app: /api/v1/classes/{classId}/grades. */
class ClassGradesTest extends TestCase
{
    use UsesAppDatabase;

    private User $ana;   // teaches Data Structures and an NSTP class

    private User $jose;  // teaches another class

    private User $juan;

    private User $pedro;

    /** @var array<string, int> student_subjects ids in Data Structures, and in NSTP */
    private array $takes = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->createGradeTables();
        // Midterm upload is open until Oct 30; final's opens in December.
        $this->travelTo(now('Asia/Manila')->setDate(2026, 10, 26)->setTime(8, 0));
        $this->seedSchool();
    }

    public function test_the_sheet_names_who_checks_the_grades_of_this_teacher(): void
    {
        foreach (['faculty' => 'program head', 'evaluator' => 'program head', 'gened_faculty' => 'GenEd coordinator', 'nstp_faculty' => 'NSTP director'] as $role => $reviewer) {
            $this->ana->update(['user_role' => $role]);

            $this->as($this->ana->fresh())->getJson($this->path())->assertOk()->assertJsonPath('reviewer', $reviewer);
        }
    }

    public function test_the_sheet_has_every_student_and_what_can_be_done_with_each_period(): void
    {
        DB::table('student_subjects')->where('id', $this->takes['juan'])->update(['midterm_grade' => 1.75, 'dropped' => true]);

        $sheet = $this->as($this->ana)->getJson($this->path())->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('reviewer', 'program head')
            ->assertJsonPath('web', '/classes/classroom/'.hash('sha256', '1').'?tab=grades')
            ->assertJsonPath('periods.midterm', [
                'status' => 'draft', 'submitted_at' => null, 'verified_at' => null, 'releases_at' => null, 'released_at' => null, 'reason' => null,
                'upload' => ['status' => 'open', 'opens_at' => '2026-10-20T08:00:00+08:00', 'closes_at' => '2026-10-30T17:00:00+08:00', 'more_time' => false],
                'can_edit' => true, 'locked_reason' => null, 'can_submit' => true, 'can_unsubmit' => false, 'late' => false,
                'can_request_change' => false, 'change_request' => null,
            ])
            ->assertJsonPath('periods.final.upload.status', 'scheduled')
            ->assertJsonPath('periods.final.can_edit', false)
            ->assertJsonPath('periods.final.can_submit', false)
            ->assertJsonPath('periods.final.locked_reason', 'Final grade upload opens on Tue, Dec 1, 2026, 8:00 AM.');

        // By last name, with one decimal, and with the dropped student, who needs a grade too.
        $this->assertSame([
            ['student_subject_id' => $this->takes['pedro'], 'id_number' => '2023-00124', 'name' => 'Pedro Cruz', 'first_name' => 'Pedro',
                'middle_name' => null, 'last_name' => 'Cruz', 'midterm' => null, 'final' => null, 'rating' => null],
            ['student_subject_id' => $this->takes['juan'], 'id_number' => '2023-00123', 'name' => 'Juan P. Dela Cruz', 'first_name' => 'Juan',
                'middle_name' => 'Perez', 'last_name' => 'Dela Cruz', 'midterm' => 1.8, 'final' => null, 'rating' => null],
        ], $sheet->json('students'));
        // Only looking adds nothing.
        $this->assertSame(0, DB::table('grade_submissions')->count());
    }

    public function test_grades_are_entered_submitted_and_taken_back(): void
    {
        $this->enter(['juan' => 1.5])->assertOk()->assertJsonPath('students.1.midterm', 1.5)->assertJsonPath('conflicts', []);

        // Pedro has none yet.
        $this->act('submit')->assertUnprocessable()->assertJsonPath('errors.grades.0', '1 student has no midterm grade yet.');
        $this->assertSame('draft', DB::table('grade_submissions')->value('midterm_status'));

        $this->enter(['pedro' => 0])->assertOk()->assertJsonPath('students.0.midterm', 0);
        $this->act('submit')->assertOk()
            ->assertJsonPath('periods.midterm.status', 'submitted')
            ->assertJsonPath('periods.midterm.submitted_at', '2026-10-26T08:00:00+08:00')
            ->assertJsonPath('periods.midterm.can_edit', false)
            ->assertJsonPath('periods.midterm.locked_reason', 'Midterm grades are submitted. Unsubmit them to make changes.')
            ->assertJsonPath('periods.midterm.can_submit', false)
            ->assertJsonPath('periods.midterm.can_unsubmit', true);

        // Handed in: no more changes, and not twice.
        $this->enter(['juan' => 2.0], was: ['juan' => 1.5])->assertConflict()->assertJsonPath('message', 'Midterm grades are submitted. Unsubmit them to make changes.');
        $this->act('submit')->assertConflict();
        $this->assertSame(1.5, $this->grade('juan'));

        $this->act('unsubmit')->assertOk()->assertJsonPath('periods.midterm.status', 'draft')->assertJsonPath('periods.midterm.submitted_at', null);
        $this->enter(['juan' => null], was: ['juan' => 1.5])->assertOk()->assertJsonPath('students.1.midterm', null);
        $this->act('unsubmit')->assertConflict()->assertJsonPath('message', 'Midterm grades aren’t submitted.');
    }

    public function test_a_grade_changed_elsewhere_is_never_overwritten(): void
    {
        $this->enter(['juan' => 1.5]);
        // The website has since changed it.
        DB::table('student_subjects')->where('id', $this->takes['juan'])->update(['midterm_grade' => 2.5]);

        $this->enter(['juan' => 1.2, 'pedro' => 3.0], was: ['juan' => 1.5])->assertOk()
            ->assertJsonPath('conflicts', [$this->takes['juan']])
            ->assertJsonPath('students.1.midterm', 2.5)
            ->assertJsonPath('students.0.midterm', 3);
        // Knowing about it, the teacher's own goes in.
        $this->enter(['juan' => 1.2], was: ['juan' => 2.5])->assertOk()->assertJsonPath('conflicts', []);
        $this->assertSame(1.2, $this->grade('juan'));

        // Sent again because the answer never arrived: already there, so nothing to argue about.
        $this->enter(['juan' => 1.2], was: ['juan' => 2.5])->assertOk()->assertJsonPath('conflicts', []);
    }

    public function test_only_real_grades_are_taken(): void
    {
        foreach ([0.5, 5.1, -1, 1.25, 'two', 10] as $wrong) {
            $this->enter(['juan' => $wrong])->assertUnprocessable();
        }
        $this->assertNull($this->grade('juan'));
        foreach ([1, 5, 0, 2.3, 4.9] as $right) {
            $this->enter(['juan' => $right], was: ['juan' => $this->grade('juan')])->assertOk()->assertJsonPath('conflicts', []);
        }
        $this->assertSame(4.9, $this->grade('juan'));

        // Someone who isn't in the class is left out, not an error: they may have just been moved.
        $this->send('put', '/midterm', ['grades' => [['student_subject_id' => $this->takes['nstp'], 'grade' => 1, 'was' => null]]])->assertOk();
        $this->assertNull(DB::table('student_subjects')->where('id', $this->takes['nstp'])->value('midterm_grade'));
        $this->send('put', '/prelim', ['grades' => []])->assertNotFound();
    }

    public function test_the_registrars_dates_decide(): void
    {
        $this->enter(['juan' => 1.5], period: 'final')->assertConflict()->assertJsonPath('message', 'Final grade upload opens on Tue, Dec 1, 2026, 8:00 AM.');
        $this->act('submit', 'final')->assertConflict();
        $this->enter(['juan' => 1.5, 'pedro' => 2]);

        // Closed: no more changes, but a draft can still go in late, and then stays in.
        $this->travelTo(now('Asia/Manila')->setDate(2026, 10, 31)->setTime(8, 0));
        $this->as($this->ana)->getJson($this->path())->assertJsonPath('periods.midterm.upload.status', 'closed')
            ->assertJsonPath('periods.midterm.can_edit', false)->assertJsonPath('periods.midterm.late', true);
        $this->enter(['juan' => 2], was: ['juan' => 1.5])->assertConflict();
        $this->act('submit')->assertOk()->assertJsonPath('periods.midterm.can_unsubmit', false);
        $this->act('unsubmit')->assertConflict();

        // Sent back: they can be fixed and handed in again, even now.
        DB::table('grade_submissions')->update(['midterm_status' => 'rejected', 'midterm_rejection_message' => 'Check Pedro.']);
        $this->as($this->ana)->getJson($this->path())->assertJsonPath('periods.midterm.reason', 'Check Pedro.')
            ->assertJsonPath('periods.midterm.can_edit', true)->assertJsonPath('periods.midterm.can_submit', true);
        $this->enter(['pedro' => 2.5], was: ['pedro' => 2])->assertOk();
        $this->act('submit')->assertOk()->assertJsonPath('periods.midterm.reason', null);
    }

    public function test_verified_grades_cant_be_taken_back(): void
    {
        $this->enter(['juan' => 1.5, 'pedro' => 2]);
        $this->act('submit')->assertOk();
        // The program head verifies them while the teacher still sees Unsubmit.
        DB::table('grade_submissions')->update(['midterm_status' => 'verified']);

        $this->act('unsubmit')->assertConflict()->assertJsonPath('message', 'Midterm grades were just verified, so they can’t be unsubmitted.');
        $this->act('submit')->assertConflict();
        $this->assertSame('verified', DB::table('grade_submissions')->value('midterm_status'));
    }

    /** The website's own buttons, which a page opened earlier may still show. */
    #[DataProvider('websiteButtons')]
    public function test_the_website_moves_grades_only_from_where_they_are_now(string $kind, string $period): void
    {
        // Both periods' uploads are open.
        DB::table('school_years')->update(['final_upload_opens_at' => '2026-10-20 08:00:00']);
        $takes = $kind === 'nstp' ? [$this->takes['nstp']] : [$this->takes['juan'], $this->takes['pedro']];
        DB::table('student_subjects')->whereIn('id', $takes)->update(["{$period}_grade" => 2.0]);
        [$table, $class] = $kind === 'nstp' ? ['nstp_grade_submissions', 'nstp_section_id'] : ['grade_submissions', 'year_section_subjects_id'];
        $label = ucfirst($period);
        $before = '2026-10-21 09:00:00';

        $press = function (string $button, string $status) use ($kind, $period, $table, $class, $before): array {
            DB::table($table)->updateOrInsert([$class => 1], ["{$period}_status" => $status, "{$period}_submitted_at" => $status === 'draft' ? null : $before]);
            $this->app['auth']->forgetGuards();
            $this->actingAs($this->ana);
            $answer = $kind === 'nstp'
                ? $this->postJson(route($button === 'submit' ? 'nstp-grades.submit-grades' : 'nstp-grades.cancel-submission', ['period' => $period, 'nstpSectionId' => 1]))
                : $this->post(route("grade-submission.{$button}-{$period}-grade", 1));
            $row = DB::table($table)->first();

            return [
                $row->{"{$period}_status"},
                $row->{"{$period}_submitted_at"},
                $kind === 'nstp' ? (json_decode($answer->getContent(), true)['message'] ?? null) : session()->pull('errors')?->first('grades'),
            ];
        };

        $this->assertSame(['submitted', '2026-10-26 08:00:00', null], $press('submit', 'draft'));
        $this->assertSame(['submitted', '2026-10-26 08:00:00', null], $press('submit', 'rejected'));
        $this->assertSame(['submitted', $before, "{$label} grades are already submitted."], $press('submit', 'submitted'));
        $this->assertSame(['verified', $before, "{$label} grades are already verified."], $press('submit', 'verified'));
        $this->assertSame(['deployed', $before, "{$label} grades are already released."], $press('submit', 'deployed'));

        $this->assertSame(['draft', null, null], $press('cancel', 'submitted'));
        $this->assertSame(['draft', null, "{$label} grades aren’t submitted."], $press('cancel', 'draft'));
        $this->assertSame(['rejected', $before, "{$label} grades were sent back, so you can already change them."], $press('cancel', 'rejected'));
        $this->assertSame(['verified', $before, "{$label} grades were just verified, so they can’t be unsubmitted."], $press('cancel', 'verified'));
        $this->assertSame(['deployed', $before, "{$label} grades are released, so they can’t be unsubmitted."], $press('cancel', 'deployed'));
    }

    public static function websiteButtons(): array
    {
        return ['midterm' => ['class', 'midterm'], 'final' => ['class', 'final'], 'NSTP midterm' => ['nstp', 'midterm'], 'NSTP final' => ['nstp', 'final']];
    }

    public function test_released_grades_change_only_with_the_registrars_approval(): void
    {
        $this->enter(['juan' => 3.0, 'pedro' => 2]);
        DB::table('student_subjects')->whereIn('id', [$this->takes['juan'], $this->takes['pedro']])->update(['final_grade' => 3.5, 'final_rating' => 5.0]);
        $this->act('change-requests')->assertConflict();
        DB::table('grade_submissions')->update(['midterm_status' => 'deployed', 'final_status' => 'deployed']);

        $this->as($this->ana)->getJson($this->path())->assertJsonPath('periods.midterm.can_request_change', true)
            ->assertJsonPath('students.1.rating', 5)
            ->assertJsonPath('periods.midterm.locked_reason', 'Midterm grades are released. Send an edit request to change them.');

        // Asked for, taken back, and asked again.
        $id = $this->act('change-requests')->assertOk()->assertJsonPath('periods.midterm.change_request.status', 'pending')
            ->assertJsonPath('periods.midterm.can_request_change', false)
            ->assertJsonPath('periods.final.can_request_change', true)
            ->json('periods.midterm.change_request.id');
        $this->act('change-requests')->assertConflict();
        $this->send('delete', "/midterm/change-requests/{$id}")->assertOk()->assertJsonPath('periods.midterm.change_request', null);
        $this->send('delete', "/midterm/change-requests/{$id}")->assertNotFound()->assertJsonPath('message', 'This request was cancelled.');
        $id = $this->act('change-requests')->json('periods.midterm.change_request.id');

        $change = fn (array $grades) => $this->send('post', "/midterm/change-requests/{$id}/changes", ['grades' => array_map(
            fn ($who, $grade) => ['student_subject_id' => $this->takes[$who], 'grade' => $grade], array_keys($grades), $grades)]);
        $change(['juan' => 2.0])->assertConflict();

        DB::table('grade_edit_requests')->where('id', $id)->update(['status' => 'approved']);
        $change(['juan' => null])->assertUnprocessable();
        $change(['juan' => 2.25])->assertUnprocessable();
        $change(['nstp' => 2.0])->assertUnprocessable();
        // 2.0 and 3.5 average 2.75: the released rating goes from failed to passed.
        $change(['juan' => 2.0])->assertOk()->assertJsonPath('students.1.midterm', 2)->assertJsonPath('students.1.rating', 2.8)
            ->assertJsonPath('periods.midterm.change_request.status', 'submitted')
            ->assertJsonPath('periods.midterm.can_request_change', true);
        $change(['juan' => 1.0])->assertConflict();
        $this->assertSame([['id' => $this->takes['juan'], 'originalGrade' => 3, 'newGrade' => 2]],
            json_decode(DB::table('grade_edit_requests')->where('id', $id)->value('changes'), true));

        // Turned down, with the registrar's reason.
        DB::table('grade_edit_requests')->insert(['year_section_subjects_id' => 1, 'period' => 'final', 'status' => 'rejected',
            'request_date' => '2026-10-26 08:00:00', 'rejection_message' => 'No proof attached.']);
        $this->as($this->ana)->getJson($this->path())->assertJsonPath('periods.final.change_request.reason', 'No proof attached.')
            ->assertJsonPath('periods.final.can_request_change', true);
    }

    public function test_nstp_classes_have_grades_too(): void
    {
        $this->as($this->ana)->getJson($this->path('nstp'))->assertOk()
            ->assertJsonPath('reviewer', 'NSTP director')
            ->assertJsonPath('web', '/classes/nstp-classroom/'.hash('sha256', '1').'?tab=grades')
            ->assertJsonPath('students.0.student_subject_id', $this->takes['nstp'])
            ->assertJsonCount(1, 'students');

        $save = fn (?float $grade, ?float $was) => $this->send('put', '/midterm', ['grades' => [
            ['student_subject_id' => $this->takes['nstp'], 'grade' => $grade, 'was' => $was],
        ]], class: 'nstp');
        $save(1.5, null)->assertOk()->assertJsonPath('students.0.midterm', 1.5);
        $save(1.5, null)->assertOk();
        // Logged once, as from the website.
        $this->assertSame(['Ana Lopez updated midterm_grade from  to 1.5'], DB::table('activity_logs')->pluck('description')->all());

        $this->send('post', '/midterm/submit', class: 'nstp')->assertOk()->assertJsonPath('periods.midterm.status', 'submitted');
        // The regular class with the same number is its own.
        $this->assertSame([1, 0], [DB::table('nstp_grade_submissions')->count(), DB::table('grade_submissions')->count()]);
        $this->send('post', '/midterm/unsubmit', class: 'nstp')->assertOk()->assertJsonPath('periods.midterm.status', 'draft');
        $this->send('post', '/midterm/change-requests', class: 'nstp')->assertNotFound();
    }

    public function test_only_the_classs_own_teacher_gets_in(): void
    {
        $this->as($this->jose)->getJson($this->path())->assertNotFound();
        $this->as($this->juan)->getJson($this->path())->assertForbidden();
        $this->getJsonAsNobody();

        // Grades made under one account never go in under another.
        $this->as($this->ana)->putJson($this->path().'/midterm', [
            'actor_id' => $this->jose->id, 'grades' => [['student_subject_id' => $this->takes['juan'], 'grade' => 1, 'was' => null]],
        ])->assertForbidden();
        $this->as($this->ana)->postJson($this->path().'/midterm/submit')->assertUnprocessable();
        $this->assertNull($this->grade('juan'));

        // Another class's request can't be reached through this one.
        $other = DB::table('grade_edit_requests')->insertGetId(['year_section_subjects_id' => 2, 'period' => 'midterm', 'status' => 'pending', 'request_date' => now()]);
        $this->send('delete', "/midterm/change-requests/{$other}")->assertNotFound();
        $this->assertSame(1, DB::table('grade_edit_requests')->count());
    }

    public function test_a_teacher_with_more_time_can_still_enter_and_submit(): void
    {
        $this->travelTo('2026-11-02 08:00');
        $this->enter(['juan' => 1.5])->assertConflict();

        $this->moreTime([$this->ana->id], '2026-11-09')->assertOk()
            ->assertJsonCount(1, 'more_time.midterm')->assertJsonPath('more_time.final', [])
            ->assertJsonPath('more_time.midterm.0', ['faculty_id' => $this->ana->id, 'first_name' => 'Ana', 'middle_name' => null, 'last_name' => 'Lopez',
                'classes' => 2, 'submitted' => 0, 'until' => '2026-11-09T23:59:00+08:00']);
        $this->assertSame(['You can enter and submit them until Mon, Nov 9, 11:59 PM.'], $this->told($this->ana));

        foreach (['data', 'nstp'] as $class) {
            $this->as($this->ana)->getJson($this->path($class))
                ->assertJsonPath('periods.midterm.upload', ['status' => 'open', 'opens_at' => '2026-10-20T08:00:00+08:00', 'closes_at' => '2026-11-09T23:59:00+08:00', 'more_time' => true])
                ->assertJsonPath('periods.midterm.can_edit', true)->assertJsonPath('periods.midterm.late', false);
        }

        // It is theirs only, and for this period only.
        $gate = app(GradeUploadGate::class);
        $this->assertFalse($gate->permissions($gate->regularClass(2), 'midterm')['can_edit']);
        $this->assertFalse($gate->permissions($gate->regularClass(1), 'final')['can_edit']);

        $this->travelTo('2026-11-09 23:58');
        $this->enter(['juan' => 1.5, 'pedro' => 2])->assertOk();
        $this->act('submit')->assertOk()->assertJsonPath('periods.midterm.can_unsubmit', false);
        $this->act('unsubmit')->assertConflict()
            ->assertJsonPath('message', 'Midterm grade upload has closed, so they can’t be unsubmitted. Ask the registrar if something needs to change.');
        $this->assertSame(0, $this->lateClasses());

        $this->travelTo('2026-11-10 00:00');
        $this->as($this->ana)->getJson($this->path('nstp'))->assertJsonPath('periods.midterm.can_edit', false)->assertJsonPath('periods.midterm.late', true)
            ->assertJsonPath('periods.midterm.locked_reason', 'Midterm grade upload closed on Mon, Nov 9, 2026, 11:59 PM. Ask the registrar if something needs to change.');
        $this->assertSame(0, $this->lateClasses());
        $this->registrar()->getJson(route('grade-upload.show', 1))->assertJsonPath('more_time.midterm', []);
    }

    public function test_more_time_can_be_changed_and_ended(): void
    {
        $this->travelTo('2026-11-02 08:00');
        $this->moreTime([$this->ana->id], '2026-11-09');
        $this->moreTime([$this->ana->id], '2026-11-09')->assertOk();
        $this->assertCount(1, $this->told($this->ana));
        $this->moreTime([$this->ana->id], '2026-11-12')->assertJsonPath('more_time.midterm.0.until', '2026-11-12T23:59:00+08:00');
        $this->assertCount(2, $this->told($this->ana));

        $this->enter(['juan' => 1.5, 'pedro' => 2]);
        $this->act('submit')->assertOk();
        $this->registrar()->getJson(route('grade-upload.waiting', [1, 'midterm']))->assertOk()
            ->assertJsonCount(1)->assertJsonPath('0.last_name', 'Lopez')->assertJsonPath('0.submitted', 1);

        $this->travelTo('2026-11-03 08:00');
        $this->registrar()->deleteJson(route('grade-upload.end-more-time', [1, 'midterm', $this->ana->id]))->assertOk()->assertJsonPath('more_time.midterm', []);
        $this->as($this->ana)->getJson($this->path('nstp'))->assertJsonPath('periods.midterm.can_edit', false);
        // What came in during that time is still not late.
        $this->assertSame(0, $this->lateClasses());
    }

    public function test_more_time_before_upload_closes_changes_nothing_yet(): void
    {
        $this->moreTime([$this->ana->id], '2026-11-09')->assertOk()->assertJsonCount(1, 'more_time.midterm');
        $this->enter(['juan' => 1.5, 'pedro' => 2]);
        $this->act('submit')->assertOk()->assertJsonPath('periods.midterm.can_unsubmit', true)->assertJsonPath('periods.midterm.upload.more_time', false);
        $this->act('unsubmit')->assertOk();

        // The closing date for everyone was moved past it.
        DB::table('school_years')->update(['midterm_upload_closes_at' => '2026-11-20 17:00:00']);
        $this->as($this->ana)->getJson($this->path())->assertJsonPath('periods.midterm.upload.closes_at', '2026-11-20T17:00:00+08:00');
        $this->registrar()->getJson(route('grade-upload.show', 1))->assertJsonPath('more_time.midterm', []);
    }

    public function test_those_with_more_time_are_listed_by_last_name(): void
    {
        $this->travelTo('2026-11-02 08:00');
        DB::table('student_subjects')->insert(['enrolled_students_id' => 1, 'year_section_subjects_id' => 2]);
        $this->moreTime([$this->jose->id], '2026-11-05')->assertOk();
        $this->moreTime([$this->ana->id], '2026-11-09')->assertOk()
            ->assertJsonPath('more_time.midterm.0.last_name', 'Lopez')->assertJsonPath('more_time.midterm.0.until', '2026-11-09T23:59:00+08:00')
            ->assertJsonPath('more_time.midterm.1.last_name', 'Ramos')->assertJsonPath('more_time.midterm.1.until', '2026-11-05T23:59:00+08:00');
    }

    public function test_what_is_refused_when_giving_more_time(): void
    {
        $ana = [$this->ana->id];
        // Upload closes on October 30.
        $this->moreTime($ana, '2026-10-29')->assertJsonValidationErrors('until');
        $this->travelTo('2026-11-02 08:00');
        $this->moreTime($ana, '2026-11-01')->assertJsonValidationErrors('until');
        $this->moreTime($ana, 'soon')->assertJsonValidationErrors('until');
        $this->moreTime([], '2026-11-09')->assertJsonValidationErrors('teachers');
        // Final upload has no closing date, and a student or a teacher without students has nothing to submit.
        $this->moreTime($ana, '2026-11-09', 'final')->assertJsonValidationErrors('until');
        $this->moreTime([$this->ana->id, $this->juan->id], '2026-11-09')->assertJsonValidationErrors('teachers');
        $this->moreTime([$this->jose->id], '2026-11-09')->assertJsonValidationErrors('teachers');

        // For the menu of the program head.
        DB::connection()->getPdo()->sqliteCreateFunction('MD5', fn ($value) => md5((string) $value), 1);
        foreach (['faculty', 'program_head', 'academic_dean', 'student'] as $role) {
            $this->actingAs($this->person("X-{$role}", $role, 'Other', null, 'Person'));
            foreach ([$this->getJson(route('grade-upload.waiting', [1, 'midterm'])),
                $this->postJson(route('grade-upload.more-time', [1, 'midterm']), ['teachers' => $ana, 'until' => '2026-11-09']),
                $this->deleteJson(route('grade-upload.end-more-time', [1, 'midterm', $this->ana->id]))] as $response) {
                $response->assertForbidden();
            }
        }
        $this->assertSame(0, DB::table('grade_upload_extensions')->count());
        $this->assertSame([], $this->told($this->ana));
    }

    /* ------------------------------------------------------------ helpers */

    private function registrar(): self
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->actingAs(User::firstWhere('user_role', 'registrar') ?? $this->person('REG-0001', 'registrar', 'Rosa', null, 'Santos'));
    }

    private function moreTime(array $teachers, string $until, string $period = 'midterm'): TestResponse
    {
        return $this->registrar()->postJson(route('grade-upload.more-time', [1, $period]), compact('teachers', 'until'));
    }

    /** What a teacher was told about more time. */
    private function told(User $teacher): array
    {
        return DB::table('notifications')->where('notifiable_id', $teacher->id)->where('type', 'grades.more_time')->orderBy('created_at')
            ->pluck('data')->map(fn ($data) => json_decode($data)->body)->all();
    }

    /** How many midterm submissions of Ana the registrar sees as late. */
    private function lateClasses(): int
    {
        DB::table('faculty')->updateOrInsert(['faculty_id' => $this->ana->id], ['department_id' => 1]);

        return $this->registrar()->getJson(route('grade-submission.overview', 1))->assertOk()->json('teachers.0.midterm.late');
    }

    private function getJsonAsNobody(): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->getJson($this->path())->assertUnauthorized();
    }

    private function path(string $class = 'data'): string
    {
        $table = $class === 'nstp' ? 'nstp_section_schedules' : 'year_section_subjects';

        return '/api/v1/classes/'.DB::table($table)->where('id', 1)->value('public_id').'/grades';
    }

    /** As Ana, with her id as the one who made the change. */
    private function send(string $method, string $rest, array $data = [], string $class = 'data'): TestResponse
    {
        return $this->as($this->ana)->json($method, $this->path($class).$rest, ['actor_id' => $this->ana->id, ...$data]);
    }

    /** Enters midterm grades by student, over what `was` says was there (nothing when left out). */
    private function enter(array $grades, array $was = [], string $period = 'midterm'): TestResponse
    {
        return $this->send('put', "/{$period}", ['grades' => array_map(
            fn (string $who, $grade) => ['student_subject_id' => $this->takes[$who], 'grade' => $grade, 'was' => $was[$who] ?? null],
            array_keys($grades), $grades,
        )]);
    }

    private function act(string $what, string $period = 'midterm'): TestResponse
    {
        return $this->send('post', "/{$period}/{$what}");
    }

    private function grade(string $who): ?float
    {
        $grade = DB::table('student_subjects')->where('id', $this->takes[$who])->value('midterm_grade');

        return $grade === null ? null : (float) $grade;
    }

    private function as(User $user): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test')->plainTextToken);
    }

    private function person(string $idNo, string $role, string $first, ?string $middle, string $last): User
    {
        $id = DB::table('users')->insertGetId([
            'user_id_no' => $idNo, 'password' => Hash::make('password'), 'user_role' => $role,
            'password_change' => true, 'first_login_at' => now(), 'active' => true,
        ]);
        DB::table('user_information')->insert(['user_id' => $id, 'first_name' => $first, 'middle_name' => $middle, 'last_name' => $last]);

        return User::findOrFail($id);
    }

    private function seedSchool(): void
    {
        $this->ana = $this->person('FAC-0042', 'faculty', 'Ana', null, 'Lopez');
        $this->jose = $this->person('FAC-0043', 'faculty', 'Jose', null, 'Ramos');
        $this->juan = $this->person('2023-00123', 'student', 'JUAN', 'PEREZ', 'DELA CRUZ');
        $this->pedro = $this->person('2023-00124', 'student', 'Pedro', null, 'Cruz');

        $semester = DB::table('semesters')->insertGetId(['semester_name' => 'First']);
        $course = DB::table('course')->insertGetId(['course_name' => 'Information Technology', 'course_name_abbreviation' => 'BSIT']);
        $schoolYear = DB::table('school_years')->insertGetId([
            'semester_id' => $semester, 'start_year' => 2026, 'end_year' => 2027, 'is_current' => true,
            'midterm_upload_opens_at' => '2026-10-20 08:00:00', 'midterm_upload_closes_at' => '2026-10-30 17:00:00',
            'final_upload_opens_at' => '2026-12-01 08:00:00', 'final_upload_closes_at' => null,
        ]);
        $section = DB::table('year_section')->insertGetId(['school_year_id' => $schoolYear, 'course_id' => $course, 'year_level_id' => 3, 'section' => 'A']);
        DB::table('subjects')->insert([
            ['id' => 1, 'type' => null, 'subject_code' => 'IT 201', 'descriptive_title' => 'Data Structures'],
            ['id' => 2, 'type' => null, 'subject_code' => 'IT 202', 'descriptive_title' => 'Web Development'],
            ['id' => 3, 'type' => 'nstp', 'subject_code' => 'NSTP 1', 'descriptive_title' => 'NSTP'],
        ]);
        foreach ([1 => $this->ana->id, 2 => $this->jose->id, 3 => null] as $subject => $teacher) {
            DB::table('year_section_subjects')->insert(['id' => $subject, 'year_section_id' => $section, 'faculty_id' => $teacher, 'subject_id' => $subject,
                'day' => 'Monday', 'start_time' => '07:30', 'end_time' => '09:00']);
        }
        DB::table('nstp_components')->insert(['id' => 1, 'component_name' => 'cwts']);
        DB::table('nstp_sections')->insert(['id' => 1, 'nstp_component_id' => 1, 'school_year_id' => $schoolYear, 'section' => 'B']);
        // The same number as Data Structures, in its own table.
        DB::table('nstp_section_schedules')->insert(['id' => 1, 'nstp_section_id' => 1, 'faculty_id' => $this->ana->id, 'day' => 'Saturday', 'start_time' => '08:00', 'end_time' => '11:00']);

        foreach (['juan' => $this->juan, 'pedro' => $this->pedro] as $name => $student) {
            $enrolled = DB::table('enrolled_students')->insertGetId(['student_id' => $student->id, 'year_section_id' => $section]);
            $this->takes[$name] = DB::table('student_subjects')->insertGetId(['enrolled_students_id' => $enrolled, 'year_section_subjects_id' => 1]);
            if ($name === 'juan') {
                $this->takes['nstp'] = DB::table('student_subjects')->insertGetId(['enrolled_students_id' => $enrolled, 'year_section_subjects_id' => 3]);
                DB::table('student_subject_nstp_schedule')->insert(['student_subject_id' => $this->takes['nstp'], 'nstp_section_schedule_id' => 1]);
            }
        }

        (require database_path('migrations/2026_12_01_100000_add_public_id_to_classes.php'))->up();
        PublicClassId::flush();
    }

    private function createGradeTables(): void
    {
        Schema::table('school_years', function (Blueprint $table) {
            foreach (['midterm', 'final'] as $period) {
                $table->dateTime("{$period}_upload_opens_at")->nullable();
                $table->dateTime("{$period}_upload_closes_at")->nullable();
            }
        });
        Schema::table('student_subjects', function (Blueprint $table) {
            $table->double('midterm_grade')->nullable();
            $table->double('final_grade')->nullable();
            $table->decimal('final_rating', 3, 1)->nullable();
        });
        foreach (['grade_submissions' => 'year_section_subjects_id', 'nstp_grade_submissions' => 'nstp_section_id'] as $name => $class) {
            Schema::create($name, function (Blueprint $table) use ($class) {
                $table->id();
                $table->foreignId($class);
                foreach (['midterm', 'final'] as $period) {
                    $table->string("{$period}_status")->default('draft');
                    foreach (['submitted', 'verified', 'deployed'] as $step) {
                        $table->dateTime("{$period}_{$step}_at")->nullable();
                    }
                    $table->text("{$period}_rejection_message")->nullable();
                }
                $table->timestamps();
            });
        }
        Schema::create('grade_edit_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subjects_id');
            $table->string('period');
            $table->string('status');
            foreach (['request', 'rejection', 'approval', 'submission'] as $step) {
                $table->dateTime("{$step}_date")->nullable();
            }
            $table->text('rejection_message')->nullable();
            $table->longText('changes')->nullable();
            $table->timestamps();
        });
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable();
            $table->string('action');
            $table->nullableMorphs('subject');
            $table->nullableMorphs('target');
            $table->text('description')->nullable();
            $table->json('properties')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamps();
        });
    }
}
