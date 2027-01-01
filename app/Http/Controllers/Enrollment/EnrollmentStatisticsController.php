<?php

namespace App\Http\Controllers\Enrollment;

use App\Http\Controllers\Controller;
use App\Models\SchoolYear;
use App\Services\EnrollmentSemester;
use App\Services\EnrollmentStatistics;
use App\Services\OwnDepartment;
use Illuminate\Http\Request;
use Inertia\Inertia;

class EnrollmentStatisticsController extends Controller
{
    public function view(EnrollmentSemester $semesters)
    {
        $schoolYear = $semesters->chosen();
        abort_unless($schoolYear !== null, 404); // A new SIS has no semester yet.

        return Inertia::render('Enrollment/EnrollmentStatistics', [
            'schoolYear' => $schoolYear,
            // Left out while it is open: the page's own title names the semester.
            ...($semesters->isClosed($schoolYear) ? ['viewOnly' => true] : []),
        ]);
    }

    public function getEnrollmentStatistics(Request $request, EnrollmentStatistics $statistics, OwnDepartment $ownDepartment)
    {
        return response()->json($statistics->forSemester($this->semester($request), $ownDepartment->departmentIds()));
    }

    /** The names of last semester's students who are not enrolled again. */
    public function getNotBack(Request $request, EnrollmentStatistics $statistics, OwnDepartment $ownDepartment)
    {
        return response()->json($statistics->notBack($this->semester($request), $ownDepartment->departmentIds()));
    }

    private function semester(Request $request): SchoolYear
    {
        $request->validate(['schoolYearId' => ['required', 'integer']]);

        return SchoolYear::findOrFail($request->integer('schoolYearId'));
    }
}
