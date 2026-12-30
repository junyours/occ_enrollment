<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** The Enrollment Record and the Promotional Report go by program, year level, then last name. */
class ReportOrderTest extends TestCase
{
    use UsesAppDatabase;

    private const ORDER = ['Cruz', 'Reyes', 'Abad', 'Santos', 'Bautista', 'Dizon', 'Aquino'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->withoutMiddleware([EnsurePasswordChanged::class, HandleInertiaRequests::class]);
        Schema::table('course', fn (Blueprint $table) => $table->string('major')->nullable());
        Schema::table('user_information', fn (Blueprint $table) => $table->string('gender')->nullable());
        Schema::table('subjects', fn (Blueprint $table) => $table->integer('credit_units')->default(3));
        Schema::table('enrolled_students', fn (Blueprint $table) => $table->date('date_enrolled')->nullable());
        Schema::table('student_subjects', function (Blueprint $table) {
            $table->decimal('midterm_grade', 3, 1)->nullable();
            $table->decimal('final_grade', 3, 1)->nullable();
            $table->decimal('final_rating', 3, 1)->nullable();
        });
        Schema::create('year_level', function (Blueprint $table) {
            $table->id();
            $table->string('year_level_name');
        });

        DB::table('semesters')->insert(['id' => 1, 'semester_name' => 'First']);
        foreach ([1 => 2026, 2 => 2025] as $id => $year) {
            DB::table('school_years')->insert(['id' => $id, 'semester_id' => 1, 'start_year' => $year, 'end_year' => $year + 1]);
        }
        DB::table('year_level')->insert([['id' => 1, 'year_level_name' => 'First Year'], ['id' => 2, 'year_level_name' => 'Second Year']]);
        DB::table('subjects')->insert(['id' => 1, 'subject_code' => 'GE 1', 'descriptive_title' => 'Understanding the Self']);

        // Added out of order: the programs' names decide, not their ids. The two Education programs differ by major.
        foreach ([1 => ['Information Technology', null], 2 => ['Business Administration', null], 3 => ['Education', 'Science'], 4 => ['Education', 'English']] as $id => [$name, $major]) {
            DB::table('course')->insert(['id' => $id, 'course_name' => $name, 'course_name_abbreviation' => "P{$id}", 'major' => $major]);
        }

        // Section B's student comes before section A's in the same year: sections don't split the year level.
        foreach ([
            ['Aquino', 1, 1, 'A'], ['Santos', 2, 2, 'A'], ['Dizon', 3, 1, 'A'], ['Reyes', 2, 1, 'A'],
            ['Bautista', 4, 2, 'A'], ['Abad', 2, 2, 'B'], ['Cruz', 2, 1, 'B'],
        ] as $day => [$lastName, $course, $level, $section]) {
            $this->enroll($lastName, $course, $level, $section, 1, '2026-08-0'.($day + 1));
        }
        $this->enroll('Lastyear', 2, 1, 'A', 2, '2025-08-01');

        $this->actingAs(User::findOrFail(DB::table('users')->insertGetId([
            'user_id_no' => 'FAC-12345', 'password' => 'x', 'user_role' => 'registrar', 'password_change' => true,
        ])));
    }

    #[DataProvider('pages')]
    public function test_the_pages_go_by_program_year_level_and_last_name(string $method, string $url): void
    {
        $response = $this->json($method, $url)->assertOk();

        $this->assertSame(self::ORDER, array_column($response->json('data'), 'last_name'));
    }

    public static function pages(): array
    {
        return ['enrollment record' => ['GET', '/enrollment-record/1'], 'promotional report' => ['POST', '/promotional-report/1']];
    }

    #[DataProvider('downloads')]
    public function test_the_excel_files_go_by_program_year_level_and_last_name(string $url): void
    {
        $file = $this->get($url)->assertOk()->baseResponse->getFile()->getPathname();
        $rows = IOFactory::load($file)->getActiveSheet()->rangeToArray('A13:F20', null, true, false);
        @unlink($file);

        $this->assertSame([...self::ORDER, null], array_column($rows, 5));
        $this->assertEquals([1, 2, 3, 4, 5, 6, 7, null], array_column($rows, 0));
        $this->assertSame([
            'Business Administration', 'Business Administration', 'Business Administration', 'Business Administration',
            'Education', 'Education', 'Information Technology', null,
        ], array_column($rows, 1));
    }

    public static function downloads(): array
    {
        return ['enrollment record' => ['/download/enrollment-record/1'], 'promotional report' => ['/download/promotional-report/1']];
    }

    private function enroll(string $lastName, int $course, int $level, string $section, int $schoolYear, string $date): void
    {
        $student = DB::table('users')->insertGetId(['user_id_no' => "id-{$lastName}", 'password' => 'x']);
        DB::table('user_information')->insert(['user_id' => $student, 'first_name' => 'Juan', 'last_name' => $lastName, 'gender' => 'Male']);

        $of = ['school_year_id' => $schoolYear, 'course_id' => $course, 'year_level_id' => $level, 'section' => $section];
        $yearSection = DB::table('year_section')->where($of)->value('id') ?? DB::table('year_section')->insertGetId($of);
        $class = DB::table('year_section_subjects')->insertGetId(['year_section_id' => $yearSection, 'subject_id' => 1, 'day' => 'Monday', 'start_time' => '07:30', 'end_time' => '09:00']);
        $enrolled = DB::table('enrolled_students')->insertGetId(['student_id' => $student, 'year_section_id' => $yearSection, 'date_enrolled' => $date]);
        DB::table('student_subjects')->insert(['enrolled_students_id' => $enrolled, 'year_section_subjects_id' => $class]);
    }
}
