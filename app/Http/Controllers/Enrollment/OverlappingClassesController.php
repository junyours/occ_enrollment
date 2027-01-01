<?php

namespace App\Http\Controllers\Enrollment;

use App\Http\Controllers\Controller;
use App\Models\SchoolYear;
use App\Services\EnrollmentSemester;
use App\Services\OverlappingClasses;
use App\Services\OwnDepartment;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class OverlappingClassesController extends Controller
{
    public function view(EnrollmentSemester $semesters): Response
    {
        $schoolYear = $semesters->chosen();
        abort_unless($schoolYear !== null, 404); // A new SIS has no semester yet.

        return Inertia::render('Enrollment/OverlappingClasses', [
            'schoolYear' => $schoolYear,
            // Left out while it is open: the page's own title names the semester.
            ...($semesters->isClosed($schoolYear) ? ['viewOnly' => true] : []),
        ]);
    }

    public function students(SchoolYear $schoolYear, OverlappingClasses $classes, OwnDepartment $ownDepartment): JsonResponse
    {
        return response()->json($classes->ofSemester($schoolYear, $ownDepartment->departmentIds()));
    }
}
