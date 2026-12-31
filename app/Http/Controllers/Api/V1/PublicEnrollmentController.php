<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SchoolYear;
use App\Services\EnrollmentSemester;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * GET /api/v1/public/enrollment: the enrollment totals that the school website shows. The guide
 * for whoever makes that website is docs/public-api.md.
 *
 * Anyone can read them, so keep out names, ID numbers and groups of only a few students, such as
 * the ones from one town. Taking a field away breaks the website; adding one doesn't.
 */
class PublicEnrollmentController extends Controller
{
    private const MINUTES = 10;

    public function __construct(private EnrollmentSemester $semesters) {}

    public function __invoke(): JsonResponse
    {
        // However many people open the website, the students are counted once in this time.
        $totals = Cache::remember('enrollment.public', now()->addMinutes(self::MINUTES), fn () => $this->totals());

        return response()->json($totals, options: JSON_UNESCAPED_UNICODE);
    }

    private function totals(): array
    {
        $semester = $this->semester();
        $rows = $semester ? $this->rows($semester) : collect();

        return [
            'semester' => $semester ? $this->name($semester) : null,
            'status' => $semester?->enrollmentStatus() ?? 'closed',
            'starts' => $semester?->start_date,
            'ends' => $semester?->end_date,
            'students' => $rows->sum('students'),
            'departments' => $this->addUp($rows, 'department', fn (object $row) => [
                'code' => $row->department,
                'name' => $row->department_name,
            ])->sortByDesc('students')->values()->all(),
            'programs' => $this->addUp($rows, 'program', fn (object $row) => [
                'code' => $row->program,
                'name' => $this->tidy($row->program_name),
                'major' => $this->tidy($row->major),
                'department' => $row->department,
            ])->sortByDesc('students')->values()->all(),
            'year_levels' => $this->addUp($rows, 'year_level', fn (object $row) => [
                'name' => $row->year_level,
            ])->values()->all(),
            'counted_at' => now()->toIso8601String(),
        ];
    }

    /** The one open for enrollment, or else the current one. */
    private function semester(): ?SchoolYear
    {
        // More than one can be open: the current one goes first.
        $semesters = $this->semesters->all()->sortByDesc('is_current');

        return $semesters->first(fn (SchoolYear $semester) => $semester->enrollmentStatus() === 'open')
            ?? $semesters->first();
    }

    /** "First Semester 2026–2027", and "Summer 2026–2027". */
    private function name(SchoolYear $semester): string
    {
        $term = $semester->Semester?->semester_name;

        return ($term === 'Summer' ? $term : "{$term} Semester")." {$semester->start_year}–{$semester->end_year}";
    }

    /** The students of each program and year level. */
    private function rows(SchoolYear $semester): Collection
    {
        return DB::table('enrolled_students as enrolled')
            ->join('year_section as section', 'section.id', '=', 'enrolled.year_section_id')
            ->join('year_level', 'year_level.id', '=', 'section.year_level_id')
            ->join('course', 'course.id', '=', 'section.course_id')
            ->leftJoin('department', 'department.id', '=', 'course.department_id')
            ->where('section.school_year_id', $semester->id)
            ->groupBy(
                'year_level.id', 'year_level.year_level_name',
                'course.id', 'course.course_name_abbreviation', 'course.course_name', 'course.major',
                'department.department_name_abbreviation', 'department.department_name',
            )
            ->orderBy('year_level.id')
            ->orderBy('course.id')
            ->get([
                'year_level.year_level_name as year_level',
                'course.course_name_abbreviation as program',
                'course.course_name as program_name',
                'course.major',
                'department.department_name_abbreviation as department',
                'department.department_name',
                DB::raw('COUNT(*) as students'),
            ])
            // "BSBA-FM (OS)", off semester, counts with BSBA-FM, as on the public enrollment page.
            ->each(function (object $row) {
                $row->program = preg_replace('/\s*\(OS\)$/', '', (string) $row->program);
                $row->major = preg_replace('/\s*\(OS\)$/', '', (string) $row->major);
            });
    }

    /** @param  callable  $about  what to say about a group, from one of its rows */
    private function addUp(Collection $rows, string $by, callable $about): Collection
    {
        return $rows->whereNotNull($by)->groupBy($by)
            ->map(fn (Collection $group) => $about($group->first()) + ['students' => $group->sum('students')]);
    }

    /** "BACHELOR OF ELEMENTARY EDUCATION", as programs are stored, to "Bachelor of Elementary Education". */
    private function tidy(?string $name): ?string
    {
        if (blank($name)) {
            return null;
        }

        return $name === Str::upper($name)
            ? str_replace([' Of ', ' In ', ' And '], [' of ', ' in ', ' and '], Str::title($name))
            : $name;
    }
}
