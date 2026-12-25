<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\FindsAppClass;
use App\Http\Controllers\Controller;
use App\Http\Controllers\GradeController as WebGradeController;
use App\Http\Controllers\InstructorClasses\ClassController as WebClassController;
use App\Models\GradeEditRequest;
use App\Services\ClassGrades;
use App\Services\OAuth\ClassDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A teacher's grades for one class, regular or NSTP, in the SIS mobile app
 * (/api/v1/classes/{classId}/grades…): the grade sheet, entering grades,
 * submitting a period and taking it back, and asking to change released ones.
 * A student's own grades are in GradeController.
 *
 * Every answer is the whole sheet as it is now. Every change carries
 * `actor_id`, the account it was made under: grades waiting on a phone never
 * go out under someone else's sign-in.
 */
class ClassGradesController extends Controller
{
    use FindsAppClass;

    public function __construct(private ClassGrades $grades, private ClassDirectory $directory) {}

    /** GET …/grades */
    public function show(Request $request, string $classId): JsonResponse
    {
        return $this->sheet($request, ...$this->gradedClass($request, $classId));
    }

    /** PUT …/grades/{period}: some students' grades. `conflicts` lists those changed elsewhere, left as they were. */
    public function save(Request $request, string $classId, string $period): JsonResponse
    {
        [$kind, $id] = $this->gradedClass($request, $classId);
        $data = $request->validate([
            'actor_id' => $this->actor($request),
            'grades' => ['required', 'array', 'min:1', 'max:200'],
            'grades.*.student_subject_id' => ['required', 'integer', 'distinct'],
            'grades.*.grade' => ['present', 'nullable', 'numeric', self::validGrade(...)],
            'grades.*.was' => ['present', 'nullable', 'numeric'],
        ]);
        $conflicts = $this->grades->save($kind, $id, $request->user(), $period, $data['grades'], $request);

        return $this->sheet($request, $kind, $id, ['conflicts' => $conflicts]);
    }

    /** POST …/grades/{period}/submit */
    public function submit(Request $request, string $classId, string $period): JsonResponse
    {
        [$kind, $id] = $this->gradedClass($request, $classId);
        $request->validate(['actor_id' => $this->actor($request)]);
        $this->grades->submit($kind, $id, $request->user(), $period);

        return $this->sheet($request, $kind, $id);
    }

    /** POST …/grades/{period}/unsubmit */
    public function unsubmit(Request $request, string $classId, string $period): JsonResponse
    {
        [$kind, $id] = $this->gradedClass($request, $classId);
        $request->validate(['actor_id' => $this->actor($request)]);
        $this->grades->unsubmit($kind, $id, $request->user(), $period);

        return $this->sheet($request, $kind, $id);
    }

    /** POST …/grades/{period}/change-requests: asks the registrar to let released grades be changed. */
    public function requestChange(Request $request, WebClassController $web, string $classId, string $period): JsonResponse
    {
        [$kind, $id] = $this->correctedClass($request, $classId);
        $request->validate(['actor_id' => $this->actor($request)]);
        $period === 'midterm' ? $web->requestEditMidtermSubmission($id) : $web->requestEditFinalSubmission($id);

        return $this->sheet($request, $kind, $id);
    }

    /** DELETE …/grades/{period}/change-requests/{requestId}: takes back one the registrar hasn't answered. */
    public function cancelRequest(Request $request, WebClassController $web, string $classId, string $period, int $requestId): JsonResponse
    {
        [$kind, $id] = $this->correctedClass($request, $classId, $requestId);
        $request->validate(['actor_id' => $this->actor($request)]);
        $period === 'midterm' ? $web->cancelRequestEditMidtermSubmission($requestId) : $web->cancelRequestEditFinalSubmission($requestId);

        return $this->sheet($request, $kind, $id);
    }

    /** POST …/grades/{period}/change-requests/{requestId}/changes: the new grades, once the registrar approved it. Done once. */
    public function applyChanges(Request $request, WebGradeController $web, string $classId, string $period, int $requestId): JsonResponse
    {
        [$kind, $id] = $this->correctedClass($request, $classId, $requestId);
        $data = $request->validate([
            'actor_id' => $this->actor($request),
            'grades' => ['required', 'array', 'min:1', 'max:200'],
            'grades.*.student_subject_id' => ['required', 'integer', 'distinct'],
            'grades.*.grade' => ['required', 'numeric', self::validGrade(...)],
        ]);
        $request->replace([
            'editRequestId' => $requestId,
            'changes' => array_map(fn (array $grade) => ['id' => $grade['student_subject_id'], 'newGrade' => $grade['grade']], $data['grades']),
        ]);
        $web->submitEditRequestChanges($request);

        return $this->sheet($request, $kind, $id);
    }

    private function sheet(Request $request, string $kind, int $id, array $more = []): JsonResponse
    {
        $page = $kind === 'nstp' ? '/classes/nstp-classroom/' : '/classes/classroom/';

        return response()->json([
            ...$this->grades->sheet($kind, $id, $request->user()),
            // For what only the website has: printing and Excel files.
            'web' => $page.hash('sha256', (string) $id).'?tab=grades',
            ...$more,
        ])->header('Cache-Control', 'private, no-store');
    }

    /** @return array{0: 'class'|'nstp', 1: int} a class the person teaches this semester, or a 404 */
    private function gradedClass(Request $request, string $classId): array
    {
        abort_unless($request->attributes->get('app_role') === 'instructor', 403, 'Only the class’s teacher can open its grades.');
        [$class] = $this->find($request, $this->directory, $classId);
        $table = $class['kind'] === 'nstp' ? 'nstp_section_schedules' : 'year_section_subjects';

        return [$class['kind'], (int) DB::table($table)->where('public_id', $classId)->value('id')];
    }

    /** The same for change requests, which NSTP classes don't have; `$requestId` must be one of this class's. */
    private function correctedClass(Request $request, string $classId, ?int $requestId = null): array
    {
        [$kind, $id] = $this->gradedClass($request, $classId);
        abort_unless($kind === 'class', 404, 'NSTP grades have no change requests.');
        abort_if($requestId !== null && ! GradeEditRequest::whereKey($requestId)->where('year_section_subjects_id', $id)->exists(), 404,
            'This request was cancelled.');

        return [$kind, $id];
    }

    private function actor(Request $request): array
    {
        return ['required', 'integer', function ($attribute, $value, $fail) use ($request) {
            abort_unless((string) $value === (string) $request->user()->id, 403, 'These grades belong to another signed-in account.');
        }];
    }

    private static function validGrade(string $attribute, mixed $value, callable $fail): void
    {
        if (! is_numeric($value)) {
            return;
        }

        $grade = (float) $value;
        if (($grade !== 0.0 && ($grade < 1 || $grade > 5)) || abs($grade * 10 - round($grade * 10)) > 0.0001) {
            $fail('A grade is 1.0 to 5.0 with one decimal, or 0.0 for dropped.');
        }
    }
}
