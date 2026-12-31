<?php

namespace App\Http\Controllers\Enrollment;

use App\Http\Controllers\Controller;
use App\Models\Faculty;
use App\Models\SchoolYear;
use App\Services\EnrollmentSemester;
use App\Services\EnrollmentStatistics;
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

    /** Every program for the registrar, and only those of their department for the others. */
    public function getEnrollmentStatistics(Request $request, EnrollmentStatistics $statistics)
    {
        $request->validate(['schoolYearId' => ['required', 'integer']]);

        $departmentIds = $request->user()->user_role === 'registrar'
            ? null
            : Faculty::where('faculty_id', $request->user()->id)->whereNotNull('department_id')->pluck('department_id');

        return response()->json(
            $statistics->forSemester(SchoolYear::findOrFail($request->integer('schoolYearId')), $departmentIds)
        );
    }
}
