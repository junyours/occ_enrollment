<?php

namespace App\Http\Controllers\Enrollment;

use App\Http\Controllers\Controller;
use App\Models\SchoolYear;
use App\Services\EnrollmentSemester;
use App\Services\OwnDepartment;
use App\Services\StudentStanding;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Who is regular, who has a failed or dropped subject, and who takes only a part of their section's subjects. */
class RegularStudentsController extends Controller
{
    public function view(EnrollmentSemester $semesters): Response
    {
        $schoolYear = $semesters->chosen();
        abort_unless($schoolYear !== null, 404); // A new SIS has no semester yet.

        return Inertia::render('Enrollment/RegularStudents', [
            'schoolYear' => $schoolYear,
            // Left out while it is open: the page's own title names the semester.
            ...($semesters->isClosed($schoolYear) ? ['viewOnly' => true] : []),
        ]);
    }

    public function students(SchoolYear $schoolYear, StudentStanding $standing, OwnDepartment $ownDepartment): JsonResponse
    {
        return response()->json($standing->ofSemester($schoolYear, $ownDepartment->departmentIds()));
    }
}
