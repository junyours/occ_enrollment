<?php

use App\Http\Controllers\User\UserController;
use Illuminate\Support\Facades\Route;


Route::middleware(['auth', 'maintenance', 'role:registrar'])->group(function () {
    Route::get('/not-enrolled-list', [UserController::class, 'viewNotEnrolledList'])->name('not-enrolled-list');
    Route::post('/not-enrolled-list', [UserController::class, 'getNotEnrolledList'])->name('not-enrolled-list');

    Route::delete('/not-enrolled-student/destroy', [UserController::class, 'destroyNotEnrolledStudent'])->name('not-enrolled-student.destroy');
});

Route::middleware(['auth', 'maintenance', 'role:program_head,registrar,nstp_director'])->group(function () {
    Route::get('/student-list', [UserController::class, 'viewStudent'])->name('student-list');
    Route::post('/student-list', [UserController::class, 'getStudents'])->name('student-list');
});

Route::middleware(['auth', 'maintenance', 'role:program_head,registrar,evaluator'])->group(function () {
    Route::get('/faculty-list', [UserController::class, 'viewFaculty'])->name('faculty-list');

    Route::post('/api/get/faculty-list-department', [UserController::class, 'getFacultyListDepartment'])->name('get.faculty.list.department');
    Route::post('/api/get/faculty-list', [UserController::class, 'getFacultyList'])->name('get.faculty.list');

    Route::post('/api/student-info/{id}', [UserController::class, 'studentInfo'])->name('student-info');
    Route::post('/api/faculty-info/{id}', [UserController::class, 'facultyInfo'])->name('faculty-info');

});

Route::middleware(['auth', 'maintenance', 'role:program_head,registrar'])->group(function () {
    Route::post('/faculty/add', [UserController::class, 'addFaculty'])->name('faculty.add');
    Route::post('/faculty/edit', [UserController::class, 'editFaculty'])->name('faculty.edit');
});

Route::middleware(['auth', 'maintenance', 'UserManagementPermission', 'program_head'])->group(function () {
    Route::patch('/api/set-faculty-active-status', [UserController::class, 'setFacultyActiveStatus'])->name('set.faculty.actice.status');
    Route::patch('/api/set-faculty-role', [UserController::class, 'setFacultyRole'])->name('set.faculty.role');
});

Route::middleware(['auth', 'maintenance', 'registrar'])->group(function () {
    Route::post('/api/department-faculties/{id}', [UserController::class, 'departmentFaculties'])->name('department.faculties');
    Route::post('/api/assign-department-head/{deptID}/{facID}', [UserController::class, 'assignDeptHead'])->name('assign.department.head');
    Route::delete('/api/remove-department-head/{deptID}/{facID}', [UserController::class, 'removeDeptHead'])->whereNumber(['deptID', 'facID'])->name('remove.department.head');
    Route::post('/api/students', [UserController::class, 'students'])->name('students');

    Route::post('/student/add', [UserController::class, 'addStudent'])->name('student.add');
    Route::post('/student/edit', [UserController::class, 'editStudent'])->name('student.edit');
});

Route::middleware(['auth', 'maintenance', 'program_head'])->group(function () {
    Route::patch('/set-faculty-active-status', [UserController::class, 'updateActiveStatus']);
    Route::patch('/set-faculty-role', [UserController::class, 'updateRole']);
});

// Everyone who can open Enroll Student (EnrollmentRoute) can search for the student.
Route::middleware(['auth', 'maintenance', 'role:registrar,evaluator,program_head,nstp_director'])->group(function () {
    Route::post('/search-student', [UserController::class, 'searchStudent'])->name('search-student');
});
