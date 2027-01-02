<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Faculty;
use App\Models\GradeEditRequest;
use App\Models\GradeSubmission;
use App\Models\NstpGradeSubmission;
use App\Models\NstpSection;
use App\Models\SchoolYear;
use App\Models\Semester;
use App\Models\StudentSubject;
use App\Models\Subject;
use App\Models\User;
use App\Models\UserInformation;
use App\Models\YearSection;
use App\Models\YearSectionSubjects;
use App\Services\FinalRating;
use App\Services\GradeDeployment;
use App\Services\GradeReview;
use App\Services\GradeUploadExtensions;
use App\Services\GradeUploadGate;
use App\Services\NstpActivityLog;
use App\Services\OwnDepartment;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class GradeController extends Controller
{
    /** The page warned about another date, or about none, when it was opened. */
    private const RELOAD_TO_VERIFY = 'When verified midterm grades are deployed has changed. Refresh the page to see the date, then verify them again.';

    public function viewSubmittedGrades()
    {
        $user = Auth::user();

        if ($user->user_role === 'nstp_director') {
            return Inertia::render('Grades/Nstp/SubmittedGrades');
        }

        return Inertia::render('Grades/SubmittedGrades');
    }

    public function getFacultyListSubmittedGrades(Request $request)
    {
        $own = Auth::user()->user_role === 'gened_coordinator'
            ? fn ($query) => $query->where('users.user_role', 'gened_faculty')
            // The program head's own department, whichever one the page asks for.
            : fn ($query) => $query->whereNotIn('users.user_role', array_keys(OwnDepartment::OFFICES))
                ->whereIn('faculty.department_id', Faculty::where('faculty_id', Auth::id())->whereNotNull('department_id')->pluck('department_id'));

        $instructors = Faculty::where($own)
            ->select(
                'faculty.faculty_id',
                'users.user_id_no',
                'user_information.first_name',
                'user_information.middle_name',
                'user_information.last_name',
                DB::raw("CONCAT(user_information.last_name, ', ', user_information.first_name, ' ',
            IF(user_information.middle_name IS NOT NULL AND user_information.middle_name != '',
                CONCAT(SUBSTRING(user_information.middle_name, 1, 1), '.'),
                '')
            ) AS name"),
                DB::raw('
                SUM(
                    (grade_submissions.midterm_status = "submitted")
                    + (grade_submissions.final_status = "submitted")
                    ) AS submitted_count
            ')
            )
            ->join('users', 'users.id', '=', 'faculty.faculty_id')
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->join('year_section_subjects', 'users.id', '=', 'year_section_subjects.faculty_id')
            ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
            ->leftJoin('grade_submissions', 'year_section_subjects.id', '=', 'grade_submissions.year_section_subjects_id')
            ->where('year_section.school_year_id', '=', $request->schoolYearId)
            ->groupBy(
                'faculty.faculty_id',
                'users.user_id_no',
                'user_information.last_name',
                'user_information.first_name',
                'user_information.middle_name'
            )
            ->orderBy('last_name', 'ASC')
            ->withCount([
                'yearSectionSubjects as subjects_count' => function ($q) use ($request) {
                    $q->whereHas('yearSection', function ($qs) use ($request) {
                        $qs->where('school_year_id', $request->schoolYearId);
                    });
                }
            ])
            ->withCount([
                'gradeSubmissions as midterm_valid_count' => function ($q) use ($request) {
                    $q->whereHas('yearSectionSubject.yearSection', function ($qs) use ($request) {
                        $qs->where('school_year_id', $request->schoolYearId);
                    })->whereIn('midterm_status', ['verified', 'deployed']);
                },

                'gradeSubmissions as final_valid_count' => function ($q) use ($request) {
                    $q->whereHas('yearSectionSubject.yearSection', function ($qs) use ($request) {
                        $qs->where('school_year_id', $request->schoolYearId);
                    })->whereIn('final_status', ['verified', 'deployed']);
                },
            ])
            ->get();

        return response()->json($instructors, 200);
    }

    public function getNstpFacultyListSubmittedGrades(Request $request)
    {
        $facultyList = User::select(
            'nstp_section_schedules.faculty_id',
            'users.user_id_no',
            'user_information.first_name',
            'user_information.middle_name',
            'user_information.last_name',
            DB::raw('
                SUM(
                    (nstp_grade_submissions.midterm_status = "submitted")
                    + (nstp_grade_submissions.final_status = "submitted")
                    ) AS submitted_count
            '),
            DB::raw('
                SUM(nstp_grade_submissions.midterm_status IN ("verified", "deployed")) AS midterm_verified_count,
                SUM(nstp_grade_submissions.final_status IN ("verified", "deployed")) AS final_verified_count
            ')
        )
            ->where('nstp_sections.school_year_id', $request->schoolYearId)
            ->join('nstp_section_schedules', 'users.id', '=', 'nstp_section_schedules.faculty_id')
            ->join('nstp_sections', 'nstp_sections.id', '=', 'nstp_section_schedules.nstp_section_id')
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->leftJoin('nstp_grade_submissions', 'nstp_sections.id', '=', 'nstp_grade_submissions.nstp_section_id')
            ->groupBy(
                'nstp_section_schedules.faculty_id',
                'users.id',
                'users.user_id_no',
                'user_information.first_name',
                'user_information.middle_name',
                'user_information.last_name'
            )
            ->orderBy('last_name', 'ASC')
            ->withCount([
                'NstpSectionSchedule as subjects_count' => function ($q) use ($request) {
                    $q->whereHas('NstpSection', function ($qs) use ($request) {
                        $qs->where('school_year_id', $request->schoolYearId);
                    });
                }
            ])
            ->get()
            ->toBase()
            ->concat($this->otherClassesOfNstpFaculty($request->integer('schoolYearId')))
            ->groupBy('faculty_id')
            ->map(fn (Collection $rows) => [
                ...collect($rows[0])->all(),
                ...collect(['submitted_count', 'midterm_verified_count', 'final_verified_count', 'subjects_count'])
                    ->mapWithKeys(fn (string $count) => [$count => (int) $rows->sum($count)]),
            ])
            ->sortBy('last_name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return response()->json($facultyList);
    }

    /** The classes outside NSTP of the NSTP faculty, which the director checks too, counted for each of them. */
    private function otherClassesOfNstpFaculty(int $schoolYearId, ?int $instructorId = null): Collection
    {
        return DB::table('users')
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->join('year_section_subjects', 'users.id', '=', 'year_section_subjects.faculty_id')
            ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
            ->leftJoin('grade_submissions', 'year_section_subjects.id', '=', 'grade_submissions.year_section_subjects_id')
            ->where('users.user_role', 'nstp_faculty')
            ->where('year_section.school_year_id', $schoolYearId)
            ->when($instructorId, fn ($query) => $query->where('users.id', $instructorId))
            ->groupBy('users.id', 'users.user_id_no', 'first_name', 'middle_name', 'last_name')
            ->select('users.id as faculty_id', 'users.user_id_no', 'first_name', 'middle_name', 'last_name')
            ->selectRaw("SUM((CASE WHEN midterm_status = 'submitted' THEN 1 ELSE 0 END) + (CASE WHEN final_status = 'submitted' THEN 1 ELSE 0 END)) AS submitted_count")
            ->selectRaw("SUM(CASE WHEN midterm_status IN ('verified', 'deployed') THEN 1 ELSE 0 END) AS midterm_verified_count")
            ->selectRaw("SUM(CASE WHEN final_status IN ('verified', 'deployed') THEN 1 ELSE 0 END) AS final_verified_count")
            ->selectRaw('COUNT(*) AS subjects_count')
            ->get();
    }

    public function getNstpFacultySubmittedSubjects($schoolYearId, $facultyId)
    {
        $subjects = NstpSection::select(
            'component_name',
            'section',
            'midterm_submitted_at',
            'midterm_verified_at',
            'midterm_status',
            'final_submitted_at',
            'final_verified_at',
            'final_status',
        )
            ->selectRaw(
                "SHA2(nstp_sections.id, 256) as hashed_nstp_section_id"
            )
            ->where('nstp_sections.school_year_id', '=', $schoolYearId)
            ->where('nstp_section_schedules.faculty_id', '=', $facultyId)
            ->join('nstp_components', 'nstp_components.id', '=', 'nstp_sections.nstp_component_id')
            ->join('nstp_section_schedules', 'nstp_sections.id', '=', 'nstp_section_schedules.nstp_section_id')
            ->join('nstp_grade_submissions', 'nstp_sections.id', '=', 'nstp_grade_submissions.nstp_section_id')
            ->get();

        // Late: submitted after that period's grade upload closed.
        $schoolYear = SchoolYear::find($schoolYearId);
        $moreTime = app(GradeUploadExtensions::class)->of((int) $schoolYearId, (int) $facultyId);

        foreach ($subjects as $subject) {
            foreach (SchoolYear::GRADE_PERIODS as $period) {
                $subject->setAttribute("{$period}_late", (bool) $schoolYear?->isLateSubmission($period, $subject->getAttribute("{$period}_submitted_at"), $moreTime[$period] ?? null));
            }
        }

        return response()->json($subjects);
    }

    public function viewFacultySubjects($schoolYear, $semester, $facultyId, Request $request, OwnDepartment $ownDepartment)
    {
        $years = explode('-', $schoolYear);

        if (!$years) {
            return Inertia::render('Errors/ErrorPage', [
                'status' => 404,
                'title' => 'School year not found',
                'message' => 'Did you change the URL? Please contact admin if not.',
            ])->toResponse($request)->setStatusCode(404);
        }

        $semesterInfo = Semester::where('semester_name', '=', $semester)->first();

        if (!$semesterInfo) {
            return Inertia::render('Errors/ErrorPage', [
                'status' => 404,
                'title' => 'Semester not found',
                'message' => 'Did you change the URL? Please contact admin if not.',
            ])->toResponse($request)->setStatusCode(404);
        }

        $schoolYear = SchoolYear::where('start_year', '=', $years[0])
            ->select('school_years.id', 'start_year', 'end_year', 'semester_name')
            ->where('end_year', '=', $years[1])
            ->where('semester_id', '=', $semesterInfo->id)
            ->join('semesters', 'semesters.id', '=', 'school_years.semester_id')
            ->first();

        if (!$schoolYear) {
            return Inertia::render('Errors/ErrorPage', [
                'status' => 404,
                'title' => 'School year not found',
                'message' => 'Did you change the URL? Please contact admin if not.',
            ])->toResponse($request)->setStatusCode(404);
        }

        $faculty = User::where('user_id_no', '=', $facultyId)
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->select(
                'users.id',
                'users.user_id_no',
                'user_information.first_name',
                'user_information.middle_name',
                'user_information.last_name',
                DB::raw(
                    "CONCAT(
                    first_name, ' ',
                    IF(middle_name IS NOT NULL AND middle_name != '', CONCAT(middle_name, ' '), ''),
                    last_name
                    ) AS name"
                )
            )
            ->first();

        if (!$faculty) {
            return Inertia::render('Errors/ErrorPage', [
                'status' => 404,
                'title' => 'Faculty not found',
                'message' => 'Did you change the URL? Please contact admin if not.',
            ])->toResponse($request)->setStatusCode(404);
        }

        $user = Auth::user();

        if ($user->user_role === 'nstp_director') {
            return Inertia::render('Grades/Nstp/FacultySubjects', [
                'schoolYear' => $schoolYear,
                'faculty' => $faculty,
                'hasOtherClasses' => $this->otherClassesOfNstpFaculty($schoolYear->id, $faculty->id)->isNotEmpty(),
            ]);
        }

        $ownDepartment->guardGradesOfInstructor($faculty->id);

        return Inertia::render('Grades/FacultySubjects', [
            'schoolYear' => $schoolYear,
            'faculty' => $faculty,
        ]);
    }

    public function getFacultySubjects(Request $request, OwnDepartment $ownDepartment)
    {
        $facultyId = $request->integer('facultyId');
        $ownDepartment->guardGradesOfInstructor($facultyId);

        $subjects = YearSectionSubjects::select(
            'class_code',
            'year_section_subjects.id',
            'descriptive_title',
            'submitted_at',
            'verified_at',
            'is_submitted',
            'is_verified',
            'is_rejected',
            'is_deployed',
            'deployed_at',
            'course_name_abbreviation',
            'year_level_id',
            'section',
            'midterm_status',
            'midterm_submitted_at',
            'midterm_verified_at',
            'final_status',
            'final_submitted_at',
            'final_verified_at',
        )
            ->selectRaw(
                "SHA2(year_section_subjects.id, 256) as hashed_year_section_subject_id"
            )
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->where('faculty_id', '=', $facultyId)
            ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->join('grade_submissions', 'year_section_subjects.id', '=', 'grade_submissions.year_section_subjects_id')
            ->where('school_year_id', '=', $request->schoolYearId)
            ->get();

        return response()->json($subjects, 200);
    }

    public function viewSubjectStudents($schoolYear, $semester, $facultyId, $sectionSubjectId, Request $request, OwnDepartment $ownDepartment, GradeDeployment $deployment)
    {
        $years = explode('-', $schoolYear);

        if (!$years) {
            return Inertia::render('Errors/ErrorPage', [
                'status' => 404,
                'title' => 'School year not found',
                'message' => 'Did you change the URL? Please contact admin if not.',
            ])->toResponse($request)->setStatusCode(404);
        }

        $semesterInfo = Semester::where('semester_name', '=', $semester)->first();

        if (!$semesterInfo) {
            return Inertia::render('Errors/ErrorPage', [
                'status' => 404,
                'title' => 'Semester not found',
                'message' => 'Did you change the URL? Please contact admin if not.',
            ])->toResponse($request)->setStatusCode(404);
        }

        $schoolYear = SchoolYear::where('start_year', '=', $years[0])
            ->select('school_years.id', 'start_year', 'end_year', 'semester_name')
            ->where('end_year', '=', $years[1])
            ->where('semester_id', '=', $semesterInfo->id)
            ->join('semesters', 'semesters.id', '=', 'school_years.semester_id')
            ->first();

        if (!$schoolYear) {
            return Inertia::render('Errors/ErrorPage', [
                'status' => 404,
                'title' => 'School year not found',
                'message' => 'Did you change the URL? Please contact admin if not.',
            ])->toResponse($request)->setStatusCode(404);
        }

        $userRole = Auth::user()->user_role;

        $faculty = User::where('user_id_no', '=', $facultyId)
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->first();

        if (!$faculty) {
            return Inertia::render('Errors/ErrorPage', [
                'status' => 404,
                'title' => 'Faculty not found',
                'message' => 'Did you change the URL? Please contact admin if not.',
            ])->toResponse($request)->setStatusCode(404);
        }

        // An NSTP section and another class can have the same number, so the link says which it is.
        if ($userRole == 'nstp_director' && ! $request->boolean('other')) {
            $nstpSection = NstpSection::whereRaw("SHA2(nstp_sections.id, 256) = ?", [$sectionSubjectId])
                ->select('nstp_sections.*', 'nstp_components.component_name')
                ->join('nstp_section_schedules', 'nstp_sections.id', '=', 'nstp_section_schedules.nstp_section_id')
                ->join('nstp_components', 'nstp_components.id', '=', 'nstp_sections.nstp_component_id')
                ->first();

            if (!$nstpSection) {
                return Inertia::render('Errors/ErrorPage', [
                    'status' => 404,
                    'title' => 'Section not found',
                    'message' => 'Did you change the URL? Please contact admin if not.',
                ])->toResponse($request)->setStatusCode(404);
            }

            return Inertia::render('Grades/Nstp/SectionStudents', [
                'nstpSection' => $nstpSection,
                'faculty' => $faculty,
                'midtermDeploy' => $deployment->plan($deployment->days($nstpSection->school_year_id)),
                'isCurrentSemester' => SchoolYear::whereKey($nstpSection->school_year_id)->where('is_current', true)->exists(),
            ]);
        }

        $ownDepartment->guardGradesOfInstructor($faculty->user_id);

        $subject = YearSectionSubjects::select('course_name_abbreviation', 'section', 'year_level_id', 'year_section_subjects.id', 'descriptive_title', 'submitted_at', 'verified_at', 'is_submitted', 'is_verified', 'is_rejected', 'is_deployed', 'deployed_at')
            ->whereRaw("SHA2(year_section_subjects.id, 256) = ?", [$sectionSubjectId])
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->join('grade_submissions', 'year_section_subjects.id', '=', 'grade_submissions.year_section_subjects_id')
            ->first();

        $ownDepartment->guardGradesOfClass($subject?->id);

        return Inertia::render('Grades/SubjectStudentLIst', [
            'faculty' => $faculty,
            'subject' => $subject,
            'midtermDeploy' => $subject ? $deployment->plan($deployment->daysOfClass($subject->id)) : null,
            // In summer, students see their grades without evaluating first (StudentRecord).
            'needsEvaluation' => $semesterInfo->id !== 3,
        ]);
    }

    /** Midterm grades are deployed by themselves some working days after this, or right away (GradeDeployment). */
    public function nstpVerifyGrades($period, $sectionId, Request $request, GradeDeployment $deployment)
    {
        // 1. Validate period early
        if (!in_array($period, ['midterm', 'final'])) {
            return;
        }

        $submission = NstpGradeSubmission::where('nstp_section_id', '=', $sectionId)->first();
        if (!$submission) {
            return;
        }

        $nstpSection = NstpSection::where('nstp_sections.id', '=', $sectionId)
            ->join('nstp_components', 'nstp_components.id', '=', 'nstp_sections.nstp_component_id')
            ->first();

        $userInfo = UserInformation::where('user_id', '=', Auth::id())->first();

        $name = format_name(
            [
                'first_name'  => $userInfo->first_name,
                'middle_name' => $userInfo->middle_name,
                'last_name'   => $userInfo->last_name,
            ],
            ['format' => 'LFM']
        );

        $days = $period === 'midterm' ? $deployment->days($nstpSection->school_year_id) : null;

        if ($days !== null && ($request->input('deploy_days') === null || $request->integer('deploy_days') !== $days)) {
            return response()->json(['message' => self::RELOAD_TO_VERIFY], 409);
        }

        $verification = $days === null
            ? ['verify', $sectionId, $period, ["{$period}_verified_at" => now()]]
            : $this->midtermVerification($days, $sectionId, $deployment);

        if ($refused = $this->reviewNstpGrades(...$verification)) {
            return $refused;
        }

        if ($days === 0) {
            $deployment->afterNstpDeploy((int) $sectionId, $period);
        }

        log_activity(
            "nstp_{$period}_grades_verified",
            $submission,
            "{$name} verified " . ($days === 0 ? 'and deployed ' : '') . "{$period} grades for NSTP " . strtoupper($nstpSection->component_name) . "-{$nstpSection->section}",
            ['period' => $period, 'section_id' => $sectionId]
        );
    }

    /**
     * Takes this semester's deployed grades back from the students, to be
     * checked again. The registrar has no page for NSTP grades, so the
     * director does it.
     */
    public function nstpTakeBackGrades(string $period, $sectionId)
    {
        $nstpSection = NstpSection::where('nstp_sections.id', $sectionId)
            ->join('nstp_components', 'nstp_components.id', '=', 'nstp_sections.nstp_component_id')
            ->firstOrFail();

        if (!SchoolYear::whereKey($nstpSection->school_year_id)->where('is_current', true)->exists()) {
            return response()->json(['message' => "Only this semester’s {$period} grades can be taken back."], 409);
        }

        if ($refused = $this->reviewNstpGrades('take back', $sectionId, $period, ["{$period}_verified_at" => null, "{$period}_deployed_at" => null])) {
            return $refused;
        }

        $userInfo = UserInformation::where('user_id', Auth::id())->first();
        $name = format_name([
            'first_name'  => $userInfo->first_name,
            'middle_name' => $userInfo->middle_name,
            'last_name'   => $userInfo->last_name,
        ], ['format' => 'LFM']);

        log_activity(
            "nstp_{$period}_grades_taken_back",
            NstpGradeSubmission::where('nstp_section_id', $sectionId)->first(),
            "{$name} took back {$period} grades for NSTP " . strtoupper($nstpSection->component_name) . "-{$nstpSection->section}",
            ['period' => $period, 'section_id' => $sectionId]
        );
    }

    public function nstpUnverifyGrades($period, $sectionId)
    {
        if (!in_array($period, ['midterm', 'final'])) {
            return;
        }

        $submission = NstpGradeSubmission::where('nstp_section_id', $sectionId)->first();
        if (!$submission) {
            return;
        }

        $nstpSection = NstpSection::where('nstp_sections.id', $sectionId)
            ->join('nstp_components', 'nstp_components.id', '=', 'nstp_sections.nstp_component_id')
            ->first();

        $userInfo = UserInformation::where('user_id', Auth::id())->first();

        $name = format_name(
            [
                'first_name'  => $userInfo->first_name,
                'middle_name' => $userInfo->middle_name,
                'last_name'   => $userInfo->last_name,
            ],
            ['format' => 'LFM']
        );

        $details = ["{$period}_verified_at" => null] + ($period === 'midterm' ? ['midterm_deploy_at' => null] : []);

        if ($refused = $this->reviewNstpGrades('unverify', $sectionId, $period, $details)) {
            return $refused;
        }

        log_activity(
            "nstp_{$period}_grades_unverified",
            $submission,
            "{$name} unverified {$period} grades for NSTP " . strtoupper($nstpSection->component_name) . "-{$nstpSection->section}",
            ['period' => $period, 'section_id' => $sectionId]
        );
    }

    public function nstpRejectGrades($period, $sectionId, Request $request)
    {
        if (!in_array($period, ['midterm', 'final'])) {
            return;
        }

        $submission = NstpGradeSubmission::where('nstp_section_id', $sectionId)->first();
        if (!$submission) {
            return;
        }

        $nstpSection = NstpSection::where('nstp_sections.id', $sectionId)
            ->join('nstp_components', 'nstp_components.id', '=', 'nstp_sections.nstp_component_id')
            ->first();

        $userInfo = UserInformation::where('user_id', Auth::id())->first();

        $name = format_name(
            [
                'first_name'  => $userInfo->first_name,
                'middle_name' => $userInfo->middle_name,
                'last_name'   => $userInfo->last_name,
            ],
            ['format' => 'LFM']
        );

        if ($refused = $this->reviewNstpGrades('reject', $sectionId, $period, ["{$period}_rejection_message" => $request->message])) {
            return $refused;
        }

        log_activity(
            "nstp_{$period}_grades_rejected",
            $submission,
            "{$name} rejected {$period} grades for NSTP " . strtoupper($nstpSection->component_name) . "-{$nstpSection->section} with message \"{$request->message}\"",
            [
                'period'     => $period,
                'section_id' => $sectionId,
                'reason'     => $request->message
            ]
        );
    }

    public function nstpUnrejectGrades($period, $sectionId)
    {
        if (!in_array($period, ['midterm', 'final'])) {
            return;
        }

        $submission = NstpGradeSubmission::where('nstp_section_id', $sectionId)->first();
        if (!$submission) {
            return;
        }

        $nstpSection = NstpSection::where('nstp_sections.id', $sectionId)
            ->join('nstp_components', 'nstp_components.id', '=', 'nstp_sections.nstp_component_id')
            ->first();

        $userInfo = UserInformation::where('user_id', Auth::id())->first();

        $name = format_name(
            [
                'first_name'  => $userInfo->first_name,
                'middle_name' => $userInfo->middle_name,
                'last_name'   => $userInfo->last_name,
            ],
            ['format' => 'LFM']
        );

        if ($refused = $this->reviewNstpGrades('unreject', $sectionId, $period, ["{$period}_rejection_message" => null])) {
            return $refused;
        }

        log_activity(
            "nstp_{$period}_grades_unrejected",
            $submission,
            "{$name} unrejected {$period} grades for NSTP " . strtoupper($nstpSection->component_name) . "-{$nstpSection->section}",
            ['period' => $period, 'section_id' => $sectionId]
        );
    }
    
    public function viewFacultySubjectStudents(Request $request, OwnDepartment $ownDepartment)
    {
        $classId = $request->integer('yearSectionSubjectsId');
        $ownDepartment->guardGradesOfClass($classId);

        $students = StudentSubject::select(
            'users.id',
            'user_id_no',
            'first_name',
            'middle_name',
            'last_name',
            'midterm_grade',
            'final_grade',
        )
            ->where('year_section_subjects_id', '=', $classId)
            ->join('enrolled_students', 'enrolled_students.id', '=', 'student_subjects.enrolled_students_id')
            ->join('users', 'users.id', '=', 'enrolled_students.student_id')
            ->leftJoin('user_information', 'users.id', '=', 'user_information.user_id')
            ->orderBy('last_name', 'ASC')
            ->get();

        return response()->json($students, 200);
    }

    /** Takes a review step for a class. Null when it's done, otherwise back to the page with why it wasn't. */
    private function reviewGrades(string $step, $classId, string $period, array $details)
    {
        $classId = (int) $classId;
        app(OwnDepartment::class)->guardGradesOfClass($classId);

        $submission = GradeSubmission::where('year_section_subjects_id', $classId);
        $refusal = app(GradeReview::class)->take($step, clone $submission, $period, $details);

        if ($refusal !== null) {
            return back()->withErrors(['grades' => $refusal]);
        }

        if (Auth::user()->user_role === 'nstp_director') {
            $this->recordDirectorsReview($step, $submission->first(), $classId, $period);
        }

        return null;
    }

    /** What the NSTP director does is recorded, here as for the NSTP sections. */
    private function recordDirectorsReview(string $step, GradeSubmission $submission, int $classId, string $period): void
    {
        $class = YearSectionSubjects::whereKey($classId)
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->first(['descriptive_title', 'course_name_abbreviation', 'year_level_id', 'section']);

        [$action, $did] = match ($step) {
            'verify' => ['verified', 'verified'],
            'verify and deploy' => ['verified', 'verified and deployed'],
            'unverify' => ['unverified', 'unverified'],
            'reject' => ['rejected', 'rejected'],
            'unreject' => ['unrejected', 'unrejected'],
        };

        app(NstpActivityLog::class)->record(
            "{$period}_grades_{$action}",
            $submission,
            "{$did} {$period} grades of {$class->descriptive_title} for {$class->course_name_abbreviation}-{$class->year_level_id}{$class->section}",
            ['period' => $period, 'class_id' => $classId]
        );
    }

    /** The same for an NSTP class, as a JSON reply. */
    private function reviewNstpGrades(string $step, $sectionId, string $period, array $details)
    {
        $refusal = app(GradeReview::class)->take($step, NstpGradeSubmission::where('nstp_section_id', $sectionId), $period, $details);

        return $refusal === null ? null : response()->json(['message' => $refusal], 409);
    }

    // public function verifyGrades($yearSectionSubjectsId)
    // {
    //     GradeSubmission::where('year_section_subjects_id', '=', $yearSectionSubjectsId)
    //         ->update([
    //             'is_verified' => 1,
    //             'verified_at' => now(),
    //         ]);
    // }

    /** Midterm grades are deployed by themselves some working days after this, or right away (GradeDeployment). */
    public function verifyMidtermGrades($yearSectionSubjectsId, Request $request, GradeDeployment $deployment)
    {
        $days = $deployment->daysOfClass((int) $yearSectionSubjectsId);

        if ($request->input('deploy_days') === null || $request->integer('deploy_days') !== $days) {
            return back()->withErrors(['grades' => self::RELOAD_TO_VERIFY]);
        }

        if ($refused = $this->reviewGrades(...$this->midtermVerification($days, $yearSectionSubjectsId, $deployment))) {
            return $refused;
        }

        if ($days === 0) {
            $deployment->afterDeploy((int) $yearSectionSubjectsId, 'midterm');
        }
    }

    /** The step, class, period and details that verify a midterm: deployed now, or on its date. */
    private function midtermVerification(int $days, $classId, GradeDeployment $deployment): array
    {
        return $days === 0
            ? ['verify and deploy', $classId, 'midterm', ['midterm_verified_at' => now(), 'midterm_deployed_at' => now(), 'midterm_deploy_at' => null]]
            : ['verify', $classId, 'midterm', ['midterm_verified_at' => now(), 'midterm_deploy_at' => $deployment->date($days)]];
    }

    public function verifyFinalGrades($yearSectionSubjectsId)
    {
        return $this->reviewGrades('verify', $yearSectionSubjectsId, 'final', ['final_verified_at' => now()]);
    }

    // public function rejectGrades($yearSectionSubjectsId, Request $request)
    // {
    //     GradeSubmission::where('year_section_subjects_id', '=', $yearSectionSubjectsId)
    //         ->update([
    //             'is_rejected' => 1,
    //             'midterm_rejection_message' => $request->message,
    //         ]);
    // }

    public function rejectMidtermGrades($yearSectionSubjectsId, Request $request)
    {
        return $this->reviewGrades('reject', $yearSectionSubjectsId, 'midterm', ['midterm_rejection_message' => $request->message]);
    }

    public function rejectFinalGrades($yearSectionSubjectsId, Request $request)
    {
        return $this->reviewGrades('reject', $yearSectionSubjectsId, 'final', ['final_rejection_message' => $request->message]);
    }

    public function unrejectMidtermGrades($yearSectionSubjectsId)
    {
        return $this->reviewGrades('unreject', $yearSectionSubjectsId, 'midterm', ['midterm_rejection_message' => null]);
    }

    public function unrejectFinalGrades($yearSectionSubjectsId)
    {
        return $this->reviewGrades('unreject', $yearSectionSubjectsId, 'final', ['final_rejection_message' => null]);
    }

    // public function cancelVerifyGrade($yearSectionSubjectsId)
    // {
    //     GradeSubmission::where('year_section_subjects_id', '=', $yearSectionSubjectsId)
    //         ->update([
    //             'verified_at' => null,
    //             'is_verified' => 0,
    //         ]);
    // }

    public function unVerifyMidtermGrade($yearSectionSubjectsId)
    {
        return $this->reviewGrades('unverify', $yearSectionSubjectsId, 'midterm', ['midterm_verified_at' => now(), 'midterm_deploy_at' => null, 'midterm_held' => false]);
    }
    public function unVerifyFinalGrade($yearSectionSubjectsId)
    {
        return $this->reviewGrades('unverify', $yearSectionSubjectsId, 'final', ['final_verified_at' => now(), 'final_held' => false]);
    }

    public function instructorListSubmittion()
    {
        return Inertia::render('Grades/SubmittedGrades');
    }

    public function viewVerifiedGrades()
    {
        return Inertia::render('Grades/VerifiedGrades');
    }

    /**
     * The registrar's Grade Submission list: each teacher with classes in the
     * school year and, per period, how many of their classes aren't submitted
     * yet (including ones sent back), are submitted and waiting for
     * verification, are ready to deploy, are deployed, and were submitted late.
     */
    public function gradeSubmissionOverview(int $schoolYearId)
    {
        $schoolYear = SchoolYear::findOrFail($schoolYearId);

        // The latest profile row per user, so old rows don't repeat a teacher.
        $profiles = DB::table('user_information')
            ->select('user_id')
            ->selectRaw('MAX(id) AS id')
            ->groupBy('user_id');

        $classes = DB::table('year_section_subjects as ys')
            ->join('year_section as sec', 'sec.id', '=', 'ys.year_section_id')
            ->join('users as u', 'u.id', '=', 'ys.faculty_id')
            ->leftJoinSub($profiles, 'profile', 'profile.user_id', '=', 'u.id')
            ->leftJoin('user_information as ui', 'ui.id', '=', 'profile.id')
            ->leftJoin('grade_submissions as gs', 'gs.year_section_subjects_id', '=', 'ys.id')
            ->where('sec.school_year_id', $schoolYear->id)
            // The NSTP faculty have no department, so no faculty row either.
            ->where(fn ($query) => $query->where('u.user_role', 'nstp_faculty')->orWhereExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('faculty')
                ->whereColumn('faculty.faculty_id', 'ys.faculty_id')))
            ->get([
                'ys.id',
                'u.id as faculty_id',
                'u.user_id_no',
                'ui.first_name',
                'ui.middle_name',
                'ui.last_name',
                'gs.midterm_status',
                'gs.midterm_submitted_at',
                'gs.final_status',
                'gs.final_submitted_at',
            ]);

        $counts = fn() => ['not_submitted' => 0, 'submitted' => 0, 'ready' => 0, 'deployed' => 0, 'late' => 0];
        $teachers = [];
        $moreTime = app(GradeUploadExtensions::class)->all($schoolYear->id);

        foreach ($classes as $class) {
            $id = (int) $class->faculty_id;

            $teachers[$id] ??= [
                'faculty_id' => $id,
                'user_id_no' => $class->user_id_no,
                'name' => $this->listName($class),
                'classes' => 0,
                'midterm' => $counts(),
                'final' => $counts(),
            ];
            $teachers[$id]['classes']++;

            foreach (SchoolYear::GRADE_PERIODS as $period) {
                // No submission row yet means nobody opened the class: a draft.
                $state = match ($class->{"{$period}_status"} ?? 'draft') {
                    'submitted' => 'submitted',
                    'verified' => 'ready',
                    'deployed' => 'deployed',
                    default => 'not_submitted',
                };
                $teachers[$id][$period][$state]++;

                if ($state !== 'not_submitted' && $schoolYear->isLateSubmission($period, $class->{"{$period}_submitted_at"}, $moreTime[$id][$period] ?? null)) {
                    $teachers[$id][$period]['late']++;
                }
            }
        }

        $teachers = array_values($teachers);
        usort($teachers, fn($a, $b) => strcasecmp($a['name'], $b['name']));

        return response()->json([
            'school_year_id' => (int) $schoolYear->id,
            'teachers' => $teachers,
        ]);
    }

    // "Abuloc, Jezeil A.": all-caps or all-lowercase parts are title-cased;
    // names already written in mixed case (McArthur) are kept.
    private function listName(object $person): string
    {
        $tidy = function (?string $value): string {
            $value = trim((string) $value);

            return $value === mb_strtoupper($value) || $value === mb_strtolower($value)
                ? mb_convert_case($value, MB_CASE_TITLE, 'UTF-8')
                : $value;
        };

        $last = $tidy($person->last_name);
        $first = $tidy($person->first_name);
        $middle = $tidy($person->middle_name);
        $initial = $middle !== '' ? ' ' . mb_substr($middle, 0, 1) . '.' : '';

        if ($last === '' && $first === '') {
            return 'Unnamed teacher';
        }

        return trim("{$last}, {$first}{$initial}", ' ,');
    }

    public function viewFacultyVerifiedSubjects($schoolYear, $semester, $facultyId)
    {
        $years = explode('-', $schoolYear);

        $semesterInfo = Semester::where('semester_name', '=', $semester)->first();

        $schoolYear = SchoolYear::where('start_year', '=', $years[0])
            ->select('school_years.id', 'start_year', 'end_year', 'semester_name')
            ->where('end_year', '=', $years[1])
            ->where('semester_id', '=', $semesterInfo->id)
            ->join('semesters', 'semesters.id', '=', 'school_years.semester_id')
            ->first();

        $faculty = User::where('user_id_no', '=', $facultyId)
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->select(
                'users.id',
                'users.user_id_no',
                DB::raw(
                    "CONCAT(
                    first_name, ' ',
                    IF(middle_name IS NOT NULL AND middle_name != '', CONCAT(middle_name, ' '), ''),
                    last_name
                    ) AS name"
                )
            )
            ->first();

        return Inertia::render('Grades/VerifiedFacultySubjects', [
            'schoolYear' => $schoolYear,
            'faculty' => $faculty,
        ]);
    }

    public function getFacultyVerifiedSubjects(Request $request)
    {
        $subjects = YearSectionSubjects::select(
            'year_section_subjects.id',
            'descriptive_title',
            'midterm_status',
            'midterm_submitted_at',
            'midterm_verified_at',
            'midterm_deploy_at',
            'midterm_held',
            'final_held',
            'midterm_deployed_at',
            'final_status',
            'final_submitted_at',
            'final_verified_at',
            'final_rejection_message',
            'final_deployed_at',
            'course_name_abbreviation',
            'year_level_id',
            'section',
        )
            ->selectRaw(
                "SHA2(year_section_subjects.id, 256) as hashed_year_section_subject_id"
            )
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->where('faculty_id', '=', $request->facultyId)
            ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->join('grade_submissions', 'year_section_subjects.id', '=', 'grade_submissions.year_section_subjects_id')
            ->where('school_year_id', '=', $request->schoolYearId)
            ->get();

        // Late: submitted after that period's grade upload closed.
        $schoolYear = SchoolYear::find($request->schoolYearId);
        $moreTime = app(GradeUploadExtensions::class)->of((int) $request->schoolYearId, (int) $request->facultyId);

        foreach ($subjects as $subject) {
            foreach (SchoolYear::GRADE_PERIODS as $period) {
                $subject->setAttribute("{$period}_late", (bool) $schoolYear?->isLateSubmission($period, $subject->getAttribute("{$period}_submitted_at"), $moreTime[$period] ?? null));
            }
        }

        return response()->json($subjects, 200);
    }

    public function viewVerifiedSubjectStudents($schoolYear, $semester, $facultyId, $yearSectionSubjectsId)
    {
        $subject = YearSectionSubjects::select(
            'course_name_abbreviation',
            'subject_code',
            'section',
            'year_level_id',
            'year_section_subjects.id',
            'descriptive_title',
            'submitted_at',
            'verified_at',
            'is_submitted',
            'is_verified',
            'is_rejected',
            'is_deployed',
            'deployed_at'
        )
            ->whereRaw("SHA2(year_section_subjects.id, 256) = ?", [$yearSectionSubjectsId])
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->join('grade_submissions', 'year_section_subjects.id', '=', 'grade_submissions.year_section_subjects_id')
            ->first();

        $faculty = User::where('user_id_no', '=', $facultyId)
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->select('first_name', 'middle_name', 'last_name')
            ->first();

        $years = explode('-', $schoolYear);

        $semesterInfo = Semester::where('semester_name', '=', $semester)->first();

        $schoolYear = SchoolYear::where('start_year', '=', $years[0])
            ->select('school_years.id', 'start_year', 'end_year', 'semester_name')
            ->where('end_year', '=', $years[1])
            ->where('semester_id', '=', $semesterInfo->id)
            ->join('semesters', 'semesters.id', '=', 'school_years.semester_id')
            ->first();

        $yearSectionSubjects = YearSectionSubjects::whereRaw("SHA2(year_section_subjects.id, 256) = ?", [$yearSectionSubjectsId])
            ->first();

        $courseSection = YearSection::join('course', 'course.id', '=', 'year_section.course_id')
            ->where('year_section.id', $yearSectionSubjects->year_section_id)
            ->first();

        return Inertia::render(
            'Grades/VerifiedSubjectStudentLIst',
            [
                'subject' => $subject,
                'faculty' => $faculty,
                'schoolYear' => $schoolYear,
                'courseSection' => $courseSection->course_name_abbreviation . '-' . $courseSection->year_level_id . $courseSection->section,
                'subjectCode' => $subject->subject_code,
                'descriptiveTitle' => $subject->descriptive_title,
            ]
        );
    }

    public function viewFacultyVerifiedSubjectStudents(Request $request)
    {
        $students = StudentSubject::select(
            'users.id',
            'user_id_no',
            'first_name',
            'middle_name',
            'last_name',
            'midterm_grade',
            'final_grade',
        )
            ->where('year_section_subjects_id', '=', $request->yearSectionSubjectsId)
            ->join('enrolled_students', 'enrolled_students.id', '=', 'student_subjects.enrolled_students_id')
            ->join('users', 'users.id', '=', 'enrolled_students.student_id')
            ->leftJoin('user_information', 'users.id', '=', 'user_information.user_id')
            ->orderBy('last_name', 'ASC')
            ->get();

        return response()->json($students, 200);
    }

    public function changeRequestView()
    {
        return Inertia::render('Grades/ChangeRequests');
    }

    public function changeRequestList(Request $request)
    {

        $requestsList = GradeEditRequest::select(
            'grade_edit_requests.id',
            'year_section_subjects_id',
            'period',
            'status',
            'request_date',
            'rejection_date',
            'approval_date',
            'submission_date',
            'rejection_message',
            'changes',
            'course_name_abbreviation',
            'year_level_id',
            'section',
            'descriptive_title',
            'first_name',
            'middle_name',
            'last_name',
        )
            ->where('school_year_id', '=', $request->schoolYearId)
            ->join('year_section_subjects', 'year_section_subjects.id', '=', 'grade_edit_requests.year_section_subjects_id')
            ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->join('users', 'users.id', '=', 'year_section_subjects.faculty_id')
            ->leftJoin('user_information', 'users.id', '=', 'user_information.user_id')
            ->orderBy('request_date', 'ASC')
            ->get();

        return response()->json($requestsList);
    }

    // public function deployGrades($yearSectionSubjectsId)
    // {
    //     GradeSubmission::where('year_section_subjects_id', '=', $yearSectionSubjectsId)
    //         ->update([
    //             'is_deployed' => 1,
    //             'deployed_at' => now(),
    //         ]);
    // }

    public function deployMidtermGrades($yearSectionSubjectsId)
    {
        return $this->deployGradesFor((int) $yearSectionSubjectsId, 'midterm');
    }


    public function deployFinalGrades($yearSectionSubjectsId)
    {
        return $this->deployGradesFor((int) $yearSectionSubjectsId, 'final');
    }

    /** Releases a period's grades to the class's students, and tells them. */
    private function deployGradesFor(int $classId, string $period)
    {
        // Once taken back, midterm grades don't deploy themselves again.
        $details = ["{$period}_deployed_at" => now(), "{$period}_held" => false] + ($period === 'midterm' ? ['midterm_deploy_at' => null] : []);

        if ($refused = $this->reviewGrades('deploy', $classId, $period, $details)) {
            return $refused;
        }

        app(GradeDeployment::class)->afterDeploy($classId, $period);
    }

    /** Leaves verified grades out of "Deploy all", and midterm grades off their date, until the registrar deploys them. */
    public function holdGrades(string $period, int $yearSectionSubjectsId)
    {
        $held = GradeSubmission::where('year_section_subjects_id', $yearSectionSubjectsId)
            ->where("{$period}_status", 'verified')
            ->where("{$period}_held", false)
            ->update(["{$period}_held" => true] + ($period === 'midterm' ? ['midterm_deploy_at' => null] : []));

        return $held > 0 ? null : back()->withErrors(['grades' => ucfirst($period) . ' grades aren’t waiting to be deployed any more.']);
    }

    /** What "Deploy all" would take for a school year, or one teacher, and what it leaves alone and why. */
    public function deployAllPreview(Request $request, int $schoolYearId, GradeDeployment $deployment)
    {
        $data = $request->validate(['period' => ['required', 'in:midterm,final'], 'teacher' => ['nullable', 'integer']]);
        $groups = $deployment->verified($schoolYearId, $data['period'], isset($data['teacher']) ? (int) $data['teacher'] : null)->groupBy('state');
        $ready = $groups->get('ready', collect());

        return response()->json([
            'classes' => $ready->where('kind', 'class')->pluck('id')->values(),
            'sections' => $ready->where('kind', 'nstp')->pluck('id')->values(),
            'teachers' => $ready->pluck('teacher_id')->filter()->unique()->count(),
            'students' => $ready->sum('students'),
            'dated' => $groups->get('dated', collect())->count(),
            'skipped' => $groups->get('held', collect())->concat($groups->get('missing', collect()))->map(fn($row) => [
                'key' => "{$row->kind}-{$row->id}",
                'title' => $row->title,
                'section' => strtoupper($row->program) . '-' . $row->year_level . $row->section,
                'teacher' => $row->teacher_id ? $this->listName($row) : null,
                'reason' => $row->state,
                'missing' => (int) $row->missing,
                // Its own page; the registrar has none for NSTP.
                'page' => $row->kind === 'class' && $row->teacher_id_no ? ['teacher' => $row->teacher_id_no, 'class' => hash('sha256', (string) $row->id)] : null,
            ])->values(),
        ]);
    }

    /** One batch of "Deploy all": the page sends what the registrar confirmed, a few classes at a time. */
    public function deployAll(Request $request, GradeDeployment $deployment)
    {
        $data = $request->validate([
            'period' => ['required', 'in:midterm,final'],
            'classes' => ['array', 'max:20'],
            'classes.*' => ['integer'],
            'sections' => ['array', 'max:20'],
            'sections.*' => ['integer'],
        ]);

        return response()->json(['deployed' => $deployment->deployMany($data['period'], $data['classes'] ?? [], $data['sections'] ?? [])]);
    }

    /** Takes a period's grades back from the students, to be deployed again later. */
    private function undeployGradesFor(int $classId, string $period)
    {
        // Held, so "Deploy all" doesn't send them out again.
        if ($refused = $this->reviewGrades('undeploy', $classId, $period, ["{$period}_deployed_at" => null, "{$period}_held" => true])) {
            return $refused;
        }

        // The saved rating goes until the final grades are released again.
        FinalRating::syncClass($classId);
    }

    public function undeployMidtermGrades($yearSectionSubjectsId)
    {
        return $this->undeployGradesFor((int) $yearSectionSubjectsId, 'midterm');
    }


    public function undeployFinalGrades($yearSectionSubjectsId)
    {
        return $this->undeployGradesFor((int) $yearSectionSubjectsId, 'final');
    }

    /** The "Checked by" name of the grade sheet: the office the instructor belongs to, or else the dean of the class's program. */
    public function programHeadName($yearSectionSubjectsId)
    {
        $class = YearSectionSubjects::where('year_section_subjects.id', '=', $yearSectionSubjectsId)
            ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->leftJoin('users', 'users.id', '=', 'year_section_subjects.faculty_id')
            ->first(['department_id', 'user_role']);

        $role = OwnDepartment::checkerOf($class->user_role);

        $checker = User::select('first_name', 'middle_name', 'last_name')
            ->where('user_role', '=', $role)
            ->when($role === 'program_head', fn ($query) => $query
                ->join('faculty', 'users.id', '=', 'faculty.faculty_id')
                ->where('department_id', '=', $class->department_id))
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->first();

        return response()->json([
            ...($checker?->only('first_name', 'middle_name', 'last_name') ?? []),
            'title' => ['gened_coordinator' => 'GenEd Coordinator', 'nstp_director' => 'NSTP Director'][$role] ?? 'Dean',
        ]);
    }

    public function nstpDirectorName()
    {
        $nstpDirector = User::select('first_name', 'middle_name', 'last_name')
            ->where('user_role', '=', 'nstp_director')
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->first();

        return response()->json($nstpDirector);
    }

    public function gradesSubjectsList()
    {
        return Inertia::render('Grades/InstructorSubejctsList');
    }

    public function gradesInstructorRequests()
    {
        return Inertia::render('Grades/InstructorRequests');
    }

    public function viewEditRequest($hashedGradeEditRequestsId)
    {
        $this->authorizeGradeCorrectionTeacher();

        $gradeEditRequest = GradeEditRequest::whereRaw('MD5(id) = ?', [$hashedGradeEditRequestsId])->first();

        if (!$gradeEditRequest) {
            return Inertia::render('Grades/EditGrade/Error', [
                'error' => [
                    'type' => 'not_found',
                    'message' => 'Grade edit request not found or may have been deleted.',
                ]
            ]);
        }

        $yearSectionSubject = YearSectionSubjects::find($gradeEditRequest->year_section_subjects_id);

        if (!$yearSectionSubject) {
            return Inertia::render('Grades/EditGrade/Error', [
                'error' => [
                    'type' => 'not_found',
                    'message' => 'Related subject record not found.',
                ]
            ]);
        }

        if ((string) Auth::id() !== (string) $yearSectionSubject->faculty_id) {
            return Inertia::render('Grades/EditGrade/Error', [
                'error' => [
                    'type' => 'unauthorized',
                    'message' => 'You are not authorized to view this grade edit request.',
                ]
            ]);
        }

        $classInfo = YearSectionSubjects::select(
            'course_name_abbreviation',
            'year_level_id',
            'section',
            'descriptive_title',
        )
            ->where('year_section_subjects.id', '=', $gradeEditRequest->year_section_subjects_id)
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->first();

        return Inertia::render('Grades/EditGrade/EditGrade', [
            'gradeEditRequest' => $gradeEditRequest,
            'classInfo' => $classInfo,
        ]);
    }

    public function getEditRequestGrades(Request $request)
    {
        $this->authorizeGradeCorrectionTeacher();
        $validated = $request->validate(['editRequestId' => ['required', 'integer']]);
        $gradeRequest = $this->ownedGradeEditRequest($validated['editRequestId']);

        // The period being corrected as `grade`, and the other period as
        // `other_grade`, so the page can preview each student's final rating.
        [$column, $other] = $gradeRequest->period == 'midterm'
            ? ['midterm_grade', 'final_grade']
            : ['final_grade', 'midterm_grade'];

        $grades = StudentSubject::where('year_section_subjects_id', '=', $gradeRequest->year_section_subjects_id)
            ->select(
                'student_subjects.id',
                'users.user_id_no',
                'first_name',
                'middle_name',
                'last_name',
                "{$column} as grade",
                "{$other} as other_grade",
            )
            ->join('enrolled_students', 'enrolled_students.id', '=', 'student_subjects.enrolled_students_id')
            ->join('users', 'users.id', '=', 'enrolled_students.student_id')
            ->leftJoin('user_information', 'users.id', '=', 'user_information.user_id')
            ->orderBy('last_name', 'ASC')
            ->orderBy('first_name', 'ASC')
            ->get();

        return response()->json($grades);
    }

    public function requestsList(Request $request)
    {
        $requestsList = GradeEditRequest::where('school_year_id', '=', $request->schoolYearId)
            ->select(
                'descriptive_title',
                'course_name_abbreviation',
                'year_level_id',
                'request_date',
                'grade_edit_requests.status',
                'rejection_message',
                'section',
            )
            ->addSelect(DB::raw("MD5(grade_edit_requests.id) as hashed_grade_edit_requests_id"))
            ->join('year_section_subjects', 'year_section_subjects.id', '=', 'grade_edit_requests.year_section_subjects_id')
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->orderBy('request_date', 'DESC')
            ->where('year_section_subjects.faculty_id', '=', Auth::id())
            ->get();

        return response()->json($requestsList);
    }

    public function submitEditRequestChanges(Request $request)
    {
        $this->authorizeGradeCorrectionTeacher();
        $validated = $request->validate([
            'editRequestId' => ['required', 'integer'],
            'changes' => ['required', 'array', 'min:1'],
            'changes.*.id' => ['required', 'integer', 'distinct'],
            'changes.*.newGrade' => [
                'required', 'numeric', 'between:0,5',
                function ($attribute, $value, $fail) {
                    if (is_numeric($value) && (float) $value > 0 && (float) $value < 1) {
                        $fail('A grade must be 0.0 for dropped or between 1.0 and 5.0.');
                    }
                },
            ],
        ]);

        DB::transaction(function () use ($validated) {
            $gradeEditRequest = $this->ownedGradeEditRequest($validated['editRequestId'], true);
            abort_unless($gradeEditRequest->status === 'approved', 409, 'This grade correction request is not approved.');

            $ids = array_column($validated['changes'], 'id');
            $students = StudentSubject::where('year_section_subjects_id', $gradeEditRequest->year_section_subjects_id)
                ->whereIn('id', $ids)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($students->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'changes' => 'Every changed student must belong to this grade correction request\'s class.',
                ]);
            }

            $column = $gradeEditRequest->period === 'midterm' ? 'midterm_grade' : 'final_grade';
            $changes = [];
            foreach ($validated['changes'] as $change) {
                $student = $students->get($change['id']);
                $newGrade = (float) $change['newGrade'];
                $changes[] = [
                    'id' => $student->id,
                    'originalGrade' => $student->getAttribute($column),
                    'newGrade' => $newGrade,
                ];
                $student->update([$column => $newGrade]);
            }

            $gradeEditRequest->update([
                'changes' => json_encode($changes, JSON_THROW_ON_ERROR),
                'submission_date' => now(),
                'status' => 'submitted',
            ]);

            // A corrected grade changes a released rating too.
            FinalRating::sync($ids);
        });
    }


    public function approveRequest(Request $request)
    {
        abort_unless(Auth::user()?->user_role === 'registrar', 403);
        $validated = $request->validate(['requestId' => ['required', 'integer']]);

        DB::transaction(function () use ($validated) {
            $gradeRequest = GradeEditRequest::whereKey($validated['requestId'])->lockForUpdate()->firstOrFail();
            abort_unless($gradeRequest->status === 'pending', 409, 'Only pending grade correction requests can be approved.');
            $gradeRequest->update([
                'status' => 'approved',
                'approval_date' => now(),
                'rejection_date' => null,
                'rejection_message' => null,
                'submission_date' => null,
                'changes' => null,
            ]);
        });
    }

    public function rejectRequest(Request $request)
    {
        abort_unless(Auth::user()?->user_role === 'registrar', 403);
        $validated = $request->validate([
            'requestId' => ['required', 'integer'],
            'rejectionMessage' => ['nullable', 'string', 'max:5000'],
        ]);

        DB::transaction(function () use ($validated) {
            $gradeRequest = GradeEditRequest::whereKey($validated['requestId'])->lockForUpdate()->firstOrFail();
            abort_unless($gradeRequest->status === 'pending', 409, 'Only pending grade correction requests can be rejected.');
            $gradeRequest->update([
                'status' => 'rejected',
                'rejection_date' => now(),
                'rejection_message' => $validated['rejectionMessage'] ?? null,
                'approval_date' => null,
                'submission_date' => null,
                'changes' => null,
            ]);
        });
    }

    private function authorizeGradeCorrectionTeacher(): void
    {
        abort_unless(in_array(Auth::user()?->user_role, ['faculty', 'evaluator', 'program_head', 'gened_faculty'], true), 403);
    }

    private function ownedGradeEditRequest($id, bool $lock = false): GradeEditRequest
    {
        $query = GradeEditRequest::query();
        if ($lock) {
            $query->lockForUpdate();
        }
        $gradeRequest = $query->findOrFail($id);
        $class = YearSectionSubjects::findOrFail($gradeRequest->year_section_subjects_id);
        $this->authorizeAssignedGradeClass($class);
        abort_unless(in_array($gradeRequest->period, ['midterm', 'final'], true), 422, 'Invalid grade correction period.');

        return $gradeRequest;
    }

    private function authorizeAssignedGradeClass(YearSectionSubjects $class): void
    {
        abort_unless(in_array(Auth::user()?->user_role, ['faculty', 'evaluator', 'program_head', 'nstp_faculty', 'gened_faculty'], true)
            && (string) Auth::id() === (string) $class->faculty_id, 403, 'You are not assigned to this class.');
    }

    public function instructorSubjects(Request $request)
    {
        $facultyId = Auth::id();

        $subjects = YearSectionSubjects::select(
            'year_section_subjects.id',
            'descriptive_title',
            'midterm_status',
            'midterm_submitted_at',
            'midterm_verified_at',
            'midterm_deployed_at',
            'final_status',
            'final_submitted_at',
            'final_verified_at',
            'final_rejection_message',
            'final_deployed_at',
            'section',
            'year_level_id',
            'course_name_abbreviation',
        )
            ->selectRaw(
                "SHA2(year_section_subjects.id, 256) as hashed_year_section_subject_id"
            )
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->where('faculty_id', '=', $facultyId)
            ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
            ->join('year_level', 'year_level.id', '=', 'year_section.year_level_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->join('grade_submissions', 'year_section_subjects.id', '=', 'grade_submissions.year_section_subjects_id')
            ->where('school_year_id', '=', $request->schoolYearId)
            ->get();

        return response()->json($subjects, 200);
    }

    public function instructorSubjectsViewSubject($id)
    {
        $yearSectionSubjects = YearSectionSubjects::whereRaw("SHA2(year_section_subjects.id, 256) = ?", [$id])
            ->firstOrFail();

        $this->authorizeAssignedGradeClass($yearSectionSubjects);

        $subject = Subject::where('id', '=', $yearSectionSubjects->subject_id)->first();

        $courseSection = YearSection::join('course', 'course.id', '=', 'year_section.course_id')
            ->where('year_section.id', $yearSectionSubjects->year_section_id)
            ->first();

        $gradeStatus = GradeSubmission::where('year_section_subjects_id', '=', $yearSectionSubjects->id)->first();

        if (!$gradeStatus) {
            $gradeStatus = GradeSubmission::create([
                'year_section_subjects_id' => $yearSectionSubjects->id
            ]);
        }

        $schoolYear = SchoolYear::where('school_years.id', '=', $courseSection->school_year_id)
            ->select(
                'start_year',
                'end_year',
                'semester_name'
            )
            ->join('semesters', 'semesters.id', '=', 'school_years.semester_id')
            ->first();

        // When each period's grades can be entered and submitted.
        $gate = app(GradeUploadGate::class);
        $schoolYear = $gate->describe($schoolYear, $gate->regularClass($yearSectionSubjects->id));

        return Inertia::render('Grades/InstructorSubjectView', [
            'id' => $yearSectionSubjects->id,
            'subjectCode' => $subject->subject_code,
            'descriptiveTitle' => $subject->descriptive_title,
            'courseSection' => $courseSection->course_name_abbreviation . '-' . $courseSection->year_level_id . $courseSection->section,
            'gradeStatus' => $gradeStatus,
            'schoolYear' => $schoolYear,
        ]);
    }
}
