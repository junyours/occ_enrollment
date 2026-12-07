<?php

namespace Tests\Unit;

use App\Support\AssessmentNames;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Default assessment names ("Quiz 1") and the rename of old number-only
 * ones. In-memory SQLite only, never the real database.
 */
class AssessmentNamesTest extends TestCase
{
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
        $schema->create('grading_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        $schema->create('assessments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('grading_category_id');
            $table->string('name');
            $table->softDeletes();
        });

        DB::table('grading_categories')->insert([
            ['id' => 1, 'name' => 'Quiz'],
            ['id' => 2, 'name' => 'Oral'],
            ['id' => 3, 'name' => 'Assignment'],
        ]);
    }

    public function test_names_are_the_category_and_a_number(): void
    {
        $this->assertSame('Quiz 1', AssessmentNames::numbered('Quiz', 1));
        $this->assertSame('Oral 3', AssessmentNames::numbered(' Oral ', 3));
        $this->assertSame('2', AssessmentNames::numbered('', 2));
    }

    public function test_next_follows_the_highest_default_number(): void
    {
        $this->assertSame('Quiz 1', AssessmentNames::next('Quiz', []));
        $this->assertSame('Quiz 4', AssessmentNames::next('Quiz', ['1', '2', '3']));
        $this->assertSame('Quiz 6', AssessmentNames::next('Quiz', ['Quiz 1', 'quiz 5', '2']));
        // A name the teacher typed doesn't count toward the number.
        $this->assertSame('Quiz 2', AssessmentNames::next('Quiz', ['Quiz 1', 'Lab 9', 'Quiz 10 retake']));
        $this->assertSame('C++ 3', AssessmentNames::next('C++', ['C++ 2']));
    }

    public function test_next_for_a_category_skips_deleted_assessments(): void
    {
        DB::table('assessments')->insert([
            ['grading_category_id' => 1, 'name' => 'Quiz 1', 'deleted_at' => null],
            ['grading_category_id' => 1, 'name' => 'Quiz 2', 'deleted_at' => null],
            ['grading_category_id' => 1, 'name' => 'Quiz 3', 'deleted_at' => now()],
            ['grading_category_id' => 2, 'name' => 'Oral 7', 'deleted_at' => null],
        ]);

        $this->assertSame('Quiz 3', AssessmentNames::nextFor(1, 'Quiz'));
        $this->assertSame('Oral 8', AssessmentNames::nextFor(2, 'Oral'));
        $this->assertSame('Assignment 1', AssessmentNames::nextFor(3, 'Assignment'));
    }

    public function test_a_new_class_starts_with_named_assessments(): void
    {
        $schema = DB::getSchemaBuilder();
        $schema->drop('grading_categories');
        $schema->drop('assessments');
        $schema->create('grading_categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('year_section_subject_id');
            $table->string('period');
            $table->string('name');
            $table->unsignedInteger('weight');
            $table->unsignedInteger('sort_order');
            $table->timestamps();
            $table->softDeletes();
        });
        $schema->create('assessments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('grading_category_id');
            $table->string('name');
            $table->unsignedInteger('max_score');
            $table->unsignedInteger('sort_order');
            $table->timestamps();
            $table->softDeletes();
        });
        $schema->create('exams', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('year_section_subject_id');
            $table->string('period');
            $table->string('name');
            $table->unsignedInteger('max_score');
            $table->timestamps();
        });

        (new \ReflectionMethod(\App\Http\Controllers\InstructorClasses\ClassController::class, 'createInitialGrading'))
            ->invoke(app(\App\Http\Controllers\InstructorClasses\ClassController::class), 40);

        $names = DB::table('assessments as a')
            ->join('grading_categories as gc', 'gc.id', '=', 'a.grading_category_id')
            ->where('gc.period', 'midterm')
            ->orderBy('gc.sort_order')->orderBy('a.sort_order')
            ->pluck('a.name')->all();

        $this->assertSame([
            'Quiz 1', 'Quiz 2', 'Quiz 3',
            'Assignment 1', 'Assignment 2', 'Assignment 3',
            'Oral 1', 'Oral 2', 'Oral 3',
        ], $names);
        $this->assertSame(18, DB::table('assessments')->count(), 'Midterm and Final each get nine.');
    }
}
