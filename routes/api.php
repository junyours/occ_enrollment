<?php

use App\Http\Controllers\Api\V1\AppConfigController;
use App\Http\Controllers\Api\V1\AttendanceController as AppAttendanceController;
use App\Http\Controllers\Api\V1\AuthController as AppAuthController;
use App\Http\Controllers\Api\V1\ClassController as AppClassController;
use App\Http\Controllers\Api\V1\ClassGradesController as AppClassGradesController;
use App\Http\Controllers\Api\V1\ClassworkController as AppClassworkController;
use App\Http\Controllers\Api\V1\DashboardController as AppDashboardController;
use App\Http\Controllers\Api\V1\EvaluationController as AppEvaluationController;
use App\Http\Controllers\Api\V1\GradeController as AppGradeController;
use App\Http\Controllers\Api\V1\NotificationController as AppNotificationController;
use App\Http\Controllers\Api\V1\PasswordResetController as AppPasswordResetController;
use App\Http\Controllers\Api\V1\PostController as AppPostController;
use App\Http\Controllers\Api\V1\PublicEnrollmentController;
use App\Http\Middleware\EnsureAppRole;
use App\Http\Middleware\EnsureSupportedAppBuild;
use App\Http\Controllers\Mobile\AuthController;
use App\Http\Controllers\Mobile\ClassController;
use App\Http\Controllers\CsgAttendance\CsgAttendanceController;
use App\Http\Controllers\InstructorDashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\StudentAttendanceController;
use App\Http\Controllers\OAuth\ClassRosterController;
use App\Http\Controllers\OAuth\UserInfoController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/mobile/user', [AuthController::class, 'user']);

    Route::get('/mobile/current-school-year', [ClassController::class, 'getCurrentSchoolYear']);

    // Student classes
    Route::get('/mobile/current-student-classes', [ClassController::class, 'getStudentCurrentClasses']);
    Route::get('/mobile/enrollment-record', [ClassController::class, 'getStudentEnrollmentRecord']);
    // The signed-in student's own attendance in one class (same data as the web).
    Route::get('/mobile/classes/{classId}/attendance', [StudentAttendanceController::class, 'show'])
        ->whereNumber('classId');

    // Faculty classes
    Route::get('/mobile/current-faculty-classes', [ClassController::class, 'getFacultyCurrentClasses']);
    Route::get('/mobile/classes-classroom-students', [ClassController::class, 'getStudents']);
    // The teacher's dashboard (same data as the web page).
    Route::get('/mobile/instructor/dashboard', [InstructorDashboardController::class, 'mobile']);
    Route::post('/mobile/instructor/students/{studentSubjectId}/absence-notice', [InstructorDashboardController::class, 'notifyAbsences'])
        ->whereNumber('studentSubjectId');

    Route::post('/mobile/change-password', [AuthController::class, 'changePassword']);

    Route::get('/mobile/logout', [AuthController::class, 'logout']);
});

// CSG-ATTENDANCE
Route::middleware(['auth:sanctum', 'csg-attendance'])->group(function () {
    Route::get('/csg-attendance/user', [CsgAttendanceController::class, 'csgAttendanceUser']);
    Route::get('/school-structure', [CsgAttendanceController::class, 'getSchoolStructure']);
    Route::get('/student-enrollment', [CsgAttendanceController::class, 'getStudentEnrollment']);
});

// "Continue with SIS-OCC": who signed in, for the app holding the Bearer token.
Route::middleware(['auth:api', 'throttle:120,1'])
    ->get('/oauth/me', UserInfoController::class)
    ->name('oauth.me');

// The students in a class the signed-in teacher has this semester ("rosters" scope).
Route::middleware(['auth:api', 'throttle:120,1'])
    ->get('/oauth/classes/{classId}/students', ClassRosterController::class)
    ->where('classId', '(cls|nstp)_[0-9a-z]{26}')
    ->name('oauth.class-students');

