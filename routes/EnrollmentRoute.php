<?php

use App\Http\Controllers\Enrollment\ClassScheduling\EnrollmentClassSchedulingController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Enrollment\EnrollmentCourseSectionController;
use App\Http\Controllers\Enrollment\EnrollmentCheckController;
use App\Http\Controllers\Enrollment\OverlappingClassesController;
use App\Http\Controllers\Enrollment\RegularStudentsController;
use App\Http\Controllers\Enrollment\SubjectsToRetakeController;
use App\Http\Controllers\Enrollment\StudentAuditController;
use App\Http\Controllers\Enrollment\SubjectChangeController;
use App\Http\Controllers\Enrollment\EnrollmentStatisticsController;
use App\Http\Controllers\Registrar\RegistrarDashboardController;
use App\Http\Controllers\SchoolYear\SchoolYearController;

Route::middleware(['auth', 'maintenance', 'role:program_head,registrar,evaluator'])->group(function () {
    Route::get('/enrollment-statistics', [EnrollmentStatisticsController::class, 'view'])->name('enrollment.statistics');
    Route::post('/api/get-enrollment-statistics', [EnrollmentStatisticsController::class, 'getEnrollmentStatistics'])->name('get.enrollment.statistics');
    Route::post('/api/enrollment-statistics/not-back', [EnrollmentStatisticsController::class, 'getNotBack'])->name('enrollment.statistics.not-back');

    // The students who have two classes at the same time.
    Route::get('/overlapping-classes', [OverlappingClassesController::class, 'view'])->name('enrollment.overlapping-classes');
    Route::get('/api/overlapping-classes/{schoolYear}', [OverlappingClassesController::class, 'students'])->whereNumber('schoolYear')->name('enrollment.overlapping-classes.students');

    Route::get('/dashboard', [RegistrarDashboardController::class, 'view'])->name('dashboard');
});

Route::middleware(['auth', 'maintenance', 'role:program_head,evaluator'])->group(function () {
    // Who can take a whole section next, and who has a failed or dropped subject.
    Route::get('/regular-students', [RegularStudentsController::class, 'view'])->name('enrollment.regular-students');
    Route::get('/api/regular-students/{schoolYear}', [RegularStudentsController::class, 'students'])->whereNumber('schoolYear')->name('enrollment.regular-students.students');
    // What students failed or dropped, and whether the semester has a class for them.
    Route::get('/subjects-to-take-again', [SubjectsToRetakeController::class, 'view'])->name('enrollment.subjects-to-retake');
    Route::get('/api/subjects-to-take-again/{schoolYear}', [SubjectsToRetakeController::class, 'subjects'])->whereNumber('schoolYear')->name('enrollment.subjects-to-retake.subjects');
});

