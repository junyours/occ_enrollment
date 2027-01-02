<?php

use App\Http\Controllers\GenedCoordinator\CourseController;
use App\Http\Controllers\GenedCoordinator\FacultyController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'maintenance', 'GenedCoordinator'])->group(function () {
    Route::get('/gened-coordinator/sections/{hashedCourseID}', [CourseController::class, 'viewSections'])->name('gened-coordinator.sections');
    Route::post('/gened-coordinator/sections/{hashedCourseID}', [CourseController::class, 'getSections'])->name('gened-coordinator.sections');

    Route::get('/gened-coordinator/sections/{hashedCourseID}/class/{yearLevel}', [CourseController::class, 'openClass'])->name('gened-coordinator.class');
    Route::post('/gened-coordinator/sections/{hashedCourseID}/class/{yearLevel}', [CourseController::class, 'getSubjects'])->name('gened-coordinator.class');

    Route::post('/gened-coordinator/all-rooms', [CourseController::class, 'getAllRooms'])->name('gened-coordinator.all-rooms');
    Route::post('/gened-coordinator/all-isntructors', [CourseController::class, 'getAllInstructors'])->name('gened-coordinator.all-instructors');

    Route::post('/gened-coordinator/update-class', [CourseController::class, 'updateClass'])->name('gened-coordinator.update.class');

    Route::get('/gened-coordinator/rooms-schedules', [CourseController::class, 'viewRoomsSchedules'])->name('gened-coordinator.rooms-schedules');
    Route::post('/gened-coordinator/rooms-schedules', [CourseController::class, 'getRoomsSchedules'])->name('gened-coordinator.rooms-schedules');
    Route::get('/gened-coordinator/faculties-schedules', [CourseController::class, 'viewFacultiesSchedules'])->name('gened-coordinator.faculties-schedules');
    Route::post('/gened-coordinator/faculties-schedules', [CourseController::class, 'getFacultiesSchedules'])->name('gened-coordinator.faculties-schedules');

    Route::get('/gened-coordinator/faculty', [FacultyController::class, 'view'])->name('gened-coordinator.faculty');
    Route::get('/gened-coordinator/faculty/{schoolYear}', [FacultyController::class, 'list'])->whereNumber('schoolYear')->name('gened-coordinator.faculty.list');
    Route::post('/gened-coordinator/faculty/transfer', [FacultyController::class, 'transfer'])->name('gened-coordinator.faculty.transfer');
    Route::delete('/gened-coordinator/faculty/{teacher}', [FacultyController::class, 'moveBack'])->whereNumber('teacher')->name('gened-coordinator.faculty.move-back');
});
