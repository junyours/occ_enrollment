<?php

namespace App\Services;

use App\Http\Controllers\InstructorDashboardController;
use App\Models\SchoolYear;
use App\Models\User;

/**
 * The page each person starts on: after signing in, at the home address, and when the
 * super admin opens their account. It must be a page that their role can open.
 */
class HomePage
{
    /** By role. Instructors have their dashboard, and anyone not listed starts on Classes. */
    private const PAGES = [
        'super_admin' => 'users',
        'mis' => 'mis-users',
        'registrar' => 'dashboard',
        'president' => 'president.ongoing-enrollment',
        'vpaa' => 'vdashboard',
        'academic_dean' => 'schedules.view-faculty-schedules',
        'guidance' => 'guidance.dashboard',
        'librarian' => 'approval-sheets',
        'billing' => 'billing.student.balance',
        'nstp_director' => 'nstp-director.dashboard',
        'cwts_evaluator' => 'nstp-director.dashboard',
        'rotc_evaluator' => 'nstp-director.dashboard',
        'lts_evaluator' => 'nstp-director.dashboard',
        'student' => 'student.dashboard',
    ];

    public function addressFor(User $user): string
    {
        $role = $user->user_role;

        // Their enrollment work comes first while enrollment is open or about to open.
        if (in_array($role, ['program_head', 'evaluator'], true) && $this->enrollmentIsOn()) {
            return route('enrollment.statistics', absolute: false);
        }

        $isInstructor = in_array($role, InstructorDashboardController::ROLES, true);

        return route(self::PAGES[$role] ?? ($isInstructor ? 'instructor.dashboard' : 'classes'), absolute: false);
    }

    /** Open, or opening within two weeks. */
    private function enrollmentIsOn(): bool
    {
        return SchoolYear::whereDate('start_date', '<=', today()->addWeeks(2))
            ->whereDate('end_date', '>=', today())
            ->exists();
    }
}
