<?php

namespace App\Http\Controllers\Department;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Services\ScheduleLocks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class DepartmentController extends Controller
{
    public function view()
    {
        return Inertia::render('Department/Department');
    }

    public function list()
    {
        $departments = Department::select('id', 'department_name', 'department_name_abbreviation')
            ->orderBy('id')
            ->with([
                'Course' => function ($query) {
                    $query->select('id', 'department_id', 'course_name', 'course_name_abbreviation', 'major');
                }
            ])
            ->get();

        $heads = Faculty::select('faculty.department_id', 'users.id', 'user_id_no', 'first_name', 'middle_name', 'last_name')
            ->join('users', 'users.id', '=', 'faculty.faculty_id')
            ->leftJoin('user_information', 'user_information.user_id', '=', 'users.id')
            ->where('users.user_role', '=', 'program_head')
            ->orderBy('users.id')
            ->get()
            ->groupBy('department_id');

        // A department without a program head gets an empty list.
        return response()->json($departments->map(fn ($department) => [
            ...$department->toArray(),
            'heads' => $heads->get($department->id, collect())
                ->unique('id')
                ->map(fn ($head) => [
                    'id' => $head->id,
                    'full_name' => implode(' ', array_filter(array_map('trim', [
                        (string) $head->first_name,
                        (string) $head->middle_name,
                        (string) $head->last_name,
                    ]))) ?: $head->user_id_no,
                ])
                ->values(),
        ]));
    }

    public function addProgram(Request $request)
    {
        Course::create([
            'department_id' => $request->department_id,
            'course_name' => $request->course_name,
            'major' => $request->major,
            'course_name_abbreviation' => $request->course_name_abbreviation,
        ]);
    }

    public function editProgram(Request $request)
    {
        Course::where('id', '=', $request->id)
            ->update([
                'department_id' => $request->department_id,
                'course_name' => $request->course_name,
                'major' => $request->major,
                'course_name_abbreviation' => $request->course_name_abbreviation,
            ]);
    }

    public function addDepartment(Request $request, ScheduleLocks $locks)
    {
        DB::transaction(function () use ($request, $locks) {
            $department = Department::create([
                'department_name' => $request->department_name,
                'department_name_abbreviation' => $request->department_name_abbreviation,
            ]);

            $locks->turnOffPast($department->id, $request->user()->id);
        });
    }

    public function getDepartments()
    {
        return Department::all();
    }
}
