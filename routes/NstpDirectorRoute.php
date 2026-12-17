<?php

use App\Http\Controllers\NstpDirector\ComponentController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'maintenance', 'role:nstp_director,cwts_evaluator,rotc_evaluator,lts_evaluator'])->group(function () {
    Route::get('/nstp-director/dashboard', [ComponentController::class, 'viewDashboard'])->name('nstp-director.dashboard');
    Route::post('/nstp-director/dashboard', [ComponentController::class, 'getDashboardData'])->name('nstp-director.dashboard');

    Route::get('/nstp-director/section/{component}', [ComponentController::class, 'viewSections'])->name('nstp-director.component.sections');
    Route::post('/nstp-director/section/{component}', [ComponentController::class, 'getSections'])->name('nstp-director.component.sections');

    Route::post('/nstp-director/section/{component}/student-with-nstp', [ComponentController::class, 'getStudentsWithNstp'])->name('nstp-director.component.student-with-nstp');

    Route::post('/nstp-director/section/{component}/enroll-student', [ComponentController::class, 'enrollStudent'])->name('nstp-director.component.enroll-student');

    Route::get('/nstp-director/section/{component}/{section}', [ComponentController::class, 'viewSectionStudents'])->name('nstp-director.component.sections.student-list');
    Route::post('/nstp-director/section/{component}/{section}', [ComponentController::class, 'getSectionSudents'])->name('nstp-director.component.sections.student-list');

    Route::post('/nstp-director/section/{component}/component/download-students', [ComponentController::class, 'downloadStudents'])->name('nstp-director.component.component.student-list.download-students');
    Route::post('/nstp-director/section/{component}/{section}/download-students', [ComponentController::class, 'downloadSectionStudents'])->name('nstp-director.component.sections.student-list.download-students');

    Route::get('/nstp-director/students', [ComponentController::class, 'viewStudents'])->name('nstp-director.students');
    Route::post('/nstp-director/students', [ComponentController::class, 'getStudentsData'])->name('nstp-director.students');
});

