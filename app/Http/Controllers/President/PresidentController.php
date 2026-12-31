<?php

namespace App\Http\Controllers\President;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\EnrolledStudent;
use App\Models\StudentType;
use App\Models\YearLevel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class PresidentController extends Controller
{
    /** The page finds the semesters itself and starts on the current one. */
    public function OngoingEnrollment()
    {
        return Inertia::render('President/EnrollmentDashboard');
    }

    public function enrollmentData(Request $request)
    {
        $schoolYearId = $request->schoolYearId;

        $departmentCounts = Department::select('department.*')
            ->selectSub(function ($query) use ($schoolYearId) {
                $query->from('enrolled_students')
                    ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
                    ->join('course', 'course.id', '=', 'year_section.course_id')
                    ->whereColumn('course.department_id', 'department.id')
                    ->where('year_section.school_year_id', $schoolYearId)
                    ->selectRaw('COUNT(*)');
            }, 'totalEnrolled')
            ->get();

        $totalAllDepartments = EnrolledStudent::join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->where('year_section.school_year_id', $schoolYearId)
            ->count();

        $yearLevelCounts = YearLevel::leftJoin('year_section', function ($join) use ($schoolYearId) {
            $join->on('year_section.year_level_id', '=', 'year_level.id')
                ->where('year_section.school_year_id', $schoolYearId);
        })
            ->leftJoin('enrolled_students', 'enrolled_students.year_section_id', '=', 'year_section.id')
            ->select(
                'year_level.id',
                'year_level.year_level_name',
                DB::raw('COUNT(enrolled_students.id) as total')
            )
            ->groupBy('year_level.id', 'year_level.year_level_name')
            ->orderBy('year_level.id')
            ->get();

        $genderCounts = EnrolledStudent::join('users', 'users.id', '=', 'enrolled_students.student_id')
            ->join('user_information', 'user_information.user_id', '=', 'users.id')
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->where('year_section.school_year_id', $schoolYearId)
            ->select('user_information.gender', DB::raw('count(*) as total'))
            ->groupBy('user_information.gender')
            ->get();

        $studentTypeCounts = StudentType::select(
            'student_type.id',
            'student_type.student_type_name',
            DB::raw("
            COUNT(
                CASE
                    WHEN year_section.school_year_id = $schoolYearId THEN 1
                    ELSE NULL
                END
            ) as total
        ")
        )
            ->leftJoin('enrolled_students', 'enrolled_students.student_type_id', '=', 'student_type.id')
            ->leftJoin('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->groupBy('student_type.id', 'student_type.student_type_name')
            ->get();

        $enrollmentsPerDate = EnrolledStudent::select('enrolled_students.date_enrolled', DB::raw('COUNT(*) as total'))
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->where('year_section.school_year_id', $schoolYearId)
            ->groupBy('enrolled_students.date_enrolled')
            ->orderBy('enrolled_students.date_enrolled', 'asc')
            ->get();

        $peakDays = DB::table('enrolled_students')
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->selectRaw('
            WEEKDAY(date_enrolled) as weekday,
            COUNT(*) as total,
            COUNT(DISTINCT DATE(date_enrolled)) as day_count,
            ROUND(COUNT(*) / COUNT(DISTINCT DATE(date_enrolled)), 2) as avg_per_day
        ')
            ->where('year_section.school_year_id', $schoolYearId)
            ->groupBy(DB::raw('WEEKDAY(date_enrolled)'))
            ->orderBy(DB::raw('WEEKDAY(date_enrolled)'))
            ->get()
            ->map(function ($item) {
                $dayNames = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                $item->day = $dayNames[$item->weekday];
                return $item;
            });

        return response()->json([
            'departmenCounts' => $departmentCounts,
            'totalEnrolled' => $totalAllDepartments,
            'yearLevelCounts' => $yearLevelCounts,
            'genderCounts' => $genderCounts,
            'studentTypeCounts' => $studentTypeCounts,
            'enrollmentsPerDate' => $enrollmentsPerDate,
            'peakDays' => $peakDays,
        ], 200);
    }
}
