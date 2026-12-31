<?php

use App\Http\Controllers\Curriculum\CurriculumController;
use App\Http\Controllers\Enrollment\ClassScheduling\AssignInstructorsController;
use App\Http\Controllers\Enrollment\ClassScheduling\EnrollmentClassSchedulingController;
use App\Http\Controllers\Enrollment\EnrollmentCourseSectionController;
use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index']);

Route::middleware(['auth', 'maintenance', 'program_head'])->group(function () {
    Route::post('api/add/new/section/{schoolYearId}', [EnrollmentCourseSectionController::class, 'addNewSection'])->name('add.new.section');
    Route::post('api/edit/section', [EnrollmentCourseSectionController::class, 'editSection'])->name('edit.section');
    Route::post('api/delete/section/{id}', [EnrollmentCourseSectionController::class, 'deleteSection'])->name('delete.section');

    Route::get('/enrollment/{id}/class/{yearlevel}', [EnrollmentCourseSectionController::class, 'viewClass'])->name('enrollment.view.class');
    Route::post('/api/enrollment/update-main-class', [EnrollmentClassSchedulingController::class, 'enrollmentUpdateMainClass'])->name('enrollment.update.main.class');
    Route::post('/api/enrollment/update-second-class', [EnrollmentClassSchedulingController::class, 'enrollmentUpdateSecondClass'])->name('enrollment.update.second.class');
    Route::post('/api/enrollment/update-section/{yearSectionId}', [EnrollmentClassSchedulingController::class, 'enrollmentUpdateSection'])->whereNumber('yearSectionId')->name('enrollment.update.section');

    Route::get('/rooms-schedules', [EnrollmentClassSchedulingController::class, 'viewRoomSchedules'])->name('enrollment.room-schedules');

    Route::get('/faculties-schedules', [EnrollmentClassSchedulingController::class, 'viewFacultySchedules'])->name('enrollment.faculties-schedules');

    Route::get('/subjects-schedules', [EnrollmentClassSchedulingController::class, 'viewSubjectSchedules'])->name('enrollment.subjects-schedules');

    Route::get('/assign-instructors', [AssignInstructorsController::class, 'view'])->name('enrollment.assign-instructors');
    Route::get('/api/enrollment/assign-instructors/{schoolYear}', [AssignInstructorsController::class, 'subjects'])->whereNumber('schoolYear')->name('enrollment.assign-instructors.subjects');
    Route::post('/api/enrollment/assign-instructors/{schoolYear}', [AssignInstructorsController::class, 'save'])->whereNumber('schoolYear')->name('enrollment.assign-instructors.save');
});

Route::middleware(['auth', 'maintenance'])->group(function () {
    Route::post('/api/enrollment/get-classes', [EnrollmentClassSchedulingController::class, 'enrollmentGetClasses'])->name('enrollment.get.classes');
});

Route::get('/api/questions/exists', function () {
    return response()->json([
        'hasQuestions' => \App\Models\Question::exists()
    ]);
});

require __DIR__ . '/auth.php';
require __DIR__ . '/ClassesRoute.php';
require __DIR__ . '/ClassworkRoute.php';
require __DIR__ . '/ClassSchedulingRoute.php';
require __DIR__ . '/CorRoute.php';
require __DIR__ . '/DepartmentRoute.php';
require __DIR__ . '/EnrollmentRoute.php';
require __DIR__ . '/GenedCoordinatorRoute.php';
require __DIR__ . '/GradeRoute.php';
require __DIR__ . '/GuestRoute.php';
require __DIR__ . '/GuidanceRoute.php';
require __DIR__ . '/LibrarianRoute.php';
require __DIR__ . '/MisRoute.php';
require __DIR__ . '/MaintenanceRoute.php';
require __DIR__ . '/NotificationRoute.php';
require __DIR__ . '/SeenItemRoute.php';
require __DIR__ . '/NstpDirectorRoute.php';
require __DIR__ . '/OAuthAppsRoute.php';
require __DIR__ . '/OjtCoordinatorRoute.php';
require __DIR__ . '/PresidentRoute.php';
require __DIR__ . '/ProfileRoute.php';
require __DIR__ . '/ProgramHeadRoute.php';
require __DIR__ . '/ResearchCoordinatorRoute.php';
require __DIR__ . '/RegistrarRoute.php';
require __DIR__ . '/SettingsRoute.php';
require __DIR__ . '/SchedulesRoute.php';
require __DIR__ . '/SchoolyearManagementRoute.php';
require __DIR__ . '/SchoolYearRoute.php';
require __DIR__ . '/SuperAdminRoute.php';
require __DIR__ . '/UserManagementRoute.php';
require __DIR__ . '/RoomsRoute.php';
require __DIR__ . '/UserInfo.php';
require __DIR__ . '/VpaaRoute.php';
require __DIR__ . '/billing_route.php';