Route::middleware(['auth', 'maintenance', 'role:program_head,registrar,evaluator,nstp_director'])->group(function () {
    Route::get('/enrollment/{id}', [EnrollmentCourseSectionController::class, 'view'])->name('enrollment.view');
    Route::post('/enrollment/{id}/{schoolYearId}', [EnrollmentCourseSectionController::class, 'getEnrollmentCourseSections'])->name('get.enrollment.course.section');

    Route::get('/enrollment/{id}/class/{yearlevel}', [EnrollmentCourseSectionController::class, 'viewClass'])->name('enrollment.view.class');

    Route::get('/enrollment/{id}/students/{yearlevel}', [EnrollmentCourseSectionController::class, 'viewStudents'])->name('enrollment.view.students');

    Route::get('/enrollment/{id}/students/{yearlevel}/subjects', [EnrollmentCourseSectionController::class, 'viewStudentSubjects'])->name('enrollment.view.student.subjects');
    Route::get('/enrollment/{id}/students/{yearlevel}/cor', [EnrollmentCourseSectionController::class, 'viewStudentCor'])->name('enrollment.view.student.cor');
    Route::post('/enrollment/student-info/cor/{courseId}/{section}/{yearlevel}/{studentIdNo}/{schoolYearId}', [EnrollmentCourseSectionController::class, 'getStudentEnrollmentInfo'])->name('enrollment.student.info.cor');
    Route::post('/student/cor/{enrolledStudentId}', [EnrollmentCourseSectionController::class, 'getStudentCor'])->name('student.cor');
    Route::post('/enrollment/corinfo/mark-printed', [EnrollmentCourseSectionController::class, 'corMarkPrinted'])->name('enrollment.corinfo.mark-printed');
    Route::post('/enrollment/corinfo', [EnrollmentCourseSectionController::class, 'corInfo'])->name('enrollment.corinfo');

    Route::get('/enrollment/{id}/enroll-student/{yearlevel}', [EnrollmentCourseSectionController::class, 'viewEnrollStudent'])->name('enrollment.view.enroll-student');
    Route::get('/enrollment/{id}/cor/{yearlevel}', [EnrollmentCourseSectionController::class, 'viewCORList'])->name('enrollment.view.cor');

    Route::post('/enrollment/{id}/enroll-student/{yearlevel}', [EnrollmentCourseSectionController::class, 'getEnrolledStudentList'])->name('get.enrolled.student.list');
    Route::post('/enrollment/enroll-student/{studID}/{yearSectionId}/{typeID}/{startDate}', [EnrollmentCourseSectionController::class, 'enrollStudent'])->name('enroll-student');
    Route::post('/enrollment/yearlevel/sections/{yearSectionId}', [EnrollmentCourseSectionController::class, 'getSections'])->name('yearlevel.sections');
    Route::post('/enrollment/move-student/{enrolledStudentId}/{yearSectionId}', [EnrollmentCourseSectionController::class, 'moveStudent'])->name('move.student');

    Route::get('/enrollment/download/{schoolYearId}/{courseId}/{yearlevel}/{section}', [EnrollmentCourseSectionController::class, 'downloadSectionStudents'])->name('download.section.students');


    Route::post('/api/enrollment/get-student-subjects', [EnrollmentCourseSectionController::class, 'getStudentSubjects'])->name('get.student.subjects');
    Route::post('/api/enrollment/add/subject/{schoolYearId}/{studentId}/{classId}', [EnrollmentCourseSectionController::class, 'addSubject'])->name('enrollment.add.subject');
    Route::delete('/api/enrollment/delete/subject/{studentSubjectId}', [EnrollmentCourseSectionController::class, 'deleteSubject'])->name('enrollment.delete.subject');
    Route::post('/api/enrollment/student-info/{schoolYearId}/{studentID}', [EnrollmentCourseSectionController::class, 'studentInfo'])->name('enrollment.student.info');

    Route::post('/enrollment/save-staged-subjects', [EnrollmentCourseSectionController::class, 'saveStageSubjects'])->name('enrollment.save.staged-subjects');
    // Who changed the student's subjects, and what removing some would delete (App\Services\SubjectChanges).
    Route::post('/enrollment/subject-history', [SubjectChangeController::class, 'history'])->name('enrollment.subject-history');
    Route::post('/enrollment/subject-removals', [SubjectChangeController::class, 'removals'])->name('enrollment.subject-removals');
    // Prerequisites, already passed and the same subject twice (App\Services\EnrollmentCheck).
    Route::post('/enrollment/check-classes', [EnrollmentCheckController::class, 'check'])->name('enrollment.check');
    // What the student failed or dropped before, with the classes to take it again in (App\Services\SubjectsToRetake).
    Route::post('/enrollment/student-retakes', [EnrollmentCheckController::class, 'retakes'])->name('enrollment.student-retakes');
    Route::post('/enrollment/student-curriculum', [EnrollmentCheckController::class, 'setCurriculum'])->name('enrollment.student-curriculum');
    Route::post('/enrollment/student-status', [EnrollmentCheckController::class, 'studentStatus'])->name('enrollment.student-status');
    // Student Grades, by curriculum: grades laid over the student's curriculum, and grades matched by hand.
    Route::post('/student-grades/curriculum', [StudentAuditController::class, 'audit'])->name('student-grades.curriculum');
    Route::post('/student-grades/match', [StudentAuditController::class, 'match'])->name('student-grades.match');
    Route::post('/student-grades/pending-matches', [StudentAuditController::class, 'pending'])->name('student-grades.pending');
    Route::post('/student-grades/match/{match}/approve', [StudentAuditController::class, 'approve'])->whereNumber('match')->name('student-grades.match.approve');
    Route::post('/student-grades/match/{match}/reject', [StudentAuditController::class, 'reject'])->whereNumber('match')->name('student-grades.match.reject');
    Route::post('/student-grades/match/{match}/undo', [StudentAuditController::class, 'undo'])->whereNumber('match')->name('student-grades.match.undo');

    Route::post('/api/subjects-classes', [EnrollmentCourseSectionController::class, 'subjectClasses'])->name('subject.classes');

    Route::delete('/enrollment/unenroll/{id}', [EnrollmentCourseSectionController::class, 'unenroll'])->name('enrollment.unenroll');

    Route::post('/api/get-enrollment-rooms-schedules/{schoolYearId}/{departmentId}', [EnrollmentClassSchedulingController::class, 'getEnrollmentRoomsSchedules'])->name('enrollment.get.enrollment.rooms.schedules');
    Route::post('/api/get-enrollment-faculties-schedules/{schoolYearId}/{departmentId}', [EnrollmentClassSchedulingController::class, 'getEnrollmentFacultiesSchedules'])->name('enrollment.get.faculties-schedules');
    Route::post('/api/get-enrollment-subjects-schedules/{schoolYearId}/{departmentId}', [EnrollmentClassSchedulingController::class, 'getEnrollmentSubjectsSchedules'])->name('enrollment.get.subjects-schedules');

    Route::post('/enrollment-get-student-type/{id}', [EnrollmentClassSchedulingController::class, 'getStudentType'])->name('enrollment.student-type');
    Route::post('/enrollment-set-student-type/{id}', [EnrollmentClassSchedulingController::class, 'setStudentType'])->name('enrollment.set-student-type');

    Route::get('/student-grades', [EnrollmentClassSchedulingController::class, 'viewStudentGrades'])->name('enrollment.student-grades');
    Route::post('/student-grades/search', [EnrollmentClassSchedulingController::class, 'searchStudentGrades'])->name('enrollment.student-grades.search');

    Route::post('/enrollment/all-subjects', [EnrollmentClassSchedulingController::class, 'searchSubjects'])->name('enrollment.all-available-subjects');
});

