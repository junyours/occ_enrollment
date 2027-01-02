<?php

namespace App\Http\Controllers\SchoolYear;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Department;
use App\Models\EnrolledStudent;
use App\Models\Faculty;
use App\Models\SchoolYear;
use App\Models\Semester;
use App\Models\StudentType;
use App\Models\User;
use App\Models\UserInformation;
use App\Models\YearLevel;
use App\Models\YearSection;
use App\Models\YearSectionSubjects;
use App\Services\OwnDepartment;
use App\Services\ScheduleLocks;
use App\Services\SemesterReadiness;
use App\Services\StudentCityCounts;
use Carbon\Carbon;
use DateTime;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use App\Services\FinalRating;

class SchoolYearController extends Controller
{
    public function view()
    {
        return Inertia::render('SchoolYear/SchoolYear');
    }

    public function getSchoolYear($id)
    {
        return response()->json($this->schoolYearSettings($id));
    }

    private function schoolYearSettings($id)
    {
        $schoolYear = SchoolYear::select(
            'school_years.id',
            'semester_id',
            'start_year',
            'end_year',
            'start_date',
            'end_date',
            'is_current',
            'allow_enrollment',
            'allowed_enrollment_roles',
            'midterm_upload_opens_at',
            'midterm_upload_closes_at',
            'final_upload_opens_at',
            'final_upload_closes_at',
            'semester_name'
        )
            ->where('school_years.id', $id)
            ->join('semesters', 'school_years.semester_id', '=', 'semesters.id')
            ->firstOrFail();

        return $this->withEnrollmentStatus($schoolYear);
    }

    private function withEnrollmentStatus(SchoolYear $schoolYear)
    {
        $status = $schoolYear->enrollmentStatus();

        $schoolYear->setAttribute('enrollment_status', $status);
        $schoolYear->setAttribute('status_date', Carbon::today(config('app.timezone'))->toDateString());
        // Retain these response fields for existing consumers.
        $schoolYear->setAttribute('enrollment_ongoing', $status === 'open');
        $schoolYear->setAttribute('preparation', $status === 'scheduled'
            && substr((string) $schoolYear->start_date, 0, 10) <= Carbon::today(config('app.timezone'))->addWeeks(2)->toDateString());

        // Grade upload opens and closes on dates set on the registrar's
        // Grade Submission page.
        $schoolYear->setAttribute('grade_upload', $schoolYear->gradeUploadWindows());
        // The guidance office sets the student evaluation, at most one for each semester.
        $schoolYear->setAttribute('evaluation', $schoolYear->evaluations->first()?->only(['status', 'start_date', 'end_date']));
        $schoolYear->makeHidden([
            'midterm_upload_opens_at',
            'midterm_upload_closes_at',
            'final_upload_opens_at',
            'final_upload_closes_at',
            'evaluations',
        ]);

        return $schoolYear;
    }

    public function updateIsCurrent($schoolYearId, Request $request)
    {
        $request->validate(['value' => ['required', 'boolean', 'accepted']], [
            'value.accepted' => 'Select a semester to make current. The current semester cannot be switched off.',
        ]);

        DB::transaction(function () use ($schoolYearId) {
            // Lock in a stable order so concurrent selections cannot leave two current terms.
            SchoolYear::orderBy('id')->lockForUpdate()->get(['id']);
            $schoolYear = SchoolYear::findOrFail($schoolYearId);
            SchoolYear::where('id', '!=', $schoolYearId)->update(['is_current' => 0]);
            $schoolYear->update(['is_current' => 1]);
        });

        return response()->json([
            'message' => 'Current semester updated successfully.',
            'schoolYear' => $this->schoolYearSettings($schoolYearId),
        ]);
    }

    /** What is not ready yet in a semester that becomes the current one. */
    public function readiness(int $schoolYearId, SemesterReadiness $readiness)
    {
        return response()->json($readiness->of(SchoolYear::findOrFail($schoolYearId)));
    }

    public function updateAllowEnrollment($schoolYearId, Request $request)
    {
        $validated = $request->validate(['value' => ['required', 'boolean']]);
        $schoolYear = SchoolYear::findOrFail($schoolYearId);
        $schoolYear->update(['allow_enrollment' => (int) (bool) $validated['value']]);

        return response()->json([
            'message' => 'Updated successfully.',
            'schoolYear' => $this->schoolYearSettings($schoolYearId),
        ]);
    }

    public function schoolYears()
    {
        $schoolYears = SchoolYear::select(
            'school_years.id',
            'semester_id',
            'start_year',
            'end_year',
            'start_date',
            'end_date',
            'is_current',
            'allow_enrollment',
            'midterm_upload_opens_at',
            'midterm_upload_closes_at',
            'final_upload_opens_at',
            'final_upload_closes_at',
            'semester_name'
        )
            ->join('semesters', 'school_years.semester_id', '=', 'semesters.id')
            ->orderBy('start_year', 'desc')
            ->orderBy('end_year', 'desc')
            ->orderBy('semester_id', 'desc')
            ->with('evaluations')
            ->get()
            ->map(fn (SchoolYear $schoolYear) => $this->withEnrollmentStatus($schoolYear));

        return response()->json($schoolYears, 200);
    }

