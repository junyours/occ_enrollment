<?php

namespace App\Http\Controllers\Enrollment;

use App\Http\Controllers\Controller;
use App\Models\SchoolYear;
use App\Services\EnrollmentSemester;
use App\Services\OwnDepartment;
use App\Services\SubjectsToRetake;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The subjects that students need to take again, and whether the semester has a class for them. */
class SubjectsToRetakeController extends Controller
{
    public function view(EnrollmentSemester $semesters): Response
    {
        $schoolYear = $semesters->chosen();
        abort_unless($schoolYear !== null, 404); // A new SIS has no semester yet.

        return Inertia::render('Enrollment/SubjectsToRetake', [
            'schoolYear' => $schoolYear,
            // Left out while it is open: the page's own title names the semester.
            ...($semesters->isClosed($schoolYear) ? ['viewOnly' => true] : []),
        ]);
    }

    public function subjects(SchoolYear $schoolYear, SubjectsToRetake $subjects, OwnDepartment $ownDepartment): JsonResponse
    {
        return response()->json($subjects->forSemester($schoolYear, $ownDepartment->departmentIds()));
    }
}
