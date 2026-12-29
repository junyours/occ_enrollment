<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** The form where students add their address, parents and other details. */
class StudentInformationFormTest extends TestCase
{
    use UsesAppDatabase;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->withoutMiddleware([EnsurePasswordChanged::class, HandleInertiaRequests::class]);
        Schema::drop('user_information');
        foreach ([
            '2024_09_02_162216_create_user_information_table', '2025_11_19_140612_create_user_present_address_table',
            '2025_11_19_140641_create_user_parents_table', '2025_11_19_142306_add_other_informations_user',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        $id = DB::table('users')->insertGetId(['user_id_no' => '2023-00123', 'user_role' => 'student', 'password' => 'x', 'password_change' => true, 'active' => true]);
        DB::table('user_information')->insert(['user_id' => $id, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'gender' => 'Male']);
        $this->student = User::findOrFail($id);
    }

    public function test_none_is_saved_as_no_suffix(): void
    {
        $this->submit(['suffix' => 'None', 'fatherSuffix' => 'None', 'motherSuffix' => 'None']);

        $this->assertSame([null, null, null], $this->suffixes());
        // The rest of the form is still saved.
        $this->assertDatabaseHas('user_information', ['user_id' => $this->student->id, 'civil_status' => 'Single', 'present_address' => 'Purok 1, Poblacion, Opol, Misamis Oriental']);
        $this->assertDatabaseHas('user_parents', ['user_id' => $this->student->id, 'father_first_name' => 'Pedro', 'mother_first_name' => 'Maria']);
    }

    public function test_a_real_suffix_is_kept_and_an_empty_one_stays_empty(): void
    {
        $this->submit(['suffix' => 'Jr', 'fatherSuffix' => 'Sr', 'motherSuffix' => '']);

        $this->assertSame(['Jr', 'Sr', null], $this->suffixes());
    }

    private function submit(array $suffixes): void
    {
        $this->actingAs($this->student)->post('/update-additional-info', $suffixes + [
            'street' => 'Purok 1', 'barangay' => 'Poblacion', 'barangayCode' => '1', 'city' => 'Opol', 'cityCode' => '1',
            'province' => 'Misamis Oriental', 'provinceCode' => '1', 'region' => 'Region X', 'regionCode' => '1', 'zipCode' => '9016',
            'nationality' => 'Filipino', 'civilStatus' => 'Single', 'birthday' => '2005-01-02',
            'fatherFirstName' => 'Pedro', 'fatherLastName' => 'Dela Cruz', 'motherFirstName' => 'Maria', 'motherLastName' => 'Santos',
        ])->assertSuccessful();
    }

    /** @return array{?string, ?string, ?string}  the student's, the father's and the mother's */
    private function suffixes(): array
    {
        $parents = DB::table('user_parents')->where('user_id', $this->student->id)->first();

        return [DB::table('user_information')->where('user_id', $this->student->id)->value('suffix'), $parents->father_suffix, $parents->mother_suffix];
    }
}
