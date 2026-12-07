<?php

namespace Tests\Unit;

use App\Services\StudentTodo;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The student's To-do on the Classes page. In-memory SQLite only, never the
 * real database.
 */
class StudentTodoTest extends TestCase
{
    private CarbonImmutable $now;

    private int $nextId = 1;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => [
                'driver' => 'sqlite', 'url' => null, 'database' => ':memory:',
                'prefix' => '', 'foreign_key_constraints' => false,
            ],
        ]);
        DB::purge('sqlite');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        $schema = DB::getSchemaBuilder();
        $schema->create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('subject_code');
            $table->string('descriptive_title');
        });
        $schema->create('year_section', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_year_id');
        });
        $schema->create('year_section_subjects', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('year_section_id');
            $table->unsignedBigInteger('subject_id');
        });
        $schema->create('enrolled_students', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('year_section_id');
        });
        $schema->create('student_subjects', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('enrolled_students_id');
            $table->unsignedBigInteger('year_section_subjects_id');
            $table->boolean('dropped')->nullable();
        });
        $schema->create('grading_categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('year_section_subject_id');
            $table->string('name')->default('Quizzes');
            $table->softDeletes();
        });
        $schema->create('assessments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('grading_category_id');
            $table->string('name');
            $table->integer('max_score')->default(10);
            $table->softDeletes();
        });
        $schema->create('class_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('year_section_subject_id');
            $table->unsignedBigInteger('assessment_id');
            $table->string('title')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->boolean('allow_late')->default(true);
            $table->boolean('published')->default(true);
            $table->timestamps();
        });
        $schema->create('class_submissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('assignment_id');
            $table->unsignedBigInteger('student_subject_id');
            $table->timestamp('submitted_at')->nullable();
        });
        $schema->create('assessment_scores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('assessment_id');
            $table->unsignedBigInteger('student_subject_id');
            $table->integer('score')->nullable();
            $table->softDeletes();
        });

        $this->now = CarbonImmutable::parse('2026-12-08 02:00:00', 'UTC');
    }

    /** A class in school year 5 that student 7 takes; returns [class id, student_subjects id]. */
    private function takeClass(string $code, array $studentSubject = [], int $schoolYearId = 5, int $studentId = 7): array
    {
        $section = DB::table('year_section')->insertGetId(['school_year_id' => $schoolYearId]);
        $subject = DB::table('subjects')->insertGetId(['subject_code' => $code, 'descriptive_title' => "$code title"]);
        $class = DB::table('year_section_subjects')->insertGetId(['year_section_id' => $section, 'subject_id' => $subject]);
        $enrollment = DB::table('enrolled_students')->insertGetId(['student_id' => $studentId, 'year_section_id' => $section]);
        $studentSubjectId = DB::table('student_subjects')->insertGetId([
            'enrolled_students_id' => $enrollment,
            'year_section_subjects_id' => $class,
            ...$studentSubject,
        ]);

        return [$class, $studentSubjectId];
    }

    /** Returns [assignment id, assessment id]. */
    private function assign(int $class, string $name, ?string $due, array $assignment = [], array $assessment = [], array $category = []): array
    {
        $categoryId = DB::table('grading_categories')->insertGetId(['year_section_subject_id' => $class, ...$category]);
        $assessmentId = DB::table('assessments')->insertGetId(['grading_category_id' => $categoryId, 'name' => $name, ...$assessment]);
        $id = DB::table('class_assignments')->insertGetId([
            'year_section_subject_id' => $class,
            'assessment_id' => $assessmentId,
            'due_at' => $due,
            'created_at' => '2026-12-01 00:00:0' . $this->nextId++,
            ...$assignment,
        ]);

        return [$id, $assessmentId];
    }

    private function todo(int $studentId = 7, int $schoolYearId = 5): array
    {
        return (new StudentTodo())->forStudent($studentId, $schoolYearId, $this->now);
    }

    private function titles(array $items): array
    {
        return array_column($items, 'title');
    }

    public function test_lists_unfinished_work_missing_first_then_by_deadline(): void
    {
        [$it, $itStudent] = $this->takeClass('IT101');
        [$math] = $this->takeClass('MATH101');

        $this->assign($it, 'Later essay', '2026-12-20 00:00:00');
        $this->assign($math, 'Overdue quiz', '2026-12-01 00:00:00');
        $this->assign($it, 'Reading log', null);
        $this->assign($math, 'Due today', '2026-12-08 08:00:00');

        $items = $this->todo();

        $this->assertSame(['Overdue quiz', 'Due today', 'Later essay', 'Reading log'], $this->titles($items));
        $this->assertSame(['missing', 'upcoming', 'upcoming', 'no_due'], array_column($items, 'status'));
        $this->assertSame('MATH101', $items[0]['class']['code']);
        $this->assertSame(hash('sha256', (string) $math), $items[0]['class']['key']);
        $this->assertSame('2026-12-01T00:00:00+00:00', $items[0]['due_at']);
    }

    public function test_leaves_out_work_turned_in_or_scored(): void
    {
        [$class, $studentSubject] = $this->takeClass('IT101');
        [$turnedIn] = $this->assign($class, 'Turned in', '2026-12-10 00:00:00');
        [, $paperAssessment] = $this->assign($class, 'Scored on paper', '2026-12-10 00:00:00');
        [$draft] = $this->assign($class, 'Draft only', '2026-12-10 00:00:00');
        [, $blankScore] = $this->assign($class, 'Score left blank', '2026-12-10 00:00:00');

        DB::table('class_submissions')->insert(['assignment_id' => $turnedIn, 'student_subject_id' => $studentSubject, 'submitted_at' => '2026-12-05 00:00:00']);
        DB::table('class_submissions')->insert(['assignment_id' => $draft, 'student_subject_id' => $studentSubject, 'submitted_at' => null]);
        DB::table('assessment_scores')->insert(['assessment_id' => $paperAssessment, 'student_subject_id' => $studentSubject, 'score' => 8]);
        DB::table('assessment_scores')->insert(['assessment_id' => $blankScore, 'student_subject_id' => $studentSubject, 'score' => null]);

        $items = $this->todo();

        $this->assertSame(['Draft only', 'Score left blank'], $this->titles($items));
        $this->assertTrue($items[0]['started']);
        $this->assertFalse($items[1]['started']);
    }

    public function test_leaves_out_unpublished_deleted_and_dropped_work(): void
    {
        [$class] = $this->takeClass('IT101');
        [$dropped] = $this->takeClass('IT102', ['dropped' => 1]);
        [$otherYear] = $this->takeClass('IT103', [], 4);
        [$someoneElse] = $this->takeClass('IT104', [], 5, 8);

        $this->assign($class, 'Unpublished', null, ['published' => false]);
        $this->assign($class, 'Deleted assessment', null, [], ['deleted_at' => '2026-12-02 00:00:00']);
        $this->assign($class, 'Deleted category', null, [], [], ['deleted_at' => '2026-12-02 00:00:00']);
        $this->assign($dropped, 'Dropped class', null);
        $this->assign($otherYear, 'Last year', null);
        $this->assign($someoneElse, 'Not mine', null);
        $this->assign($class, 'Shown', null);

        $this->assertSame(['Shown'], $this->titles($this->todo()));
    }

    public function test_closed_work_shows_for_a_week_after_its_deadline(): void
    {
        [$class] = $this->takeClass('IT101');
        $this->assign($class, 'Closed yesterday', '2026-12-07 00:00:00', ['allow_late' => false]);
        $this->assign($class, 'Closed long ago', '2026-11-20 00:00:00', ['allow_late' => false]);
        $this->assign($class, 'Late accepted long ago', '2026-11-20 00:00:00');

        $items = $this->todo();

        $this->assertSame(['Late accepted long ago', 'Closed yesterday'], $this->titles($items));
        $this->assertSame(['missing', 'closed'], array_column($items, 'status'));
    }

    public function test_uses_the_assessment_name_when_the_assignment_has_no_title(): void
    {
        [$class] = $this->takeClass('IT101');
        $this->assign($class, 'Quiz 1', null);
        $this->assign($class, 'Quiz 2', null, ['title' => 'Chapter 2 quiz']);

        $this->assertSame(['Chapter 2 quiz', 'Quiz 1'], $this->titles($this->todo()));
    }
}
