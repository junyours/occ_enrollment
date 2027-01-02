<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\ClassGroupController;
use App\Http\Controllers\InstructorClasses\ClassController;
use App\Http\Controllers\InstructorDashboardController;
use App\Http\Controllers\StudentAttendanceController;
use App\Http\Controllers\StudentDashboardController;
use App\Http\Controllers\StudentTodoController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'maintenance', 'role:' . implode(',', InstructorDashboardController::ROLES)])->group(function () {
    Route::get('/instructor/dashboard', [InstructorDashboardController::class, 'view'])->name('instructor.dashboard');
    // Tell a student about their absences in a row.
    Route::post('/instructor/students/{studentSubjectId}/absence-notice', [InstructorDashboardController::class, 'notifyAbsences'])
        ->whereNumber('studentSubjectId')
        ->name('instructor.absence-notice');
});

Route::middleware(['auth', 'maintenance', 'role:program_head,evaluator,faculty,student,registrar,nstp_faculty,gened_faculty'])->group(function () {
    Route::get('/classes', [ClassController::class, 'view'])->name('classes');
    Route::post('/api/get-faculty-classes/{schoolYearId}', [ClassController::class, 'getFacultyClasses'])->name('get.faculty.classes');

    Route::get('/classes/classroom/{id}', [ClassController::class, 'viewClass'])->name('classes.classroom.yearsection');
    Route::get('/classes/classroom/{id}/assignments/{assignmentId}', [ClassController::class, 'viewAssignment'])
        ->whereNumber('assignmentId')
        ->name('classes.classroom.assignment');
    Route::post('/classes/classroom/{id}/students', [ClassController::class, 'getStudents'])->name('class.students');

    Route::post('/upload-student-grades/{yearSectionSubjectsId}', [ClassController::class, 'updateStudentsGrades'])->name('upload.students.grades');
    Route::patch('/student-grade/midterm/{yearSectionSubjectsId}/{studentId}', [ClassController::class, 'updateStudentMidtermGrade'])->name('student.midterm.grade');
    Route::patch('/student-grade/final/{yearSectionSubjectsId}/{studentId}', [ClassController::class, 'updateStudentFinalGrade'])->name('student.final.grade');

    // Submit all
    Route::post('/submit-student-grades/{yearSectionSubjectsId}', [ClassController::class, 'submitGrade'])->name('grade-submission.submit');

    // MIDTERM and FINAL grade submission
    Route::post('/submit-student-midterm-grades/{yearSectionSubjectsId}', [ClassController::class, 'submitMidtermGrade'])->name('grade-submission.submit-midterm-grade');
    Route::post('/cancel-student-midterm-grades/{yearSectionSubjectsId}', [ClassController::class, 'cancelMidtermSubmission'])->name('grade-submission.cancel-midterm-grade');
    Route::post('/submit-student-final-grades/{yearSectionSubjectsId}', [ClassController::class, 'submitFinalGrade'])->name('grade-submission.submit-final-grade');
    Route::post('/cancel-student-final-grades/{yearSectionSubjectsId}', [ClassController::class, 'cancelFinalSubmission'])->name('grade-submission.cancel-final-grade');

    // Request Edit for MIDTERM and FINAL grades
    Route::post('/request-edit-student-midterm-grades/{yearSectionSubjectsId}', [ClassController::class, 'requestEditMidtermSubmission'])->name('grades.request-edit.midterm-grade');
    Route::post('/cancel/request-edit-student-midterm-grades/{requestId}', [ClassController::class, 'cancelRequestEditMidtermSubmission'])->name('grades.request-edit-cancel.midterm-grade');
    Route::post('/request-edit-student-final-grades/{yearSectionSubjectsId}', [ClassController::class, 'requestEditFinalSubmission'])->name('grades.request-edit.final-grade');
    Route::post('/cancel/request-edit-student-final-grades/{requestId}', [ClassController::class, 'cancelRequestEditFinalSubmission'])->name('grades.request-edit-cancel.final-grade');

    Route::post('/grades/edit-request-status/{id}', [ClassController::class, 'getGradeRequestStatus'])->name('grades.edit-request-status');

    Route::post('/submit-student-grades/cancel/{yearSectionSubjectsId}', [ClassController::class, 'cancelGrade'])->name('grade-submission.cancel');

    Route::get('/classes/classroom/{id}/students/download', [ClassController::class, 'downloadStudentsExcel'])->name('class.students.download');

    Route::get('/classes/nstp-enrollment/{component}/{id}/', [ClassController::class, 'viewNstpEnrollment'])->name('nstp-enrollment');
    Route::post('/classes/nstp-enrollment/{component}/{id}/', [ClassController::class, 'getComponentSections'])->name('nstp-enrollment');
    Route::post('/classes/nstp-enrollment/enroll', [ClassController::class, 'enroll'])->name('nstp-enrollment.enroll');

    Route::get('/classes/nstp-classroom/{id}', [ClassController::class, 'viewNstpClass'])->name('classes.classroom.yearsection');
    Route::post('/nstp-students/{id}', [ClassController::class, 'nstpStudents'])->name('nstp.students');


    Route::patch('/nstp-student-update-grade/{field}/{id}', [ClassController::class, 'nstpStudentUpdateGrade'])->name('nstp.student-update-grade');

    Route::post('/nstp-grades/submit-grades/{period}/{nstpSectionId}', [ClassController::class, 'submitNstpStudentGrades'])->name('nstp-grades.submit-grades');
    Route::post('/nstp-grades/cancel-submission/{period}/{nstpSectionId}', [ClassController::class, 'cancelSubmission'])->name('nstp-grades.cancel-submission');

    Route::post('/nstp-class/grade-submission-details/{id}', [ClassController::class, 'nstpGradeSubmissionDetails'])->name('nstp-class.grade-submission-details');
});

