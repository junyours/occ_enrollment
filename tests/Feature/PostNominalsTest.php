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

/** The letters after a name ("LPT, MIT"). In-memory SQLite only, never the real database. */
class PostNominalsTest extends TestCase
{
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
            'session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array', 'hashing.bcrypt.rounds' => 4,
        ]);
        DB::purge('sqlite');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->withoutMiddleware([
            DatabaseBasedMaintenance::class, EnsurePasswordChanged::class,
            HandleInertiaRequests::class, LogAuthenticatedUserActivity::class,
        ]);

        $this->createTables();
    }

    public function test_letters_in_a_last_name_move_to_their_own_field_and_back(): void
    {
        $before = [
            'DELA CRUZ, LPT, MIT' => ['DELA CRUZ', 'LPT, MIT'],
            'SANTOS, DM-HRM, CPA' => ['SANTOS', 'DM-HRM, CPA'],
            'Reyes , Ph. D.' => ['Reyes', 'Ph. D.'],
            'Torres, Jr., MAEd' => ['Torres, Jr.', 'MAEd'],
            // A part of the name, someone's first name, and a name without letters.
            'Garcia, Jr.' => ['Garcia, Jr.', null],
            'Ramos, Juan' => ['Ramos, Juan', null],
            'Cruz' => ['Cruz', null],
        ];
        $ids = array_map(fn (string $last) => $this->person('faculty', $last)->id, array_keys($before));
        $student = $this->person('student', 'Mendoza, MIT')->id;

        $this->migration()->up();

        foreach (array_values($before) as $index => [$last, $letters]) {
            $this->assertDatabaseHas('user_information', ['user_id' => $ids[$index], 'last_name' => $last, 'post_nominals' => $letters]);
        }
        $this->assertDatabaseHas('user_information', ['user_id' => $student, 'last_name' => 'Mendoza, MIT', 'post_nominals' => null]);

        $this->migration()->down();

        $this->assertFalse(Schema::hasColumn('user_information', 'post_nominals'));
        $this->assertSame(
            ['DELA CRUZ, LPT, MIT', 'SANTOS, DM-HRM, CPA', 'Reyes, Ph. D.', 'Torres, Jr., MAEd', 'Garcia, Jr.', 'Ramos, Juan', 'Cruz', 'Mendoza, MIT'],
            DB::table('user_information')->orderBy('id')->pluck('last_name')->all(),
        );
    }

    public function test_the_nstp_office_saves_them_for_its_teachers(): void
    {
        $this->migration()->up();
        $this->actingAs($this->person('nstp_director', 'Director'));
        $form = [
            'first_name' => 'Juan', 'middle_name' => '', 'last_name' => 'Dela Cruz', 'post_nominals' => ' LPT,MIT ', 'gender' => 'Male',
            'birthday' => '1990-01-01', 'contact_number' => '09123456789', 'email_address' => 'juan@example.test', 'address_mode' => 'structured',
            'street' => '', 'zip_code' => '9016',
        ];
        foreach (['region', 'province', 'city', 'barangay'] as $field) {
            $form += [$field => 'Opol', "{$field}_code" => '10'];
        }

        $this->postJson('/nstp-director/create-nstp-faculty', $form)->assertCreated()->assertJsonPath('faculty.post_nominals', 'LPT, MIT');
        $teacher = User::where('email', 'juan@example.test')->sole();
        $this->getJson("/nstp-director/faculty/{$teacher->id}")->assertOk()->assertJsonPath('faculty.last_name', 'Dela Cruz')->assertJsonPath('faculty.post_nominals', 'LPT, MIT');

        $this->postJson('/nstp-director/update-nstp-faculty', ['id' => $teacher->id, 'post_nominals' => '', 'address_mode' => 'keep'] + $form)
            ->assertOk()->assertJsonPath('faculty.post_nominals', null);
    }

    public function test_the_nstp_grade_sheet_has_the_letters_of_the_director(): void
    {
        $this->person('nstp_director', 'Santos, MAEd');
        $this->migration()->up();

        $this->actingAs($this->person('nstp_faculty', 'Cruz'))->postJson('/nstp-director-name')
            ->assertOk()->assertJson(['last_name' => 'Santos', 'post_nominals' => 'MAEd']);
    }

    private function migration(): object
    {
        return require database_path('migrations/2027_01_02_300000_add_post_nominals_to_user_information_table.php');
    }

    private function person(string $role, string $lastName): User
    {
        $person = User::forceCreate(['user_id_no' => uniqid('T-'), 'user_role' => $role, 'password' => 'not-a-real-password', 'active' => true]);
        DB::table('user_information')->insert(['user_id' => $person->id, 'first_name' => 'Ana', 'last_name' => $lastName]);

        return $person;
    }

    private function createTables(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('user_id_no')->unique();
            $table->string('user_role');
            $table->string('email')->nullable();
            $table->string('password');
            $table->boolean('password_change')->default(true);
            $table->boolean('active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('user_information', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            foreach (['first_name', 'last_name', 'middle_name', 'suffix', 'gender', 'birthday', 'contact_number', 'email_address', 'present_address', 'zip_code'] as $column) {
                $table->string($column)->nullable();
            }
            $table->timestamps();
        });
        Schema::create('user_present_address', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            foreach (['street', 'zip_code', 'region', 'region_code', 'province', 'province_code', 'city', 'city_code', 'barangay', 'barangay_code'] as $column) {
                $table->string($column)->nullable();
            }
            $table->timestamps();
        });
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            foreach (['subject_type', 'subject_id', 'description', 'properties', 'ip_address', 'user_agent'] as $column) {
                $table->text($column)->nullable();
            }
            $table->timestamps();
        });
    }
}
