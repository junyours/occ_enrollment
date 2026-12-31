<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Mail\StudentCredentialsMail;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** A new student's ID number, like 2026-1-12345: the semester they start in, and the next number. */
class NewStudentIdTest extends TestCase
{
    use UsesAppDatabase;

    private const CLOSED = 1;
    private const OPEN_FIRST = 2;
    private const OPEN_SECOND = 3;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->withoutMiddleware([EnsurePasswordChanged::class]);
        DB::connection()->getPdo()->sqliteCreateFunction('MD5', fn ($value) => md5((string) $value), 1);
        Schema::table('school_years', function (Blueprint $table) {
            $table->date('start_date');
            $table->date('end_date');
        });
        Schema::table('user_information', function (Blueprint $table) {
            foreach (['gender', 'birthday', 'contact_number', 'present_address', 'zip_code'] as $column) {
                $table->string($column)->nullable();
            }
        });

        DB::table('semesters')->insert([
            ['id' => 1, 'semester_name' => 'First'],
            ['id' => 2, 'semester_name' => 'Second'],
            ['id' => 3, 'semester_name' => 'Summer'],
        ]);
        $this->semester(self::CLOSED, 2025, 3, '2026-06-01', '2026-06-30');
        $this->semester(self::OPEN_FIRST, 2026, 1, '2026-12-01', '2027-01-15', true);
        $this->semester(self::OPEN_SECOND, 2026, 2, '2026-11-27', '2027-01-31');

        Mail::fake();
        $this->travelTo('2026-12-31 09:00:00');
        $this->account('2026-1-00041');
        $this->actingAs($this->account('registrar', 'registrar'));
    }

    public function test_the_id_follows_the_semester_chosen_in_the_menu(): void
    {
        $this->assertSame('2026-1-00042', $this->addStudent('Ana'));

        $this->choose(self::OPEN_SECOND);
        $this->assertSame('2026-2-00043', $this->addStudent('Ben'));

        // The numbers keep counting through both semesters, so no two students share one.
        $this->choose(self::OPEN_FIRST);
        $this->assertSame('2026-1-00044', $this->addStudent('Carla'));

        // Their email tells them the same ID.
        Mail::assertSent(StudentCredentialsMail::class, fn ($mail) => $mail->student['user_id_no'] === '2026-2-00043');
    }

    public function test_the_form_shows_the_semester_and_saves_that_one(): void
    {
        $this->studentList()
            ->assertJsonPath('props.newStudentSemester.id', self::OPEN_FIRST)
            ->assertJsonPath('props.newStudentSemester.start_year', 2026)
            ->assertJsonPath('props.newStudentSemester.semester_id', 1)
            ->assertJsonPath('props.newStudentSemester.semester_name', 'First');

        // The menu was switched in another tab while the form was open.
        $this->choose(self::OPEN_SECOND);
        $this->assertSame('2026-1-00042', $this->addStudent('Ana', ['school_year_id' => self::OPEN_FIRST]));
        $this->studentList()->assertJsonPath('props.newStudentSemester.id', self::OPEN_SECOND);
    }

    public function test_a_closed_semester_gives_way_to_the_open_one(): void
    {
        $this->choose(self::CLOSED);

        $this->studentList()
            ->assertJsonPath('props.auth.semester.id', self::CLOSED)
            ->assertJsonPath('props.newStudentSemester.id', self::OPEN_FIRST);
        $this->assertSame('2026-1-00042', $this->addStudent('Ana'));
        $this->assertSame('2026-1-00043', $this->addStudent('Ben', ['school_year_id' => self::CLOSED]));

        // First closed while the form was open.
        $this->travelTo('2027-01-16 09:00:00');
        $this->assertSame('2026-2-00044', $this->addStudent('Carla', ['school_year_id' => self::OPEN_FIRST]));
    }

    public function test_no_student_is_added_when_no_enrollment_is_open(): void
    {
        $this->travelTo('2027-02-01 09:00:00');

        $this->studentList()->assertJsonPath('props.newStudentSemester', null);
        $this->post('/student/add', $this->details('Ana'))->assertSessionHasErrors('school_year');
        $this->assertDatabaseMissing('user_information', ['first_name' => 'ANA']);
        Mail::assertNothingSent();
    }

    public function test_only_the_usual_ids_since_last_school_year_count(): void
    {
        // Typed by hand: an old student's number, and one with a digit too many.
        $this->account('2019-1-90000');
        $this->account('2026-1-912345');
        $this->account('FAC-99999', 'faculty');
        $this->assertSame('2026-1-00042', $this->addStudent('Ana'));

        // The ID that sorts last doesn't have the highest number.
        $this->account('2026-2-00050');
        $this->account('2026-1-00060');
        $this->account('2025-2-00070');
        $this->assertSame('2026-1-00071', $this->addStudent('Ben'));
    }

    public function test_an_id_typed_by_hand_is_not_used(): void
    {
        $this->assertSame('2026-1-00042', $this->addStudent('Ana', ['user_id_no' => '2019-1-90000']));
        Mail::assertSent(StudentCredentialsMail::class, fn ($mail) => $mail->student['user_id_no'] === '2026-1-00042');
    }

    /** The first number of a school that starts using the SIS. */
    public function test_the_first_student_of_all_gets_number_one(): void
    {
        DB::table('users')->where('user_role', 'student')->delete();

        $this->assertSame('2026-1-00001', $this->addStudent('Ana'));
    }

    private function semester(int $id, int $startYear, int $semesterId, string $starts, string $ends, bool $current = false): void
    {
        DB::table('school_years')->insert([
            'id' => $id, 'semester_id' => $semesterId, 'start_year' => $startYear, 'end_year' => $startYear + 1,
            'start_date' => $starts, 'end_date' => $ends, 'is_current' => $current,
        ]);
    }

    /** Switches the semester in the menu. */
    private function choose(int $schoolYearId): void
    {
        $this->studentList("?semester={$schoolYearId}")->assertJsonPath('props.auth.semester.id', $schoolYearId);
    }

    /** Opens the Student List the way Inertia does, so no built assets are needed. */
    private function studentList(string $query = ''): TestResponse
    {
        return $this->get("/student-list{$query}", [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        ])->assertOk();
    }

    /** Adds a student and gives their ID number. */
    private function addStudent(string $firstName, array $details = []): string
    {
        $this->post('/student/add', [...$this->details($firstName), ...$details])->assertSessionHasNoErrors()->assertOk();

        return DB::table('users')
            ->join('user_information', 'user_information.user_id', '=', 'users.id')
            ->where('first_name', strtoupper($firstName))
            ->value('user_id_no');
    }

    private function details(string $firstName): array
    {
        return [
            'first_name' => $firstName, 'middle_name' => '', 'last_name' => 'Dela Cruz',
            'gender' => 'Female', 'birthday' => '2008-05-14', 'contact_number' => '09171234567',
            'email_address' => strtolower($firstName) . '@example.test', 'present_address' => 'Opol', 'zip_code' => '9016',
        ];
    }

    private function account(string $idNumber, string $role = 'student'): User
    {
        $id = DB::table('users')->insertGetId(['user_id_no' => $idNumber, 'user_role' => $role, 'password' => 'not-a-real-password']);

        return User::findOrFail($id);
    }
}
