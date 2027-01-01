<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogNstpDirectorActivity;
use App\Models\User;
use App\Services\EnrollmentCheck;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery\MockInterface;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** An enrolled student's subjects: the history of who changed them, and what a removal would delete. */
class SubjectChangesTest extends TestCase
{
    use UsesAppDatabase;

    private User $maria;

    private User $juan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->withoutMiddleware([EnsurePasswordChanged::class, HandleInertiaRequests::class, LogNstpDirectorActivity::class]);
        $this->mock(EnrollmentCheck::class, fn (MockInterface $mock) => $mock->shouldReceive(['duplicates' => [], 'filledUp' => null]));
        $this->addMissingTables();

        DB::table('semesters')->insert(['id' => 1, 'semester_name' => 'First']);
        DB::table('school_years')->insert(['id' => 1, 'semester_id' => 1, 'start_year' => 2026, 'end_year' => 2027]);
        DB::table('course')->insert(['id' => 1, 'department_id' => 1, 'course_name' => 'Information Technology', 'course_name_abbreviation' => 'BSIT']);
        foreach ([1 => ['IT 201', 'Data Structures'], 2 => ['IT 202', 'Web Development'], 3 => ['GE 1', 'Ethics']] as $id => [$code, $title]) {
            DB::table('subjects')->insert(['id' => $id, 'subject_code' => $code, 'descriptive_title' => $title]);
        }
        // Section A has all three subjects (classes 1 to 3). Section B has only IT 201 (class 4).
        foreach ([1 => 'A', 2 => 'B'] as $id => $section) {
            DB::table('year_section')->insert(['id' => $id, 'school_year_id' => 1, 'course_id' => 1, 'year_level_id' => 2, 'section' => $section]);
        }
        foreach ([1 => [1, 1], 2 => [1, 2], 3 => [1, 3], 4 => [2, 1]] as $id => [$section, $subject]) {
            DB::table('year_section_subjects')->insert(['id' => $id, 'year_section_id' => $section, 'subject_id' => $subject, 'day' => 'TBA', 'start_time' => 'TBA', 'end_time' => 'TBA']);
        }

