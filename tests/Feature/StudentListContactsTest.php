<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogNstpDirectorActivity;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** The Student List shows a program head the email and contact number of their own department's students only. */
class StudentListContactsTest extends TestCase
{
    use UsesAppDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->withoutMiddleware([EnsurePasswordChanged::class, HandleInertiaRequests::class, LogNstpDirectorActivity::class]);
        Schema::table('user_information', fn (Blueprint $table) => $table->string('contact_number')->nullable());
        Schema::table('users', fn (Blueprint $table) => $table->string('serial_number')->nullable());

        // Section 1 is department 1's and section 2 is department 2's, this school year. 3 and 4 are theirs from last year.
        DB::table('semesters')->insert([['id' => 1, 'semester_name' => 'First'], ['id' => 2, 'semester_name' => 'Second']]);
        DB::table('school_years')->insert([
            ['id' => 1, 'semester_id' => 1, 'start_year' => 2026, 'end_year' => 2027],
            ['id' => 2, 'semester_id' => 2, 'start_year' => 2025, 'end_year' => 2026],
        ]);
        foreach ([1 => 'BSIT', 2 => 'BSBA'] as $id => $program) {
            DB::table('department')->insert(['id' => $id, 'department_name' => $program, 'department_name_abbreviation' => $program]);
            DB::table('course')->insert(['id' => $id, 'department_id' => $id, 'course_name' => $program, 'course_name_abbreviation' => $program]);
        }
        foreach ([1 => [1, 1], 2 => [2, 1], 3 => [1, 2], 4 => [2, 2]] as $id => [$course, $schoolYear]) {
            DB::table('year_section')->insert(['id' => $id, 'school_year_id' => $schoolYear, 'course_id' => $course, 'year_level_id' => 1, 'section' => 'A']);
        }

        $this->student('own', [3, 1]);
        $this->student('other', [4, 2]);
        // This year's enrollment comes first here: the school year decides, not the order they were added in.
        $this->student('shifted-in', [1, 4]);
        $this->student('shifted-out', [2, 3]);
        $this->student('never-enrolled', []);
    }

    public function test_a_program_head_sees_the_contacts_of_their_own_department_only(): void
    {
        $response = $this->actingAs($this->person('program_head', 1))->list();

        $this->assertContacts($response, ['own', 'shifted-in'], ['other', 'shifted-out', 'never-enrolled']);

        $response = $this->actingAs($this->person('program_head', 2))->list();

        $this->assertContacts($response, ['other', 'shifted-out'], ['own', 'shifted-in', 'never-enrolled']);
    }

    public function test_a_program_head_without_a_department_sees_no_contacts(): void
    {
        $response = $this->actingAs($this->person('program_head', null))->list();

        $this->assertContacts($response, [], ['own', 'other', 'shifted-in', 'shifted-out', 'never-enrolled']);
    }

    public function test_the_registrar_still_sees_every_contact(): void
    {
        $response = $this->actingAs($this->person('registrar', 1))->list();

        $this->assertContacts($response, ['own', 'other', 'shifted-in', 'shifted-out', 'never-enrolled'], []);
    }

    public function test_a_hidden_email_cannot_be_searched_for(): void
    {
        $found = fn (string $search) => collect($this->list($search)->json('props.students.data'))->pluck('user_id_no')->sort()->values()->all();

        $this->actingAs($this->person('program_head', 1));
        $this->assertSame(['id-own'], $found('own.mail@'));
        $this->assertSame([], $found('other.mail@'));
        $this->assertSame(['id-own', 'id-shifted-in'], $found('.mail@example.test'));
        // Names and ID numbers still find everyone.
        $this->assertSame(['id-other'], $found('id-other'));
        $this->assertSame(['id-other'], $found('Last other'));
        // A full name too, in either order.
        $this->assertSame(['id-other'], $found('First Last other'));
        $this->assertSame(['id-other'], $found('Last other, First'));
        $this->assertSame([], $found('Last other Nobody'));

        $this->actingAs($this->person('registrar', 1));
        $this->assertSame(['id-other'], $found('other.mail@'));
    }

    public function test_the_serial_numbering_list_is_not_open_to_program_heads(): void
    {
        $this->actingAs($this->person('program_head', 1));
        $response = $this->postJson('/student-list')->assertNotFound();
        $this->assertStringNotContainsString('.mail@example.test', $response->getContent());

        $this->actingAs($this->person('nstp_director', 1));
        $this->postJson('/student-list')->assertOk()->assertJsonCount(5, 'data')->assertSee('other.mail@example.test');
    }

    private function assertContacts(TestResponse $response, array $shown, array $hidden): void
    {
        $students = collect($response->assertOk()->json('props.students.data'))->keyBy('user_id_no');

        $this->assertCount(count($shown) + count($hidden), $students);
        foreach ($shown as $name) {
            $this->assertSame("{$name}.mail@example.test", $students["id-{$name}"]['email_address'], $name);
            $this->assertSame("0917-{$name}", $students["id-{$name}"]['contact_number'], $name);
            $this->assertArrayNotHasKey('contacts_hidden', $students["id-{$name}"], $name);
        }
        foreach ($hidden as $name) {
            $this->assertSame("Last {$name}", $students["id-{$name}"]['last_name']);
            $this->assertTrue($students["id-{$name}"]['contacts_hidden'], $name);
            // Not anywhere in what is sent, not only left off the page.
            $this->assertStringNotContainsString("\"{$name}.mail@", $response->getContent());
            $this->assertStringNotContainsString("0917-{$name}\"", $response->getContent());
        }
    }

    /** Opens the page the way Inertia does, so no built assets are needed. */
    private function list(string $search = ''): TestResponse
    {
        return $this->get('/student-list?'.http_build_query(array_filter(['search' => $search])), ['X-Inertia' => 'true']);
    }

    private function student(string $name, array $sections): void
    {
        $id = DB::table('users')->insertGetId([
            'user_id_no' => "id-{$name}", 'user_role' => 'student', 'password' => 'not-a-real-password', 'email' => "{$name}.mail@example.test",
        ]);
        DB::table('user_information')->insert([
            'user_id' => $id, 'first_name' => 'First', 'last_name' => "Last {$name}",
            'email_address' => "{$name}.mail@example.test", 'contact_number' => "0917-{$name}",
        ]);
        foreach ($sections as $section) {
            DB::table('enrolled_students')->insert(['student_id' => $id, 'year_section_id' => $section]);
        }
    }

    private function person(string $role, ?int $departmentId): User
    {
        $id = DB::table('users')->insertGetId(['user_id_no' => uniqid($role), 'user_role' => $role, 'password' => 'not-a-real-password']);
        DB::table('faculty')->insert(['faculty_id' => $id, 'department_id' => $departmentId]);

        return User::findOrFail($id);
    }
}