Route::middleware(['auth', 'maintenance', 'registrar'])->group(function () {
    // The lists behind the dashboard's "See classes" buttons.
    Route::get('/api/dashboard/classes-without-teacher', [RegistrarDashboardController::class, 'classesWithoutTeacher'])->name('dashboard.classes-without-teacher');
    Route::get('/api/dashboard/unfinished-classes', [RegistrarDashboardController::class, 'unfinishedClasses'])->name('dashboard.unfinished-classes');

    Route::post('/schoolyear/view-subject-students/{schoolYearId}', [EnrollmentCourseSectionController::class, 'viewSubjectStudents'])->name('enrollment.schoolyear.view-subject-students');
    Route::post('/schoolyear/subjects/{schoolYearId}', [EnrollmentCourseSectionController::class, 'getSubjects'])->name('enrollment.schoolyear.subjects-list');
    Route::get('/enrollment/schoolyear/{schoolYearId}/subject/{subjectId}/students-download', [EnrollmentCourseSectionController::class, 'downloadSubjectStudents'])->name('enrollment.subject.students-download');
});

Route::get('/enrollment-dashboard', [SchoolYearController::class, 'viewEnrollmentDashboard'])->name('guest.enrollment.dashboard');
Route::post('/guest/enrollment-data', [SchoolYearController::class, 'enrollmentData']);
