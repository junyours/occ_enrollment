<?php

namespace App\Services;

use App\Models\Faculty;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Keeps program heads to the sections and schedules of their own department.
 * Their menu only lists their own programs, but the addresses behind it take
 * any program, section or class.
 *
 * The other roles that share these pages are not limited here.
 */
class OwnDepartment
{
    /** Stops a program head when this is not their department. */
    public function guardDepartment(?int $departmentId): void
    {
        $user = Auth::user();

        if ($user?->user_role !== 'program_head') {
            return;
        }

        // Nobody's department is not everybody's: a program or a program head without one is refused.
        $own = $departmentId !== null
            && Faculty::where('faculty_id', $user->id)->where('department_id', $departmentId)->exists();

        if (! $own) {
            throw new AuthorizationException('This belongs to another department. You can only open and change the schedules of your own department.');
        }
    }

    /** The same, by section. One that no longer exists is left to the action itself. */
    public function guardSection(?int $yearSectionId): void
    {
        $section = DB::table('year_section')
            ->leftJoin('course', 'course.id', '=', 'year_section.course_id')
            ->where('year_section.id', $yearSectionId)
            ->first(['course.department_id']);

        if ($section) {
            $this->guardDepartment($section->department_id);
        }
    }
}
