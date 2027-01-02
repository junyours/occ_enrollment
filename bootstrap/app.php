<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
        then: function () {
            // "Continue with SIS-OCC". Outside the web group: the token endpoint is called
            // server to server, with no session or CSRF token.
            Route::prefix('oauth')->name('passport.')->group(base_path('routes/oauth.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->api(append: [
            \App\Http\Middleware\EnsureAccountCanSignIn::class,
            \App\Http\Middleware\EnsurePasswordChanged::class,
        ]);
        $middleware->appendToPriorityList(
            \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            \App\Http\Middleware\EnsureAccountCanSignIn::class,
        );
        $middleware->appendToPriorityList(
            \App\Http\Middleware\EnsureAccountCanSignIn::class,
            \App\Http\Middleware\EnsurePasswordChanged::class,
        );

        $middleware->web(append: [
            \App\Http\Middleware\EnsureAccountCanSignIn::class,
            \App\Http\Middleware\EnsurePasswordChanged::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
            \App\Http\Middleware\LogNstpDirectorActivity::class,
            // \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);

        // The home address leads people who are already signed in to their own page.
        $middleware->redirectUsersTo('/');

        $middleware->append(\App\Http\Middleware\LogAuthenticatedUserActivity::class);
        $middleware->append(\App\Http\Middleware\HideFromSearchEngines::class);

        $middleware->alias([
            'faculty' => \App\Http\Middleware\Faculty::class,
            'student' => \App\Http\Middleware\Student::class,
            'program_head' => \App\Http\Middleware\ProgramHead::class,
            'registrar' => \App\Http\Middleware\Registrar::class,
            'evaluator' => \App\Http\Middleware\Evaluator::class,
            'EnrollmentPrepOngoing' => \App\Http\Middleware\EnrollmentStatus::class,
            'EnrollmentPermission' => \App\Http\Middleware\EnrollmentPermission::class,
            'ClassesPermission' => \App\Http\Middleware\ClassesPermission::class,
            'UserManagementPermission' => \App\Http\Middleware\UserManagementPermission::class,
            'ProgrameadRegistrar' => \App\Http\Middleware\ProgramheadRegistrar::class,
            'SuperAdmin' => \App\Http\Middleware\SuperAdmin::class,
            'SchoolYearPermission' => \App\Http\Middleware\SchoolYearPermission::class,
            'maintenance' => \App\Http\Middleware\DatabaseBasedMaintenance::class,
            'can-manage-maintenance' => \App\Http\Middleware\CanManageMaintenance::class,
            'president' => \App\Http\Middleware\President::class,
            'Guidance' => \App\Http\Middleware\Guidance::class,
            'mis' => \App\Http\Middleware\Mis::class,
            'vpaa' => \App\Http\Middleware\VPAAMiddleware::class,
            'Librarian' => \App\Http\Middleware\Librarian::class,
            'OjtCoordinator' => \App\Http\Middleware\OjtCoordinator::class,
            'ResearchCoordinator' => \App\Http\Middleware\ResearchCoordinator::class,
            'GenedCoordinator' => \App\Http\Middleware\GenedCoordinator::class,
            'NstpDirector' => \App\Http\Middleware\NstpDirector::class,
            'role' => \App\Http\Middleware\CheckRole::class,
            'billing' => \App\Http\Middleware\Billing::class,
            'csg-attendance' => \App\Http\Middleware\CsgAttendanceToken::class,
            'oauth.school-rules' => \App\Http\Middleware\EnforceOAuthClientPolicy::class,
        ]);
        //
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->dontFlash(['otp']);

        // Other school apps call these from their servers: always answer in JSON.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/oauth/*', 'oauth/token') || $request->expectsJson()
        );
        $exceptions->render(function (TokenMismatchException $e, Request $request) {
            return Inertia::location(route('login'));
        });

    $exceptions->respond(function (
        Response $response,
        Throwable $exception,
        Request $request
    ) {
        $status = $response->getStatusCode();

        if (config('app.debug')) {
            return $response;
        }

        if (
            in_array($status, [403, 404, 500], true) &&
            ! $request->expectsJson() &&
            ! $request->is('api/oauth/*', 'oauth/token')
        ) {
            return Inertia::render('Errors/GuestErrorPage', [
                'status'  => $status,
                'message' => $exception->getMessage() ?: 'An unexpected error occurred.',
            ])
                ->toResponse($request)
                ->setStatusCode($status);
        }

        return $response;
    });
    })
    ->create();
