<?php

namespace App\Http\Controllers\Enrollment;

use App\Http\Controllers\Controller;
use App\Services\OwnDepartment;
use App\Services\SubjectChanges;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** On an enrolled student's subjects page: the History button, and what a removal would delete. */
class SubjectChangeController extends Controller
{
    public function __construct(private SubjectChanges $changes, private OwnDepartment $ownDepartment)
    {
    }

    public function history(Request $request): JsonResponse
    {
        $enrollment = $this->enrollment($request);

        return response()->json($this->changes->history($enrollment->student_id, $enrollment->school_year_id));
    }

    public function removals(Request $request): JsonResponse
    {
        $enrollment = $this->enrollment($request);
        $ids = $request->validate(['studentSubjectIds' => 'required|array', 'studentSubjectIds.*' => 'integer'])['studentSubjectIds'];

        return response()->json($this->changes->removals($enrollment->id, $ids));
    }

    private function enrollment(Request $request): object
    {
        $request->validate(['studentId' => 'required|string', 'schoolYearId' => 'required|integer']);

        $enrollment = DB::table('enrolled_students')
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->join('users', 'users.id', '=', 'enrolled_students.student_id')
            ->where('users.user_id_no', $request->studentId)
            ->where('year_section.school_year_id', $request->schoolYearId)
            ->first(['enrolled_students.id', 'enrolled_students.student_id', 'year_section.school_year_id']);

        abort_unless($enrollment, 404, 'The student is not enrolled in this school year.');
        $this->ownDepartment->guardEnrollment($enrollment->id);

        return $enrollment;
    }
}
