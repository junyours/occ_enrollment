<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Enrollment\ClassStudentsController;
use App\Http\Controllers\Enrollment\EnrollmentCourseSectionController;

Route::middleware(['auth', 'maintenance', 'program_head'])->group(function () {
    Route::post('api/delete-main-schedule/{id}', [EnrollmentCourseSectionController::class, 'deleteMainSchedule'])->name('delete-main-class');

    // The students in the way when a class or a section can't be deleted.
    Route::get('api/class-students/{classId}', [ClassStudentsController::class, 'ofClass'])->whereNumber('classId')->name('enrollment.class-students');
    Route::get('api/section-class-students/{yearSectionId}', [ClassStudentsController::class, 'ofSection'])->whereNumber('yearSectionId')->name('enrollment.section-class-students');

    Route::post('api/delete-second-schedule/{id}', [EnrollmentCourseSectionController::class, 'deleteSecondSchedule'])->name('delete-second-class');
    Route::post('api/add-second-schedule/{id}', [EnrollmentCourseSectionController::class, 'addSecondSchedule'])->name('add-second-class');

    Route::post('api/add-class-subject/{yearSectionId}/{subjectCode}', [EnrollmentCourseSectionController::class, 'addClassSubject'])->name('class.add.subject');

});