// Those who check the grades (App\Services\OwnDepartment) see how far they are too.
Route::middleware(['auth', 'maintenance', 'role:program_head,evaluator,faculty,student,registrar,nstp_faculty,gened_faculty,gened_coordinator,nstp_director'])
    ->post('/grade-submissions/settings/{id}', [ClassController::class, 'gradeSubmissionSettings']);

Route::middleware(['auth', 'maintenance', 'role:evaluator,faculty,registrar,nstp_director,nstp_faculty,gened_faculty'])->group(function () {
    Route::post('/nstp-students-grades/{id}', [ClassController::class, 'nstpStudentsGrades'])->name('nstp.students-grades');
    Route::get('/nstp-section/grade-submission-status/{id}', [ClassController::class, 'nstpSectionGradeSubmissionStatus'])->name('nstp-section.grade-submission-status');
});

Route::middleware(['auth', 'maintenance', 'student'])->group(function () {
    // The student's home page (App\Services\StudentDashboard).
    Route::get('/student/dashboard', [StudentDashboardController::class, 'view'])->name('student.dashboard');

    Route::post('/enrollment-record', [ClassController::class, 'getStudentEnrollmentRecord'])->name('enrollment-record');
    Route::post('/api/get-student-classes', [ClassController::class, 'getStudentClasses'])->name('student.classes');

    Route::post('/get-student-course-section', [ClassController::class, 'getStudentCourseSection'])->name('student.course-section');

    // Unfinished classwork across the student's classes (App\Services\StudentTodo).
    Route::post('/student/todo', [StudentTodoController::class, 'index'])->name('student.todo');

    // The signed-in student's own attendance in one class.
    Route::get('/classes/{classId}/attendance/mine', [StudentAttendanceController::class, 'show'])
        ->whereNumber('classId')
        ->name('student.class-attendance');

    // The signed-in student's own groups in one class (App\Support\ClassGroups).
    Route::get('/classes/{classId}/groups/mine', [ClassGroupController::class, 'mine'])
        ->whereNumber('classId')
        ->name('student.class-groups');
});

