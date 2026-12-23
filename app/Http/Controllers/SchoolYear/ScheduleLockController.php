<?php

namespace App\Http\Controllers\SchoolYear;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\ScheduleLock;
use App\Models\SchoolYear;
use App\Services\ScheduleLocks;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The registrar's locks on what program heads can change in a semester's schedules. */
class ScheduleLockController extends Controller
{
    public function index(int $schoolYearId)
    {
        SchoolYear::findOrFail($schoolYearId, ['id']);

        return response()->json(['departments' => $this->departments($schoolYearId)]);
    }

    public function update(int $schoolYearId, Request $request, ScheduleLocks $locks)
    {
        $validated = $request->validate([
            // Empty means every department.
            'department_id' => ['present', 'nullable', 'integer', Rule::exists('department', 'id')],
            'parts' => ['required', 'array'],
            'parts.*' => ['required', 'string', Rule::in(array_keys(ScheduleLocks::PARTS))],
            'locked' => ['required', 'boolean'],
        ]);

        $locks->set(
            $schoolYearId,
            $validated['department_id'],
            $validated['parts'],
            (bool) $validated['locked'],
            $request->user()->id,
        );

        return response()->json(['departments' => $this->departments($schoolYearId)]);
    }

    private function departments(int $schoolYearId)
    {
        $locks = ScheduleLock::where('school_year_id', $schoolYearId)->get()->keyBy('department_id');

        return Department::orderBy('id')
            ->get(['id', 'department_name', 'department_name_abbreviation'])
            ->map(fn ($department) => [
                'id' => $department->id,
                'name' => $department->department_name,
                'abbreviation' => $department->department_name_abbreviation,
                'locked_parts' => $locks->get($department->id)?->locked_parts ?? [],
            ]);
    }
}
