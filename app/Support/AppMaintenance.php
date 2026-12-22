<?php

namespace App\Support;

use App\Http\Controllers\InstructorDashboardController;
use App\Models\SiteSetting;
use App\Models\User;

/**
 * The SIS's maintenance mode (site_settings, set by MIS) as the mobile app
 * sees it. On the website it keeps out the roles listed in blocked_roles;
 * the app's routes follow the same list.
 */
final class AppMaintenance
{
    /** Whether maintenance mode keeps this account out right now. */
    public static function blocks(User $user): bool
    {
        $setting = self::setting();

        return (bool) $setting?->maintenance_mode
            && in_array($user->user_role, $setting->blocked_roles ?? [], true);
    }

    /**
     * The app roles ('student', 'instructor') maintenance mode keeps out right
     * now, for the app to show before anyone signs in. A teacher is kept out
     * when their own SIS role is listed, so "instructor" means some are.
     *
     * @return string[]
     */
    public static function blockedAppRoles(): array
    {
        $setting = self::setting();
        if (! $setting?->maintenance_mode) {
            return [];
        }

        $blocked = $setting->blocked_roles ?? [];

        return array_values(array_filter([
            in_array('student', $blocked, true) ? 'student' : null,
            array_intersect(InstructorDashboardController::ROLES, $blocked) !== [] ? 'instructor' : null,
        ]));
    }

    /** The 503 the app's routes answer with during maintenance. */
    public static function response(): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'message' => 'The SIS is under maintenance. Please try again later.',
            'code' => 'MAINTENANCE',
        ], 503);
    }

    private static function setting(): ?SiteSetting
    {
        // A database without the settings table (a fresh install) isn't in maintenance.
        return rescue(fn () => SiteSetting::current(), null, false);
    }
}
