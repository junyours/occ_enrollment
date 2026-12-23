<?php

namespace App\Http\Controllers\NstpDirector;

use App\Http\Controllers\Controller;
use App\Mail\EvaluatorCredentialsMail;
use App\Models\EnrolledStudent;
use App\Models\NstpComponent;
use App\Models\NstpSection;
use App\Models\NstpSectionSchedule;
use App\Models\Room;
use App\Models\SchoolYear;
use App\Models\StudentSubject;
use App\Models\StudentSubjectNstpSchedule;
use App\Models\SubjectSecondarySchedule;
use App\Models\User;
use App\Models\UserInformation;
use App\Models\YearSectionSubjects;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Mail\NstpFacultyCredentialsMail;
use Illuminate\Support\Facades\Log;
use App\Services\FinalRating;
use App\Services\NstpActivityLog;

class ComponentController extends Controller
{
    /** The only accounts the Evaluators page manages, and the only roles it can give. */
    private const EVALUATOR_ROLES = ['cwts_evaluator', 'rotc_evaluator', 'lts_evaluator'];

    public function __construct(private NstpActivityLog $activity) {}

    public function viewDashboard()
    {
        return Inertia::render('NstpDirector/Dashboard/Index');
    }

    public function getDashboardData(Request $request)
    {
        $schoolYearId = $request->schoolYearId;

        // 1. Component Stats (Optimized)
        $componentStats = DB::table('nstp_components as c')
            ->leftJoin('nstp_sections as s', function ($join) use ($schoolYearId) {
                $join->on('s.nstp_component_id', '=', 'c.id')
                    ->where('s.school_year_id', '=', $schoolYearId);
            })
            ->leftJoin('nstp_section_schedules as ss', 'ss.nstp_section_id', '=', 's.id')
            ->leftJoin('student_subject_nstp_schedule as sns', 'sns.nstp_section_schedule_id', '=', 'ss.id')
            ->groupBy('c.id', 'c.component_name')
            ->select(
                'c.component_name',
                DB::raw('COUNT(sns.id) as total_students'),
                DB::raw('COUNT(DISTINCT s.id) as total_sections')
            )
            ->get();

        // 2. Summary Stats (Combined into one query where possible)
        $facultyQuery = DB::table('nstp_section_schedules as ss')
            ->join('nstp_sections as s', 'ss.nstp_section_id', '=', 's.id')
            ->where('s.school_year_id', $schoolYearId)
            ->selectRaw("
            COUNT(CASE WHEN ss.faculty_id IS NOT NULL THEN 1 END) as assigned,
            COUNT(CASE WHEN ss.faculty_id IS NULL THEN 1 END) as unassigned
        ")
            ->first();

        $totalStudents = $componentStats->sum('total_students');
        $totalSections = $componentStats->sum('total_sections');

        // 3. Section Utilization
        $sectionUtilization = DB::table('nstp_sections as s')
            ->leftJoin('nstp_section_schedules as ss', 'ss.nstp_section_id', '=', 's.id')
            ->leftJoin('student_subject_nstp_schedule as sns', 'sns.nstp_section_schedule_id', '=', 'ss.id')
            ->join('nstp_components as c', 's.nstp_component_id', '=', 'c.id') // Join components here
            ->where('s.school_year_id', $schoolYearId)
            ->groupBy('s.id', 's.section', 's.max_students', 'c.component_name')
            ->select(
                's.section',
                's.max_students',
                'c.component_name', // Select this for filtering
                DB::raw('COUNT(sns.id) as enrolled')
            )
            ->get();

        // 4. Gender (Filtered by School Year)
        $genderStats = DB::table('student_subject_nstp_schedule as sns')
            ->join('nstp_section_schedules as ss', 'sns.nstp_section_schedule_id', '=', 'ss.id')
            ->join('nstp_sections as s', 'ss.nstp_section_id', '=', 's.id')
            ->join('nstp_components as c', 's.nstp_component_id', '=', 'c.id') // JOIN COMPONENTS
            ->join('student_subjects as subj', 'subj.id', '=', 'sns.student_subject_id')
            ->join('enrolled_students as es', 'es.id', '=', 'subj.enrolled_students_id')
            ->join('user_information as ui', 'ui.user_id', '=', 'es.student_id')
            ->where('s.school_year_id', $schoolYearId)
            ->groupBy('c.component_name', 'ui.gender') // GROUP BY BOTH
            ->select('c.component_name', 'ui.gender', DB::raw('COUNT(*) as total'))
            ->get();

        $nstpEnrolledStudents = StudentSubject::join('year_section_subjects', 'student_subjects.year_section_subjects_id', '=', 'year_section_subjects.id')
            ->join('year_section', 'year_section_subjects.year_section_id', '=', 'year_section.id')
            ->join(('subjects'), 'year_section_subjects.subject_id', '=', 'subjects.id')
            ->where('year_section.school_year_id', $schoolYearId)
            ->where('subjects.type', 'nstp')
            ->count();

        return response()->json([
            'summary' => [
                'nstpEnrolledStudents' => $nstpEnrolledStudents,
                'totalStudents' => $totalStudents,
                'totalSections' => $totalSections,
                'assignedFaculty' => $facultyQuery->assigned ?? 0,
                'unassignedFaculty' => $facultyQuery->unassigned ?? 0,
            ],
            'components' => $componentStats,
            'sections' => $sectionUtilization,
            'gender' => $genderStats,
        ]);
    }

    public function viewStudents(Request $request)
    {
        $tab = $request->tab;
        $search = $request->search;

        return Inertia::render('NstpDirector/Students/Index', [
            'tab' => $tab,
            'search' => $search,
        ]);
    }

    public function getStudentsData(Request $request)
    {
        $tab = $request->tab;
        $search = $request->search;
        $schoolYearId = $request->schoolYearId;

        if ($tab == 'enrolled') {
            return $this->getEnrolledStudents($schoolYearId, $search);
        } elseif ($tab == 'not-enrolled') {
            return $this->getNotEnrolledStudents($schoolYearId, $search);
        }

        return $this->getEnrolledStudents($schoolYearId, $search);
    }

    private function getEnrolledStudents($schoolYearId, $search)
    {
        return StudentSubjectNstpSchedule::join('nstp_section_schedules', 'student_subject_nstp_schedule.nstp_section_schedule_id', '=', 'nstp_section_schedules.id')
            ->join('nstp_sections', 'nstp_section_schedules.nstp_section_id', '=', 'nstp_sections.id')
            ->join('nstp_components', 'nstp_components.id', '=', 'nstp_sections.nstp_component_id')
            ->where('nstp_sections.school_year_id', $schoolYearId)
            ->join('student_subjects', 'student_subjects.id', '=', 'student_subject_nstp_schedule.student_subject_id')
            ->join('enrolled_students', 'enrolled_students.id', '=', 'student_subjects.enrolled_students_id')
            ->join('users', 'users.id', '=', 'enrolled_students.student_id')
            ->join('user_information', 'user_information.user_id', '=', 'users.id')
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->where(function ($query) use ($search) {
                if ($search) {
                    $query->where('users.user_id_no', 'like', "%{$search}%")
                        ->orWhere('user_information.first_name', 'like', "%{$search}%")
                        ->orWhere('user_information.last_name', 'like', "%{$search}%");
                }
            })
            ->select(
                'enrolled_students.id as enrlled_student_id',
                'users.user_id_no',
                'user_information.first_name',
                'user_information.middle_name',
                'user_information.last_name',
                'enrolled_students.id as enrolled_student_id',
                'nstp_sections.section as nstp_section',
                'component_name',
                'student_subject_nstp_schedule.created_at as enrolled_date',
                'course_name_abbreviation as course',
                'year_section.section as course_section',
                'year_level_id',
            )
            ->orderBy('enrolled_date', 'DESC')
            ->distinct()
            ->paginate(10)
            ->withQueryString();
    }

    private function getNotEnrolledStudents($schoolYearId, $search)
    {
        return StudentSubject::join('year_section_subjects', 'student_subjects.year_section_subjects_id', '=', 'year_section_subjects.id')
            ->join('year_section', 'year_section_subjects.year_section_id', '=', 'year_section.id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->join('subjects', 'year_section_subjects.subject_id', '=', 'subjects.id')
            ->join('enrolled_students', 'enrolled_students.id', '=', 'student_subjects.enrolled_students_id')
            ->join('users', 'users.id', '=', 'enrolled_students.student_id')
            ->join('user_information', 'user_information.user_id', '=', 'users.id')
            ->leftJoin('student_subject_nstp_schedule', 'student_subject_nstp_schedule.student_subject_id', '=', 'student_subjects.id')
            ->where('year_section.school_year_id', $schoolYearId)
            ->where('subjects.type', 'nstp')
            ->where(function ($query) use ($search) {
                if ($search) {
                    $query->where('users.user_id_no', 'like', "%{$search}%")
                        ->orWhere('user_information.first_name', 'like', "%{$search}%")
                        ->orWhere('user_information.last_name', 'like', "%{$search}%");
                }
            })
            ->whereNull('student_subject_nstp_schedule.id')
            ->select(
                'enrolled_students.id as enrlled_student_id',
                'users.user_id_no',
                'user_information.first_name',
                'user_information.middle_name',
                'user_information.last_name',
                'enrolled_students.id as enrolled_student_id',
                'course_name_abbreviation as course',
                'year_section.section as course_section',
                'year_level_id',
                'contact_number'
            )
            ->orderBy('last_name', 'ASC')
            ->distinct()
            ->paginate(10)
            ->withQueryString();
    }

    public function viewAllStudents()
    {
        return Inertia::render('NstpDirector/AllStudents/Index');
    }

    /** Every student enrolled in the school year, whether or not they take NSTP. */
    public function getAllStudents(Request $request)
    {
        $validated = $request->validate([
            'schoolYearId' => ['required', 'integer'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->allStudentsQuery((int) $validated['schoolYearId'], trim($validated['search'] ?? ''))
            ->paginate(10)
            ->through(function ($student) {
                $student->middle_name = $this->realMiddleName($student->middle_name);

                return $student;
            });
    }

    /** Some records hold "-", "N/A" or the word "NULL" for no middle name: those count as none. */
    private function realMiddleName(?string $middleName): ?string
    {
        $middleName = trim((string) $middleName);
        $placeholder = !preg_match('/\p{L}/u', $middleName) || in_array(strtolower($middleName), ['null', 'n/a'], true);

        return $placeholder ? null : $middleName;
    }

    /** The All Students list as an Excel file: the whole school year, not just the page or search on screen. */
    public function downloadAllStudents(Request $request)
    {
        $this->requireAgreement($request);

        $validated = $request->validate(['schoolYearId' => ['required', 'integer']]);

        $schoolYear = SchoolYear::with('semester')->findOrFail($validated['schoolYearId']);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $sheet->fromArray(['Student ID', 'Last Name', 'First Name', 'Middle Name', 'Course', 'Date Enrolled'], null, 'A1');
        $sheet->getStyle('A1:F1')->getFont()->setBold(true);

        foreach (['A' => 20, 'B' => 25, 'C' => 25, 'D' => 25, 'E' => 20, 'F' => 20] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        $row = 2;
        foreach ($this->allStudentsQuery($schoolYear->id)->get() as $student) {
            $cells = [
                'A' => $student->user_id_no,
                'B' => $student->last_name,
                'C' => $student->first_name,
                'D' => $this->realMiddleName($student->middle_name),
                'E' => "{$student->course}-{$student->year_level_id}{$student->course_section}",
                'F' => $student->date_enrolled ? date('M j, Y', strtotime($student->date_enrolled)) : '',
            ];

            // As text, so Excel doesn't turn an ID number into a date or a number.
            foreach ($cells as $column => $value) {
                $sheet->setCellValueExplicit($column . $row, (string) $value, DataType::TYPE_STRING);
            }
            $row++;
        }

        $this->addNotice($spreadsheet);
        $this->logDownload('the list of all students', $schoolYear->id, $row - 2);

        $writer = new Xlsx($spreadsheet);
        $fileName = "All Students_{$schoolYear->start_year}-{$schoolYear->end_year}_{$schoolYear->semester->semester_name}_Semester.xlsx";

        return new StreamedResponse(function () use ($writer) {
            $writer->save('php://output');
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /** The director agrees to the terms before each download of a student list (DownloadTerms.jsx). Evaluators aren't asked. */
    private function requireAgreement(Request $request): void
    {
        if ($request->user()->user_role === 'nstp_director') {
            $request->validate(['agreedToTerms' => ['accepted']], [
                'agreedToTerms.accepted' => 'Agree to the terms before downloading the list.',
            ]);
        }
    }

    /** The terms are gone after the click, so the director's files keep the main rules on a second sheet, with whose copy it is. */
    private function addNotice(Spreadsheet $spreadsheet): void
    {
        if (auth()->user()->user_role !== 'nstp_director') {
            return;
        }

        // A super admin using the director's account downloads their own copy.
        $person = User::find(session('impersonator_id')) ?? auth()->user();

        $sheet = $spreadsheet->createSheet()->setTitle('Confidential');
        $sheet->getTabColor()->setRGB('DC2626');
        $sheet->getColumnDimension('A')->setWidth(80);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);

        $lines = [
            'Confidential',
            "Downloaded by {$person->activityLogIdentity()['name']} on " . now()->format('M j, Y') . '.',
            "Don't share this file or upload it to an AI tool.",
            "If you got it by mistake, delete it and tell Opol Community College's data protection officer.",
        ];
        foreach ($lines as $index => $line) {
            $sheet->setCellValueExplicit('A' . ($index + 1), $line, DataType::TYPE_STRING);
        }

        // Styling a sheet makes it the open one: the file still opens on the list.
        $spreadsheet->setActiveSheetIndex(0);
    }

    private function logDownload(string $what, int|string|null $schoolYearId, int $students): void
    {
        $schoolYear = $this->activity->schoolYear($schoolYearId);
        $agreed = auth()->user()->user_role === 'nstp_director';

        $this->activity->record('nstp_students.downloaded', auth()->user(),
            "downloaded {$what} for {$schoolYear['label']}" . ($agreed ? ', after agreeing to the terms' : ''),
            ['school_year' => $schoolYear, 'students' => $students] + ($agreed ? ['agreed_to_terms' => true] : []));
    }

    private function allStudentsQuery(int $schoolYearId, string $search = '')
    {
        return EnrolledStudent::join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->join('users', 'users.id', '=', 'enrolled_students.student_id')
            ->join('user_information', 'user_information.user_id', '=', 'users.id')
            ->where('year_section.school_year_id', $schoolYearId)
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('users.user_id_no', 'like', "%{$search}%")
                        ->orWhere('user_information.first_name', 'like', "%{$search}%")
                        ->orWhere('user_information.last_name', 'like', "%{$search}%")
                        ->orWhereRaw("CONCAT(user_information.first_name, ' ', user_information.last_name) LIKE ?", ["%{$search}%"])
                        ->orWhereRaw("CONCAT(user_information.last_name, ', ', user_information.first_name) LIKE ?", ["%{$search}%"]);
                });
            })
            ->select(
                'enrolled_students.id',
                'users.user_id_no',
                'user_information.first_name',
                'user_information.middle_name',
                'user_information.last_name',
                'course_name_abbreviation as course',
                'year_section.section as course_section',
                'year_level_id',
                'enrolled_students.date_enrolled',
            )
            ->orderBy('user_information.last_name')
            ->orderBy('user_information.first_name')
            ->orderBy('enrolled_students.id');
    }

    public function getStudentSchedule(int $enrolledStudentId)
    {
        $student = EnrolledStudent::findOrFail($enrolledStudentId)->Student;

        if ($student) {
            $this->activity->record('nstp_students.schedule_viewed', $student,
                "viewed the schedule of {$this->activity->person($student)}", ['enrolled_student_id' => $enrolledStudentId]);
        }

        return response()->json($this->studentClasses($enrolledStudentId));
    }

    /** A search the director made in a list that is filtered in the browser. */
    public function logSearch(Request $request)
    {
        $validated = $request->validate([
            'list' => ['required', Rule::in(['dashboard-sections', 'section-students', 'submitted-grades'])],
            'component' => ['required_if:list,section-students', 'string', 'max:50'],
            'section' => ['required_if:list,section-students', 'string', 'max:50'],
            'search' => ['required', 'string', 'max:255'],
            'total' => ['required', 'integer', 'min:0'],
            'shown' => ['present', 'array', 'max:10'],
            'shown.*' => ['string', 'max:255'],
        ]);

        [$list, $things] = match ($validated['list']) {
            'dashboard-sections' => ['the sections on the dashboard', 'sections'],
            'section-students' => ['the students of section ' . strtoupper($validated['component']) . "-{$validated['section']}", 'people'],
            'submitted-grades' => ['the faculty in submitted grades', 'people'],
        };

        $this->activity->search($list, $validated['search'], (int) $validated['total'], $validated['shown'], $things);

        return response()->noContent();
    }

    public function viewSections($component)
    {
        return Inertia::render('NstpDirector/ComponentSection/Index', [
            'component' => $component
        ]);
    }

    public function getSections($component, Request $request)
    {
        $componentId = NstpComponent::where('component_name', $component)->first()->id;

        $sections = NstpSection::where('nstp_component_id', $componentId)
            ->where('school_year_id', $request->schoolYearId)
            ->with([
                // Only the name: the whole record holds birthday, address, contact number and more.
                'schedule.instructor:id',
                'schedule.instructor.InstructorInfo:user_id,first_name,middle_name,last_name',
                'schedule.room',
            ])
            ->withCount('students')
            ->get();

        return response()->json($sections);
    }

    public function addSection($schoolYearId, Request $request)
    {
        $componentId = NstpComponent::where('component_name', $request->component)->value('id');

        $lastSection = NstpSection::where('nstp_component_id', $componentId)
            ->where('school_year_id', $schoolYearId)
            ->orderBy('section', 'desc')
            ->value('section');

        $nextSection = $lastSection
            ? chr(ord(strtoupper($lastSection)) + 1)
            : 'A';

        $nstpSection = NstpSection::create([
            'nstp_component_id' => $componentId,
            'school_year_id' => $request->schoolYearId,
            'section' => $nextSection,
            'max_students' => 50,
        ]);

        NstpSectionSchedule::create([
            'nstp_section_id' => $nstpSection->id,
            'day' => 'TBA',
            'start_time' => 'TBA',
            'end_time' => 'TBA',
        ]);

        $properties = $this->activity->sectionProperties($nstpSection);
        $this->activity->record('nstp_sections.created', $nstpSection,
            "added section {$properties['section']} for {$properties['school_year']['label']}", $properties);
    }

    public function viewSectionStudents($component, $section)
    {
        return Inertia::render('NstpDirector/ComponentSection/StudentList/Index', [
            'component' => $component,
            'section' => $section
        ]);
    }

    public function getSectionSudents($component, $section, Request $request)
    {
        $componentId = NstpComponent::where('component_name', $request->component)->value('id');

        $students = NstpSection::select('student_subject_nstp_schedule.id', 'user_id_no', 'first_name', 'middle_name', 'last_name', 'course_name_abbreviation', 'year_section.section', 'year_level_id')
            ->where('nstp_sections.section', $section)
            ->where('nstp_component_id', $componentId)
            ->where('nstp_sections.school_year_id', $request->schoolYearId)
            ->join('nstp_section_schedules', 'nstp_section_schedules.nstp_section_id', '=', 'nstp_sections.id')
            ->join('student_subject_nstp_schedule', 'nstp_section_schedules.id', '=', 'student_subject_nstp_schedule.nstp_section_schedule_id')
            ->join('student_subjects', 'student_subjects.id', '=', 'student_subject_nstp_schedule.student_subject_id')
            ->join('enrolled_students', 'enrolled_students.id', '=', 'student_subjects.enrolled_students_id')
            ->join('users', 'users.id', '=', 'enrolled_students.student_id')
            ->join('user_information', 'user_information.user_id', '=', 'users.id')
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->orderBy('last_name', 'asc')
            ->get();

        return response()->json($students);
    }

    public function downloadSectionStudents($component, $section, Request $request)
    {
        $this->requireAgreement($request);

        $schoolYear = SchoolYear::where('id', '=', $request->schoolYearId)->with('semester')->first();

        // Get component ID
        $componentId = NstpComponent::where('component_name', $component)->value('id');

        // Fetch students
        $students = NstpSection::select(
            'user_id_no',
            'serial_number',
            'last_name',
            'first_name',
            'middle_name',
            'course_name_abbreviation', // Selected Course abbreviation
            'gender',
            'birthday',
            'present_address',
            'contact_number',
            'users.email', // Added email to the select query
            'year_section.section as year_section_name',
            'year_level_id',
            'midterm_grade',
            'final_grade'
        )
            ->where('nstp_sections.section', $section)
            ->where('nstp_component_id', $componentId)
            ->where('nstp_sections.school_year_id', $request->schoolYearId)
            ->join('nstp_section_schedules', 'nstp_section_schedules.nstp_section_id', '=', 'nstp_sections.id')
            ->join('student_subject_nstp_schedule', 'nstp_section_schedules.id', '=', 'student_subject_nstp_schedule.nstp_section_schedule_id')
            ->join('student_subjects', 'student_subjects.id', '=', 'student_subject_nstp_schedule.student_subject_id')
            ->join('enrolled_students', 'enrolled_students.id', '=', 'student_subjects.enrolled_students_id')
            ->join('users', 'users.id', '=', 'enrolled_students.student_id')
            ->join('user_information', 'user_information.user_id', '=', 'users.id')
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->orderBy('last_name', 'asc')
            ->get();

        // Initialize Spreadsheet
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Set Headers
        $sheet->setCellValue('A1', 'Serial Number');
        $sheet->setCellValue('B1', 'ID Number');
        $sheet->setCellValue('C1', 'Surname');
        $sheet->setCellValue('D1', 'First Name');
        $sheet->setCellValue('E1', 'Middle Name');
        $sheet->setCellValue('F1', 'Gender');
        $sheet->setCellValue('G1', 'Course/Program');
        $sheet->setCellValue('H1', 'Birthdate');
        $sheet->setCellValue('I1', 'Address');
        $sheet->setCellValue('J1', 'TELEPHONE/MOBILE NO.');
        $sheet->setCellValue('K1', 'Email Address');
        $sheet->setCellValue('L1', 'Final Grade');
        $sheet->setCellValue('M1', 'Remarks');

        // Make the header row bold
        $sheet->getStyle('A1:M1')->getFont()->setBold(true);

        // Set Column Widths
        $sheet->getColumnDimension('A')->setWidth(20);
        $sheet->getColumnDimension('B')->setWidth(20);
        $sheet->getColumnDimension('C')->setWidth(20);
        $sheet->getColumnDimension('D')->setWidth(20);
        $sheet->getColumnDimension('E')->setWidth(20);
        $sheet->getColumnDimension('F')->setWidth(20);
        $sheet->getColumnDimension('G')->setWidth(20);
        $sheet->getColumnDimension('H')->setWidth(20);
        $sheet->getColumnDimension('I')->setWidth(50);
        $sheet->getColumnDimension('J')->setWidth(25);
        $sheet->getColumnDimension('K')->setWidth(40);
        $sheet->getColumnDimension('L')->setWidth(15);
        $sheet->getColumnDimension('M')->setWidth(12);

        // Populate Data
        $row = 2;
        foreach ($students as $student) {
            $sheet->setCellValue('A' . $row, $student->serial_number); // Changed from id to serial_number
            $sheet->setCellValue('B' . $row, $student->user_id_no);
            $sheet->setCellValue('C' . $row, $student->last_name);
            $sheet->setCellValue('D' . $row, $student->first_name);
            $sheet->setCellValue('E' . $row, $student->middle_name);
            $sheet->setCellValue('F' . $row, $student->gender);

            // Combined course abbreviation with year and section (e.g. BSIT 3-A)
            $courseText = $student->course_name_abbreviation;
            $sheet->setCellValue('G' . $row, $courseText);

            // Format the birthday to "July 1, 2003"
            $formattedBirthday = $student->birthday
                ? \Carbon\Carbon::parse($student->birthday)->format('F j, Y')
                : ''; // fallback to empty string if birthday is null
            $sheet->setCellValue('H' . $row, $formattedBirthday);

            $sheet->setCellValue('I' . $row, $student->present_address);
            $sheet->setCellValue('J' . $row, $student->contact_number);
            $sheet->setCellValue('K' . $row, $student->email); // Maps to users.email

            // Column L: the final rating, as text ("2.0"); column M: PASSED,
            // FAILED or DROPPED, red unless passed. Blank without both grades.
            $rating = FinalRating::of($student);
            $remark = FinalRating::remark($rating);

            if ($rating === null) {
                $sheet->setCellValue("L{$row}", '');
                $sheet->setCellValue("M{$row}", '');
            } else {
                $sheet->setCellValueExplicit("L{$row}", $rating, DataType::TYPE_STRING);
                $sheet->setCellValue("M{$row}", $remark);

                if ($remark !== 'PASSED') {
                    $sheet->getStyle("L{$row}:M{$row}")->getFont()->getColor()->setARGB(Color::COLOR_RED);
                }
            }

            $row++;
        }

        // Prepare File for Download
        $this->addNotice($spreadsheet);
        $this->logDownload('the students of section ' . strtoupper($component) . "-{$section}", $schoolYear->id, $students->count());

        $filename = $schoolYear->start_year . '-' . $schoolYear->end_year . '_' . $schoolYear->semester->semester_name . '_Semester'  . '_' . strtoupper($component) . "_{$section}_Students.xlsx";
        $tempPath = tempnam(sys_get_temp_dir(), 'students_');

        // Save and Write
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        // Return Download Response and clean up temp file
        return response()->download($tempPath, $filename)->deleteFileAfterSend(true);
    }

    public function downloadStudents($component, Request $request)
    {
        $this->requireAgreement($request);

        $schoolYear = SchoolYear::where('id', '=', $request->schoolYearId)->with('semester')->first();

        // Get component ID
        $componentId = NstpComponent::where('component_name', $component)->value('id');

        // Fetch students
        $students = NstpSection::select(
            'user_id_no',
            'serial_number',
            'last_name',
            'first_name',
            'middle_name',
            'course_name_abbreviation', // Selected Course abbreviation
            'gender',
            'birthday',
            'present_address',
            'contact_number',
            'users.email', // Added email to the select query
            'year_section.section as year_section_name',
            'year_level_id',
            'midterm_grade',
            'final_grade',
            'gender'
        )
            ->where('nstp_component_id', $componentId)
            ->where('nstp_sections.school_year_id', $request->schoolYearId)
            ->join('nstp_section_schedules', 'nstp_section_schedules.nstp_section_id', '=', 'nstp_sections.id')
            ->join('student_subject_nstp_schedule', 'nstp_section_schedules.id', '=', 'student_subject_nstp_schedule.nstp_section_schedule_id')
            ->join('student_subjects', 'student_subjects.id', '=', 'student_subject_nstp_schedule.student_subject_id')
            ->join('enrolled_students', 'enrolled_students.id', '=', 'student_subjects.enrolled_students_id')
            ->join('users', 'users.id', '=', 'enrolled_students.student_id')
            ->join('user_information', 'user_information.user_id', '=', 'users.id')
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->orderBy('last_name', 'asc')
            ->get();

        // Initialize Spreadsheet
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Set Headers
        $sheet->setCellValue('A1', 'Serial Number');
        $sheet->setCellValue('B1', 'ID Number');
        $sheet->setCellValue('C1', 'Surname');
        $sheet->setCellValue('D1', 'First Name');
        $sheet->setCellValue('E1', 'Middle Name');
        $sheet->setCellValue('F1', 'Gender');
        $sheet->setCellValue('G1', 'Course/Program');
        $sheet->setCellValue('H1', 'Birthdate');
        $sheet->setCellValue('I1', 'Address');
        $sheet->setCellValue('J1', 'TELEPHONE/MOBILE NO.');
        $sheet->setCellValue('K1', 'Email Address');
        $sheet->setCellValue('L1', 'Final Grade');
        $sheet->setCellValue('M1', 'Remarks');

        // Make the header row bold
        $sheet->getStyle('A1:M1')->getFont()->setBold(true);

        // Set Column Widths
        $sheet->getColumnDimension('A')->setWidth(20);
        $sheet->getColumnDimension('B')->setWidth(20);
        $sheet->getColumnDimension('C')->setWidth(20);
        $sheet->getColumnDimension('D')->setWidth(20);
        $sheet->getColumnDimension('E')->setWidth(20);
        $sheet->getColumnDimension('F')->setWidth(20);
        $sheet->getColumnDimension('G')->setWidth(20);
        $sheet->getColumnDimension('H')->setWidth(20);
        $sheet->getColumnDimension('I')->setWidth(50);
        $sheet->getColumnDimension('J')->setWidth(25);
        $sheet->getColumnDimension('K')->setWidth(40);
        $sheet->getColumnDimension('L')->setWidth(15);
        $sheet->getColumnDimension('M')->setWidth(12);

        // Populate Data
        $row = 2;
        foreach ($students as $student) {
            $sheet->setCellValue('A' . $row, $student->serial_number); // Changed from id to serial_number
            $sheet->setCellValue('B' . $row, $student->user_id_no); // Changed from id to serial_number
            $sheet->setCellValue('C' . $row, $student->last_name);
            $sheet->setCellValue('D' . $row, $student->first_name);
            $sheet->setCellValue('E' . $row, $student->middle_name);
            $sheet->setCellValue('F' . $row, $student->gender);

            // Combined course abbreviation with year and section (e.g. BSIT 3-A)
            $courseText = $student->course_name_abbreviation;
            $sheet->setCellValue('G' . $row, $courseText);

            // Format the birthday to "July 1, 2003"
            $formattedBirthday = $student->birthday
                ? \Carbon\Carbon::parse($student->birthday)->format('F j, Y')
                : ''; // fallback to empty string if birthday is null
            $sheet->setCellValue('H' . $row, $formattedBirthday);

            $sheet->setCellValue('I' . $row, $student->present_address);
            $sheet->setCellValue('J' . $row, $student->contact_number);
            $sheet->setCellValue('K' . $row, $student->email);

            // Column L: the final rating, as text ("2.0"); column M: PASSED,
            // FAILED or DROPPED, red unless passed. Blank without both grades.
            $rating = FinalRating::of($student);
            $remark = FinalRating::remark($rating);

            if ($rating === null) {
                $sheet->setCellValue("L{$row}", '');
                $sheet->setCellValue("M{$row}", '');
            } else {
                $sheet->setCellValueExplicit("L{$row}", $rating, DataType::TYPE_STRING);
                $sheet->setCellValue("M{$row}", $remark);

                if ($remark !== 'PASSED') {
                    $sheet->getStyle("L{$row}:M{$row}")->getFont()->getColor()->setARGB(Color::COLOR_RED);
                }
            }

            $row++;
        }

        // Prepare File for Download
        $this->addNotice($spreadsheet);
        $this->logDownload('the ' . strtoupper($component) . ' students', $schoolYear->id, $students->count());

        $filename = $schoolYear->start_year . '-' . $schoolYear->end_year . '_' . $schoolYear->semester->semester_name . '_Semester' . '_' . strtoupper($component) . "_Students.xlsx";
        $tempPath = tempnam(sys_get_temp_dir(), 'students_');

        // Save and Write
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        // Return Download Response and clean up temp file
        return response()->download($tempPath, $filename)->deleteFileAfterSend(true);
    }

    public function removeSection(Request $request)
    {
        $request->validate([
            'id' => 'required|integer',
        ]);

        // Correct way: find() automatically looks at the 'id' column
        $section = NstpSection::find($request->id);

        if ($section) {
            $properties = $this->activity->sectionProperties($section) + ['students' => $section->students()->count()];

            // Delete related schedules first
            NstpSectionSchedule::where('nstp_section_id', $section->id)->delete();

            // Delete the section
            $section->delete();

            $this->activity->record('nstp_sections.deleted', $section,
                "deleted section {$properties['section']} of {$properties['school_year']['label']}", $properties);
        }
    }

    public function removeStudent(Request $request)
    {
        $request->validate([
            'id' => 'required|integer',
        ]);

        $placement = StudentSubjectNstpSchedule::find($request->id);
        [$student, $section] = $this->activity->placement($placement);

        if ($placement?->delete()) {
            $this->activity->record('nstp_students.removed', $student ?? $placement,
                "removed {$this->activity->person($student)} from section {$this->activity->section($section)}",
                $section ? $this->activity->sectionProperties($section) : []);
        }
    }

    public function moveStudent(Request $request)
    {
        $request->validate([
            'studentSubejctNstpSchedId' => 'required|integer',
            'nstpSectionSchedId' => 'required|integer',
        ]);

        $placement = StudentSubjectNstpSchedule::find($request->studentSubejctNstpSchedId);
        if (!$placement) {
            return;
        }

        [$student, $from] = $this->activity->placement($placement);
        $placement->update(['nstp_section_schedule_id' => $request->nstpSectionSchedId]);

        if ($placement->wasChanged('nstp_section_schedule_id')) {
            [, $to] = $this->activity->placement($placement);
            $this->activity->record('nstp_students.moved', $student ?? $placement,
                "moved {$this->activity->person($student)} from section {$this->activity->section($from)} to {$this->activity->section($to)}",
                [
                    'from' => $from ? $this->activity->sectionProperties($from) : null,
                    'to' => $to ? $this->activity->sectionProperties($to) : null,
                ]);
        }
    }

    public function changeSectionInfo(Request $request)
    {
        $section = NstpSection::findOrFail($request->nstpSectionId);
        $before = $section->only('section', 'max_students');
        $label = $this->activity->section($section);

        $section->update([
            'max_students' => $request->maxStudent,
            'section' => $request->section
        ]);

        $changes = $this->activity->changes($before, $section->only('section', 'max_students'));
        if ($changes) {
            $this->activity->record('nstp_sections.updated', $section,
                "changed section {$label}: {$this->activity->describe($changes)}",
                $this->activity->sectionProperties($section) + ['changes' => $changes]);
        }
    }

    public function getAllRooms()
    {
        $rooms = Room::all();

        return response()->json($rooms);
    }

    public function getAllInstructors()
    {
        $instructors = User::select('users.id', 'first_name', 'last_name', 'middle_name')
            ->leftJoin('user_information', 'users.id', '=', 'user_information.user_id')
            ->join('faculty', 'users.id', '=', 'faculty.faculty_id')
            ->where('faculty.active', '=', 1)
            ->whereIn('users.user_role', ['faculty', 'program_head', 'registrar', 'evaluator'])
            ->orderBy('last_name', 'ASC')
            ->get();

        return response()->json($instructors);
    }

    public function getNstpInstructors()
    {
        $instructors = User::select('users.id', 'first_name', 'last_name', 'middle_name')
            ->leftJoin('user_information', 'users.id', '=', 'user_information.user_id')
            ->where('users.active', '=', 1)
            ->where('users.user_role', '=', 'nstp_faculty')
            ->orderBy('last_name', 'ASC')
            ->get();

        return response()->json($instructors);
    }

    public function updateSection(Request $request)
    {
        // Find the record by ID
        $class = NstpSectionSchedule::find($request->id);

        // Check if class exists
        if (!$class) {
            return response()->json(['message' => 'Class not found'], 404);
        }

        $before = $this->activity->schedule($class);

        // Update the record
        $class->update([
            'day' => $request->day,
            'start_time' => $request->start_time,
            'end_time' => $request->end_time,
            'room_id' => $request->room_id,
            'faculty_id' => $request->faculty_id,
        ]);

        $changes = $this->activity->changes($before, $this->activity->schedule($class));
        $section = $class->NstpSection;
        if ($changes) {
            $this->activity->record('nstp_sections.schedule_updated', $section ?? $class,
                "changed the schedule of section {$this->activity->section($section)}: {$this->activity->describe($changes)}",
                ($section ? $this->activity->sectionProperties($section) : []) + ['changes' => $changes]);
        }
    }

    public function getRoomSchedules(Request $request)
    {
        // Primary Schedules (Main Schedule)
        $mainSched = YearSectionSubjects::select(
            'year_section_subjects.id',
            'day',
            'descriptive_title',
            'end_time',
            'year_section_subjects.faculty_id',
            'year_section_subjects.id',
            'room_id',
            'start_time',
            'subject_id',
            'year_section_id',
            'first_name',
            'middle_name',
            'last_name',
            'class_code',
            'school_year_id'
        )
            ->where('school_year_id', '=', $request->schoolYearID)
            ->where('room_id', '=', $request->roomID)
            ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->leftJoin('users', 'users.id', '=', 'year_section_subjects.faculty_id')
            ->leftJoin('user_information', 'users.id', '=', 'user_information.user_id')
            ->get();

        // Secondary Schedules
        $secondSched = SubjectSecondarySchedule::select(
            'subject_secondary_schedule.id',
            'subject_secondary_schedule.day',
            'subject_secondary_schedule.room_id',
            'subject_secondary_schedule.start_time',
            'subject_secondary_schedule.end_time',
            'subject_secondary_schedule.year_section_subjects_id',
            'year_section.school_year_id',
            'descriptive_title',
            'year_section_subjects.faculty_id',
            'subject_id',
            'year_section_id',
            'first_name',
            'middle_name',
            'last_name',
            'class_code',
        )
            ->where('school_year_id', '=', $request->schoolYearID)
            ->where('subject_secondary_schedule.room_id', '=', $request->roomID)
            ->join('year_section_subjects', 'year_section_subjects.id', '=', 'subject_secondary_schedule.year_section_subjects_id')
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->leftJoin('users', 'users.id', '=', 'year_section_subjects.faculty_id')
            ->leftJoin('user_information', 'users.id', '=', 'user_information.user_id')
            ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
            ->get();

        $nstpSched = NstpSectionSchedule::select(
            'nstp_section_schedules.id',
            'day',
            'end_time',
            'room_id',
            'start_time',
        )
            ->where('school_year_id', '=', $request->schoolYearID)
            ->where('room_id', '=', $request->roomID)
            ->join('nstp_sections', 'nstp_sections.id', '=', 'nstp_section_schedules.id')
            ->where('nstp_section_schedules.room_id', '=', $request->roomID)
            ->get();

        return response()->json(['main' => $mainSched, 'second' => $secondSched, 'nstp' => $nstpSched]);
    }

    public function getInstructorSchedules(Request $request)
    {
        $instructor = YearSectionSubjects::select(
            'year_section_subjects.id',
            'day',
            'descriptive_title',
            'end_time',
            'year_section_subjects.faculty_id',
            'year_section_subjects.id',
            'room_id',
            'start_time',
            'subject_id',
            'year_section_id',
            'first_name',
            'middle_name',
            'last_name',
            'class_code',
            'school_year_id'
        )
            ->where('school_year_id', '=', $request->schoolYearID)
            ->where('faculty_id', '=', $request->instructorId)
            ->with('SecondarySchedule')
            ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->leftJoin('users', 'users.id', '=', 'year_section_subjects.faculty_id')
            ->leftJoin('user_information', 'users.id', '=', 'user_information.user_id')
            ->get();

        $nstpSched = NstpSectionSchedule::select(
            'nstp_section_schedules.id',
            'day',
            'end_time',
            'faculty_id',
            'start_time',
        )
            ->where('faculty_id', $request->instructorId)
            ->join('nstp_sections', 'nstp_sections.id', '=', 'nstp_section_schedules.id')
            ->where('school_year_id', $request->schoolYearID)
            ->get();

        return response()->json(['yearSectionSubjectsSched' => $instructor, 'nstpSched' => $nstpSched], 200);
    }

    public function viewRoomsSchedules()
    {
        return Inertia::render('NstpDirector/Schedules/Room/Index');
    }

    public function getRoomsSchedules(Request $request)
    {
        $rooms = Room::select('rooms.id', 'room_name')
            ->with([
                'Schedules' => function ($query) use ($request) {
                    // Primary schedules query
                    $query->select(
                        'day',
                        'descriptive_title',
                        'end_time',
                        'year_section_subjects.faculty_id',
                        'year_section_subjects.id',
                        'room_id',
                        'start_time',
                        'subject_id',
                        'year_section_id',
                        'first_name',
                        'middle_name',
                        'last_name',
                        'class_code',
                        'school_year_id'
                    )
                        ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
                        ->leftjoin('users', 'users.id', '=', 'year_section_subjects.faculty_id')
                        ->leftjoin('user_information', 'users.id', '=', 'user_information.user_id')
                        ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
                        ->where('school_year_id', '=', $request->schoolYearID);

                    // Secondary schedules query
                    $secondarySchedules = DB::table('subject_secondary_schedule')
                        ->select(
                            'subject_secondary_schedule.day',
                            'descriptive_title',
                            'subject_secondary_schedule.end_time',
                            'year_section_subjects.faculty_id',
                            'year_section_subjects.id',
                            'subject_secondary_schedule.room_id', // Correct room_id for secondary schedules
                            'subject_secondary_schedule.start_time',
                            'subject_id',
                            'year_section_id',
                            'first_name',
                            'middle_name',
                            'last_name',
                            'class_code',
                            'school_year_id'
                        )
                        ->join('year_section_subjects', 'year_section_subjects.id', '=', 'subject_secondary_schedule.year_section_subjects_id') // Corrected join condition
                        ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
                        ->leftjoin('users', 'users.id', '=', 'year_section_subjects.faculty_id')
                        ->leftjoin('user_information', 'users.id', '=', 'user_information.user_id')
                        ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
                        ->where('school_year_id', '=', $request->schoolYearID);

                    // Combine primary and secondary schedules using union
                    $query->union($secondarySchedules);
                }
            ])
            ->orderBy('room_name', 'asc')
            ->get();

        $nstpSched = NstpSectionSchedule::select(
            'nstp_sections.id as nstp_section_id',
            'nstp_section_schedules.id',
            'component_name',
            'day',
            'end_time',
            'faculty_id',
            'room_id',
            'start_time',
            'room_name',
            'first_name',
            'middle_name',
            'last_name',
            'school_year_id',
            'section',
            DB::raw('3 as lecture_hours'),
            DB::raw('0 as laboratory_hours'),
            DB::raw('null as secondary_schedule'),
        )
            ->join('nstp_sections', 'nstp_sections.id', '=', 'nstp_section_schedules.nstp_section_id')
            ->join('nstp_components', 'nstp_components.id', '=', 'nstp_sections.nstp_component_id')
            ->leftJoin('rooms', 'rooms.id', '=', 'nstp_section_schedules.room_id')
            ->leftJoin('users', 'users.id', '=', 'nstp_section_schedules.faculty_id')
            ->leftJoin('user_information', 'users.id', '=', 'user_information.user_id')
            ->where('school_year_id', $request->schoolYearID)
            ->get();

        return response()->json(['yearSectionSubjectsSched' => $rooms, 'nstpSched' => $nstpSched]);
    }

    public function viewFacultiesSchedules()
    {
        return Inertia::render('NstpDirector/Schedules/Faculty/Index');
    }

    public function getFacultiesSchedules(Request $request)
    {
        $yearSectionSched = User::select('users.id', 'faculty_id', 'first_name', 'middle_name', 'last_name', 'faculty.active')
            ->with([
                'Schedules' => function ($query) use ($request) {
                    $query->select(
                        'room_name',
                        'day',
                        'descriptive_title',
                        'end_time',
                        'faculty_id',
                        'year_section_subjects.id',
                        'room_id',
                        'start_time',
                        'subject_id',
                        'year_section_id',
                        'class_code',
                        'school_year_id',
                        'lecture_hours',
                        'laboratory_hours',
                    )
                        ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
                        ->leftjoin('rooms', 'rooms.id', '=', 'year_section_subjects.room_id')
                        ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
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
                        ->withCount('SubjectEnrolledStudents as student_count')
                        ->where('school_year_id', '=', $request->schoolYearId);
                }
            ])
            ->join('faculty', 'users.id', '=', 'faculty.faculty_id')
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->where('faculty.active', '=', 1)
            ->orderBy('last_name', 'asc')
            ->get();

        $nstpSched = NstpSectionSchedule::select(
            'nstp_sections.id as nstp_section_id',
            'nstp_section_schedules.id',
            'day',
            'end_time',
            'faculty_id',
            'start_time',
            'room_id',
            'school_year_id',
            'section',
            'room_name',
            'component_name',
            DB::raw('3 as lecture_hours'),
            DB::raw('0 as laboratory_hours'),
            DB::raw('null as secondary_schedule'),
        )
            ->join('nstp_sections', 'nstp_sections.id', '=', 'nstp_section_schedules.nstp_section_id')
            ->join('nstp_components', 'nstp_components.id', '=', 'nstp_sections.nstp_component_id')
            ->leftJoin('rooms', 'rooms.id', '=', 'nstp_section_schedules.room_id')
            ->where('school_year_id', $request->schoolYearId)
            ->withCount([
                'studentSubjects as student_count'
            ])
            ->get();

        return response()->json(['yearSectionSubjectsSched' => $yearSectionSched, 'nstpSched' => $nstpSched]);
    }

    public function getAllComponentSections(Request $request)
    {
        return NstpSection::select(
            'nstp_sections.id',
            'nstp_component_id',
            'school_year_id',
            'section',
            'max_students',
            'component_name'
        )
            ->join('nstp_components', 'nstp_sections.nstp_component_id', '=', 'nstp_components.id')
            ->where('school_year_id', $request->schoolYearId)
            ->with('schedule')
            ->withCount('students')
            ->orderBy('nstp_component_id', 'asc')
            ->orderBy('section', 'asc')
            ->get();
    }

    public function getStudentsWithNstp(Request $request)
    {
        $schoolYearId = $request->schoolYearId;

        $student = User::select('id')
            ->orWhere('user_id_no', 'like', '%' . $request->studentId)
            ->first();

        // if student id not exist
        if (!$student) {
            return response()->json(['message' => 'No student found'], 400);
        }

        $studentInfo = User::where('users.id', $student->id)
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->select('users.id', 'user_id_no', 'user_information.first_name', 'user_information.middle_name', 'user_information.last_name')
            ->first();

        $enrolled = EnrolledStudent::where('school_year_id', $schoolYearId)
            ->where('student_id', $student->id)
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->first();

        if (!$enrolled) {
            return response()->json(['message' => $studentInfo->first_name . ' ' . $studentInfo->middle_name . ' ' . $studentInfo->last_name . ' is not enrolled.'], 400);
        }

        $enrolledStudent = EnrolledStudent::select('enrolled_students.id')
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->where('school_year_id', '=', $request->schoolYearId)
            ->where('student_id', '=', $student->id)
            ->first();

        if (!$enrolledStudent) {
            return response()->json([
                'error' => 'You are not currently enrolled in this school year.',
            ], 403);
        }

        $classes = $this->studentClasses($enrolledStudent->id);

        $hasNstp = collect($classes)->contains('type', 'nstp');

        if (!$hasNstp) {
            return response()->json(['message' => $studentInfo->first_name . ' ' . $studentInfo->middle_name . ' ' . $studentInfo->last_name . ' has no NSTP subject.'], 400);
        }

        return response()->json([
            'message' => 'success',
            'studentInfo' => $studentInfo,
            'classes' => $classes
        ]);
    }

    /** The student's classes and their schedules. NSTP uses the schedule of the student's NSTP section, once they have one. */
    private function studentClasses(int $enrolledStudentId)
    {
        return YearSectionSubjects::where('enrolled_students_id', $enrolledStudentId)
            ->join('student_subjects', 'year_section_subjects.id', '=', 'student_subjects.year_section_subjects_id')
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->leftJoin('rooms', 'rooms.id', '=', 'year_section_subjects.room_id')
            ->leftJoin('users', 'users.id', '=', 'year_section_subjects.faculty_id')
            ->leftJoin('user_information', 'users.id', '=', 'user_information.user_id')

            // NSTP joins
            ->leftJoin('student_subject_nstp_schedule as nstp_schedule', 'nstp_schedule.student_subject_id', '=', 'student_subjects.id')
            ->leftJoin('nstp_section_schedules', 'nstp_section_schedules.id', '=', 'nstp_schedule.nstp_section_schedule_id')
            ->leftJoin('nstp_sections', 'nstp_sections.id', '=', 'nstp_section_schedules.nstp_section_id')
            ->leftJoin('nstp_components', 'nstp_components.id', '=', 'nstp_sections.nstp_component_id')
            ->leftJoin('rooms as nstp_rooms', 'nstp_rooms.id', '=', 'nstp_section_schedules.room_id')
            ->leftJoin('users as nstp_faculty', 'nstp_faculty.id', '=', 'nstp_section_schedules.faculty_id')
            ->leftJoin('user_information as nstp_faculty_information', 'nstp_faculty.id', '=', 'nstp_faculty_information.user_id')
            ->selectRaw('
                        nstp_schedule.id as nstp_student_schedule_id,
                        enrolled_students_id,
                        student_subjects.id as student_subject_id,
                        student_subjects.dropped,
                        year_section_subjects.id,
                        descriptive_title,
                        subjects.type,
                        component_name,
                    
                        CASE 
                            WHEN subjects.type = "nstp" 
                                THEN nstp_faculty_information.first_name
                            ELSE user_information.first_name
                        END as first_name,
                    
                        CASE 
                            WHEN subjects.type = "nstp" 
                                THEN nstp_faculty_information.last_name
                            ELSE user_information.last_name
                        END as last_name,
                    
                        CASE 
                            WHEN subjects.type = "nstp" 
                                THEN nstp_faculty_information.middle_name
                            ELSE user_information.middle_name
                        END as middle_name,
                    
                        CASE 
                            WHEN subjects.type = "nstp" 
                                THEN COALESCE(nstp_rooms.room_name, rooms.room_name)
                            ELSE rooms.room_name
                        END as room_name,
                    
                        CASE 
                            WHEN subjects.type = "nstp" 
                                THEN COALESCE(nstp_section_schedules.start_time, year_section_subjects.start_time)
                            ELSE year_section_subjects.start_time
                        END as start_time,
                    
                        CASE 
                            WHEN subjects.type = "nstp" 
                                THEN COALESCE(nstp_section_schedules.end_time, year_section_subjects.end_time)
                            ELSE year_section_subjects.end_time
                        END as end_time,
                    
                        CASE 
                            WHEN subjects.type = "nstp" 
                                THEN COALESCE(nstp_section_schedules.day, year_section_subjects.day)
                            ELSE year_section_subjects.day
                        END as day
                    ')

            ->with(['SecondarySchedule' => function ($query) {
                $query->select(
                    'subject_secondary_schedule.id',
                    'year_section_subjects_id',
                    'faculty_id',
                    'room_id',
                    'day',
                    'start_time',
                    'end_time',
                    'rooms.room_name'
                )->leftJoin('rooms', 'rooms.id', '=', 'subject_secondary_schedule.room_id');
            }])
            ->get();
    }

    public function enrollStudent(Request $request)
    {
        $placement = StudentSubjectNstpSchedule::create([
            'nstp_section_schedule_id' => $request->nstpSectionScheduleId,
            'student_subject_id' => $request->studentNstpSubjectId,
        ]);

        [$student, $section] = $this->activity->placement($placement);
        $this->activity->record('nstp_students.enrolled', $student ?? $placement,
            "enrolled {$this->activity->person($student)} in section {$this->activity->section($section)}",
            $section ? $this->activity->sectionProperties($section) : []);
    }

    public function downloadEnrolledStudent(Request $request)
    {
        $this->requireAgreement($request);

        $schoolYear = SchoolYear::where('id', '=', $request->schoolYearId)
            ->with('Semester')
            ->first();

        $students = StudentSubjectNstpSchedule::join('nstp_section_schedules', 'student_subject_nstp_schedule.nstp_section_schedule_id', '=', 'nstp_section_schedules.id')
            ->join('nstp_sections', 'nstp_section_schedules.nstp_section_id', '=', 'nstp_sections.id')
            ->join('nstp_components', 'nstp_components.id', '=', 'nstp_sections.nstp_component_id')
            ->where('nstp_sections.school_year_id', $request->schoolYearId)
            ->join('student_subjects', 'student_subjects.id', '=', 'student_subject_nstp_schedule.student_subject_id')
            ->join('enrolled_students', 'enrolled_students.id', '=', 'student_subjects.enrolled_students_id')
            ->join('users', 'users.id', '=', 'enrolled_students.student_id')
            ->join('user_information', 'user_information.user_id', '=', 'users.id')
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->select(
                'users.user_id_no',
                'user_information.first_name',
                'user_information.middle_name',
                'user_information.last_name',
                'enrolled_students.id as enrolled_student_id',
                'nstp_sections.section as nstp_section',
                'component_name',
                'student_subject_nstp_schedule.created_at as enrolled_date',
                'course_name_abbreviation as course',
                'year_section.section as course_section',
                'year_level_id',
            )
            ->orderBy('last_name', 'ASC')
            ->distinct()
            ->get();

        // 2. Initialize Spreadsheet
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // 3. Set Headers
        $headers = ['Student ID', 'Name', 'Course', 'NSTP Section', 'Date Enrolled'];
        $sheet->fromArray($headers, NULL, 'A1');

        // Style the header (Optional but recommended)
        $sheet->getStyle('A1:E1')->getFont()->setBold(true);

        $sheet->getColumnDimension('A')->setWidth(25);
        $sheet->getColumnDimension('B')->setWidth(30);
        $sheet->getColumnDimension('C')->setWidth(25);
        $sheet->getColumnDimension('D')->setWidth(20);
        $sheet->getColumnDimension('E')->setWidth(30);

        // 4. Fill Data
        $row = 2;
        foreach ($students as $student) {
            // Format Name: Lastname, Firstname MI.
            $mi = $student->middle_name ? strtoupper(substr($student->middle_name, 0, 1)) . '.' : '';
            $fullName = "{$student->last_name}, {$student->first_name} {$mi}";

            // Format Course: {course}-{year}{section}
            $courseDisplay = "{$student->course}-{$student->year_level_id}{$student->course_section}";

            // Format NSTP: {COMPONENT}-{section}
            $nstpDisplay = strtoupper($student->component_name) . "-{$student->nstp_section}";

            // Date enrolled
            $formattedDate = date('d-m-Y', strtotime($student->enrolled_date));

            $sheet->setCellValue('A' . $row, $student->user_id_no);
            $sheet->setCellValue('B' . $row, $fullName);
            $sheet->setCellValue('C' . $row, $courseDisplay);
            $sheet->setCellValue('D' . $row, $nstpDisplay);
            $sheet->setCellValue('E' . $row, $formattedDate);
            $row++;
        }

        // 5. Stream the response to the browser
        $this->addNotice($spreadsheet);
        $this->logDownload('the students enrolled in NSTP', $schoolYear->id, $students->count());

        $writer = new Xlsx($spreadsheet);
        $fileName = 'NSTP - Enrolled Students_' . $schoolYear->start_year . '-' . $schoolYear->end_year . '_' . $schoolYear->Semester->semester_name . '_Semester-' . now() . '.xlsx';

        return new StreamedResponse(function () use ($writer) {
            $writer->save('php://output');
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    public function downloadNotEnrolledStudent(Request $request)
    {
        $this->requireAgreement($request);

        $schoolYear = SchoolYear::where('id', '=', $request->schoolYearId)
            ->with('Semester')
            ->first();

        $students = StudentSubject::join('year_section_subjects', 'student_subjects.year_section_subjects_id', '=', 'year_section_subjects.id')
            ->join('year_section', 'year_section_subjects.year_section_id', '=', 'year_section.id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->join('subjects', 'year_section_subjects.subject_id', '=', 'subjects.id')
            ->join('enrolled_students', 'enrolled_students.id', '=', 'student_subjects.enrolled_students_id')
            ->join('users', 'users.id', '=', 'enrolled_students.student_id')
            ->join('user_information', 'user_information.user_id', '=', 'users.id')
            ->leftJoin('student_subject_nstp_schedule', 'student_subject_nstp_schedule.student_subject_id', '=', 'student_subjects.id')
            ->where('year_section.school_year_id', $request->schoolYearId)
            ->where('subjects.type', 'nstp')
            ->whereNull('student_subject_nstp_schedule.id')
            ->select(
                'users.user_id_no',
                'user_information.first_name',
                'user_information.middle_name',
                'user_information.last_name',
                'enrolled_students.id as enrolled_student_id',
                'course_name_abbreviation as course',
                'year_section.section as course_section',
                'year_level_id',
                'contact_number'
            )
            ->orderBy('last_name', 'ASC')
            ->distinct()
            ->get();

        // 2. Initialize Spreadsheet
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // 3. Set Headers
        $headers = ['Student ID', 'Name', 'Course', 'Contact No.'];
        $sheet->fromArray($headers, NULL, 'A1');

        // Style the header (Optional but recommended)
        $sheet->getStyle('A1:E1')->getFont()->setBold(true);

        $sheet->getColumnDimension('A')->setWidth(25);
        $sheet->getColumnDimension('B')->setWidth(30);
        $sheet->getColumnDimension('C')->setWidth(25);
        $sheet->getColumnDimension('D')->setWidth(20);

        // 4. Fill Data
        $row = 2;
        foreach ($students as $student) {
            // Format Name: Lastname, Firstname MI.
            $mi = $student->middle_name ? strtoupper(substr($student->middle_name, 0, 1)) . '.' : '';
            $fullName = "{$student->last_name}, {$student->first_name} {$mi}";

            // Format Course: {course}-{year}{section}
            $courseDisplay = "{$student->course}-{$student->year_level_id}{$student->course_section}";

            // Format NSTP: {COMPONENT}-{section}
            $nstpDisplay = strtoupper($student->component_name) . "-{$student->nstp_section}";

            // Date enrolled
            $formattedDate = date('d-m-Y', strtotime($student->enrolled_date));

            $sheet->setCellValue('A' . $row, $student->user_id_no);
            $sheet->setCellValue('B' . $row, $fullName);
            $sheet->setCellValue('C' . $row, $courseDisplay);
            $sheet->setCellValue('D' . $row, $student->contact_number);
            $row++;
        }

        // 5. Stream the response to the browser
        $this->addNotice($spreadsheet);
        $this->logDownload('the students not yet enrolled in NSTP', $schoolYear->id, $students->count());

        $writer = new Xlsx($spreadsheet);
        $fileName = 'NSTP - Not Enrolled Students_' . $schoolYear->start_year . '-' . $schoolYear->end_year . '_' . $schoolYear->Semester->semester_name . '_Semester-' . now() . '.xlsx';

        return new StreamedResponse(function () use ($writer) {
            $writer->save('php://output');
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    public function nstpEvaluators()
    {
        return Inertia::render('NstpDirector/Evaluators/Index');
    }

    public function getEvaluators(Request $request)
    {
        $search = $request->search;

        return User::select('users.id', 'user_id_no', 'first_name', 'middle_name', 'last_name', 'email', 'users.active', 'user_role')
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->whereIn('users.user_role', self::EVALUATOR_ROLES)
            ->orderByDesc('users.created_at')
            ->where(function ($query) use ($search) {
                if ($search) {
                    $query->where('users.user_id_no', 'like', "%{$search}%")
                        ->orWhere('user_information.first_name', 'like', "%{$search}%")
                        ->orWhere('user_information.last_name', 'like', "%{$search}%");
                }
            })
            ->paginate(10);
    }


    public function nstpFaculties(Request $request)
    {
        return $this->facultyIndex($request);
    }

    public function getFaculties(Request $request)
    {
        return $this->facultyData($request);
    }

    public function facultyIndex(Request $request)
    {
        $this->authorizeNstpFacultyManagement($request);

        return Inertia::render('NstpDirector/NstpFaculties/Index', [
            'search' => (string) $request->query('search', ''),
        ]);
    }

    public function facultyData(Request $request)
    {
        $this->authorizeNstpFacultyManagement($request);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $search = trim($filters['search'] ?? '');

        $query = $this->nstpFacultyQuery()->select([
            'u.id',
            'u.user_id_no',
            'u.email',
            'u.active',
            'info.first_name',
            'info.middle_name',
            'info.last_name',
        ]);

        if ($search !== '') {
            $query->where(function ($query) use ($search) {
                foreach (['u.user_id_no', 'u.email', 'info.first_name', 'info.middle_name', 'info.last_name'] as $column) {
                    $query->orWhere($column, 'like', '%' . $search . '%');
                }
            });
        }

        return response()->json(
            $query->orderBy('info.last_name')->orderBy('info.first_name')->orderBy('u.id')
                ->paginate(10)
                ->withPath(route('nstp-director.nstp-faculties'))
                ->appends(['search' => $search])
        );
    }

    public function facultyDetails(Request $request, int $id)
    {
        $this->authorizeNstpFacultyManagement($request);

        $faculty = $this->nstpFacultyDetails($id);
        $user = User::find($id);
        $this->activity->record('nstp_faculty.viewed', $user, "opened the faculty record of {$this->activity->person($user)}");

        return response()->json(['faculty' => $faculty])
            ->header('Cache-Control', 'no-store');
    }

    public function createFaculty(Request $request)
    {
        $this->authorizeNstpFacultyManagement($request);
        $validated = $this->validateNstpFaculty($request);
        $password = Str::random(8);

        $yearLastTwoDigits = date('y');
        $suffixes = range(0, 999);
        shuffle($suffixes);

        $userId = null;
        $userIdNo = null;

        foreach ($suffixes as $suffix) {
            $candidate = 'FAC-' . $yearLastTwoDigits
                . str_pad((string) $suffix, 3, '0', STR_PAD_LEFT);

            if (DB::table('users')->where('user_id_no', $candidate)->exists()) {
                continue;
            }

            try {
                $userId = DB::transaction(function () use ($validated, $password, $candidate) {
                    $now = now();
                    $userId = DB::table('users')->insertGetId([
                        'user_id_no' => $candidate,
                        'email' => $validated['email_address'],
                        'password' => Hash::make($password),
                        'user_role' => 'nstp_faculty',
                        'active' => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    DB::table('user_information')->insert(array_merge(
                        $this->nstpFacultyProfile($validated),
                        ['user_id' => $userId, 'created_at' => $now, 'updated_at' => $now]
                    ));

                    $this->saveNstpFacultyAddress($userId, $validated);

                    return $userId;
                }, 3);

                $userIdNo = $candidate;
                break;
            } catch (QueryException $exception) {
                // Retry only a duplicate faculty ID, including a concurrent insert.
                $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
                $databaseMessage = (string) ($exception->errorInfo[2] ?? '');

                $isIdCollision = in_array($sqlState, ['23000', '23505'], true)
                    && (
                        strpos($databaseMessage, 'users_user_id_no_unique') !== false
                        || strpos($databaseMessage, 'users.user_id_no') !== false
                    );

                if ($isIdCollision) {
                    continue;
                }

                $this->rethrowNstpFacultyDatabaseError($exception);
                throw $exception;
            }
        }

        if ($userId === null) {
            return response()->json([
                'message' => 'All faculty ID numbers for this year are already in use. Expand the ID format before creating another account.',
            ], 422);
        }

        // Send only after the account, profile, and address have committed.
        $faculty = $this->nstpFacultyDetails($userId);
        $user = User::find($userId);
        $this->activity->record('nstp_faculty.created', $user, "added NSTP faculty {$this->activity->person($user)}",
            ['email' => $validated['email_address']]);
        $emailSent = false;

        try {
            Mail::to($validated['email_address'])->send(new NstpFacultyCredentialsMail([
                'first_name' => $validated['first_name'],
                'middle_name' => $validated['middle_name'] ?? null,
                'last_name' => $validated['last_name'],
                'user_id_no' => $userIdNo,
                'email' => $validated['email_address'],
            ], $password));

            $emailSent = true;
        } catch (\Throwable $exception) {
            // Do not log exception messages or mail data containing the password.
            Log::warning('NSTP faculty credentials email failed.', [
                'user_id' => $userId,
                'exception_type' => get_class($exception),
            ]);
        }

        return response()->json([
            'success' => 'NSTP faculty created successfully.',
            'faculty' => $faculty,
            'warning' => $emailSent ? null : 'The account was created, but its credentials email could not be sent. Save the credentials below before closing.',
            'credentials' => [
                'user_id_no' => $userIdNo,
                'username' => $userIdNo,
                'email' => $validated['email_address'],
                'password' => $password,
                'email_sent' => $emailSent,
            ],
        ], 201)->header('Cache-Control', 'no-store');
    }

    public function updateFaculty(Request $request)
    {
        $this->authorizeNstpFacultyManagement($request);
        $identity = $request->validate(['id' => ['required', 'integer', 'min:1']]);
        $before = (array) $this->nstpFacultyDetails((int) $identity['id']);

        try {
            $userId = DB::transaction(function () use ($request, $identity) {
                $user = $this->lockNstpFaculty((int) $identity['id']);
                $information = DB::table('user_information')->where('user_id', $user->id)->first();
                $validated = $this->validateNstpFaculty($request, (int) $user->id);

                if (
                    $validated['address_mode'] === 'keep' &&
                    !DB::table('user_present_address')->where('user_id', $user->id)->exists()
                ) {
                    throw ValidationException::withMessages([
                        'present_address' => 'Complete the address fields to create this faculty\'s address record.',
                    ]);
                }

                // "keep" preserves an existing address row; missing rows must be completed.
                $profile = $this->nstpFacultyProfile($validated);
                $now = now();
                DB::table('users')->where('id', $user->id)->update([
                    'email' => $validated['email_address'],
                    'updated_at' => $now,
                ]);

                if ($information) {
                    DB::table('user_information')->where('user_id', $user->id)->update(
                        array_merge($profile, ['updated_at' => $now])
                    );
                } else {
                    DB::table('user_information')->insert(array_merge($profile, [
                        'user_id' => $user->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]));
                }

                $this->saveNstpFacultyAddress((int) $user->id, $validated);

                return (int) $user->id;
            }, 3);
        } catch (QueryException $exception) {
            $this->rethrowNstpFacultyDatabaseError($exception);
        }

        $faculty = $this->nstpFacultyDetails($userId);
        $changes = $this->activity->changes($before, (array) $faculty);
        if ($changes) {
            $user = User::find($userId);
            $fields = str_replace('_', ' ', implode(', ', array_keys($changes)));
            $this->activity->record('nstp_faculty.updated', $user,
                "changed the record of NSTP faculty {$this->activity->person($user)}: {$fields}",
                [
                    // Personal details, such as the address and birthday, are named but not copied into the log.
                    'changed_fields' => array_keys($changes),
                    'changes' => array_intersect_key($changes, array_flip(['first_name', 'middle_name', 'last_name', 'email'])),
                ]);
        }

        return response()->json([
            'success' => 'NSTP faculty updated successfully.',
            'faculty' => $faculty,
        ]);
    }

    public function changeFacultyPassword(Request $request)
    {
        $this->authorizeNstpFacultyManagement($request);
        $validated = $request->validate([
            'id' => ['required', 'integer', 'min:1'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ]);

        DB::transaction(function () use ($validated) {
            $user = $this->lockNstpFaculty((int) $validated['id']);
            DB::table('users')->where('id', $user->id)->update([
                'password' => Hash::make($validated['password']),
                'remember_token' => null,
                'updated_at' => now(),
            ]);
        }, 3);

        $user = User::find($validated['id']);
        $this->activity->record('nstp_faculty.password_changed', $user,
            "changed the password of NSTP faculty {$this->activity->person($user)}");

        return response()->json(['success' => 'Password changed successfully.']);
    }

    public function toggleFacultyActive(Request $request)
    {
        $this->authorizeNstpFacultyManagement($request);
        $validated = $request->validate([
            'id' => ['required', 'integer', 'min:1'],
            'value' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($validated) {
            $user = $this->lockNstpFaculty((int) $validated['id']);
            DB::table('users')->where('id', $user->id)->update([
                'active' => (bool) $validated['value'],
                'updated_at' => now(),
            ]);
        }, 3);

        $user = User::find($validated['id']);
        $status = $validated['value'] ? 'activated' : 'deactivated';
        $this->activity->record("nstp_faculty.{$status}", $user, "{$status} NSTP faculty {$this->activity->person($user)}");

        return response()->json([
            'success' => 'Faculty status updated.',
            'active' => (bool) $validated['value'],
        ]);
    }

    private function authorizeNstpFacultyManagement(Request $request): void
    {
        $actor = $request->user();
        abort_unless($actor && $actor->user_role === 'nstp_director' && (bool) $actor->active, 403);
    }

    private function nstpFacultyQuery()
    {
        return DB::table('users as u')
            ->leftJoin('user_information as info', 'info.user_id', '=', 'u.id')
            ->where('u.user_role', 'nstp_faculty');
    }

    private function lockNstpFaculty(int $id): object
    {
        $user = DB::table('users')->where('id', $id)
            ->where('user_role', 'nstp_faculty')->lockForUpdate()->first();
        abort_unless($user, 404, 'NSTP faculty not found.');

        return $user;
    }

    private function nstpFacultyDetails(int $id): object
    {
        $faculty = $this->nstpFacultyQuery()
            ->leftJoin('user_present_address as address', 'address.user_id', '=', 'u.id')
            ->where('u.id', $id)->select([
                'u.id',
                'u.user_id_no',
                'u.user_role',
                'u.email',
                'u.active',
                'info.first_name',
                'info.middle_name',
                'info.last_name',
                'info.gender',
                'info.birthday',
                'info.contact_number',
                'info.email_address',
                'info.present_address',
                'info.zip_code as legacy_zip_code',
                'address.user_id as address_user_id',
                'address.zip_code',
                'address.street',
                'address.region',
                'address.region_code',
                'address.province',
                'address.province_code',
                'address.city',
                'address.city_code',
                'address.barangay',
                'address.barangay_code',
            ])->first();
        abort_unless($faculty, 404, 'NSTP faculty not found.');
        $faculty->email_address ??= $faculty->email;
        $faculty->has_present_address = $faculty->address_user_id !== null;

        if ($faculty->has_present_address) {
            $faculty->present_address = $this->formatNstpFacultyAddress((array) $faculty);
        } else {
            // Show old free-text details as a reference while a new address is completed.
            $faculty->zip_code = $faculty->legacy_zip_code;
        }
        unset($faculty->address_user_id, $faculty->legacy_zip_code);

        return $faculty;
    }

    private function validateNstpFaculty(Request $request, ?int $userId = null): array
    {
        $accountEmail = Rule::unique('users', 'email');
        $profileEmail = Rule::unique('user_information', 'email_address');
        if ($userId !== null) {
            // Only a verified, role-scoped user ID reaches these ignore clauses.
            $accountEmail->ignore($userId);
            $profileEmail->ignore($userId, 'user_id');
        }

        $rules = [
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'gender' => ['required', Rule::in(['Male', 'Female'])],
            'birthday' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'contact_number' => ['required', 'string', 'regex:/^09[0-9]{9}$/'],
            'email_address' => ['required', 'email', 'max:255', $accountEmail, $profileEmail],
            'address_mode' => ['required', Rule::in($userId === null ? ['structured'] : ['structured', 'keep'])],
        ];

        $addressMode = $request->input('address_mode');
        if (is_string($addressMode) && trim($addressMode) === 'structured') {
            $rules['street'] = ['nullable', 'string', 'max:255'];
            $rules['zip_code'] = ['required', 'string', 'max:20'];
            foreach (['region', 'province', 'city', 'barangay'] as $field) {
                $rules[$field] = ['required', 'string', 'max:255'];
                $rules[$field . '_code'] = ['required', 'string', 'regex:/^[0-9]{1,20}$/'];
            }
        }

        // Explicitly trim strings; do not depend on the application's middleware configuration.
        $input = $request->all();
        foreach (array_keys($rules) as $key) {
            if (isset($input[$key]) && is_string($input[$key])) {
                $input[$key] = trim($input[$key]);
            }
        }

        return validator($input, $rules, [
            'contact_number.regex' => 'Enter an 11-digit contact number starting with 09.',
        ])->validate();
    }

    private function nstpFacultyProfile(array $validated): array
    {
        $profile = [];
        foreach (['first_name', 'last_name', 'gender', 'birthday', 'contact_number', 'email_address'] as $field) {
            $profile[$field] = $validated[$field];
        }
        $profile['middle_name'] = ($validated['middle_name'] ?? '') !== '' ? $validated['middle_name'] : null;

        return $profile;
    }

    private function nstpFacultyAddress(array $validated): array
    {
        if ($validated['address_mode'] !== 'structured') {
            return [];
        }

        $address = [
            'street' => ($validated['street'] ?? '') !== '' ? $validated['street'] : null,
            'zip_code' => $validated['zip_code'],
        ];
        foreach (['region', 'province', 'city', 'barangay'] as $field) {
            $address[$field] = $validated[$field];
            $address[$field . '_code'] = $validated[$field . '_code'];
        }

        return $address;
    }

    private function saveNstpFacultyAddress(int $userId, array $validated): void
    {
        $address = $this->nstpFacultyAddress($validated);
        if ($address === []) {
            return; // Keep the existing address row and ZIP untouched.
        }

        $now = now();
        // The supplied schema has UNIQUE(user_id). Update that user's row or
        // insert a missing one, preserving its original id and created_at.
        DB::table('user_present_address')->upsert([
            array_merge($address, [
                'user_id' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ]),
        ], ['user_id'], array_merge(array_keys($address), ['updated_at']));
    }

    private function formatNstpFacultyAddress(array $address): string
    {
        return implode(', ', array_values(array_filter([
            $address['street'] ?? null,
            $address['barangay'] ?? null,
            $address['city'] ?? null,
            $address['province'] ?? null,
            $address['region'] ?? null,
        ], static fn($part) => $part !== null && $part !== '')));
    }

    private function rethrowNstpFacultyDatabaseError(QueryException $exception): never
    {
        // The database index also catches simultaneous requests for the same email.
        if (
            (int) ($exception->errorInfo[1] ?? 0) === 1062 &&
            str_contains($exception->getMessage(), 'users_email_unique')
        ) {
            throw ValidationException::withMessages([
                'email_address' => 'This email address is already in use.',
            ]);
        }

        throw $exception;
    }

    public function createEvaluator(Request $request)
    {
        $validated = $request->validate([
            'user_role' => ['required', 'string', Rule::in(self::EVALUATOR_ROLES)],
            'first_name' => 'required|string',
            'last_name' => 'required|string',
            'email' => 'required|email',
        ]);

        //  Check Email
        $emailExists = User::where('email', $validated['email'])->first();

        if ($emailExists) {
            return response()->json(['message' => 'Email already exists.', 'errors' => ['email' => 'Email already exists.']], 400);
        }

        // Generate Password
        $password = $this->generateRandomPassword();

        // Create id number
        $prefix = match ($validated['user_role']) {
            'cwts_evaluator' => 'CWTS',
            'rotc_evaluator' => 'ROTC',
            default => 'LTS',
        };

        // Get the max numeric suffix from user_id_no that starts with this prefix
        $latestNumber = User::where('user_id_no', 'like', $prefix . '%')
            ->selectRaw("MAX(CAST(SUBSTRING(user_id_no, " . (strlen($prefix) + 1) . ") AS UNSIGNED)) as max_number")
            ->value('max_number');

        $newNumber = str_pad(($latestNumber ?? 0) + 1, 3, '0', STR_PAD_LEFT);

        $userIdNo = $prefix . $newNumber;

        $user = User::create([
            'user_id_no' => $userIdNo,
            'user_role' => $validated['user_role'],
            'email' => $validated['email'],
            'password' =>  Hash::make($password),
        ]);

        UserInformation::create([
            'user_id' => $user->id,
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'email_address' => $validated['email']
        ]);

        $this->activity->record('nstp_evaluators.created', $user,
            "added NSTP evaluator {$this->activity->person($user)}",
            ['user_role' => $validated['user_role'], 'email' => $validated['email']]);

        Mail::to($validated['email'])->send(new EvaluatorCredentialsMail($userIdNo, $password, $validated));

        return response()->json([
            'success' => 'Evaluator created successfully!',
            'credentials' => [
                'user_id_no' => $userIdNo,
                'password' => $password,
            ],
        ]);
    }

    /** An NSTP evaluator's account. Anyone else, such as the registrar, is not this page's to change. */
    private function nstpEvaluator($id): User
    {
        $evaluator = filter_var($id, FILTER_VALIDATE_INT)
            ? User::whereIn('user_role', self::EVALUATOR_ROLES)->find((int) $id)
            : null;
        abort_unless($evaluator, 404, 'NSTP evaluator not found.');

        return $evaluator;
    }

    public function updateEvaluator(Request $request)
    {
        $user = $this->nstpEvaluator($request->id);
        $evaluatorId = $user->id;

        $validated = $request->validate([
            'user_role' => ['required', 'string', Rule::in(self::EVALUATOR_ROLES)],
            'first_name' => 'required|string',
            'last_name' => 'required|string',
            'email' => 'required|email',
        ]);

        // Check Email
        $emailExists = User::where('email', $validated['email'])->whereNot('id', '=', $evaluatorId)->first();

        if ($emailExists) {
            throw ValidationException::withMessages(['email' => 'Email already exists.']);
        }

        $fields = ['first_name', 'last_name', 'email', 'user_role'];
        $before = $user->only('email', 'user_role')
            + (UserInformation::where('user_id', $evaluatorId)->first()?->only('first_name', 'last_name') ?? []);
        $user->update([
            'user_role' => $validated['user_role'],
            'email' => $validated['email'],
        ]);

        UserInformation::where('user_id', $evaluatorId)->update([
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'email_address' => $validated['email'],
        ]);

        $changes = $this->activity->changes($before, array_intersect_key($validated, array_flip($fields)));
        if ($changes) {
            $this->activity->record('nstp_evaluators.updated', $user,
                "changed NSTP evaluator {$this->activity->person($user)}: {$this->activity->describe($changes)}",
                ['changes' => $changes]);
        }

        return response()->json(['success' => 'Evaluator updated successfully!']);
    }

    private function generateRandomPassword()
    {
        $uppercase = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $lowercase = 'abcdefghijklmnopqrstuvwxyz';
        $numbers = '0123456789';

        $password = $uppercase[random_int(0, strlen($uppercase) - 1)] .
            $lowercase[random_int(0, strlen($lowercase) - 1)] .
            $numbers[random_int(0, strlen($numbers) - 1)];

        $allCharacters = $uppercase . $lowercase . $numbers;
        for ($i = 3; $i < 8; $i++) {
            $password .= $allCharacters[random_int(0, strlen($allCharacters) - 1)];
        }

        return str_shuffle($password);
    }

    public function toggleActive(Request $request)
    {
        $user = $this->nstpEvaluator($request->id);

        $user->active = !$user->active;
        $user->save();

        $status = $user->active ? 'activated' : 'deactivated';
        $this->activity->record("nstp_evaluators.{$status}", $user, "{$status} the account of {$this->activity->person($user)}");

        return response()->json(['message' => 'Success']);
    }

    public function serialNumbering()
    {
        return Inertia::render('NstpDirector/SerialNumbering/Index');
    }

    public function serialChange(Request $request)
    {
        if (User::where('serial_number', $request->serialNumber)->where('id', '!=', $request->id)->exists()  && $request->serialNumber != "") {
            return response()->json(['message' => 'Serial number already exists'], 422);
        }

        $student = User::find($request->id);
        $before = ['serial_number' => $student?->serial_number];
        $student?->update(['serial_number' => $request->serialNumber]);

        $changes = $this->activity->changes($before, ['serial_number' => $student?->serial_number]);
        if ($changes) {
            $this->activity->record('serial_numbers.updated', $student,
                "changed the serial number of {$this->activity->person($student)} from "
                    . ($before['serial_number'] ?: 'none') . ' to ' . ($student->serial_number ?: 'none'),
                ['changes' => $changes]);
        }

        return response()->json(['message' => 'User ID number updated successfully']);
    }

    public function bulkUpload(Request $request)
    {
        $request->validate([
            'students' => 'required|array',
        ]);

        $students = $request->input('students', []);
        $errors = [];
        $changed = [];

        // 1. Gather all identifiers for fast batch querying
        $studentIds = collect($students)->pluck('Student ID')->filter()->toArray();
        $serialNumbers = collect($students)->pluck('Serial Number')->filter()->toArray();

        // Gather names for rows that are missing an ID
        $studentsWithoutId = collect($students)->filter(function ($row) {
            return empty($row['Student ID']) && !empty($row['Last Name']) && !empty($row['First Name']);
        });
        $lastNames = $studentsWithoutId->pluck('Last Name')->unique()->toArray();
        $firstNames = $studentsWithoutId->pluck('First Name')->unique()->toArray();

        // 2. Fetch existing records
        $existingUsersById = User::whereIn('user_id_no', $studentIds)->get()->keyBy('user_id_no');
        $existingSerials = User::whereIn('serial_number', $serialNumbers)->get()->keyBy('serial_number');

        // Fetch potential users by Name using the user_information table
        // *Replace 'userInformation' with your exact relationship method name if it differs*
        $existingUsersByName = collect();
        if (!empty($lastNames) && !empty($firstNames)) {
            $existingUsersByName = User::with('userInformation')
                ->whereHas('userInformation', function ($query) use ($lastNames, $firstNames) {
                    $query->whereIn('last_name', $lastNames)
                        ->whereIn('first_name', $firstNames);
                })->get();
        }

        DB::beginTransaction();

        try {
            foreach ($students as $index => $row) {
                $rowNum = $index + 2; // Offset for Excel header row

                $studentId = $row['Student ID'] ?? null;
                $lastName  = $row['Last Name'] ?? null;
                $firstName = $row['First Name'] ?? null;
                $serialNum = $row['Serial Number'] ?? null;

                $user = null;

                // 3. Find the user (by ID, then fallback to Name)
                if ($studentId) {
                    $user = $existingUsersById->get($studentId);
                    if (!$user) {
                        $errors[] = "Row {$rowNum}: Student ID '{$studentId}' not found in the system.";
                        continue;
                    }
                } elseif ($lastName && $firstName) {
                    // Find matching user by name (case-insensitive)
                    $matchedUsers = $existingUsersByName->filter(function ($u) use ($lastName, $firstName) {
                        $info = $u->userInformation;
                        if (!$info) return false;

                        return strtolower(trim($info->last_name)) === strtolower(trim($lastName)) &&
                            strtolower(trim($info->first_name)) === strtolower(trim($firstName));
                    });

                    if ($matchedUsers->isEmpty()) {
                        $errors[] = "Row {$rowNum}: Student '{$firstName} {$lastName}' not found in the system.";
                        continue;
                    }

                    // If multiple students share the exact same name, we can't safely assign it
                    if ($matchedUsers->count() > 1) {
                        $errors[] = "Row {$rowNum}: Multiple students found with the name '{$firstName} {$lastName}'. Please provide a Student ID to be specific.";
                        continue;
                    }

                    $user = $matchedUsers->first();
                } else {
                    $errors[] = "Row {$rowNum}: Must provide either Student ID, or BOTH Last Name and First Name.";
                    continue;
                }

                // 4. Check Serial Number Conflict
                if ($serialNum) {
                    $conflictUser = $existingSerials->get($serialNum);
                    if ($conflictUser && $conflictUser->id !== $user->id) {
                        // Safely get the names through the relationship
                        $conflictFirstName = $conflictUser->userInformation?->first_name ?? 'Unknown';
                        $conflictLastName  = $conflictUser->userInformation?->last_name ?? 'Unknown';

                        $errors[] = "Row {$rowNum}: Serial Number '{$serialNum}' is already assigned to {$conflictFirstName} {$conflictLastName} (ID: {$conflictUser->user_id_no}).";
                        continue;
                    }
                }

                // 5. Stage user update
                $oldSerial = $user->serial_number;
                $user->serial_number = $serialNum;
                $user->save();

                if ((string) $oldSerial !== (string) $serialNum) {
                    $changed[] = ['student' => $user->user_id_no, 'from' => $oldSerial, 'to' => $serialNum];
                }
            }

            // 6. Abort transaction if ANY errors exist
            if (count($errors) > 0) {
                DB::rollBack();
                return response()->json([
                    'message' => 'Upload failed due to validation errors.',
                    'errors' => collect($errors)->take(30)
                ], 422);
            }

            // 7. Success
            $this->activity->record('serial_numbers.uploaded', $request->user(),
                'uploaded serial numbers for ' . count($students) . ' students, changing ' . count($changed),
                ['rows' => count($students), 'changes' => $changed]);
            DB::commit();
            return response()->json(['message' => 'Successfully uploaded serial numbers.']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Server error occurred.',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function changeEvaluatorPassword(Request $request)
    {
        $request->validate([
            'evaluator_id' => 'required|integer',
            'password' => 'required|min:8',
        ]);

        // Outside the try, which would turn "not found" into a general error.
        $evaluator = $this->nstpEvaluator($request->evaluator_id);

        try {
            // Update password
            $evaluator->update([
                'password' => Hash::make($request->password),
            ]);

            $this->activity->record('nstp_evaluators.password_changed', $evaluator,
                "changed the password of {$this->activity->person($evaluator)}");

            return response()->json([
                'success' => 'Password changed successfully',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'An error occurred while changing the password',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
