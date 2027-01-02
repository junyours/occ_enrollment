<?php

namespace App\Http\Controllers\GenedCoordinator;

use App\Http\Controllers\Controller;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\GenedFaculty;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The GenEd coordinator's own teachers, and moving teachers in from their department and back. */
class FacultyController extends Controller
{
    public function view(): Response
    {
        return Inertia::render('GenedCoordinator/Faculty/Index');
    }

    public function list(SchoolYear $schoolYear, GenedFaculty $faculty): JsonResponse
    {
        return response()->json($faculty->ofSemester($schoolYear));
    }

    public function transfer(Request $request, GenedFaculty $faculty): JsonResponse
    {
        $teachers = $request->validate([
            'teachers' => ['required', 'array'],
            'teachers.*' => ['required', 'integer', 'distinct'],
        ])['teachers'];

        $faculty->transfer($teachers);

        return response()->json(['message' => 'success']);
    }

    public function moveBack(User $teacher, GenedFaculty $faculty): JsonResponse
    {
        $faculty->moveBack($teacher);

        return response()->json(['message' => 'success']);
    }
}