    private function validateSchoolYear(Request $request, ?SchoolYear $schoolYear = null)
    {
        $uniqueSemester = Rule::unique('school_years', 'semester_id')
            ->where(fn ($query) => $query
                ->where('start_year', $request->input('start_year'))
                ->where('end_year', $request->input('end_year')));
        if ($schoolYear) {
            $uniqueSemester->ignore($schoolYear->id);
        }

        return $request->validate([
            'semester_id' => array_filter([
                'required', 'integer', 'exists:semesters,id', $uniqueSemester,
                $schoolYear ? Rule::in([$schoolYear->semester_id]) : null,
            ]),
            'start_year' => array_filter([
                'required', 'integer', 'digits:4', 'between:1000,9999',
                $schoolYear ? Rule::in([$schoolYear->start_year]) : null,
            ]),
            'end_year' => array_filter([
                'required', 'integer', 'digits:4', 'between:1000,9999', 'gt:start_year',
                $schoolYear ? Rule::in([$schoolYear->end_year]) : null,
            ]),
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ], [
            'semester_id.unique' => 'This semester already exists for the selected academic year.',
            'semester_id.in' => 'The semester cannot be changed after creation.',
            'start_year.in' => 'The academic year cannot be changed after creation.',
            'end_year.in' => 'The academic year cannot be changed after creation.',
            'end_year.gt' => 'The ending year must be after the starting year.',
            'end_date.after_or_equal' => 'Enrollment Ends must be on or after Enrollment Starts.',
        ]);
    }

    public function addSchoolYear(Request $request)
    {
        $validated = $this->validateSchoolYear($request);
        // Enrollment opens by itself on its first day, so it isn't paused.
        SchoolYear::create($validated + ['is_current' => 0, 'allow_enrollment' => 1]);

        return response()->json(['message' => 'success'], 200);
    }

    public function editSchoolYear(Request $request, $id)
    {
        $schoolYear = SchoolYear::findOrFail($id);
        $validated = $this->validateSchoolYear($request, $schoolYear);
        $schoolYear->update($validated);

        return response()->json(['message' => 'success', 'schoolYear' => $this->schoolYearSettings($id)]);
    }
    public function viewSchoolYear($schoolyear, $semester)
    {
        $schoolYear = $this->schoolYear($schoolyear, $semester);

        return Inertia::render(
            'SchoolYear/SchoolYearLayout',
            [
                'courses' => $this->courses(),
                'schoolYear' => $schoolYear,
                'semester' => $semester
            ]
        );
    }

    public function viewCourse($schoolyear, $semester, $hashedCourseId, OwnDepartment $ownDepartment, ScheduleLocks $locks)
    {
        $course = DB::table('course')
            ->where(DB::raw('MD5(id)'), '=', $hashedCourseId)
            ->first();

        if ($course) {
            $ownDepartment->guardDepartment($course->department_id);
        }

        $schoolYear = $this->schoolYear($schoolyear, $semester);

        return Inertia::render(
            'SchoolYear/SchoolYearLayout',
            [
                'courses' => $this->courses(),
                'schoolYear' => $schoolYear,
                'semester' => $semester,
                'schedulesClosed' => $course && $locks->isViewOnly($schoolYear, $course->department_id),
            ]
        );
    }

    public function viewClass($schoolyear, $semester, $hashedCourseId, $yearlevel, Request $request, OwnDepartment $ownDepartment, ScheduleLocks $locks)
    {
        $schoolYear = $this->schoolYear($schoolyear, $semester);

        $course = DB::table('course')
            ->where(DB::raw('MD5(id)'), '=', $hashedCourseId)
            ->first();

        $ownDepartment->guardDepartment($course->department_id);

        $section = $request->query('section');

        $yearLevels = [
            'First-Year' => '1',
            'Second-Year' => '2',
            'Third-Year' => '3',
            'Fourth-Year' => '4'
        ];

        $yearLevelNumber = $yearLevels[$yearlevel] ?? '';

        $yearSection = YearSection::where('school_year_id', '=', $schoolYear->id)
            ->where('course_id', '=', $course->id)
            ->where('year_level_id', '=', $yearLevelNumber)
            ->where('section', '=', $section)
            ->first();

        return Inertia::render(
            'SchoolYear/SchoolYearLayout',
            [
                'schoolYear' => $schoolYear,
                'semester' => $semester,
                'courses' => $this->courses(),
                'courseId' => $course->id,
                'yearlevel' => $yearLevelNumber,
                'section' => $section,
                'yearSectionId' => $yearSection->id,
                'courseName' => $course->course_name_abbreviation,
                'schedulesClosed' => $locks->isViewOnly($schoolYear, $course->department_id),
            ]
        );
    }

    public function viewStudents($schoolyear, $semester, $hashedCourseId, $yearlevel, Request $request, OwnDepartment $ownDepartment)
    {
        $schoolYear = $this->schoolYear($schoolyear, $semester);

        $course = DB::table('course')
            ->where(DB::raw('MD5(id)'), '=', $hashedCourseId)
            ->first();

        $ownDepartment->guardStudents($course->department_id);

        $section = $request->query('section');

        $yearLevels = [
            'First-Year' => '1',
            'Second-Year' => '2',
            'Third-Year' => '3',
            'Fourth-Year' => '4'
        ];

        $yearLevelNumber = $yearLevels[$yearlevel] ?? '';

        $yearSection = YearSection::where('school_year_id', '=', $schoolYear->id)
            ->where('course_id', '=', $course->id)
            ->where('year_level_id', '=', $yearLevelNumber)
            ->where('section', '=', $section)
            ->first();

        return Inertia::render('SchoolYear/SchoolYearLayout', [
            'schoolYear' => $schoolYear,
            'semester' => $semester,
            'courses' => $this->courses(),
            'courseId' => $course->id,
            'yearlevel' => $yearLevelNumber,
            'section' => $section,
            'yearSectionId' => $yearSection->id,
            'courseName' => $course->course_name_abbreviation,
            'hashedCourseId' => $hashedCourseId,
        ]);
    }

    public function viewStudentSubjects()
    {
        return Inertia::render('SchoolYear/SchoolYearLayout');
    }

