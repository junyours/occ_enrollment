<?php

namespace Tests\Unit;

use App\Support\ClassGroups;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Saved student groups. In-memory SQLite only, never the real database.
 * Class 10 has Ana, Ben, Cara and Dan (Dan dropped); class 20 has Eve.
 */
class ClassGroupsTest extends TestCase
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
        $schema->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('user_id_no');
        });
        $schema->create('user_information', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('first_name');
            $table->string('middle_name')->nullable();
            $table->string('last_name');
            $table->string('gender')->nullable();
        });
        $schema->create('enrolled_students', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
        });
        $schema->create('student_subjects', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('year_section_subjects_id');
            $table->unsignedBigInteger('enrolled_students_id');
            $table->boolean('dropped')->nullable()->default(0);
        });

        // The real migration, so its columns and unique key are what's tested.
        (require base_path('database/migrations/2026_12_08_120000_create_class_groups.php'))->up();

        $students = [
            // id, class, last, first, gender, dropped
            [1, 10, 'Abad', 'Ana', 'Female', 0],
            [2, 10, 'Bautista', 'Ben', 'Male', null],
            [3, 10, 'Cruz', 'Cara', 'Female', 0],
            [4, 10, 'Diaz', 'Dan', 'Male', 1],
            [5, 20, 'Estrada', 'Eve', 'Female', 0],
        ];
        foreach ($students as [$id, $class, $last, $first, $gender, $dropped]) {
            DB::table('users')->insert(['id' => $id, 'user_id_no' => "S-$id"]);
            DB::table('user_information')->insert([
                'user_id' => $id, 'first_name' => $first, 'last_name' => $last, 'gender' => $gender,
            ]);
            DB::table('enrolled_students')->insert(['id' => $id, 'student_id' => $id]);
            DB::table('student_subjects')->insert([
                'id' => $id, 'year_section_subjects_id' => $class,
                'enrolled_students_id' => $id, 'dropped' => $dropped,
            ]);
        }
    }

    private function split(array ...$members): array
    {
        return array_map(fn($ids, $index) => ['name' => 'Group ' . ($index + 1), 'members' => $ids],
            $members, array_keys($members));
    }

    public function test_the_roster_leaves_out_dropped_students_and_other_classes(): void
    {
        $roster = ClassGroups::roster(10);

        $this->assertSame([1, 2, 3], $roster->pluck('student_subject_id')->all());
        $this->assertSame('Ana', $roster->first()->first_name);
        $this->assertSame('S-1', $roster->first()->user_id_no);
    }

    public function test_a_set_saves_with_its_groups_hidden_by_default(): void
    {
        $set = ClassGroups::save(10, null, [
            'name' => '  Lab groups ',
            'groups' => [['name' => 'Team A', 'members' => [1, 3]], ['name' => '', 'members' => [2]]],
        ], 99);

        $this->assertSame('Lab groups', $set->name);
        $this->assertFalse($set->visible_to_students);
        $this->assertSame(['Team A', 'Group 2'], array_column($set->groups, 'name'));
        $this->assertSame([[1, 3], [2]], array_column($set->groups, 'members'));
        $this->assertSame(1, ClassGroups::sets(10)->count());
        $this->assertSame(0, ClassGroups::sets(20)->count());
    }

    public function test_students_outside_the_class_or_dropped_are_refused(): void
    {
        foreach ([5, 4, 999] as $id) {
            try {
                ClassGroups::save(10, null, ['name' => 'X', 'groups' => $this->split([1, $id])], 99);
                $this->fail("Student $id should be refused.");
            } catch (ValidationException $error) {
                $this->assertStringContainsString('isn’t in this class', $error->getMessage());
            }
        }

        $this->assertSame(0, DB::table('class_group_sets')->count(), 'Nothing is saved when refused.');
    }

    public function test_a_student_can_be_in_only_one_group_per_set(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('more than one group');

        ClassGroups::save(10, null, ['name' => 'X', 'groups' => $this->split([1, 2], [2, 3])], 99);
    }

    public function test_but_can_be_in_a_group_of_each_set(): void
    {
        ClassGroups::save(10, null, ['name' => 'Lab', 'groups' => $this->split([1, 2], [3])], 99);
        ClassGroups::save(10, null, ['name' => 'Reporting', 'groups' => $this->split([1, 3], [2])], 99);

        $this->assertSame(2, ClassGroups::sets(10)->count());
    }

    public function test_editing_moves_students_and_keeps_a_dropped_students_place(): void
    {
        // Dan is in Group 1 before dropping.
        DB::table('student_subjects')->where('id', 4)->update(['dropped' => 0]);
        $set = ClassGroups::save(10, null, ['name' => 'Lab', 'groups' => $this->split([1, 4], [2, 3])], 99);
        DB::table('student_subjects')->where('id', 4)->update(['dropped' => 1]);

        $this->assertSame([[1], [2, 3]], array_column(ClassGroups::sets(10)->first()->groups, 'members'), 'Dropped students are hidden.');

        $set = ClassGroups::save(10, $set->id, [
            'name' => 'Lab', 'visible_to_students' => true, 'groups' => $this->split([1, 3], [2]),
        ], 99);

        $this->assertTrue($set->visible_to_students);
        $this->assertSame([[1, 3], [2]], array_column($set->groups, 'members'));

        // Undoing the drop brings Dan back in the first group.
        DB::table('student_subjects')->where('id', 4)->update(['dropped' => 0]);
        $members = array_column(ClassGroups::sets(10)->first()->groups, 'members');
        sort($members[0]);
        $this->assertSame([[1, 3, 4], [2]], $members);
    }

    public function test_deleted_sets_are_hidden_and_can_be_restored(): void
    {
        $set = ClassGroups::save(10, null, ['name' => 'Lab', 'groups' => $this->split([1])], 99);

        ClassGroups::delete(10, $set->id);
        $this->assertSame(0, ClassGroups::sets(10)->count());

        $this->assertSame('Lab', ClassGroups::restore(10, $set->id)->name);
        $this->assertSame(1, ClassGroups::sets(10)->count());
    }

    public function test_another_classs_set_cannot_be_changed(): void
    {
        $set = ClassGroups::save(20, null, ['name' => 'Other', 'groups' => $this->split([5])], 99);

        $this->expectException(HttpException::class);
        ClassGroups::save(10, $set->id, ['name' => 'Mine now', 'groups' => []], 99);
    }

    public function test_a_student_sees_only_their_own_group_in_shown_sets(): void
    {
        ClassGroups::save(10, null, [
            'name' => 'Lab', 'visible_to_students' => true, 'groups' => $this->split([3, 1], [2]),
        ], 99);
        ClassGroups::save(10, null, ['name' => 'Draft', 'groups' => $this->split([1, 2, 3])], 99);
        ClassGroups::save(10, null, [
            'name' => 'Reporting', 'visible_to_students' => true, 'groups' => $this->split([2, 3]),
        ], 99);

        $sets = ClassGroups::forStudent(10, 1);

        $this->assertSame(['Reporting', 'Lab'], $sets->pluck('name')->all(), 'Hidden sets are left out.');
        $this->assertNull($sets[0]['group'], 'Ana is in no group in Reporting.');
        $this->assertSame('Group 1', $sets[1]['group']['name']);
        $this->assertSame(['Ana', 'Cara'], array_column($sets[1]['group']['members'], 'first_name'));
        $this->assertSame([true, false], array_column($sets[1]['group']['members'], 'is_me'));
        $this->assertArrayNotHasKey('user_id_no', $sets[1]['group']['members'][0], 'No ID numbers for classmates.');
    }
}