        $this->juan = $this->person('student', 'Juan', '2026-1-12345');
        $this->maria = $this->person('registrar', 'Maria', 'FAC-12345');
        DB::table('enrolled_students')->insert(['id' => 1, 'student_id' => $this->juan->id, 'year_section_id' => 1]);
        // Juan takes IT 201 (with grades) and IT 202.
        DB::table('student_subjects')->insert([
            ['id' => 1, 'enrolled_students_id' => 1, 'year_section_subjects_id' => 1, 'midterm_grade' => 1.5, 'final_grade' => 1.8],
            ['id' => 2, 'enrolled_students_id' => 1, 'year_section_subjects_id' => 2, 'midterm_grade' => null, 'final_grade' => null],
        ]);
        $this->actingAs($this->maria);
    }

    public function test_one_save_is_one_entry_with_the_lost_grades(): void
    {
        $this->save([3], [1])->assertOk();

        $history = $this->history();
        $this->assertCount(1, $history);
        $this->assertSame(['Maria T. Santos', 'registrar', 'edited'], [$history[0]['user_name'], $history[0]['user_role'], $history[0]['type']]);
        $this->assertNotNull($history[0]['created_at']);
        $this->assertEquals([
            'added' => [['code' => 'GE 1', 'title' => 'Ethics', 'section' => 'BSIT-2A']],
            'removed' => [['code' => 'IT 201', 'title' => 'Data Structures', 'section' => 'BSIT-2A', 'midterm' => 1.5, 'final' => 1.8]],
        ], $history[0]['details']);
        $this->assertSame([2, 3], $this->classes());
    }

    public function test_the_newest_change_comes_first_and_the_name_stays_as_it_was(): void
    {
        $this->save([3], [])->assertOk();
        DB::table('user_information')->where('user_id', $this->maria->id)->update(['last_name' => 'Reyes']);
        $this->save([], [2])->assertOk();

        $this->assertSame(['Maria T. Reyes', 'Maria T. Santos'], array_column($this->history(), 'user_name'));
    }

    public function test_nothing_is_recorded_when_nothing_changed(): void
    {
        $this->save([], [])->assertOk();
        // Not this student's subject.
        $this->save([], [999])->assertOk();

        $this->assertSame([], $this->history());
    }

    public function test_a_change_that_cannot_be_recorded_is_not_saved(): void
    {
        Schema::drop('student_subject_changes');

        $this->save([3], [1])->assertStatus(500);

        $this->assertSame([1, 2], $this->classes());
    }

    public function test_the_window_says_what_would_be_deleted(): void
    {
        DB::table('exam_scores')->insert([['student_subject_id' => 1], ['student_subject_id' => 1]]);
        DB::table('assessment_scores')->insert(['student_subject_id' => 1]);
        DB::table('student_answers')->insert(['student_subject_id' => 1]);
        DB::table('attendance_records')->insert(['attendance_session_id' => 1, 'student_subject_id' => 2]);

        $removals = $this->postJson('/enrollment/subject-removals', ['studentId' => '2026-1-12345', 'schoolYearId' => 1, 'studentSubjectIds' => [1, 2, 999]])->assertOk()->json();

        $this->assertEquals([
            ['id' => 1, 'code' => 'IT 201', 'title' => 'Data Structures', 'section' => 'BSIT-2A', 'midterm' => 1.5, 'final' => 1.8, 'scores' => 3, 'evaluated' => true, 'blocked' => null],
            ['id' => 2, 'code' => 'IT 202', 'title' => 'Web Development', 'section' => 'BSIT-2A', 'midterm' => null, 'final' => null, 'scores' => 0, 'evaluated' => false, 'blocked' => 'The student already has attendance records in this class.'],
        ], $removals);
    }

    public function test_a_subject_with_records_is_refused_with_the_reason(): void
    {
        DB::table('attendance_records')->insert(['attendance_session_id' => 1, 'student_subject_id' => 1]);
        DB::table('class_submissions')->insert(['student_subject_id' => 1]);
        $reason = "IT 201 can't be removed. The student already has attendance records and classwork in this class.";

        $this->save([3], [1])->assertStatus(422)->assertJsonPath('message', $reason);
        $this->deleteJson('/api/enrollment/delete/subject/1')->assertStatus(422)->assertJsonPath('message', $reason);
        $this->postJson('/enrollment/move-student/1/2')->assertStatus(422)->assertJsonPath('message', $reason);
        $this->delete('/enrollment/unenroll/1')->assertRedirect()->assertSessionHasErrors(['subjects' => $reason]);

        $this->assertSame([1, 2], $this->classes());
        $this->assertSame([], $this->history());
    }

    public function test_moving_to_another_section_is_in_the_history(): void
    {
        $this->postJson('/enrollment/move-student/1/2')->assertOk();

        $change = $this->history()[0];
        $this->assertSame('moved', $change['type']);
        $this->assertEquals([
            'from' => 'BSIT-2A', 'to' => 'BSIT-2B', 'moved' => 1,
            'removed' => [['code' => 'IT 202', 'title' => 'Web Development', 'section' => 'BSIT-2A', 'midterm' => null, 'final' => null]],
        ], $change['details']);
        // IT 201 kept its grades in the new section.
        $this->assertDatabaseHas('student_subjects', ['year_section_subjects_id' => 4, 'midterm_grade' => 1.5]);
    }

    public function test_the_history_stays_after_unenrolling_and_shows_again_when_enrolled_again(): void
    {
        $this->delete('/enrollment/unenroll/1')->assertRedirect();
        $this->postJson('/enrollment/subject-history', ['studentId' => '2026-1-12345', 'schoolYearId' => 1])->assertNotFound();

        DB::table('enrolled_students')->insert(['id' => 2, 'student_id' => $this->juan->id, 'year_section_id' => 2]);

        $change = $this->history()[0];
        $this->assertSame(['unenrolled', 'BSIT-2A'], [$change['type'], $change['details']['from']]);
        $this->assertSame(['IT 201', 'IT 202'], array_column($change['details']['removed'], 'code'));
    }

    public function test_a_super_admin_signed_in_as_someone_is_named(): void
    {
        $admin = $this->person('super_admin', 'Ana', 'FAC-54321');

        $this->withSession(['impersonator_id' => $admin->id])->save([3], [])->assertOk();

        $change = $this->history()[0];
        $this->assertSame(['Ana T. Santos', 'super_admin', 'Maria T. Santos'], [$change['user_name'], $change['user_role'], $change['details']['signed_in_as']]);
    }

    private function save(array $add, array $remove)
    {
        return $this->postJson('/enrollment/save-staged-subjects', [
            'studentId' => '2026-1-12345', 'schoolYearId' => 1,
            'addedSubjects' => array_map(fn ($id) => ['classId' => $id], $add),
            'removedSubjects' => array_map(fn ($id) => ['studentSubjectId' => $id], $remove),
        ]);
    }

    public function test_the_page_says_which_subjects_are_with_another_section(): void
    {
        DB::table('year_section_subjects')->where('id', 4)->update(['class_code' => 'BSIT-2B']);
        DB::table('student_subjects')->where('id', 1)->update(['year_section_subjects_id' => 4]);

        $subjects = collect($this->postJson('/api/enrollment/get-student-subjects', ['studentId' => '2026-1-12345', 'schoolYearId' => 1])->assertOk()->json())->keyBy('id');

        $this->assertSame([2 => true, 4 => false], $subjects->map(fn ($subject) => $subject['is_own_section'])->sortKeys()->all());
        $this->assertSame('BSIT-2B', $subjects[4]['class_code']);
    }

    private function history(): array
    {
        return $this->postJson('/enrollment/subject-history', ['studentId' => '2026-1-12345', 'schoolYearId' => 1])->assertOk()->json();
    }

    /** The classes Juan has now. */
    private function classes(): array
    {
        return DB::table('student_subjects')->where('enrolled_students_id', 1)->orderBy('year_section_subjects_id')->pluck('year_section_subjects_id')->all();
    }

    private function person(string $role, string $firstName, string $idNo): User
    {
        $id = DB::table('users')->insertGetId(['user_id_no' => $idNo, 'user_role' => $role, 'password' => 'x']);
        DB::table('user_information')->insert(['user_id' => $id, 'first_name' => $firstName, 'middle_name' => 'Tan', 'last_name' => 'Santos']);

        return User::findOrFail($id);
    }

    private function addMissingTables(): void
    {
        Schema::table('year_section_subjects', fn (Blueprint $table) => $table->string('class_code')->nullable());
        Schema::table('student_subjects', function (Blueprint $table) {
            $table->float('midterm_grade')->nullable();
            $table->float('final_grade')->nullable();
            $table->decimal('final_rating', 3, 1)->nullable();
            $table->string('remarks')->nullable();
        });
        Schema::create('grade_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subjects_id');
            foreach (['midterm_deployed_at', 'final_deployed_at', 'midterm_status', 'final_status'] as $column) {
                $table->string($column)->nullable();
            }
            $table->boolean('is_deployed')->default(false);
        });
        foreach (['class_submissions', 'exam_scores', 'assessment_scores', 'student_answers'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->foreignId('student_subject_id');
            });
        }
        (require database_path('migrations/2026_12_30_100000_create_student_subject_changes_table.php'))->up();
    }
}
