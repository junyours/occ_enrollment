<?php

namespace App\Http\Controllers\SchoolYear;

use App\Http\Controllers\Controller;
use App\Models\SchoolYear;
use App\Services\ScheduleLocks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Where the registrar turns a semester's scheduling on and off, and locks some parts of it. */
class ScheduleLockController extends Controller
{
    public function __construct(private ScheduleLocks $locks) {}

    public function index(int $schoolYearId): JsonResponse
    {
        SchoolYear::findOrFail($schoolYearId, ['id']);

        return $this->departments($schoolYearId);
    }

    public function turn(int $schoolYearId, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'department_id' => $this->department(),
            'on' => ['required', 'boolean'],
        ]);

        $this->locks->turn((bool) $validated['on'], $schoolYearId, $validated['department_id'], $request->user()->id);

        return $this->departments($schoolYearId);
    }

    public function update(int $schoolYearId, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'department_id' => $this->department(),
            'parts' => ['required', 'array'],
            'parts.*' => ['required', 'string', Rule::in(array_keys(ScheduleLocks::PARTS))],
            'locked' => ['required', 'boolean'],
        ]);

        $this->locks->set(
            $schoolYearId,
            $validated['department_id'],
            $validated['parts'],
            (bool) $validated['locked'],
            $request->user()->id,
        );

        return $this->departments($schoolYearId);
    }

    /** Empty means every department. */
    private function department(): array
    {
        return ['present', 'nullable', 'integer', Rule::exists('department', 'id')];
    }

    private function departments(int $schoolYearId): JsonResponse
    {
        return response()->json(['departments' => $this->locks->departments($schoolYearId)]);
    }
}
