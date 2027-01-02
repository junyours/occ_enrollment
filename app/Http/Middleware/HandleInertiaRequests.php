<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use Illuminate\Support\Facades\DB;
use App\Models\Course;
use App\Models\SchoolYear;
use App\Models\Season;
use App\Models\User;
use App\Models\UserInformation;
use App\Services\EnrollmentSemester;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        
        $user = Auth::user();

        // Always share errors for ALL users (including guests)
        $baseSharedData = [
            ...parent::share($request)
        ];

        // Return only errors if there's no authenticated user
        if (!$user) {
            return $baseSharedData;
        }

        // The required-password screen has no enrollment or role navigation.
        if ($user->requiresPasswordChange() || $request->routeIs('password.required', 'password.required.update')) {
            return [
                ...$baseSharedData,
                'auth' => [
                    'user' => $user->only('id', 'user_id_no', 'user_role', 'password_change'),
                    'impersonating' => Session::has('impersonator_id'),
                ],
            ];
        }
        // User data
        $user = User::with('information')->find($user->id);
        $userPayload = $this->mapUser($user);

        // The holiday or school season live today for this person, if any.
        $baseSharedData['season'] = $this->season($user->user_role);

        // Base for the rest users and if it's impersonated
        $baseData = [
            ...$baseSharedData,
            'auth' => [
                'user' => $userPayload,
                'impersonating' => Session::has('impersonator_id'),
            ],
        ];

        // Student and faculty only need basedata
        if (in_array($userPayload['user_role'], ['student', 'faculty', 'gened_faculty'])) {
            return $baseData;
        }

        // Student and faculty only need basedata
        if (in_array($user->user_role, ['gened_coordinator'])) {
            return [
                ...$baseSharedData,
                'auth' => [
                    'user' => $userPayload,
                    'courses' => $this->allCourses(),
                    'impersonating' => Session::has('impersonator_id'),
                ],
            ];
        }

        // Only these roles have the enrollment menu
        if (!in_array($user->user_role, ['registrar', 'program_head', 'evaluator'])) {
            return $baseData;
        }

        return [
            ...$baseSharedData,
            // A function, so the menu is only looked up when a page is shown, not on every save.
            'auth' => fn () => [
                ...$baseData['auth'],
                ...$this->enrollmentMenu(),
            ],
        ];
    }

    // The live season's look and greeting (Season::sharedFor). A missing
    // table (before its migration) or any error just means no season.
    private function season(?string $role): ?array
    {
        try {
            return Season::sharedFor($role);
        } catch (\Illuminate\Database\QueryException) {
            return null;
        } catch (\Throwable $e) {
            report($e);
            return null;
        }
    }

    // List of programs/courses
    private function courses()
    {
        $user = Auth::user();

        $courses = [];

        if ($user->user_role == 'program_head' || $user->user_role == 'evaluator') {
            $courses = DB::table('course')
                ->select(DB::raw("MD5(course.id) as hashed_course_id, course_name, course_name_abbreviation"))
                ->join('department', 'course.department_id', '=', 'department.id')
                ->join('faculty', 'faculty.department_id', '=', 'department.id')
                ->join('users', 'faculty.faculty_id', '=', 'users.id')
                ->where('users.id', '=', $user->id)
                ->get();
        } elseif ($user->user_role == 'registrar' || $user->user_role == 'gened_coordinator') {
            $courses = Course::select(DB::raw("MD5(course.id) as hashed_course_id, course_name, course_name_abbreviation"))
                ->get();
        }

        return $courses;
    }

    private function allCourses()
    {
        return Course::select(DB::raw("MD5(course.id) as hashed_course_id, course_name, course_name_abbreviation"))
            ->get();
    }

    protected function mapUser(User $user): array
    {
        return [
            'id' => $user->id,
            'user_id_no' => $user->user_id_no,
            'user_role' => $user->user_role,
            'first_name' => $user->information?->first_name,
            'middle_name' => $user->information?->middle_name,
            'last_name' => $user->information?->last_name,
            'post_nominals' => $user->information?->post_nominals,
            'email_address' => $user->email,
            'password_change' => $user->password_change,
            'seen' => $this->seenItems($user->id),
            'maintains_oauth_apps' => $this->maintainsOAuthApps($user->id),
        ];
    }

    /**
     * Shows "My apps" in the menu for people who maintain a school app that
     * signs in through SIS-OCC. False until the OAuth tables are migrated.
     */
    protected function maintainsOAuthApps(int $userId): bool
    {
        try {
            return DB::table('oauth_client_maintainers')->where('user_id', $userId)->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Guides and "New" labels this user has already seen, so they stay
     * hidden on every device. Null until the table is migrated; the app
     * then falls back to what each browser remembers.
     */
    protected function seenItems(int $userId): ?array
    {
        try {
            return DB::table('user_seen_items')
                ->where('user_id', $userId)
                ->pluck('key')
                ->all();
        } catch (\Throwable) {
            return null;
        }
    }

    // Function to getting userinformation
    protected function getUserWithInfo(int $id): User|null
    {
        return User::leftJoin('user_information', 'users.id', '=', 'user_information.user_id')
            ->where('users.id', $id)
            ->select(
                'users.id',
                'password_change',
                'user_id_no',
                'user_role',
                'first_name',
                'middle_name',
                'last_name',
                'email_address'
            )
            ->first();
    }

    // The menu of the enrollment pages: the programs, and the semesters to switch between.
    protected function enrollmentMenu(): array
    {
        $semesters = app(EnrollmentSemester::class);
        $chosen = $semesters->chosen();

        return [
            'courses' => $this->courses(),
            'semester' => $chosen ? $semesters->describe($chosen) : null,
            'semesters' => $semesters->all()->map(fn (SchoolYear $semester) => $semesters->describe($semester)),
        ];
    }
}