    public function viewStudentCor($schoolyear, $semester, $hashedCourseId, $yearlevel, Request $request, OwnDepartment $ownDepartment)
    {
        $schoolYear = $this->schoolYear($schoolyear, $semester);

        $section = $request->query('section');
        $studentIdNo = $request->query('id-no');

        $course = DB::table('course')
            ->where(DB::raw('MD5(id)'), '=', $hashedCourseId)
            ->first();

        $ownDepartment->guardStudents($course->department_id);

        return Inertia::render('SchoolYear/SchoolYearLayout', [
            'schoolYear' => $schoolYear,
            'semester' => $semester,
            'courses' => $this->courses(),
            'courseId' => $course->id,
            'section' => $section,
            'yearlevel' => $yearlevel,
            'studentIdNo' => $studentIdNo,
        ]);
    }

    public function roomsSchedules($schoolyear, $semester)
    {
        $user = Auth::user();

        $departmentId = Faculty::where('faculty_id', '=', $user->id)->first()->department_id;

        $schoolYear = $this->schoolYear($schoolyear, $semester);

        return Inertia::render('SchoolYear/SchoolYearLayout', [
            'schoolYear' => $schoolYear,
            'semester' => $semester,
            'courses' => $this->courses(),
            'departmentId' => $departmentId,
        ]);
    }

    public function facultiesSchedules($schoolyear, $semester)
    {
        $user = Auth::user();

        $departmentId = Faculty::where('faculty_id', '=', $user->id)->first()->department_id;
        $schoolYear = $this->schoolYear($schoolyear, $semester);

        return Inertia::render('SchoolYear/SchoolYearLayout', [
            'schoolYear' => $schoolYear,
            'semester' => $semester,
            'courses' => $this->courses(),
            'departmentId' => $departmentId,
        ]);
    }

    public function subjectsSchedules($schoolyear, $semester)
    {
        $user = Auth::user();

        $departmentId = Faculty::where('faculty_id', '=', $user->id)->first()->department_id;
        $schoolYear = $this->schoolYear($schoolyear, $semester);

        return Inertia::render('SchoolYear/SchoolYearLayout', [
            'schoolYear' => $schoolYear,
            'semester' => $semester,
            'courses' => $this->courses(),
            'departmentId' => $departmentId,
        ]);
    }

    public function subjectsList($schoolyear, $semester)
    {
        $schoolYear = $this->schoolYear($schoolyear, $semester);

        return Inertia::render('SchoolYear/SchoolYearLayout', [
            'schoolYear' => $schoolYear,
            'semester' => $semester,
            'courses' => $this->courses(),
        ]);
    }

    private function courses()
    {
        $user = Auth::user();

        $courses = [];

        if ($user->user_role == 'program_head') {
            $courses = DB::table('course')
                ->select(DB::raw("MD5(course.id) as hashed_course_id, course_name, course_name_abbreviation"))
                ->join('department', 'course.department_id', '=', 'department.id')
                ->join('faculty', 'faculty.department_id', '=', 'department.id')
                ->join('users', 'faculty.faculty_id', '=', 'users.id')
                ->where('users.id', '=', $user->id)
                ->get();
        } elseif ($user->user_role == 'registrar') {
            $courses = Course::select(DB::raw("MD5(course.id) as hashed_course_id, course_name, course_name_abbreviation"))
                ->get();
        }

        return $courses;
    }

    private function schoolYear($schoolyear, $semester)
    {
        $years = explode('-', $schoolyear);

        $semesterInfo = Semester::where('semester_name', '=', $semester)->first();

        $schoolYear = SchoolYear::where('start_year', '=', $years[0])
            ->where('end_year', '=', $years[1])
            ->where('semester_id', '=', $semesterInfo->id)
            ->with('Semester')
            ->first();

        return $schoolYear;
    }


    public function viewOngoingEnrollment()
    {
        $user = Auth::user();

        $schoolYear = SchoolYear::with('Semester')
            ->get();

        if (!$user) {
            return Inertia::render('Guest/EnrollmentDashboard', [
                'schoolYear' => $schoolYear
            ]);
        }

        if ($user->user_role == 'president') {
            return Inertia::render('President/EnrollmentDashboard', [
                'schoolYear' => $schoolYear
            ]);
        }

        return Inertia::render('Guest/EnrollmentDashboard', [
            'schoolYear' => $schoolYear
        ]);
    }

    public function viewEnrollmentDashboard()
    {
        return Inertia::render('Guest/Enrollment/EnrollmentDashboardSelector');
    }

    public function getSchoolYears()
    {
        $schoolYear = SchoolYear::select(
            'school_years.id',
            'start_year',
            'end_year',
            'is_current',
            'semester_name'
        )
            ->join('semesters', 'school_years.semester_id', '=', 'semesters.id')
            ->orderBy('school_years.created_at', 'desc')
            ->get();

        return response()->json($schoolYear);
    }

