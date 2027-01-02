<?php

use App\Http\Controllers\GradeController;
use App\Http\Controllers\GradeUploadController;
use Illuminate\Support\Facades\Route;


Route::middleware(['auth', 'maintenance'])->group(function () {

    Route::middleware(['role:program_head,nstp_director,gened_coordinator'])->group(function () {
        Route::get('/submitted-grades', [GradeController::class, 'viewSubmittedGrades'])->name('submitted-grades');
        Route::post('/nstp/faculty-list/submitted-grades', [GradeController::class, 'getNstpFacultyListSubmittedGrades'])->name('nstp.faculty-list.submitted-grades');

        Route::get('/submitted-grades/{schoolYear}/{semester}/{facultyId}', [GradeController::class, 'viewFacultySubjects'])->name('grades.faculty.subjects');
        Route::get('/nstp/faculty-submitted-subjects/{schoolYearId}/{facultyId}', [GradeController::class, 'getNstpFacultySubmittedSubjects'])->name('nstp.faculty-submitted-subjects');

        Route::get('/submitted-grades/{schoolYear}/{semester}/{facultyId}/{sectionSubjectId}', [GradeController::class, 'viewSubjectStudents'])->name('faculty.subject.students');
    });

    Route::middleware(['role:nstp_director'])->group(function () {
        Route::post('/nstp/verify-grades/{period}/{sectionId}', [GradeController::class, 'nstpVerifyGrades'])->name('nstp.verify-grades');
        Route::post('/nstp/take-back/{period}/{sectionId}', [GradeController::class, 'nstpTakeBackGrades'])->whereIn('period', ['midterm', 'final'])->whereNumber('sectionId')->name('nstp.take-back');
        Route::post('/nstp/unverify-grades/{period}/{sectionId}', [GradeController::class, 'nstpUnverifyGrades'])->name('nstp.unverify-grades');

        Route::post('/nstp/reject-grades/{period}/{sectionId}', [GradeController::class, 'nstpRejectGrades'])->name('nstp.reject-grades');
        Route::post('/nstp/unreject-grades/{period}/{sectionId}', [GradeController::class, 'nstpUnrejectGrades'])->name('nstp.unreject-grades');
    });

    // Each of them for their own teachers (App\Services\OwnDepartment).
    Route::middleware(['role:program_head,gened_coordinator,nstp_director'])->group(function () {
        Route::post('/faculty-list/submitted-grades', [GradeController::class, 'getFacultyListSubmittedGrades'])->name('faculty-list.submitted-grades');

        Route::post('/submitted-grades/{schoolYear}/{semester}/{facultyId}', [GradeController::class, 'getFacultySubjects'])->name('grades.faculty.subjects');

        Route::post('/submitted-grades/subject-students', [GradeController::class, 'viewFacultySubjectStudents'])->name('faculty.subjects.students');

        // Route::post('/submitted-grades/verify/{yearSectionSubjectsId}', [GradeController::class, 'verifyGrades'])->name('verify.grades');

        // verify grades
        Route::post('/submitted-grades/verify-midterm/{yearSectionSubjectsId}', [GradeController::class, 'verifyMidtermGrades'])->name('verify.grades.midterm');
        Route::post('/submitted-grades/verify-final/{yearSectionSubjectsId}', [GradeController::class, 'verifyFinalGrades'])->name('verify.grades.final');

        // reject grades
        Route::post('/submitted-grades/reject-midterm/{yearSectionSubjectsId}', [GradeController::class, 'rejectMidtermGrades'])->name('reject.grades-midterm');
        Route::post('/submitted-grades/reject-final/{yearSectionSubjectsId}', [GradeController::class, 'rejectFinalGrades'])->name('reject.grades-final');
        Route::post('/verified-grades/unreject-midterm/{yearSectionSubjectsId}', [GradeController::class, 'unrejectMidtermGrades'])->name('unreject.grades-midterm');
        Route::post('/verified-grades/unreject-final/{yearSectionSubjectsId}', [GradeController::class, 'unrejectFinalGrades'])->name('unreject.grades-final');

        // unverify grades
        // Route::post('/verify-student-grades/cancel/{yearSectionSubjectsId}', [GradeController::class, 'cancelVerifyGrade'])->name('grade-verification.cancel');
        Route::post('/verify-student-grades/unverify-midterm/{yearSectionSubjectsId}', [GradeController::class, 'unverifyMidtermGrade'])->name('grade-verification.unverify-midterm');
        Route::post('/verify-student-grades/unverify-final/{yearSectionSubjectsId}', [GradeController::class, 'unverifyFinalGrade'])->name('grade-verification.unverify-final');
    });

    Route::middleware(['registrar'])->group(function () {
        Route::post('/approve-request', [GradeController::class, 'approveRequest'])->name('approve-request');
        Route::post('/reject-request', [GradeController::class, 'rejectRequest'])->name('reject-request');

        Route::get('/verified-grades', [GradeController::class, 'viewVerifiedGrades'])->name('verified-grades');

        // When teachers can upload midterm and final grades, per school year.
        Route::get('/grade-upload/{schoolYearId}', [GradeUploadController::class, 'show'])->whereNumber('schoolYearId')->name('grade-upload.show');
        Route::patch('/grade-upload/{schoolYearId}', [GradeUploadController::class, 'update'])->whereNumber('schoolYearId')->name('grade-upload.update');
        Route::patch('/grade-upload/{schoolYearId}/midterm-deploy', [GradeUploadController::class, 'updateMidtermDeploy'])->whereNumber('schoolYearId')->name('grade-upload.midterm-deploy');
        // More time for some teachers, after upload has closed for the others.
        Route::whereNumber('schoolYear')->whereIn('period', ['midterm', 'final'])->group(function () {
            Route::get('/grade-upload/{schoolYear}/{period}/waiting', [GradeUploadController::class, 'waiting'])->name('grade-upload.waiting');
            Route::post('/grade-upload/{schoolYear}/{period}/more-time', [GradeUploadController::class, 'giveMoreTime'])->name('grade-upload.more-time');
            Route::delete('/grade-upload/{schoolYear}/{period}/more-time/{teacherId}', [GradeUploadController::class, 'endMoreTime'])->whereNumber('teacherId')->name('grade-upload.end-more-time');
        });
        Route::get('/grade-submission-overview/{schoolYearId}', [GradeController::class, 'gradeSubmissionOverview'])->whereNumber('schoolYearId')->name('grade-submission.overview');

        Route::get('/verified-grades/{schoolYear}/{semester}/{facultyId}', [GradeController::class, 'viewFacultyVerifiedSubjects'])->name('verified.faculty.subjects');
        Route::post('/verified-grades/{schoolYear}/{semester}/{facultyId}', [GradeController::class, 'getFacultyVerifiedSubjects'])->name('verified.faculty.subjects');

        Route::get('/verified-grades/{schoolYear}/{semester}/{facultyId}/{yearSectionSubjectsId}', [GradeController::class, 'viewVerifiedSubjectStudents'])->name('verified.faculty.subject.students');
        Route::post('/verified-grades/subject-students', [GradeController::class, 'viewFacultyVerifiedSubjectStudents'])->name('faculty.verified.subjects.students');

        Route::get('/change-requests', [GradeController::class, 'changeRequestView'])->name('change-requests');
        Route::post('/change-requests-list', [GradeController::class, 'changeRequestList'])->name('change-requests-list');

        // Deploying grades
        Route::post('/verified-grades/deploy/{yearSectionSubjectsId}', [GradeController::class, 'deployGrades'])->name('deploy.grades');
        Route::post('/deploy/midterm-grades/{yearSectionSubjectsId}', [GradeController::class, 'deployMidtermGrades'])->name('deploy.midterm-grades');
        Route::post('/hold/{period}-grades/{yearSectionSubjectsId}', [GradeController::class, 'holdGrades'])->whereIn('period', ['midterm', 'final'])->whereNumber('yearSectionSubjectsId')->name('hold.grades');
        Route::get('/deploy-all/{schoolYearId}', [GradeController::class, 'deployAllPreview'])->whereNumber('schoolYearId')->name('deploy-all.preview');
        Route::post('/deploy-all', [GradeController::class, 'deployAll'])->name('deploy-all');
        Route::post('/deploy/final-grades/{yearSectionSubjectsId}', [GradeController::class, 'deployFinalGrades'])->name('deploy.final-grades');

        Route::post('/undeploy/midterm-grades/{yearSectionSubjectsId}', [GradeController::class, 'undeployMidtermGrades'])->name('undeploy.midterm-grades');
        Route::post('/undeploy/final-grades/{yearSectionSubjectsId}', [GradeController::class, 'undeployFinalGrades'])->name('undeploy.final-grades');
    });

    Route::middleware(['auth', 'maintenance'])->group(function () {
        Route::post('/program-head-name/{yearSectionSubjectsId}', [GradeController::class, 'programHeadName'])->name('program-head-name');
        Route::post('/nstp-director-name', [GradeController::class, 'nstpDirectorName'])->name('nstp-director-name');
    });

    Route::middleware(['role:program_head,registrar,evaluator,faculty,student,nstp_faculty,gened_faculty'])->group(function () {
        Route::get('/subjects-list', [GradeController::class, 'gradesSubjectsList'])->name('subjects-list');
        Route::post('/instructor-subjects', [GradeController::class, 'instructorSubjects'])->name('instructor-subjects');

        Route::get('/subjects-list/{id}', [GradeController::class, 'instructorSubjectsViewSubject'])->name('instructor-subjects.view-subject');

        Route::get('/requests', [GradeController::class, 'gradesInstructorRequests'])->name('requests');
        Route::post('/requests-list', [GradeController::class, 'requestsList'])->name('instructor-requests-list');
        Route::get('/requests-list/{hashedGradeEditRequestsId}', [GradeController::class, 'viewEditRequest'])->name('reject-request.view');
        Route::post('/edit-request-grades', [GradeController::class, 'getEditRequestGrades'])->name('edit-request-grades');

        Route::post('/submit-edit-request-changes', [GradeController::class, 'submitEditRequestChanges'])->name('submit-edit-request-changes');
    });
});
