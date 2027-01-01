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
use Tests\TestCase;

class RoomsTest extends TestCase
{
    private const SCHEDULES = ['year_section_subjects', 'subject_secondary_schedule', 'nstp_section_schedules'];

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
    }

    public function test_the_extra_online_rooms_become_one_and_no_class_is_lost(): void
    {
        $this->rooms([1 => 'CL 2', 4 => 'ONLINE', 5 => 'ONLINE 2', 6 => 'Online-3', 7 => 'ONLINE (4)', 8 => 'Online Speech Lab']);
        // One schedule of each kind in every room, and one without a room.
        foreach (self::SCHEDULES as $table) {
            DB::table($table)->insert(array_map(fn ($room) => ['room_id' => $room], [1, 4, 5, 6, 7, 8, null]));
        }

        $this->migrate();

        foreach (self::SCHEDULES as $table) {
            $this->assertSame([1, 4, 4, 4, 4, 8, null], DB::table($table)->orderBy('id')->pluck('room_id')->all(), $table);
        }
        $this->assertEquals([1 => 'CL 2', 4 => 'ONLINE', 8 => 'Online Speech Lab'], DB::table('rooms')->pluck('room_name', 'id')->all());
        $this->assertEquals([4], DB::table('rooms')->where('is_online', true)->pluck('id')->all());
    }

    public function test_the_one_that_stays_is_called_online_and_is_for_every_department(): void
    {
        $this->rooms([1 => 'ONLINE 1', 2 => 'ONLINE 2'], department: 1);

        $this->migrate();

        $this->assertEquals(
            [['id' => 1, 'room_name' => 'ONLINE', 'department_id' => null, 'is_online' => 1]],
            DB::table('rooms')->get(['id', 'room_name', 'department_id', 'is_online'])->map(fn ($room) => (array) $room)->all(),
        );
    }

    public function test_without_online_rooms_nothing_changes(): void
    {
        $this->rooms([1 => 'CL 2', 2 => 'CL 3']);

        $this->migrate();

        $this->assertSame([0, 0], DB::table('rooms')->pluck('is_online')->map(fn ($isOnline) => (int) $isOnline)->all());
    }

    public function test_a_program_head_can_choose_the_departments_rooms_and_the_online_one(): void
    {
        $this->rooms([1 => '205', 2 => '201'], department: 1);
        $this->rooms([3 => '301'], department: 2);
        $this->rooms([4 => 'ONLINE', 5 => 'AVR']);
        $this->migrate();

        $this->actingAs($this->person('program_head'))->postJson(route('get.own.department.rooms'))->assertOk()->assertExactJson([
            ['id' => 2, 'room_name' => '201', 'is_online' => false],
            ['id' => 1, 'room_name' => '205', 'is_online' => false],
            ['id' => 4, 'room_name' => 'ONLINE', 'is_online' => true],
        ]);
    }

    public function test_the_registrar_says_whether_a_new_room_is_online(): void
    {
        $this->migrate();
        $this->actingAs($this->person('registrar'));

        $this->post(route('rooms.add'), ['room_name' => 'Google Meet', 'is_online' => true])->assertSessionHasNoErrors();
        $this->post(route('rooms.add'), ['room_name' => '205', 'is_online' => false])->assertSessionHasNoErrors();
        $this->post(route('rooms.add'), ['room_name' => '206'])->assertSessionHasNoErrors();
        $this->post(route('rooms.add'), ['room_name' => '207', 'is_online' => 'maybe'])->assertSessionHasErrors('is_online');
        $this->post(route('rooms.add'), ['room_name' => 'Google Meet', 'is_online' => false])->assertSessionHasErrors('room_name');

        $rooms = $this->postJson(route('rooms'))->assertOk()->json('rooms');
        $this->assertSame(['Google Meet' => true, '205' => false, '206' => false], array_column($rooms, 'is_online', 'room_name'));
    }

    public function test_only_the_registrar_adds_rooms(): void
    {
        $this->migrate();

        $this->actingAs($this->person('program_head'))->post(route('rooms.add'), ['room_name' => 'ONLINE 4', 'is_online' => true]);

        $this->assertDatabaseCount('rooms', 0);
    }

    private function migrate(): void
    {
        (require database_path('migrations/2027_01_02_100000_add_is_online_to_rooms_table.php'))->up();
    }

    private function rooms(array $names, ?int $department = null): void
    {
        foreach ($names as $id => $name) {
            DB::table('rooms')->insert(['id' => $id, 'room_name' => $name, 'department_id' => $department]);
        }
    }

    /** Someone of department 1. */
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
            $table->string('department_name_abbreviation');
        });
        DB::table('department')->insert([['id' => 1, 'department_name_abbreviation' => 'CIT'], ['id' => 2, 'department_name_abbreviation' => 'CBA']]);
        Schema::create('faculty', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faculty_id')->constrained('users');
            $table->foreignId('department_id')->constrained('department');
        });
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->nullable()->constrained('department')->cascadeOnDelete();
            $table->string('room_name');
            $table->timestamps();
        });
        // As in the real database: deleting a room deletes its classes, and an NSTP schedule keeps its room from being deleted.
        foreach (self::SCHEDULES as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->id();
                $table->foreignId('room_id')->nullable()->constrained('rooms')->onDelete($name === 'nstp_section_schedules' ? 'restrict' : 'cascade');
            });
        }
    }
}