    public function enrollmentData(Request $request, StudentCityCounts $studentCityCounts)
    {
        // Cast: this endpoint is public and the id is used in a raw SQL expression below.
        $schoolYearId = (int) $request->schoolYearId;

        $departmentCounts = Department::select('department.*')
            ->selectSub(function ($query) use ($schoolYearId) {
                $query->from('enrolled_students')
                    ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
                    ->join('course', 'course.id', '=', 'year_section.course_id')
                    ->whereColumn('course.department_id', 'department.id')
                    ->where('year_section.school_year_id', $schoolYearId)
                    ->selectRaw('COUNT(*)');
            }, 'totalEnrolled')
            ->get();

        $totalAllDepartments = EnrolledStudent::join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->where('year_section.school_year_id', $schoolYearId)
            ->count();

        $yearLevelCounts = YearLevel::leftJoin('year_section', function ($join) use ($schoolYearId) {
            $join->on('year_section.year_level_id', '=', 'year_level.id')
                ->where('year_section.school_year_id', $schoolYearId);
        })
            ->leftJoin('enrolled_students', 'enrolled_students.year_section_id', '=', 'year_section.id')
            ->select(
                'year_level.id',
                'year_level.year_level_name',
                DB::raw('COUNT(enrolled_students.id) as total')
            )
            ->groupBy('year_level.id', 'year_level.year_level_name')
            ->orderBy('year_level.id')
            ->get();

        $genderCounts = EnrolledStudent::join('users', 'users.id', '=', 'enrolled_students.student_id')
            ->join('user_information', 'user_information.user_id', '=', 'users.id')
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->where('year_section.school_year_id', $schoolYearId)
            ->select('user_information.gender', DB::raw('count(*) as total'))
            ->groupBy('user_information.gender')
            ->get();

        $studentTypeCounts = StudentType::select(
            'student_type.id',
            'student_type.student_type_name',
            DB::raw("
            COUNT(
                CASE
                    WHEN year_section.school_year_id = $schoolYearId THEN 1
                    ELSE NULL
                END
            ) as total
        ")
        )
            ->leftJoin('enrolled_students', 'enrolled_students.student_type_id', '=', 'student_type.id')
            ->leftJoin('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->groupBy('student_type.id', 'student_type.student_type_name')
            ->get();

        $enrollmentsPerDate = EnrolledStudent::select('enrolled_students.date_enrolled', DB::raw('COUNT(*) as total'))
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->where('year_section.school_year_id', $schoolYearId)
            ->groupBy('enrolled_students.date_enrolled')
            ->orderBy('enrolled_students.date_enrolled', 'asc')
            ->get();

        $peakDays = DB::table('enrolled_students')
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->selectRaw('
            WEEKDAY(date_enrolled) as weekday,
            COUNT(*) as total,
            COUNT(DISTINCT DATE(date_enrolled)) as day_count,
            ROUND(COUNT(*) / COUNT(DISTINCT DATE(date_enrolled)), 2) as avg_per_day
        ')
            ->where('year_section.school_year_id', $schoolYearId)
            ->groupBy(DB::raw('WEEKDAY(date_enrolled)'))
            ->orderBy(DB::raw('WEEKDAY(date_enrolled)'))
            ->get()
            ->map(function ($item) {
                $dayNames = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                $item->day = $dayNames[$item->weekday];
                return $item;
            });

        $courses = Course::withCount([
            'enrolledStudents as enrolled_students_count' => function ($query) use ($schoolYearId) {
                $query->whereHas('yearSection', function ($q) use ($schoolYearId) {
                    $q->where('school_year_id', $schoolYearId);
                });
            }
        ])
            ->orderBy('department_id', 'ASC')
            ->get();

        return response()->json([
            'departmenCounts' => $departmentCounts,
            'totalEnrolled' => $totalAllDepartments,
            'yearLevelCounts' => $yearLevelCounts,
            'genderCounts' => $genderCounts,
            'studentTypeCounts' => $studentTypeCounts,
            'enrollmentsPerDate' => $enrollmentsPerDate,
            'peakDays' => $peakDays,
            'courses' => $courses,
            'cityCounts' => $studentCityCounts->forSchoolYear($schoolYearId),
        ], 200);
    }

    private function getPreparingOrOngoingSchoolYear()
    {
        $today = Carbon::now(); // Get today's date
        $twoWeeksBeforeToday = $today->copy()->subWeeks(2); // 2 weeks before today, stored separately
        $twoWeeksAfterToday = $today->copy()->addWeeks(2); // 2 weeks after today, stored separately

        // Check if enrollment preparation is within 2 weeks before today and today
        $enrollmentPreparation = SchoolYear::whereDate('start_date', '>=', $today->toDateString())
            ->whereDate('start_date', '<=', $twoWeeksAfterToday->toDateString())
            ->first();

        // Check if enrollment is ongoing (start_date <= today <= end_date)
        $enrollmentOngoing = SchoolYear::whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->first();

        // Determine the status and set the school year accordingly
        if ($enrollmentOngoing) {
            return [
                'status' => 'ongoing',
                'preparation' => false,
                'school_year' => $enrollmentOngoing
            ];
        }
        // If enrollment is in preparation, set status to preparing
        if ($enrollmentPreparation) {
            return [
                'status' => 'preparing',
                'preparation' => true,
                'school_year' => $enrollmentPreparation
            ];
        }
        // No enrollment preparation or ongoing, set status to false
        return [
            'status' => false,
            'preparation' => false,
            'school_year' => null
        ];
    }

    public function enrollmentRecordView()
    {
        $user = Auth::user();
        if ($user->user_role == 'registrar' || $user->user_role == 'billing') {
            return Inertia::render('SchoolYear/EnrollmentRecord');
        } else if ($user->user_role == 'student') {
            $info = UserInformation::where('user_id', $user->id)->first();
            return Inertia::render('StudentClasses/EnrollmentRecord/Index', [
                'need_fill_up' =>  $info->civil_status ? false : true
            ]);
        } else {
            return redirect('/login');
        }
    }

    // The Enrollment Record and the Promotional Report, on the page and in Excel: by program,
    // then year level, then last name. The id at the end keeps the pages from repeating a student.
    private function orderByProgram($query)
    {
        $query->orderBy('course.course_name')
            ->orderBy('course.major')
            ->orderBy('course.id')
            ->orderBy('year_section.year_level_id')
            ->orderBy('user_information.last_name')
            ->orderBy('user_information.first_name')
            ->orderBy('enrolled_students.id');
    }

    public function recordStudentList($schoolYearId, Request $request)
    {
        $search = $request->query('search', '');

        return response()->json(
            EnrolledStudent::select(
                'first_name',
                'middle_name',
                'last_name',
                'user_id_no',
                'year_level_id',
                'course_name_abbreviation',
                'date_enrolled',
                'section'
            )
                ->when(!empty($search), function ($query) use ($search) {
                    $query->where(function ($subQuery) use ($search) {
                        $subQuery->where('users.user_id_no', 'like', '%' . $search . '%')
                            ->orWhere('user_information.first_name', 'like', '%' . $search . '%')
                            ->orWhere('user_information.last_name', 'like', '%' . $search . '%');
                    });
                })
                ->withCount('Subjects as total_subjects')
                ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
                ->join('year_level', 'year_level.id', '=', 'year_section.year_level_id')
                ->join('course', 'course.id', '=', 'year_section.course_id')
                ->join('users', 'users.id', '=', 'enrolled_students.student_id')
                ->join('user_information', 'users.id', '=', 'user_information.user_id')
                ->where('year_section.school_year_id', $schoolYearId)
                ->tap(fn ($query) => $this->orderByProgram($query))
                ->paginate(10)
        );
    }

    public function getStudentSubjects($schoolYearId, $studentId)
    {
        $studentId = User::where('user_id_no', '=', $studentId)->first()->id;

        $enrolledStudent = EnrolledStudent::select('enrolled_students.id')
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->where('school_year_id', '=', $schoolYearId)
            ->where('student_id', '=', $studentId)
            ->first();

        if (!$enrolledStudent) {
            return response()->json([
                'error' => 'You are not currently enrolled in this school year.',
            ], 403);
        }

        $classes = YearSectionSubjects::where('enrolled_students_id', '=', $enrolledStudent->id)
            ->select(
                'enrolled_students_id',
                'year_section_subjects.id',
                'first_name',
                'last_name',
                'middle_name',
                'room_name',
                'descriptive_title',
                'year_section_subjects.start_time',
                'year_section_subjects.end_time',
                'year_section_subjects.day',
            )
            ->join('student_subjects', 'year_section_subjects.id', '=', 'student_subjects.year_section_subjects_id')
            ->leftJoin('subject_secondary_schedule', 'year_section_subjects.id', '=', 'subject_secondary_schedule.year_section_subjects_id')
            ->leftJoin('rooms', 'rooms.id', '=', 'year_section_subjects.room_id')
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->leftJoin('users', 'users.id', '=', 'year_section_subjects.faculty_id')
            ->leftJoin('user_information', 'users.id', '=', 'user_information.user_id')
            ->with([
                'SecondarySchedule' => function ($query) {
                    $query->select(
                        'rooms.room_name',
                        'subject_secondary_schedule.id',
                        'year_section_subjects_id',
                        'faculty_id',
                        'room_id',
                        'day',
                        'start_time',
                        'end_time',
                        'room_name'
                    )
                        ->leftjoin('rooms', 'rooms.id', '=', 'subject_secondary_schedule.room_id');
                }
            ])
            ->get();

        return response()->json($classes);
    }

    public function getStudentSubjectsGrades($schoolYearId, $studentId)
    {
        $studentId = User::where('user_id_no', '=', $studentId)->first()->id;

        $enrolledStudent = EnrolledStudent::select('enrolled_students.id')
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->where('school_year_id', '=', $schoolYearId)
            ->where('student_id', '=', $studentId)
            ->first();

        if (!$enrolledStudent) {
            return response()->json([
                'error' => 'You are not currently enrolled in this school year.',
            ], 403);
        }

        $classes = YearSectionSubjects::where('enrolled_students_id', '=', $enrolledStudent->id)
            ->select(
                'enrolled_students_id',
                'year_section_subjects.id',
                'first_name',
                'last_name',
                'middle_name',
                'descriptive_title',
                'midterm_grade',
                'final_grade',
                FinalRating::column(),
            )
            ->join('student_subjects', 'year_section_subjects.id', '=', 'student_subjects.year_section_subjects_id')
            ->leftJoin('subject_secondary_schedule', 'year_section_subjects.id', '=', 'subject_secondary_schedule.year_section_subjects_id')
            ->leftJoin('rooms', 'rooms.id', '=', 'year_section_subjects.room_id')
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->leftJoin('users', 'users.id', '=', 'year_section_subjects.faculty_id')
            ->leftJoin('user_information', 'users.id', '=', 'user_information.user_id')
            ->get();

        return response()->json($classes);
    }

    public function promotionalReportStudentList($schoolYearId, Request $request)
    {
        return response()->json(
            EnrolledStudent::select(
                'first_name',
                'middle_name',
                'last_name',
                'user_id_no',
                'year_level_id',
                'course_name_abbreviation',
                'date_enrolled',
                'section'
            )
                ->when($request->search, function ($query, $search) {
                    $query->where(function ($q) use ($search) {
                        $q->where('first_name', 'like', '%' . $search . '%')
                            ->orWhere('last_name', 'like', '%' . $search . '%');
                    });
                })
                ->withCount('Subjects as total_subjects')
                ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
                ->join('year_level', 'year_level.id', '=', 'year_section.year_level_id')
                ->join('course', 'course.id', '=', 'year_section.course_id')
                ->join('users', 'users.id', '=', 'enrolled_students.student_id')
                ->join('user_information', 'users.id', '=', 'user_information.user_id')
                ->where('year_section.school_year_id', $schoolYearId)
                ->tap(fn ($query) => $this->orderByProgram($query))
                ->paginate(10)
        );
    }

    public function promotionalReport()
    {
        return Inertia::render('SchoolYear/PromotionalReport');
    }

    public function subjectsReport()
    {
        return Inertia::render('SchoolYear/SubjectsReport');
    }

    public function facultiesReport()
    {
        return Inertia::render('SchoolYear/FacultiesReport');
    }

    public function getFacultiesSubjects($schoolYearId, Request $request)
    {
        return response()->json(
            data: User::select('users.id', 'faculty.faculty_id', 'first_name', 'middle_name', 'last_name', 'faculty.active')
                ->with([
                    'Schedules' => function ($query) use ($schoolYearId) {
                        $query->select(
                            'room_name',
                            'day',
                            'descriptive_title',
                            'credit_units',
                            'end_time',
                            'faculty_id',
                            'year_section_subjects.id',
                            'room_id',
                            'start_time',
                            'subject_id',
                            'year_section_id',
                            'class_code',
                            'school_year_id',
                            'section',
                            'year_level_id',
                            'course_name_abbreviation'
                        )
                            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
                            ->leftJoin('rooms', 'rooms.id', '=', 'year_section_subjects.room_id')
                            ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
                            ->join('course', 'course.id', '=', 'year_section.course_id')
                            ->with([
                                'SecondarySchedule' => function ($query) {
                                    $query->select(
                                        'rooms.room_name',
                                        'subject_secondary_schedule.id',
                                        'year_section_subjects_id',
                                        'faculty_id',
                                        'room_id',
                                        'day',
                                        'start_time',
                                        'end_time',
                                        'room_name'
                                    )
                                        ->leftJoin('rooms', 'rooms.id', '=', 'subject_secondary_schedule.room_id');
                                }
                            ])
                            ->withCount('SubjectEnrolledStudents as student_count')
                            ->where('school_year_id', $schoolYearId);
                    }
                ])->whereHas('Schedules', function ($query) use ($schoolYearId) {
                    $query->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
                        ->where('year_section.school_year_id', $schoolYearId);
                })
                ->join('faculty', 'users.id', '=', 'faculty.faculty_id')
                ->join('user_information', 'users.id', '=', 'user_information.user_id')
                ->orderBy('last_name', 'asc')
                ->when($request->search, function ($query, $search) {
                    $query->where(function ($q) use ($search) {
                        $q->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%");
                    });
                })
                ->paginate(10)
        );
    }

    public function downloadFacultiesSubjects($schoolYearId)
    {
        $schoolYear = SchoolYear::where('school_years.id', '=', $schoolYearId)
            ->join('semesters', 'semesters.id', '=', 'school_years.semester_id')
            ->first();

        $faculties = User::select('users.id', 'faculty.faculty_id', 'first_name', 'middle_name', 'last_name', 'faculty.active')
            ->with([
                'schedules' => function ($q) use ($schoolYearId) {
                    $q->with([
                        'subject:id,descriptive_title,credit_units',
                        'room:id,room_name',
                        'secondarySchedule.room:id,room_name',
                        'yearSection',
                        'yearSection.Course:id,course_name_abbreviation',
                    ])
                        ->whereHas('yearSection', function ($query) use ($schoolYearId) {
                            $query->where('school_year_id', $schoolYearId);
                        });
                },
            ])
            ->whereHas('schedules.yearSection', function ($query) use ($schoolYearId) {
                $query->where('school_year_id', $schoolYearId);
            })
            ->join('faculty', 'users.id', '=', 'faculty.faculty_id')
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->orderBy('last_name', 'asc')
            ->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $sheet->setCellValue('A1', 'Name');
        $sheet->setCellValue('B1', 'Subject');
        $sheet->setCellValue('C1', 'Year & Section');
        $sheet->setCellValue('D1', 'Day');
        $sheet->setCellValue('E1', 'Time');
        $sheet->setCellValue('F1', 'Hours');
        $sheet->setCellValue('G1', 'Units');

        $sheet->getColumnDimension('A')->setWidth(25);
        $sheet->getColumnDimension('B')->setWidth(55);
        $sheet->getColumnDimension('C')->setWidth(20);
        $sheet->getColumnDimension('D')->setWidth(25);
        $sheet->getColumnDimension('E')->setWidth(25);
        $sheet->getColumnDimension('F')->setWidth(10);
        $sheet->getColumnDimension('G')->setWidth(10);

        $row = 2;
        $number = 1;
        foreach ($faculties as $faculty) {
            $firstRow = true;

            $lastName = Str::ucfirst(Str::lower($faculty->last_name));
            $firstName = Str::ucfirst(Str::lower($faculty->first_name));
            $middleInitial = $faculty->middle_name
                ? Str::upper(Str::substr($faculty->middle_name, 0, 1)) . '.'
                : '';
            $fullName = "{$lastName}, {$firstName} {$middleInitial}";

            foreach ($faculty->schedules as $subject) {
                $sheet->setCellValue("A{$row}", $firstRow ? "{$number}. {$fullName}" : '');
                $sheet->setCellValue("B{$row}", optional($subject->subject)->descriptive_title);
                $sheet->setCellValue("C{$row}", $subject->yearSection->Course->course_name_abbreviation . ' - ' . $subject->yearSection->year_level_id . $subject->yearSection->section);
                $sheet->setCellValue("D{$row}", $subject->day == 'TBA' ? '' : $subject->day);
                $sheet->setCellValue("E{$row}", $subject->start_time == 'TBA' ? '' : "{$this->convertToAMPM($subject->start_time)} - {$this->convertToAMPM($subject->end_time)}");
                $sheet->setCellValue("F{$row}", $this->calculateHours($subject->start_time, $subject->end_time));
                $sheet->setCellValue("G{$row}", optional($subject->subject)->credit_units);

                $firstRow = false;

                // Case: has secondary schedule
                if ($subject->secondarySchedule) {
                    $secondaryRow = $row + 1;

                    // Align merged cells vertically center

                    $sheet->setCellValue("D{$secondaryRow}", $subject->secondarySchedule->day);
                    $sheet->setCellValue("E{$secondaryRow}", "{$this->convertToAMPM($subject->secondarySchedule->start_time)} - {$this->convertToAMPM($subject->secondarySchedule->end_time)}");
                    $sheet->setCellValue("F{$secondaryRow}", $this->calculateHours($subject->secondarySchedule->start_time, $subject->secondarySchedule->end_time));

                    // Merge Subject and Credit Units across both rows
                    $sheet->mergeCells("B{$row}:B{$secondaryRow}");
                    $sheet->mergeCells("C{$row}:C{$secondaryRow}");
                    $sheet->mergeCells("G{$row}:G{$secondaryRow}");

                    // Align merged cells vertically center
                    $sheet->getStyle("B{$row}:B{$secondaryRow}")
                        ->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
                    $sheet->getStyle("C{$row}:C{$secondaryRow}")
                        ->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
                    $sheet->getStyle("G{$row}:G{$secondaryRow}")
                        ->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);

                    $row = $secondaryRow + 1; // move pointer past the secondary row
                } else {
                    $row++;
                }
            };
            $number++;
        }

        // Sanitize filename
        $filename = ("Faculties Subjects - {$schoolYear->start_year}-{$schoolYear->end_year} {$schoolYear->semester_name} Semester") . '.xlsx';

        // Save to temporary path
        $tempPath = tempnam(sys_get_temp_dir(), 'subject_');
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        return response()->download($tempPath, $filename)->deleteFileAfterSend(true);
    }

    private function convertToAMPM($time)
    {
        if (!$time || !is_string($time) || strpos($time, ':') === false) {
            return ''; // or return 'N/A'
        }

        list($hour, $minute) = array_map('intval', explode(':', $time));
        $ampm = $hour >= 12 ? 'PM' : 'AM';
        $convertedHour = $hour % 12 ?: 12;

        return sprintf("%d:%02d %s", $convertedHour, $minute, $ampm);
    }

    private function calculateHours($start_time, $end_time)
    {
        // Guard: skip invalid placeholders like "TBA"
        if (!$start_time || !$end_time || strtoupper($start_time) === 'TBA' || strtoupper($end_time) === 'TBA') {
            return '';
        }

        try {
            $start = new DateTime($start_time);
            $end = new DateTime($end_time);

            // Handle cases where end time is past midnight
            if ($end < $start) {
                $end->modify('+1 day');
            }

            $diff = $start->diff($end);
            $hours = $diff->h + ($diff->days * 24);
            $minutes = $diff->i;

            // return rounded to 2 decimals, e.g. 1.5 hours
            return round($hours + ($minutes / 60), 2);
        } catch (Exception $e) {
            // Return empty instead of 0, so Excel doesn’t mislead
            return '';
        }
    }

    public function downloadStudentsSubjects($schoolYearId)
    {
        set_time_limit(120); // 2 minutes

        $schoolYear = SchoolYear::where('school_years.id', '=', $schoolYearId)
            ->join('semesters', 'semesters.id', '=', 'school_years.semester_id')
            ->first();

        $templatePath = storage_path('app/templates/EL_TEMPLATE.xlsx');
        $spreadsheet = IOFactory::load($templatePath);

        // Write data to cell B13
        $sheet = $spreadsheet->getActiveSheet();

        $students = EnrolledStudent::select(
            'enrolled_students.id',
            'user_id_no',
            'first_name',
            'middle_name',
            'last_name',
            'gender',
            'year_section_id',
        )
            ->with([
                'yearSection.course',
                'yearSection.YearLevel',
                'subjects.yearSectionSubjects.subject',
            ])
            ->whereHas('yearSection', function ($q) use ($schoolYearId) {
                $q->where('school_year_id', $schoolYearId);
            })
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->join('users', 'users.id', '=', 'enrolled_students.student_id')
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->tap(fn ($query) => $this->orderByProgram($query))
            ->get();

        $row = 13;
        $number = 1;
        foreach ($students as $student) {
            $firstRow = true;
            $program = $student->yearSection->course->course_name;
            $major = $student->yearSection->course->major;
            $yearLevel = str_ireplace('Year', '', $student->yearSection->YearLevel->year_level_name);

            foreach ($student->subjects as $subject) {
                $sheet->setCellValue("A{$row}", $firstRow ? $number : '');
                $sheet->setCellValue("B{$row}", $firstRow ? $program : ''); // PROGRAM NAME
                $sheet->setCellValue("C{$row}", $firstRow ? $major : ''); // PROGRAM MAJOR
                $sheet->setCellValue("D{$row}", $firstRow ? $student->user_id_no : ''); // STUDENT ID NUMBER
                $sheet->setCellValue("E{$row}", $firstRow ? $yearLevel : ''); // YEAR LEVEL
                $sheet->setCellValue("F{$row}", $firstRow ? $student->last_name : ''); // LAST NAME
                $sheet->setCellValue("G{$row}", $firstRow ? $student->first_name : ''); // FIRST NAME
                $sheet->setCellValue("H{$row}", $firstRow ? $student->middle_name : ''); // MIDDLE NAME
                $sheet->setCellValue("I{$row}", ''); // EXT. NAME
                $sheet->setCellValue("J{$row}", $firstRow ? $student->gender : ''); // SEX
                $sheet->setCellValue("K{$row}", ''); // NATIONALITY
                $sheet->setCellValue("L{$row}", $subject->yearSectionSubjects->subject->subject_code); // COURSE CODE
                $sheet->setCellValue("M{$row}", $subject->yearSectionSubjects->subject->descriptive_title); // COURSE DESCRIPTION
                $sheet->setCellValue("N{$row}", $subject->yearSectionSubjects->subject->credit_units); // NO. OF UNITS
                $row++;
                $firstRow = false;
            }

            // now $row - 1 is the last row of this student
            $lastRow = $row - 1;

            // apply a black bottom border across columns A–N
            $sheet->getStyle("A{$lastRow}:N{$lastRow}")
                ->getBorders()->getBottom()
                ->setBorderStyle(Border::BORDER_THIN)
                ->setColor(new Color(Color::COLOR_BLACK));

            $number++;
        }

        $filename = ("Enrollment Record - {$schoolYear->start_year}-{$schoolYear->end_year} {$schoolYear->semester_name} Semester") . '.xlsx';

        // Save to temporary path
        $tempPath = tempnam(sys_get_temp_dir(), 'subject_');
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        return response()->download($tempPath, $filename)->deleteFileAfterSend(true);
    }

    public function downloadStudentsSubjectsGrades($schoolYearId)
    {
        set_time_limit(120); // 2 minutes

        $schoolYear = SchoolYear::where('school_years.id', '=', $schoolYearId)
            ->join('semesters', 'semesters.id', '=', 'school_years.semester_id')
            ->first();

        $templatePath = storage_path('app/templates/PR_TEMPLATE.xlsx');
        $spreadsheet = IOFactory::load($templatePath);

        // Write data to cell B13
        $sheet = $spreadsheet->getActiveSheet();

        $students = EnrolledStudent::select(
            'enrolled_students.id',
            'user_id_no',
            'first_name',
            'middle_name',
            'last_name',
            'gender',
            'year_section_id',
        )
            ->with([
                'yearSection.course',
                'yearSection.YearLevel',
                'subjects.yearSectionSubjects.subject',
            ])
            ->whereHas('yearSection', function ($q) use ($schoolYearId) {
                $q->where('school_year_id', $schoolYearId);
            })
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->join('users', 'users.id', '=', 'enrolled_students.student_id')
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->tap(fn ($query) => $this->orderByProgram($query))
            ->get();

        $row = 13;
        $number = 1;
        foreach ($students as $student) {
            $firstRow = true;
            $program = $student->yearSection->course->course_name;
            $major = $student->yearSection->course->major;
            $yearLevel = str_ireplace('Year', '', $student->yearSection->YearLevel->year_level_name);

            foreach ($student->subjects as $subject) {
                $sheet->setCellValue("A{$row}", $firstRow ? $number : '');
                $sheet->setCellValue("B{$row}", $firstRow ? $program : ''); // PROGRAM NAME
                $sheet->setCellValue("C{$row}", $firstRow ? $major : ''); // PROGRAM MAJOR
                $sheet->setCellValue("D{$row}", $firstRow ? $student->user_id_no : ''); // STUDENT ID NUMBER
                $sheet->setCellValue("E{$row}", $firstRow ? $yearLevel : ''); // YEAR LEVEL
                $sheet->setCellValue("F{$row}", $firstRow ? $student->last_name : ''); // LAST NAME
                $sheet->setCellValue("G{$row}", $firstRow ? $student->first_name : ''); // FIRST NAME
                $sheet->setCellValue("H{$row}", $firstRow ? $student->middle_name : ''); // MIDDLE NAME
                $sheet->setCellValue("I{$row}", ''); // EXT. NAME
                $sheet->setCellValue("J{$row}", $firstRow ? $student->gender : ''); // SEX
                $sheet->setCellValue("K{$row}", ''); // NATIONALITY
                $sheet->setCellValue("L{$row}", $subject->yearSectionSubjects->subject->subject_code); // COURSE CODE
                $sheet->setCellValue("M{$row}", $subject->yearSectionSubjects->subject->descriptive_title); // COURSE DESCRIPTION
                $sheet->setCellValue("N{$row}", $subject->yearSectionSubjects->subject->credit_units); // NO. OF UNITS

                // Column O: the final rating (the saved one once deployed);
                // column P: PASSED, FAILED or DROPPED. Blank without both grades.
                $rating = FinalRating::of($subject);
                $sheet->setCellValue("O{$row}", $rating ?? '');
                $sheet->getStyle("O{$row}")->getNumberFormat()->setFormatCode('0.0');
                $sheet->setCellValue("P{$row}", FinalRating::remark($rating) ?? '');

                $row++;
                $firstRow = false;
            }

            // now $row - 1 is the last row of this student
            $lastRow = $row - 1;

            // apply a black bottom border across columns A–N
            $sheet->getStyle("A{$lastRow}:P{$lastRow}")
                ->getBorders()->getBottom()
                ->setBorderStyle(Border::BORDER_THIN)
                ->setColor(new Color(Color::COLOR_BLACK));

            $number++;
        }

        $filename = ("Promotional Report - {$schoolYear->start_year}-{$schoolYear->end_year} {$schoolYear->semester_name} Semester") . '.xlsx';

        // Save to temporary path
        $tempPath = tempnam(sys_get_temp_dir(), 'subject_');
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        return response()->download($tempPath, $filename)->deleteFileAfterSend(true);
    }

    private function schoolYearsList()
    {
        return SchoolYear::select('school_years.id', 'start_year', 'end_year', 'semester_id', 'semester_name', 'is_current',)
            ->join('semesters', 'semesters.id', '=', 'school_years.semester_id')
            ->orderBy('school_years.start_date', 'DESC')
            ->orderBy('school_years.end_date', 'DESC')
            ->orderBy('school_years.semester_id', 'DESC')
            ->get();
    }

    public function schoolYearsData()
    {
        $schoolYears = SchoolYear::with('Semester')
            ->get();

        return response()->json($schoolYears);
    }
}
