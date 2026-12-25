<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** Student Grades shows whose grades they are: their name and ID number, and nothing else about them. */
class StudentGradesPrivateDetailsTest extends TestCase
{
    use UsesAppDatabase;

    private const PRIVATE = [
        'gender' => 'Private Gender',
        'birthday' => '2004-01-02',
        'contact_number' => '09170000001',
        'email_address' => 'private.student@example.test',
        'present_address' => 'Private Street',
        'zip_code' => '9016-private',
    ];

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->withoutMiddleware([EnsurePasswordChanged::class, HandleInertiaRequests::class]);
        $this->addMissingTables();

        // Never enrolled here, so no department has them: only their old grades are in the system.
        $this->student = $this->person('student', 'Juan', 'Dela', 'Cruz', self::PRIVATE);
        DB::table('student_grades')->insert([
            'id_no' => $this->student->user_id_no, 'school_year' => '2022-2023', 'semester' => 'first', 'program' => 'BSBA',
            'subject_code' => 'GE 1', 'subject' => 'Ethics', 'grade' => '1.5', 'units' => 3,
        ]);
    }

    public function test_program_heads_and_evaluators_get_only_the_name_and_id_number(): void
    {
        foreach (['program_head', 'evaluator'] as $role) {
            $response = $this->actingAs($this->person($role))->postJson("/api/student-info/{$this->student->user_id_no}");

            $response->assertOk()->assertExactJson($this->nameAndId());
        }
    }

    public function test_they_still_find_the_grades_of_any_student(): void
    {
        foreach (['program_head', 'evaluator', 'registrar'] as $role) {
            $response = $this->actingAs($this->person($role))
                ->postJson('/student-grades/search', ['id_no' => $this->student->user_id_no]);

            $response->assertOk()
                ->assertJsonCount(1, 'records')
                ->assertJsonPath('records.0.subjects.0.descriptive_title', 'Ethics')
                ->assertJsonPath('records.0.subjects.0.grade', '1.5');
            foreach (self::PRIVATE as $value) {
                $response->assertDontSee($value, false);
            }
        }
    }

    public function test_the_registrar_still_gets_the_details_they_edit(): void
    {
        $this->actingAs($this->person('registrar'))
            ->postJson("/api/student-info/{$this->student->user_id_no}")
            ->assertOk()
            ->assertExactJson([...$this->nameAndId(), ...self::PRIVATE]);
    }

    private function nameAndId(): array
    {
        return [
            'id' => $this->student->id, 'user_id' => $this->student->id, 'user_id_no' => $this->student->user_id_no,
            'first_name' => 'Juan', 'middle_name' => 'Dela', 'last_name' => 'Cruz',
        ];
    }

    private function person(string $role, string $first = 'Some', ?string $middle = null, string $last = 'One', array $details = []): User
    {
        $id = DB::table('users')->insertGetId(['user_id_no' => uniqid($role), 'user_role' => $role, 'password' => 'not-a-real-password']);
        DB::table('user_information')->insert(['user_id' => $id, 'first_name' => $first, 'middle_name' => $middle, 'last_name' => $last, ...$details]);

        return User::findOrFail($id);
    }

    private function addMissingTables(): void
    {
        Schema::table('user_information', function (Blueprint $table) {
            foreach (['gender', 'birthday', 'contact_number', 'present_address', 'zip_code', 'civil_status'] as $column) {
                $table->string($column)->nullable();
            }
        });
        Schema::create('user_parents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
        });
        Schema::create('student_grades', function (Blueprint $table) {
            $table->id();
            foreach (['id_no', 'school_year', 'semester', 'program', 'major', 'subject_code', 'subject', 'grade'] as $column) {
                $table->string($column)->nullable();
            }
            $table->integer('units')->nullable();
        });
        (require database_path('migrations/2026_07_01_232629_create_academic_records_table.php'))->up();
        (require database_path('migrations/2026_07_01_232715_create_academic_record_subjects_table.php'))->up();
    }
}