// Limit password guessing (limiters defined in AppServiceProvider).
Route::middleware('guest')->group(function () {
    Route::post('/mobile/login', [AuthController::class, 'login'])->middleware('throttle:mobile-login');
    Route::post('/csg-attendance/login', [CsgAttendanceController::class, 'csgAttendanceLogin'])->middleware('throttle:csg-login');
});

// Enrollment totals for the school website (docs/public-api.md). Anyone may read them, from any
// website. The limit has a name, so it isn't shared with the app's requests from that address.
Route::get('/v1/public/enrollment', PublicEnrollmentController::class)
    ->middleware(['throttle:120,1,public-enrollment:', 'cache.headers:public;max_age=60'])
    ->name('api.v1.public.enrollment');

// The SIS mobile app (sis-mobile-app). Versioned, so copies already installed on
// phones keep working when the API changes.
Route::prefix('v1')->name('api.v1.')->group(function () {
    // Read when the app opens, before sign-in: update and maintenance status, links.
    Route::get('/app/config', AppConfigController::class)->middleware('throttle:60,1')->name('app.config');

    // An attached file, opened in the phone's browser from a link the app asked
    // for (classes/{classId}/files/{fileId}/link). The browser has no token, so
    // the short-lived signature stands in for it; the download checks access again.
    Route::get('/files/{fileId}', [AppClassworkController::class, 'openFile'])
        ->whereNumber('fileId')->middleware(['signed:relative', 'throttle:60,1'])->name('files.open');

    // Builds older than config/mobile_app.php's minimum are asked to update instead.
    Route::middleware(EnsureSupportedAppBuild::class)->group(function () {
        Route::post('/auth/login', [AppAuthController::class, 'login'])
            ->middleware(['guest', 'throttle:mobile-login'])->name('auth.login');

        // "Forgot password?": the website's steps and limits, with a ticket instead of a session.
        Route::middleware('guest')->prefix('/auth/forgot-password')->name('auth.forgot-password.')->group(function () {
            Route::post('/find', [AppPasswordResetController::class, 'find'])
                ->middleware('throttle:10,1,app-password-lookup:')->name('find');
            Route::post('/code', [AppPasswordResetController::class, 'send'])
                ->middleware('throttle:10,1,app-password-send:')->name('code');
            Route::post('/verify', [AppPasswordResetController::class, 'verify'])
                ->middleware('throttle:10,1,app-password-verify:')->name('verify');
            Route::post('/reset', [AppPasswordResetController::class, 'reset'])
                ->middleware('throttle:10,1,app-password-reset:')->name('reset');
        });

        Route::middleware('auth:sanctum')->group(function () {
            Route::get('/auth/me', [AppAuthController::class, 'me'])->name('auth.me');
            // EnsurePasswordChanged lets these two through for accounts that must change their password.
            Route::post('/auth/password', [AppAuthController::class, 'updateRequiredPassword'])
                ->middleware('throttle:10,1,app-required-password:')->name('auth.password');
            Route::post('/auth/logout', [AppAuthController::class, 'logout'])->name('auth.logout');

            // Students' and teachers' own data. EnsureAppRole turns any other account
            // away, and keeps out those the SIS's maintenance mode blocks.
            Route::middleware(EnsureAppRole::class)->group(function () {
                Route::get('/classes', [AppClassController::class, 'index'])->name('classes.index');
                // A student's assignments across their classes (the Tasks tab).
                Route::get('/tasks', [AppClassworkController::class, 'tasks'])->name('tasks');
                // The newest posts across a student's classes (Home).
                Route::get('/posts/latest', [AppClassController::class, 'latestPosts'])->name('posts.latest');

                // A student's grades, and evaluating their instructors, which shows a class's grade.
                Route::get('/grades', [AppGradeController::class, 'index'])->name('grades');
                Route::get('/grades/new', [AppGradeController::class, 'recent'])->name('grades.new');
                Route::prefix('/evaluation')->name('evaluation.')->group(function () {
                    Route::get('/', [AppEvaluationController::class, 'index'])->name('index');
                    Route::get('/{studentSubjectId}', [AppEvaluationController::class, 'show'])
                        ->whereNumber('studentSubjectId')->name('show');
                    // The draft saves while they answer, a second or so after each change.
                    Route::put('/{studentSubjectId}/draft', [AppEvaluationController::class, 'saveDraft'])
                        ->whereNumber('studentSubjectId')->middleware('throttle:120,1,app-evaluation:')->name('draft');
                    Route::post('/{studentSubjectId}/submit', [AppEvaluationController::class, 'submit'])
                        ->whereNumber('studentSubjectId')->middleware('throttle:20,1')->name('submit');
                });

                // The teachers' Dashboard, and telling a student about their absences from it.
                Route::get('/dashboard', [AppDashboardController::class, 'show'])->name('dashboard');
                Route::post('/dashboard/students/{studentSubjectId}/absence-notice', [AppDashboardController::class, 'notifyAbsences'])
                    ->whereNumber('studentSubjectId')->middleware('throttle:30,1')->name('dashboard.absence-notice');

                // The Alerts tab: the website bell's notifications, its counts and its mark-as-read.
                Route::prefix('/notifications')->name('notifications.')->group(function () {
                    Route::get('/', [AppNotificationController::class, 'index'])->name('index');
                    Route::get('/counts', [NotificationController::class, 'counts'])->name('counts');
                    Route::post('/read-all', [NotificationController::class, 'readAll'])->name('read-all');
                    Route::post('/read', [AppNotificationController::class, 'read'])->name('read');
                });

                // One class's page; the class must be on the person's list this semester.
                Route::prefix('/classes/{classId}')
                    ->where(['classId' => '(cls|nstp)_[0-9a-z]{26}'])
                    ->name('classes.')
                    ->group(function () {
                        Route::get('/', [AppClassController::class, 'show'])->name('show');
                        Route::get('/posts', [AppClassController::class, 'posts'])->name('posts');
                        Route::post('/posts/read', [AppClassController::class, 'readPosts'])->name('posts.read');
                        Route::get('/posts/{postId}', [AppClassController::class, 'showPost'])->whereNumber('postId')->name('posts.show');
                        Route::post('/posts/{postId}/read', [AppClassController::class, 'readPost'])->whereNumber('postId')->name('posts.show.read');
                        Route::post('/posts/{postId}/comments', [AppClassController::class, 'storeComment'])
                            ->whereNumber('postId')->middleware('throttle:30,1')->name('posts.comments.store');
                        Route::delete('/posts/{postId}/comments/{commentId}', [AppClassController::class, 'destroyComment'])
                            ->whereNumber(['postId', 'commentId'])->name('posts.comments.destroy');
                        // The teacher's own: posting to one or several classes, editing and deleting.
                        Route::post('/posts', [AppPostController::class, 'store'])
                            ->middleware('throttle:20,1,app-posts:')->name('posts.store');
                        Route::patch('/posts/{postId}', [AppPostController::class, 'update'])
                            ->whereNumber('postId')->middleware('throttle:60,1,app-post-edits:')->name('posts.update');
                        Route::delete('/posts/{postId}', [AppPostController::class, 'destroy'])
                            ->whereNumber('postId')->middleware('throttle:60,1,app-post-edits:')->name('posts.destroy');
                        // A student's own attendance.
                        Route::get('/attendance', [AppClassController::class, 'attendance'])->name('attendance');
                        // The teacher's: the website's meetings and marks. Marks save as they're made, a few at a time.
                        Route::prefix('/attendance')
                            ->where(['meetingId' => '[0-9]+'])
                            ->middleware('throttle:120,1,app-attendance:')
                            ->name('attendance.')
                            ->group(function () {
                                Route::put('/term', [AppAttendanceController::class, 'saveTerm'])->name('term');
                                Route::get('/meetings', [AppAttendanceController::class, 'index'])->name('meetings.index');
                                Route::post('/meetings', [AppAttendanceController::class, 'store'])->name('meetings.store');
                                Route::get('/meetings/{meetingId}', [AppAttendanceController::class, 'show'])->name('meetings.show');
                                Route::post('/meetings/{meetingId}/start', [AppAttendanceController::class, 'start'])->name('meetings.start');
                                Route::put('/meetings/{meetingId}/marks', [AppAttendanceController::class, 'save'])->name('meetings.marks');
                                Route::patch('/meetings/{meetingId}/status', [AppAttendanceController::class, 'setStatus'])->name('meetings.status');
                                Route::patch('/meetings/{meetingId}/period', [AppAttendanceController::class, 'setPeriod'])->name('meetings.period');
                                Route::post('/meetings/{meetingId}/lock', [AppAttendanceController::class, 'lock'])->name('meetings.lock');
                            });
                        // The teacher's grades for the class, regular or NSTP. They save as they're typed, a few at a time.
                        Route::prefix('/grades')
                            ->where(['period' => 'midterm|final', 'requestId' => '[0-9]+'])
                            ->middleware('throttle:120,1,app-class-grades:')
                            ->name('grades.')
                            ->group(function () {
                                Route::get('/', [AppClassGradesController::class, 'show'])->name('show');
                                Route::put('/{period}', [AppClassGradesController::class, 'save'])->name('save');
                                Route::post('/{period}/submit', [AppClassGradesController::class, 'submit'])->name('submit');
                                Route::post('/{period}/unsubmit', [AppClassGradesController::class, 'unsubmit'])->name('unsubmit');
                                // Changing grades the registrar already released.
                                Route::post('/{period}/change-requests', [AppClassGradesController::class, 'requestChange'])->name('change-requests.store');
                                Route::delete('/{period}/change-requests/{requestId}', [AppClassGradesController::class, 'cancelRequest'])->name('change-requests.destroy');
                                Route::post('/{period}/change-requests/{requestId}/changes', [AppClassGradesController::class, 'applyChanges'])->name('change-requests.apply');
                            });
                        Route::get('/students', [AppClassController::class, 'students'])->name('students');
                        Route::get('/classwork', [AppClassworkController::class, 'index'])->name('classwork.index');
                        Route::get('/classwork/{kind}/{itemId}', [AppClassworkController::class, 'show'])
                            ->whereIn('kind', ['assignments', 'materials'])->whereNumber('itemId')->name('classwork.show');
                        Route::get('/files/{fileId}/link', [AppClassworkController::class, 'fileLink'])
                            ->whereNumber('fileId')->middleware('throttle:60,1')->name('files.link');
                        // A student's own work on an assignment: a draft of answers, links and files, then turning it in.
                        Route::prefix('/classwork/assignments/{itemId}')
                            ->where(['itemId' => '[0-9]+'])
                            ->name('classwork.work.')
                            ->group(function () {
                                Route::post('/draft', [AppClassworkController::class, 'saveDraft'])->middleware('throttle:60,1')->name('draft');
                                Route::post('/files', [AppClassworkController::class, 'addFile'])->middleware('throttle:20,1')->name('files.store');
                                Route::delete('/files/{fileId}', [AppClassworkController::class, 'removeFile'])
                                    ->whereNumber('fileId')->middleware('throttle:30,1')->name('files.destroy');
                                Route::post('/turn-in', [AppClassworkController::class, 'turnIn'])->middleware('throttle:20,1')->name('turn-in');
                            });
                        // The teacher checking it: who turned in, one student's work, and its score and feedback.
                        Route::prefix('/classwork/assignments/{itemId}/student-work')
                            ->where(['itemId' => '[0-9]+', 'submissionId' => '[0-9]+'])
                            ->middleware('throttle:120,1,app-student-work:')
                            ->name('classwork.student-work.')
                            ->group(function () {
                                Route::get('/', [AppClassworkController::class, 'studentWork'])->name('index');
                                Route::get('/{submissionId}', [AppClassworkController::class, 'oneStudentsWork'])->name('show');
                                Route::put('/{submissionId}', [AppClassworkController::class, 'scoreWork'])->name('score');
                            });
                    });
            });
        });
    });
});
