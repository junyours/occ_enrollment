<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GradeReleaseNotices;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/**
 * Verifying, rejecting and deploying grades, and undoing each. A page opened
 * earlier still shows the old buttons, so each works only from its own status.
 */
class GradeReviewTest extends TestCase
{
    use UsesAppDatabase;

    private const STATUSES = ['draft', 'submitted', 'verified', 'rejected', 'deployed'];

    /** What the database holds before a button is pressed. */
    private const TIMES = ['submitted_at' => '2026-10-20 09:00:00', 'verified_at' => '2026-10-21 09:00:00', 'deployed_at' => '2026-10-22 09:00:00'];

    private int $notices = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->createGradeTables();
        $this->travelTo(now('Asia/Manila')->setDate(2026, 10, 26)->setTime(8, 0));
        $this->mock(GradeReleaseNotices::class)->shouldReceive('send')->andReturnUsing(fn () => ++$this->notices);

        DB::table('student_subjects')->insert(['enrolled_students_id' => 1, 'year_section_subjects_id' => 1, 'midterm_grade' => 1.5, 'final_grade' => 2.5, 'final_rating' => 2.0]);
        DB::table('nstp_components')->insert(['id' => 1, 'component_name' => 'cwts']);
        DB::table('nstp_sections')->insert(['id' => 1, 'nstp_component_id' => 1, 'school_year_id' => 1, 'section' => 'B']);
        foreach (['program_head', 'registrar', 'nstp_director'] as $role) {
            $id = DB::table('users')->insertGetId(['user_id_no' => $role, 'password' => 'x', 'user_role' => $role, 'password_change' => true, 'first_login_at' => now(), 'active' => true]);
            DB::table('user_information')->insert(['user_id' => $id, 'first_name' => 'Rosa', 'last_name' => 'Santos']);
        }
    }

    /** @param  array<string, string>  $refusals  what's said from each other status; {p} is the period, {P} with a capital */
    #[DataProvider('buttons')]
    public function test_a_button_works_only_from_its_own_status(string $role, string $route, string $from, string $to, array $refusals, ?string $logged = null): void
    {
        foreach (['midterm', 'final'] as $period) {
            foreach (self::STATUSES as $status) {
                $before = $this->start($role, $period, $status);
                $logs = DB::table('activity_logs')->count();

                $message = $this->press($role, $route, $period);
                $after = $this->row($role);
                $case = "{$route}, {$period}, from {$status}";

                if ($status === $from) {
                    $this->assertNull($message, $case);
                    $this->assertSame($to, $after["{$period}_status"], $case);
                    $this->assertSame($logs + ($logged ? 1 : 0), DB::table('activity_logs')->count(), $case);
                    if ($logged) {
                        $this->assertSame(str_replace('{p}', $period, $logged), DB::table('activity_logs')->orderByDesc('id')->value('description'));
                    }
                } else {
                    $this->assertSame(str_replace(['{P}', '{p}'], [ucfirst($period), $period], $refusals[$status]), $message, $case);
                    $this->assertSame($before, $after, $case);
                    $this->assertSame($logs, DB::table('activity_logs')->count(), $case);
                }
                // The other period stays as it was.
                $other = $period === 'midterm' ? 'final' : 'midterm';
                $this->assertSame('draft', $after["{$other}_status"], $case);
            }
        }
    }

    public static function buttons(): array
    {
        $draft = 'The instructor took the {p} grades back, so they’re a draft again.';
        $says = [
            'draft' => $draft,
            'submitted' => '{P} grades are waiting to be verified.',
            'verified' => '{P} grades are already verified.',
            'rejected' => '{P} grades are already rejected.',
            'deployed' => '{P} grades are already deployed.',
        ];

        return [
            'verify' => ['program_head', 'verify.grades.{p}', 'submitted', 'verified', $says],
            'unverify' => ['program_head', 'grade-verification.unverify-{p}', 'verified', 'submitted', $says],
            'reject' => ['program_head', 'reject.grades-{p}', 'submitted', 'rejected', $says],
            'unreject' => ['program_head', 'unreject.grades-{p}', 'rejected', 'submitted', $says],
            'deploy' => ['registrar', 'deploy.{p}-grades', 'verified', 'deployed', $says],
            'undeploy' => ['registrar', 'undeploy.{p}-grades', 'deployed', 'verified', ['verified' => '{P} grades aren’t deployed.'] + $says],
            'NSTP verify' => ['nstp_director', 'nstp.verify-grades', 'submitted', 'verified', $says, 'Santos, Rosa verified {p} grades for NSTP CWTS-B'],
            'NSTP unverify' => ['nstp_director', 'nstp.unverify-grades', 'verified', 'submitted', $says, 'Santos, Rosa unverified {p} grades for NSTP CWTS-B'],
            'NSTP reject' => ['nstp_director', 'nstp.reject-grades', 'submitted', 'rejected', $says, 'Santos, Rosa rejected {p} grades for NSTP CWTS-B with message "Check Pedro."'],
            'NSTP unreject' => ['nstp_director', 'nstp.unreject-grades', 'rejected', 'submitted', $says, 'Santos, Rosa unrejected {p} grades for NSTP CWTS-B'],
        ];
    }

    public function test_each_button_saves_its_own_details(): void
    {
        $after = function (string $route, string $status): array {
            $role = str_starts_with($route, 'nstp') ? 'nstp_director' : (str_contains($route, 'deploy') ? 'registrar' : 'program_head');
            $this->start($role, 'midterm', $status);
            $this->assertNull($this->press($role, $route, 'midterm'));
            $row = $this->row($role);

            return [$row['midterm_submitted_at'], $row['midterm_verified_at'], $row['midterm_deployed_at'], $row['midterm_rejection_message']];
        };
        [$submitted, $verified, $deployed] = array_values(self::TIMES);
        $now = '2026-10-26 08:00:00';

        $this->assertSame([$submitted, $now, null, null], $after('verify.grades.{p}', 'submitted'));
        $this->assertSame([$submitted, null, null, 'Check Pedro.'], $after('reject.grades-{p}', 'submitted'));
        $this->assertSame([$submitted, null, null, null], $after('unreject.grades-{p}', 'rejected'));
        $this->assertSame([$submitted, $verified, $now, null], $after('deploy.{p}-grades', 'verified'));
        $this->assertSame([$submitted, $verified, null, null], $after('undeploy.{p}-grades', 'deployed'));
        $this->assertSame([$submitted, $now, null, null], $after('nstp.verify-grades', 'submitted'));
        $this->assertSame([$submitted, null, null, null], $after('nstp.unverify-grades', 'verified'));
        $this->assertSame([$submitted, null, null, 'Check Pedro.'], $after('nstp.reject-grades', 'submitted'));
    }

    public function test_students_are_told_and_ratings_change_only_when_grades_really_go_out_or_come_back(): void
    {
        $rating = fn () => DB::table('student_subjects')->value('final_rating');

        // Not verified any more: nothing goes out.
        $this->start('registrar', 'final', 'submitted');
        DB::table('student_subjects')->update(['final_rating' => null]);
        $this->press('registrar', 'deploy.{p}-grades', 'final');
        $this->assertSame([0, null], [$this->notices, $rating()]);

        $this->start('registrar', 'final', 'verified');
        $this->press('registrar', 'deploy.{p}-grades', 'final');
        $this->assertSame([1, 2.0], [$this->notices, (float) $rating()]);
        // Pressed again from another tab.
        $this->press('registrar', 'deploy.{p}-grades', 'final');
        $this->assertSame([1, 2.0], [$this->notices, (float) $rating()]);

        $this->press('registrar', 'undeploy.{p}-grades', 'final');
        $this->assertNull($rating());
    }

    /** Puts the class's period at this status, with the other one a draft. */
    private function start(string $role, string $period, string $status): array
    {
        $reached = ['draft' => 0, 'submitted' => 1, 'rejected' => 1, 'verified' => 2, 'deployed' => 3][$status];
        [$table, $class] = $this->table($role);
        DB::table($table)->delete();
        DB::table($table)->insert([
            $class => 1,
            "{$period}_status" => $status,
            "{$period}_submitted_at" => $reached >= 1 ? self::TIMES['submitted_at'] : null,
            "{$period}_verified_at" => $reached >= 2 ? self::TIMES['verified_at'] : null,
            "{$period}_deployed_at" => $reached >= 3 ? self::TIMES['deployed_at'] : null,
            "{$period}_rejection_message" => $status === 'rejected' ? 'Sent back.' : null,
        ]);

        return $this->row($role);
    }

    /** Presses it as that person; answers with the message shown, or null when it worked. */
    private function press(string $role, string $route, string $period): ?string
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs(User::where('user_role', $role)->firstOrFail());
        $data = ['message' => 'Check Pedro.'];

        if ($role === 'nstp_director') {
            $answer = $this->postJson(route($route, ['period' => $period, 'sectionId' => 1]), $data);
            $message = json_decode($answer->getContent(), true)['message'] ?? null;
            $answer->assertStatus($message === null ? 200 : 409);

            return $message;
        }

        $this->post(route(str_replace('{p}', $period, $route), 1), $data);

        return session()->pull('errors')?->first('grades');
    }

    private function row(string $role): array
    {
        $row = (array) DB::table($this->table($role)[0])->first();
        unset($row['updated_at']);

        return $row;
    }

    private function table(string $role): array
    {
        return $role === 'nstp_director' ? ['nstp_grade_submissions', 'nstp_section_id'] : ['grade_submissions', 'year_section_subjects_id'];
    }

    private function createGradeTables(): void
    {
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
