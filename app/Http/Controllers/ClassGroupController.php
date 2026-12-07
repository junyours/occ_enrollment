<?php

namespace App\Http\Controllers;

use App\Support\ClassGroups;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Saved student groups (App\Support\ClassGroups). The class's instructor
 * makes and edits them; a student sees only their own group, in sets the
 * instructor shows to students.
 */
class ClassGroupController extends Controller
{
    /** The roster that can be grouped, and the saved sets. */
    public function index(Request $request, int $classId): JsonResponse
    {
        $this->ownedClass($request, $classId);

        return response()->json([
            'students' => ClassGroups::roster($classId),
            'sets' => ClassGroups::sets($classId),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, int $classId): JsonResponse
    {
        $this->ownedClass($request, $classId);

        return response()->json([
            'set' => ClassGroups::save($classId, null, $this->validated($request), (int) $request->user()->id),
        ], 201);
    }

    public function update(Request $request, int $classId, int $setId): JsonResponse
    {
        $this->ownedClass($request, $classId);

        return response()->json([
            'set' => ClassGroups::save($classId, $setId, $this->validated($request), (int) $request->user()->id),
        ]);
    }

    public function destroy(Request $request, int $classId, int $setId): JsonResponse
    {
        $this->ownedClass($request, $classId);
        ClassGroups::delete($classId, $setId);

        return response()->json(['deleted' => true]);
    }

    public function restore(Request $request, int $classId, int $setId): JsonResponse
    {
        $this->ownedClass($request, $classId);

        return response()->json(['set' => ClassGroups::restore($classId, $setId)]);
    }

    /** The signed-in student's own groups in one class. */
    public function mine(Request $request, int $classId): JsonResponse
    {
        return response()->json([
            'sets' => ClassGroups::forStudent($classId, $this->enrollment($request, $classId)),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'visible_to_students' => ['sometimes', 'boolean'],
            'groups' => ['present', 'array', 'max:' . ClassGroups::MAX_GROUPS],
            'groups.*.name' => ['nullable', 'string', 'max:100'],
            'groups.*.members' => ['present', 'array'],
            'groups.*.members.*' => ['integer', 'min:1'],
        ]);
    }

    private function ownedClass(Request $request, int $classId): object
    {
        abort_unless($request->user(), 401, 'Unauthenticated.');
        $class = DB::table('year_section_subjects')->where('id', $classId)->first();
        abort_unless($class, 404, 'Class not found.');
        abort_unless(
            (string) $class->faculty_id === (string) $request->user()->id,
            403,
            'You are not assigned to this class.'
        );

        return $class;
    }

    /** The student's place in this class, by the same rules as attendance. */
    private function enrollment(Request $request, int $classId): int
    {
        $rows = DB::table('student_subjects as ss')
            ->join('enrolled_students as es', 'es.id', '=', 'ss.enrolled_students_id')
            ->where('ss.year_section_subjects_id', $classId)
            ->where(fn($query) => $query->whereNull('ss.dropped')->orWhere('ss.dropped', 0))
            ->where('es.student_id', $request->user()->id)
            ->pluck('ss.id');

        abort_if($rows->isEmpty(), 403, 'You are not enrolled in this class.');
        abort_unless($rows->count() === 1, 409, 'Duplicate class enrollment needs to be corrected.');

        return (int) $rows->first();
    }
}
