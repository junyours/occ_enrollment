<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\AppMaintenance;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/app/config: what the SIS mobile app reads when it opens, before
 * anyone signs in. No sign-in needed and nothing personal in it.
 *
 * - timezone, server_time: the school's clock, so "Now" and "Next" stay right
 *   on a phone whose clock is off.
 * - update: the newest build and the oldest one still allowed
 *   (config/mobile_app.php).
 * - maintenance: whether the SIS's maintenance mode keeps students or teachers
 *   out right now.
 * - links: help, privacy policy and terms pages, or null when not set.
 */
class AppConfigController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $blocked = AppMaintenance::blockedAppRoles();

        return response()->json([
            'timezone' => config('app.timezone'),
            'server_time' => now()->toIso8601String(),
            'update' => [
                'latest_build' => (int) config('mobile_app.latest_build'),
                'minimum_supported_build' => (int) config('mobile_app.minimum_build'),
                'url' => config('mobile_app.update_url'),
                'message' => config('mobile_app.update_message'),
            ],
            'maintenance' => [
                'enabled' => $blocked !== [],
                'roles' => $blocked,
            ],
            'links' => [
                'help' => config('mobile_app.links.help'),
                'privacy_policy' => config('mobile_app.links.privacy_policy'),
                'terms' => config('mobile_app.links.terms'),
            ],
        ])->header('Cache-Control', 'no-store');
    }
}