Route::middleware(['auth', 'role:faculty,program_head,evaluator,gened_faculty'])->group(function () {
    Route::post('/class-gradings', [ClassController::class, 'classGradings'])->name('class-gradings');
    Route::post('/assessment-scores', [ClassController::class, 'assessmentScores'])->name('assessment-scores');
    Route::post('/assessment-info', [ClassController::class, 'assessmentInfo'])->name('assessment-info');

    Route::post('/assessment/add', [ClassController::class, 'addAssessment'])->name('assessment.add');
    Route::delete('/assessments/{id}', [ClassController::class, 'destroy'])->middleware('auth')->whereNumber('id')->name('assessments.destroy');

    Route::post('/assessment-scores/save', [ClassController::class, 'saveScore'])->name('assessment-scores.save');
    Route::post('/assessment-max-score/save', [ClassController::class, 'saveMaximum'])->name('assessment-max-score.save');
    Route::post('/assessment-name/save', [ClassController::class, 'update'])->name('assessment-name.save');

    Route::post(
        '/manage-grading/categories/update',
        [ClassController::class, 'saveCategory']
    )->name('manage-grading.category.update');

    Route::post(
        '/manage-grading/categories/create',
        [ClassController::class, 'saveCategory']
    )->name('manage-grading.category.create');

    Route::post(
        '/manage-grading/categories/move',
        [ClassController::class, 'moveCategory']
    )->name('manage-grading.category.move');

    Route::post(
        '/manage-grading/exam/maximum',
        [ClassController::class, 'saveExamMaximum']
    )->name('manage-grading.exam.maximum');

    Route::get('/classes/{classId}/grade-summary', [ClassController::class, 'show'])
        ->middleware('auth')
        ->whereNumber('classId')
        ->name('grade-summary.show');

    Route::get(
        '/grading/exams/{id}/scores',
        [ClassController::class, 'index']
    )
        ->whereNumber('id')
        ->name('exam-scores.index');

    Route::post(
        '/grading/exam-scores',
        [ClassController::class, 'store']
    )->name('exam-scores.save');

    // Saved student groups; the class's instructor only (App\Support\ClassGroups).
    Route::prefix('classes/{classId}/groups')
        ->where(['classId' => '[0-9]+'])
        ->name('class-groups.')
        ->group(function () {
            Route::get('/', [ClassGroupController::class, 'index'])->name('index');
            Route::post('/', [ClassGroupController::class, 'store'])->name('store');
            Route::put('/{setId}', [ClassGroupController::class, 'update'])->whereNumber('setId')->name('update');
            Route::delete('/{setId}', [ClassGroupController::class, 'destroy'])->whereNumber('setId')->name('destroy');
            Route::post('/{setId}/restore', [ClassGroupController::class, 'restore'])->whereNumber('setId')->name('restore');
        });

    Route::prefix('classes/{classId}/attendance')
        ->where(['classId' => '[0-9]+'])
        ->name('class-attendance.')
        ->group(function () {
            Route::get('/', [AttendanceController::class, 'index'])->name('index');
            Route::get('/export', [AttendanceController::class, 'exportData'])->name('export');
            Route::get('/points', [AttendanceController::class, 'showPoints'])->name('points');
            Route::put('/points', [AttendanceController::class, 'savePoints'])->name('points.save');
            Route::put('/term', [AttendanceController::class, 'saveTerm'])->name('term.save');
            Route::post('/sessions', [AttendanceController::class, 'store'])->name('store');
            Route::get('/sessions/{sessionId}', [AttendanceController::class, 'show'])->whereNumber('sessionId')->name('show');
            Route::post('/sessions/{sessionId}/start', [AttendanceController::class, 'start'])->whereNumber('sessionId')->name('start');
            Route::put('/sessions/{sessionId}/records', [AttendanceController::class, 'save'])->whereNumber('sessionId')->name('save');
            Route::patch('/sessions/{sessionId}/status', [AttendanceController::class, 'setStatus'])->whereNumber('sessionId')->name('status');
            Route::patch('/sessions/{sessionId}/period', [AttendanceController::class, 'setPeriod'])->whereNumber('sessionId')->name('period');
            Route::post('/sessions/{sessionId}/lock', [AttendanceController::class, 'lock'])->whereNumber('sessionId')->name('lock');
        });
});