Route::middleware(['auth', 'maintenance', 'role:nstp_director'])->group(function () {
    // Every student enrolled in the school year, not only those taking NSTP.
    Route::get('/nstp-director/all-students', [ComponentController::class, 'viewAllStudents'])->name('nstp-director.all-students');
    Route::post('/nstp-director/all-students', [ComponentController::class, 'getAllStudents'])->name('nstp-director.all-students');
    Route::post('/nstp-director/all-students/download', [ComponentController::class, 'downloadAllStudents'])->name('nstp-director.all-students.download');
    Route::get('/nstp-director/all-students/{enrolledStudentId}/schedule', [ComponentController::class, 'getStudentSchedule'])
        ->whereNumber('enrolledStudentId')->name('nstp-director.all-students.schedule');

    // Searches of lists that are filtered in the browser (useLogSearch.js).
    Route::post('/nstp-director/log-search', [ComponentController::class, 'logSearch'])->name('nstp-director.log-search');

    Route::post('/nstp-director/add-section/{schoolYearId}', [ComponentController::class, 'addSection'])->name('nstp-director.add-section');
    Route::post('/nstp-director/section/{component}/{section}/remove-student', [ComponentController::class, 'removeStudent'])->name('nstp-director.component.sections.student-list.remove-student');
    Route::post('/nstp-director/section/{component}/{section}/move-student', [ComponentController::class, 'moveStudent'])->name('nstp-director.component.sections.student-list.move-student');

    Route::post('/nstp-director/change-section-info', [ComponentController::class, 'changeSectionInfo'])->name('nstp-director.change-section-info');

    Route::post('/nstp-director/all-rooms/list', [ComponentController::class, 'getAllRooms'])->name('nstp-director.all-rooms');
    Route::post('/nstp-director/all-isntructors/list', [ComponentController::class, 'getAllInstructors'])->name('nstp-director.all-instructors');
    Route::post('/nstp-director/nstp-isntructors/list', [ComponentController::class, 'getNstpInstructors'])->name('nstp-director.nstp-instructors');

    Route::post('/nstp-director/update-section', [ComponentController::class, 'updateSection'])->name('nstp-director.update.class');

    Route::post('/nstp-director/room-schedules', [ComponentController::class, 'getRoomSchedules'])->name('nstp-director.roomSchedules');
    Route::post('/nstp-director/instructor-schedules', [ComponentController::class, 'getInstructorSchedules'])->name('nstp-director.instructorSchedules');

    Route::get('/nstp-director/rooms-schedules', [ComponentController::class, 'viewRoomsSchedules'])->name('nstp-director.rooms-schedules');
    Route::post('/nstp-director/rooms-schedules', [ComponentController::class, 'getRoomsSchedules'])->name('nstp-director.rooms-schedules');
    Route::get('/nstp-director/faculties-schedules', [ComponentController::class, 'viewFacultiesSchedules'])->name('nstp-director.faculties-schedules');
    Route::post('/nstp-director/faculties-schedules', [ComponentController::class, 'getFacultiesSchedules'])->name('nstp-director.faculties-schedules');

    Route::post('/nstp-director/school-year-components-sections', [ComponentController::class, 'getAllComponentSections'])->name('nstp-director.school-year-components-sections');
    Route::post('/nstp-director/remove-section', [ComponentController::class, 'removeSection'])->name('nstp-director.remove-section');

    Route::post('/nstp-director/donwload-enrolled-students', [ComponentController::class, 'downloadEnrolledStudent'])->name('nstp-director.enrolled-students.download');
    Route::post('/nstp-director/donwload-not-enrolled-students', [ComponentController::class, 'downloadNotEnrolledStudent'])->name('nstp-director.not-enrolled-students.download');

    Route::get('/nstp-director/nstp-evaluators', [ComponentController::class, 'nstpEvaluators'])->name('nstp-director.nstp-evaluators');
    Route::post('/nstp-director/nstp-evaluators', [ComponentController::class, 'getEvaluators'])->name('nstp-director.nstp-evaluators');

    Route::get('/nstp-director/nstp-faculties', [ComponentController::class, 'nstpFaculties'])->name('nstp-director.nstp-faculties');
    Route::post('/nstp-director/nstp-faculties', [ComponentController::class, 'getFaculties'])->name('nstp-director.nstp-faculties');

    Route::post('/nstp-director/faculty-data', [ComponentController::class, 'facultyData'])
        ->name('nstp-director.faculty-data');
    Route::get('/nstp-director/faculty/{id}', [ComponentController::class, 'facultyDetails'])
        ->whereNumber('id')->name('nstp-director.faculty-details');

    Route::post('/nstp-director/create-nstp-faculty', [ComponentController::class, 'createFaculty'])
        ->name('nstp-director.create-nstp-faculty');
    Route::post('/nstp-director/update-nstp-faculty', [ComponentController::class, 'updateFaculty'])
        ->name('nstp-director.update-nstp-faculty');
    Route::post('/nstp-director/change-faculty-password', [ComponentController::class, 'changeFacultyPassword'])
        ->name('nstp-director.change-faculty-password');
    Route::post('/nstp-director/toggle-faculty-active', [ComponentController::class, 'toggleFacultyActive'])
        ->name('nstp-director.toggle-faculty-active');

    Route::post('/nstp-director/create-nstp-evaluator', [ComponentController::class, 'createEvaluator'])->name('nstp-director.create-nstp-evaluator');
    Route::post('/nstp-director/update-nstp-evaluator', [ComponentController::class, 'updateEvaluator'])->name('nstp-director.update-nstp-evaluator');
    Route::post('/nstp-director/change-evaluator-password', [ComponentController::class, 'changeEvaluatorPassword'])->name('nstp-director.change-evaluator-password');
    Route::post('/nstp-director/toggle-active', [ComponentController::class, 'toggleActive'])->name('nstp-director.toggle-active');

    Route::get('/serial-numbering', [ComponentController::class, 'serialNumbering'])->name('nstp-director.serial-numbering');
    Route::post('/serial-numbering/serial-change', [ComponentController::class, 'serialChange'])->name('nstp-director.serial-numbering.serial-change');
    Route::post('/serial-numbering/bulk-upload', [ComponentController::class, 'bulkUpload'])->name('nstp-director.serial-numbering.bulk-upload');
});
