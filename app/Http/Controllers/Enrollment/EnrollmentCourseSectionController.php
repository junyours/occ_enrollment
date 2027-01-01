<?php

namespace App\Http\Controllers\Enrollment;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnrollmentStatus;
use App\Models\CorInfo;
use App\Models\Course;
use App\Models\CurriculumTerm;
use App\Models\CurriculumTermSubject;
use App\Models\EnrolledStudent;
use App\Models\GradeSubmission;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\SchoolYear;
use App\Models\Semester;
use App\Models\StudentSubject;
use App\Models\Subject;
use App\Models\SubjectSecondarySchedule;
use App\Models\User;
use App\Models\UserInformation;
use App\Models\YearLevel;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Models\YearSection;
use App\Models\YearSectionSubjects;
use App\Services\EnrollmentCheck;
use App\Services\EnrollmentSemester;
use App\Services\FinalRating;
use App\Services\OwnDepartment;
use App\Services\ScheduleLocks;
use App\Services\ScheduleProgress;
use App\Services\SubjectChanges;
use DateTime;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use function Symfony\Component\Clock\now;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class EnrollmentCourseSectionController extends Controller
{
    public function view($hashedCourseId, OwnDepartment $ownDepartment, EnrollmentSemester $semesters, ScheduleLocks $locks)
    {
        $course = DB::table('course')
            ->where(DB::raw('MD5(id)'), '=', $hashedCourseId)
            ->first();

        if (!$course) {
            return Inertia::render('Enrollment/EnrollmentCourseSection', ['error' => true]);
        }

        $ownDepartment->guardDepartment($course->department_id);

        $schoolYear = $semesters->chosen();

        return Inertia::render(
            'Enrollment/EnrollmentCourseSection',
            [
                'courseId' => $hashedCourseId,
                'course' => $course,
                'schoolYearId' => $schoolYear->id,
                'enrollmentStarts' => $schoolYear->start_date,
                'allowEnrollment' => $semesters->canEnroll($schoolYear),
                'viewOnly' => $locks->isViewOnly($schoolYear, $course->department_id),
            ]
        );
    }

    public function addNewSection($schoolYearId, Request $request, ScheduleLocks $locks, OwnDepartment $ownDepartment)
    {
        $course = DB::table('course')
            ->where(DB::raw('MD5(id)'), '=', $request->course_id)
            ->first();

        $schoolYear = SchoolYear::findOrFail($schoolYearId);

        $ownDepartment->guardDepartment($course->department_id);
        $locks->guardNewSection($schoolYear->id, $course->department_id);

        $activeCurr = YearLevel::select(
            'year_level.year_level',
            'curriculum.id as curriculum_id'
        )
            ->leftJoin('curriculum_term', function ($join) {
                $join->on('curriculum_term.year_level_id', '=', 'year_level.id')
                    ->where('curriculum_term.active', 1);
            })
            ->leftJoin('curriculum', 'curriculum.id', '=', 'curriculum_term.curriculum_id')
            ->where('year_level.id', '=', $request->year_level_id)
            ->where(function ($query) use ($course) {
                $query->where('curriculum.course_id', '=', $course->id)
                    ->orWhereNull('curriculum.course_id');
            })
            ->first();

        // 🚨 If no curriculum is found, return an Inertia error response
        if (!$activeCurr || $activeCurr->curriculum_id === null) {
            return Redirect::back()->withErrors([
                'curriculum_id' => 'No active curriculum found for the selected year level.'
            ]);
        }

        $curriculumTerm = CurriculumTerm::where('semester_id', '=', $schoolYear->semester_id)
            ->where('curriculum_id', '=', $activeCurr->curriculum_id)
            ->where('active', '=', 1)
            ->where('year_level_id', '=', $request->year_level_id)
            ->first();

        // Get the semester name properly
        $semester = Semester::where('id', '=', $schoolYear->semester_id)->first();
        $semesterName = $semester ? $semester->semester_name . ' ' : ''; // Add space for readability

        // 🚨 If no curriculum is found, return an Inertia error response
        if (!$curriculumTerm) {
            return Redirect::back()->withErrors([
                'curriculum_id' => "Didn't find " . $semesterName . "semester with the active curriculum"
            ]);
        }

        $yearSection = YearSection::create([
            'school_year_id' => $schoolYear->id,
            'course_id' => $course->id,
            'year_level_id' => $request->year_level_id,
            'section' => $request->section,
            'max_students' => $request->max_students,
        ]);

        $subjects = CurriculumTermSubject::where('curriculum_term_id', '=', $curriculumTerm->id)->get();

        foreach ($subjects as $index => $subject) {
            YearSectionSubjects::create([
                'year_section_id' => $yearSection->id,
                'faculty_id' => null,
                'room_id' => null,
                'subject_id' => $subject->subject_id,
                'class_code' => $course->course_name_abbreviation . '-' . $request->year_level_id . $request->section,
                'day' => 'TBA',
                'start_time' => 'TBA',
                'end_time' => 'TBA',
            ]);
        }
    }

    public function editSection(Request $request, ScheduleLocks $locks, OwnDepartment $ownDepartment)
    {
        $section = YearSection::findOrFail($request->id);
        $changes = ['section' => $request->section, 'max_students' => $request->max_students];

        $ownDepartment->guardSection($section->id);
        $locks->guardEditing($section, $changes);

        $section->update($changes);
    }

    public function deleteSection($id, ScheduleLocks $locks, OwnDepartment $ownDepartment)
    {
        $section = YearSection::findOrFail($id);

        $ownDepartment->guardSection($section->id);
        $locks->guardClasses($section->id);

        DB::transaction(function () use ($section) {
            // Locked, so nobody is enrolled in it meanwhile: the database deletes enrollments with their section.
            YearSection::whereKey($section->id)->lockForUpdate()->first();

            if ($students = $section->EnrolledStudents()->count()) {
                $this->refuseDeleting('This section has', $students);
            }

            // Irregular students can take a class of a section that they are not enrolled in.
            $taken = $section->Classes()->has('Students')->with('Subject')->get();

            if ($taken->isNotEmpty()) {
                $students = StudentSubject::whereIn('year_section_subjects_id', $taken->modelKeys())->distinct()->count('enrolled_students_id');

                $this->refuseDeleting('This section has', $students, " from other sections in {$taken->pluck('Subject.descriptive_title')->join(', ', ' and ')}");
            }

            $this->deleteClasses($section->Classes()->pluck('id')->all());
            $section->delete();
        });
    }

    /** Deletes classes without students, all of them or none. An instructor who opened one left an empty grade record. */
    private function deleteClasses(array $ids): void
    {
        DB::transaction(function () use ($ids) {
            GradeSubmission::whereIn('year_section_subjects_id', $ids)->delete();
            YearSectionSubjects::whereKey($ids)->delete();
        });
    }

    /** Grades, attendance and submitted work belong to a class, so it stays while it has students. */
    private function refuseDeleting(string $has, int $students, string $more = ''): never
    {
        throw ValidationException::withMessages([
            // The key that the pages already show (App\Services\ScheduleLocks).
            'schedule_lock' => "{$has} {$students} ".Str::plural('student', $students)."{$more}, so it can’t be deleted.",
        ]);
    }

    public function getEnrollmentCourseSections($hashedCourseId, $schoolYearId, ScheduleLocks $locks, OwnDepartment $ownDepartment, ScheduleProgress $progress)
    {
        $course = DB::table('course')
            ->select('id', 'department_id')
            ->where(DB::raw('MD5(id)'), '=', $hashedCourseId)
            ->first();

        if (!$course) {
            return Inertia::render('Enrollment/EnrollmentCourseSection', ['error' => true]);
        }

        $ownDepartment->guardDepartment($course->department_id);

        $yearLevels = YearLevel::select('year_level.id', 'year_level_name')
            ->with([
                'YearSection' => function ($query) use ($schoolYearId, $course) {
                    $query->select(
                        'year_section.id',
                        'year_section.school_year_id',
                        'year_section.course_id',
                        'year_section.year_level_id',
                        'year_section.section',
                        'year_section.max_students'
                    )
                        ->where('school_year_id', '=', $schoolYearId)
                        ->where('course_id', '=', $course->id)
                        ->leftJoin('enrolled_students', 'year_section.id', '=', 'enrolled_students.year_section_id')
                        ->groupBy(
                            'year_section.id',
                            'year_section.school_year_id',
                            'year_section.course_id',
                            'year_section.year_level_id',
                            'year_section.section',
                            'year_section.max_students'
                        )
                        ->selectRaw('COUNT(enrolled_students.id) as student_count')
                        // Students of other sections can take its classes too, and then it can't be deleted.
                        ->selectSub(
                            DB::table('student_subjects')
                                ->join('year_section_subjects', 'year_section_subjects.id', '=', 'student_subjects.year_section_subjects_id')
                                ->join('enrolled_students as takers', 'takers.id', '=', 'student_subjects.enrolled_students_id')
                                ->whereColumn('year_section_subjects.year_section_id', 'year_section.id')
                                ->whereColumn('takers.year_section_id', '<>', 'year_section.id')
                                ->selectRaw('COUNT(DISTINCT takers.id)'),
                            'other_student_count'
                        );
                }
            ])
            ->get();

        // What the schedule of each section still needs.
        $sections = $yearLevels->flatMap->YearSection;
        $schedules = $progress->ofSections($sections->pluck('id'));
        $sections->each(fn (YearSection $section) => $section->setAttribute('schedule', $schedules[$section->id]));

        return response()->json([
            'year_levels' => $yearLevels,
            // What the program head can change here (see App\Services\ScheduleLocks).
            'scheduling' => $locks->isOpen((int) $schoolYearId, $course->department_id),
            'locked_parts' => $locks->forDepartment((int) $schoolYearId, $course->department_id),
        ]);
    }

    public function viewClass($hashedCourseId, $yearlevel, Request $request, OwnDepartment $ownDepartment, EnrollmentSemester $semesters, ScheduleLocks $locks)
    {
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

        $schoolYear = $semesters->chosen();

        $yearSection = YearSection::where('school_year_id', '=', $schoolYear->id)
            ->where('course_id', '=', $course->id)
            ->where('year_level_id', '=', $yearLevelNumber)
            ->where('section', '=', $section)
            ->firstOr(fn () => abort(404, 'This section is not in the semester you chose.'));

        return Inertia::render(
            'Enrollment/ClassScheduling/ClassScheduling',
            [
                'schoolYearId' => $schoolYear->id,
                'courseId' => $course->id,
                'yearlevel' => $yearLevelNumber,
                'section' => $section,
                'yearSectionId' => $yearSection->id,
                'courseName' => $course->course_name_abbreviation,
                'viewOnly' => $locks->isViewOnly($schoolYear, $course->department_id),
            ]
        );
    }

    public function studentInfo($schoolYearId, $studentID)
    {
        $studentId = User::select('id')
            ->orWhere('user_id_no', 'like', '%' . $studentID)
            ->first();

        if (!$studentId) {
            return response()->json(['message' => 'no student found'], 400);
        }

        $student = UserInformation::select('users.id', 'user_id_no', 'user_id', 'first_name', 'middle_name', 'last_name')
            ->join('users', 'users.id', '=', 'user_information.user_id')
            ->where('user_id', '=', $studentId->id)
            ->first();

        $enrolledAlready = false;

        $enrolled = EnrolledStudent::where('school_year_id', $schoolYearId)
            ->where('student_id', $student->id)
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->first();

        // if (EnrolledStudent::select('student_id', 'year_section_id', 'school_year_id')
        //     ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
        //     ->where('student_id', '=', $studentId)
        //     ->where('school_year_id', '=', $schoolYearId)
        //     ->exists()
        // ) {
        //     return response(['message' => 'student already enrolled']);
        // }
        if ($enrolled) {
            $enrolledAlready = true;
        }

        return response()->json([
            'student' => $student,
            'enrolled' => $enrolledAlready,
            'message' => 'success'
        ], 200);
    }

    public function viewStudents($hashedCourseId, $yearlevel, Request $request, OwnDepartment $ownDepartment, EnrollmentSemester $semesters)
    {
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

        $schoolYear = $semesters->chosen();

        $yearSection = YearSection::where('school_year_id', '=', $schoolYear->id)
            ->where('course_id', '=', $course->id)
            ->where('year_level_id', '=', $yearLevelNumber)
            ->where('section', '=', $section)
            ->firstOr(fn () => abort(404, 'This section is not in the semester you chose.'));

        return Inertia::render('Enrollment/EnrolledStudentList', [
            'courseId' => $course->id,
            'yearlevel' => $yearLevelNumber,
            'section' => $section,
            'yearSectionId' => $yearSection->id,
            'courseName' => $course->course_name_abbreviation,
            'hashedCourseId' => $hashedCourseId,
            'schoolYearId' => $schoolYear->id,
            'viewOnly' => $semesters->isClosed($schoolYear),
        ]);
    }

    public function getEnrolledStudentList(Request $request, OwnDepartment $ownDepartment)
    {
        $ownDepartment->guardStudentsOfSection($request->yearSectionId);

        $students = EnrolledStudent::select(
            'enrolled_students.created_at',
            'enrolled_students.id',
            'enrolled_students.student_id',
            'first_name',
            'middle_name',
            'last_name',
            'user_id_no',
            'email_address'
        )
            ->where('year_section_id', $request->yearSectionId)
            ->join('users', 'enrolled_students.student_id', '=', 'users.id')
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->withCount('Subjects as total_subjects')
            ->orderBy('user_information.last_name', 'asc')
            ->get()
            ->makeVisible('created_at');;

        return response()->json($students);
    }

    public function viewEnrollStudent($hashedCourseId, $yearlevel, Request $request, OwnDepartment $ownDepartment, EnrollmentSemester $semesters)
    {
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

        $schoolYear = $semesters->chosen();

        // Nobody can be enrolled while it is closed or paused: show its sections instead, which say so.
        if (! $semesters->canEnroll($schoolYear)) {
            return redirect()->route('enrollment.view', ['id' => $hashedCourseId, 'semester' => $schoolYear->id]);
        }

        $yearSection = YearSection::where('school_year_id', '=', $schoolYear->id)
            ->where('course_id', '=', $course->id)
            ->where('year_level_id', '=', $yearLevelNumber)
            ->where('section', '=', $section)
            ->firstOr(fn () => abort(404, 'This section is not in the semester you chose.'));

        return Inertia::render(
            'Enrollment/EnrollStudent',
            [
                'schoolYear' => $schoolYear,
                'courseId' => $course->id,
                'yearlevel' => $yearLevelNumber,
                'section' => $section,
                'yearSectionId' => $yearSection->id,
                'courseName' => $course->course_name_abbreviation,
                'departmentId' => $course->department_id,
                'viewOnly' => false,
            ]
        );
    }

    public function viewCORList($hashedCourseId, $yearlevel, Request $request, OwnDepartment $ownDepartment, EnrollmentSemester $semesters)
    {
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

        $schoolYear = $semesters->chosen();

        $yearSection = YearSection::where('school_year_id', '=', $schoolYear->id)
            ->where('course_id', '=', $course->id)
            ->where('year_level_id', '=', $yearLevelNumber)
            ->where('section', '=', $section)
            ->firstOr(fn () => abort(404, 'This section is not in the semester you chose.'));

        $students = EnrolledStudent::select(
            'enrolled_students.id',
            'enrolled_students.student_id',
            'first_name',
            'middle_name',
            'last_name',
            'user_id_no',
            'email_address'
        )
            ->where('year_section_id', $yearSection->id)
            ->join('users', 'enrolled_students.student_id', '=', 'users.id')
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->withCount('Subjects as total_subjects')
            ->orderBy('user_information.last_name', 'asc')
            ->get();

        // return response()->json($students);

        return Inertia::render(
            'Enrollment/EnrollmentCorList',
            [
                'schoolYear' => $schoolYear,
                'courseId' => $course->id,
                'yearlevel' => $yearLevelNumber,
                'section' => $section,
                'yearSectionId' => $yearSection->id,
                'courseName' => $course->course_name_abbreviation,
                'departmentId' => $course->department_id,
                'students' => $students,
                'viewOnly' => $semesters->isClosed($schoolYear),
            ]
        );
    }

    public function viewStudentSubjects($id, $yearlevel, Request $request, OwnDepartment $ownDepartment, EnrollmentSemester $semesters)
    {

        $schoolYear = $semesters->chosen();

        $course = DB::table('course')
            ->where(DB::raw('MD5(id)'), '=', $id)
            ->first();

        if (!$course) {
            return Inertia::render('Errors/ErrorPage', [
                'status' => 404,
                'title' => 'URL Error',
                'message' => 'Did you change the URL? Please contact admin if not.',
            ])->toResponse($request)->setStatusCode(404);
        }

        $ownDepartment->guardStudents($course->department_id);

        $section = $request->query('section');

        $studentIdNo = $request->query('id-no');

        $student = User::select('first_name', 'last_name', 'middle_name', 'user_id_no')
            ->where('user_id_no', '=', $studentIdNo)
            ->join('user_information', 'users.id', 'user_information.user_id')
            ->first();

        if (!$student) {
            return Inertia::render('Errors/ErrorPage', [
                'status' => 404,
                'title' => 'Student Not Found',
                'message' => 'Did you change the URL? Please contact admin if not.',
            ])->toResponse($request)->setStatusCode(404);
        }

        $yearLevels = [
            'First-Year' => '1',
            'Second-Year' => '2',
            'Third-Year' => '3',
            'Fourth-Year' => '4'
        ];

        $yearLevelNumber = $yearLevels[$yearlevel] ?? '';

        return Inertia::render(
            'Enrollment/StudentSubjects',
            [
                'yearlevel' => $yearLevelNumber,
                'section' => $section,
                'schoolYear' => $schoolYear,
                'student' => $student,
                'courseName' => $course->course_name_abbreviation,
                'viewOnly' => $semesters->isClosed($schoolYear),
            ]
        );
    }

    public function viewStudentCor($courseId, $yearlevel, Request $request, OwnDepartment $ownDepartment, EnrollmentSemester $semesters)
    {
        $section = $request->query('section');

        $course = DB::table('course')
            ->where(DB::raw('MD5(id)'), '=', $courseId)
            ->first();

        $ownDepartment->guardStudents($course->department_id);

        $studentIdNo = $request->query('id-no');

        $schoolYear = $semesters->chosen();

        return Inertia::render(
            'Enrollment/StudentCor',
            [
                'courseId' => $course->id,
                'section' => $section,
                'yearlevel' => $yearlevel,
                'studentIdNo' => $studentIdNo,
                'schoolYearId' => $schoolYear->id,
                'viewOnly' => $semesters->isClosed($schoolYear),
            ]
        );
    }

    public function corMarkPrinted(Request $request, OwnDepartment $ownDepartment)
    {
        $ownDepartment->guardEnrollment($request->enrolledStudentId);

        CorInfo::updateOrCreate(
            ['enrolled_student_id' => $request->enrolledStudentId],
            [
                'printed' => 1,
                'printed_at' => now(),
            ]
        );

        return response()->json([
            'message' => 'COR marked as printed'
        ]);
    }

    public function corInfo(Request $request, OwnDepartment $ownDepartment)
    {
        $ownDepartment->guardEnrollment($request->enrolledStudentId);

        $corInfo = CorInfo::where('enrolled_student_id', $request->enrolledStudentId)->first();

        return response()->json($corInfo, 200);
    }



    public function getStudentEnrollmentInfo($courseId, $section, $yearlevel, $studentIdNo, $schoolYearId, OwnDepartment $ownDepartment)
    {
        $yearLevels = [
            'First-Year' => '1',
            'Second-Year' => '2',
            'Third-Year' => '3',
            'Fourth-Year' => '4'
        ];

        $yearLevelNumber = $yearLevels[$yearlevel] ?? '';

        $yearSectionId = YearSection::where('course_id', '=', $courseId)
            ->where('year_level_id', '=', $yearLevelNumber)
            ->where('school_year_id', '=', $schoolYearId)
            ->where('section', '=', $section)
            ->first()->id;

        $ownDepartment->guardStudentsOfSection($yearSectionId);

        $studentId = User::where('user_id_no', '=', $studentIdNo)->first()->id;

        $studentInfo = EnrolledStudent::where('year_section_id', '=', $yearSectionId)
            ->with(
                // Only the names of the evaluator and instructors: the whole record holds birthday, address, contact number and more.
                'Evaluator:id',
                'Evaluator.EvaluatorInformation:user_id,first_name,middle_name,last_name',
                'StudentType',
                'YearSection.Course',
                'YearSection.YearLevel',
                'YearSection.SchoolYear.Semester',
                'StudentSubject.YearSectionSubjects.Subject',
                'StudentSubject.YearSectionSubjects.Instructor:id',
                'StudentSubject.YearSectionSubjects.Instructor.InstructorInformation:user_id,first_name,middle_name,last_name',
                'StudentSubject.YearSectionSubjects.Room',
                'StudentSubject.YearSectionSubjects.SubjectSecondarySchedule.Room',
                'Student.StudentInformation'
            )
            ->where('student_id', '=', $studentId)
            ->first();

        return response()->json($studentInfo, 200);
    }

    public function getStudentCor($enrolledStudentId, OwnDepartment $ownDepartment)
    {
        $ownDepartment->guardEnrollment($enrolledStudentId);

        $studentInfo = EnrolledStudent::where('enrolled_students.id', '=', $enrolledStudentId)
            ->with(
                // Only the names of the evaluator and instructors: the whole record holds birthday, address, contact number and more.
                'Evaluator:id',
                'Evaluator.EvaluatorInformation:user_id,first_name,middle_name,last_name',
                'StudentType',
                'YearSection.Course',
                'YearSection.YearLevel',
                'YearSection.SchoolYear.Semester',
                'StudentSubject.YearSectionSubjects.Subject',
                'StudentSubject.YearSectionSubjects.Instructor:id',
                'StudentSubject.YearSectionSubjects.Instructor.InstructorInformation:user_id,first_name,middle_name,last_name',
                'StudentSubject.YearSectionSubjects.Room',
                'StudentSubject.YearSectionSubjects.SubjectSecondarySchedule.Room',
                'Student.StudentInformation'
            )
            ->first();

        return response()->json($studentInfo, 200);
    }

    public function getStudentSubjects(Request $request, OwnDepartment $ownDepartment)
    {
        $student = User::where('user_id_no', '=', $request->studentId)
            ->first();

        if (!$student) {
            return Inertia::render('Errors/ErrorPage', [
                'status' => 404,
                'title' => 'Student Not Found',
                'message' => 'Did you change the URL? Please contact admin if not.',
            ])->toResponse($request)->setStatusCode(404);
        }

        $enrolledStudent = EnrolledStudent::select('enrolled_students.id', 'year_section_id')
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->where('school_year_id', '=', $request->schoolYearId)
            ->where('student_id', '=', $student->id)
            ->first();

        $ownDepartment->guardEnrollment($enrolledStudent?->id);

        $classes = YearSectionSubjects::select(
            'year_section_subjects.id',
            'student_subjects.id as student_subject_id',
            'year_section_id',
            'class_code',
            'subject_code',
            'descriptive_title',
            'day',
            'start_time',
            'end_time',
            'credit_units'
        )
            ->where("enrolled_students_id", '=', $enrolledStudent->id)
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->leftJoin('student_subjects', 'year_section_subjects.id', '=', 'student_subjects.year_section_subjects_id')
            ->with('SecondarySchedule')
            ->get()
            ->each(fn ($class) => $class->setAttribute('is_own_section', (int) $class->year_section_id === (int) $enrolledStudent->year_section_id));

        return response()->json($classes);
    }

    public function subjectClasses(Request $request)
    {
        $request->validate([
            'subjectCode' => 'required|string',
            'schoolYearId' => 'required|integer',
        ]);

        $subjects = YearSectionSubjects::select(
            'year_section_subjects.id',
            'class_code',
            'subject_code',
            'descriptive_title',
            'day',
            'start_time',
            'end_time',
            'credit_units',
            'max_students',
            'course_name_abbreviation as program'
        )
            ->where('subject_code', $request->subjectCode)
            ->where('school_year_id', $request->schoolYearId)
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->with('SecondarySchedule')
            ->withCount('SubjectEnrolledStudents as student_count')
            ->get();

        if ($subjects->isEmpty()) {
            return response()->json(['message' => 'no classes found'], 404);
        }

        return response()->json($subjects, 200);
    }

    public function addSubject($schoolyearId, $studentId, $classId, OwnDepartment $ownDepartment, SubjectChanges $changes, EnrollmentSemester $semesters)
    {

        $student = User::where('user_id_no', '=', $studentId)
            ->first();

        $enrolledStudent = EnrolledStudent::select('enrolled_students.id')
            ->where('student_id', '=', $student->id)
            ->where('school_year_id', '=', $schoolyearId)
            ->join('year_section', 'year_section.id', 'enrolled_students.year_section_id')
            ->first();

        // The class itself can be another department's.
        $ownDepartment->guardEnrollment($enrolledStudent?->id);
        $semesters->guardEnrollment($enrolledStudent?->id);

        // Not the same subject twice in a term, also under another code (Curriculum > Same subjects).
        $current = StudentSubject::where('enrolled_students_id', $enrolledStudent->id)->pluck('year_section_subjects_id')->all();
        $duplicates = app(EnrollmentCheck::class)->duplicates([...$current, (int) $classId], [(int) $classId]);
        if ($duplicates !== []) {
            return response()->json(['message' => $duplicates[0]], 422);
        }

        $addedClass = DB::transaction(function () use ($enrolledStudent, $student, $schoolyearId, $classId, $changes) {
            $added = StudentSubject::create([
                'enrolled_students_id' => $enrolledStudent->id,
                'year_section_subjects_id' => $classId,
            ]);
            $changes->record('edited', $student->id, $schoolyearId, ['added' => $changes->classes($enrolledStudent->id, [$classId]), 'removed' => []]);

            return $added;
        });

        $class = YearSectionSubjects::select(
            'year_section_subjects.id',
            'student_subjects.id as student_subject_id',
            'subject_code',
            'descriptive_title',
            'day',
            'start_time',
            'end_time',
            'credit_units'
        )
            ->where("student_subjects.id", '=', $addedClass->id)
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->leftJoin('student_subjects', 'year_section_subjects.id', '=', 'student_subjects.year_section_subjects_id')
            ->with('SecondarySchedule')
            ->get();

        return response()->json([
            'message' => 'success',
            'class' => $class,
        ], 200);
    }

    public function saveStageSubjects(Request $request, OwnDepartment $ownDepartment, SubjectChanges $changes, EnrollmentSemester $semesters)
    {
        $studentId = $request->input('studentId');
        $schoolYearId = $request->input('schoolYearId');
        $addedSubjects = $request->input('addedSubjects', []);
        $removedSubjects = $request->input('removedSubjects', []);

        // The student's enrollment this school year: removals only touch its own subjects,
        // and an added class may not repeat a subject still in the list (also under another code).
        $student = User::where('user_id_no', $studentId)->first();
        $enrolledStudent = $student ? EnrolledStudent::select('enrolled_students.id', 'year_section_id')
            ->where('student_id', $student->id)
            ->where('school_year_id', $schoolYearId)
            ->join('year_section', 'year_section.id', 'enrolled_students.year_section_id')
            ->first() : null;
        if (!$enrolledStudent) {
            return response()->json(['message' => 'The student is not enrolled in this school year.'], 404);
        }

        // The added classes themselves can be another department's.
        $ownDepartment->guardEnrollment($enrolledStudent->id);
        $semesters->guardEnrollment($enrolledStudent->id);

        $removedIds = StudentSubject::where('enrolled_students_id', $enrolledStudent->id)
            ->whereIn('id', collect($removedSubjects)->pluck('studentSubjectId')->map(fn ($id) => (int) $id))
            ->pluck('id')->all();
        $addedIds = collect($addedSubjects)->pluck('classId')->map(fn ($id) => (int) $id)->all();
        if ($addedIds !== []) {
            $remaining = StudentSubject::where('enrolled_students_id', $enrolledStudent->id)
                ->whereNotIn('id', $removedIds)
                ->pluck('year_section_subjects_id')->all();
            $duplicates = app(EnrollmentCheck::class)->duplicates([...$remaining, ...$addedIds], $addedIds);
            if ($duplicates !== []) {
                return response()->json(['message' => $duplicates[0]], 422);
            }
            if ($full = app(EnrollmentCheck::class)->filledUp($addedIds, $enrolledStudent->year_section_id, $request->input('shownFull'))) {
                return response()->json(['message' => $full], 409);
            }
        }
        $changes->guardRemoval($removedIds);

        DB::beginTransaction();

        try {
            // Read before they are deleted, with their grades.
            $removed = $changes->taken($removedIds);

            // --- PROCESS REMOVALS ---
            if (!empty($removedIds)) {
                StudentSubject::whereIn('id', $removedIds)
                    ->where('enrolled_students_id', $enrolledStudent->id)
                    ->delete();
            }

            // --- PROCESS ADDITIONS ---
            if (!empty($addedSubjects)) {
                // Reverted to create() to ensure all your Model defaults/events fire correctly
                foreach ($addedSubjects as $subject) {
                    StudentSubject::create([
                        'enrolled_students_id'     => $enrolledStudent->id,
                        'year_section_subjects_id' => $subject['classId'],
                    ]);
                }
            }

            if ($removedIds !== [] || $addedIds !== []) {
                $changes->record('edited', $student->id, $schoolYearId, [
                    'added' => $changes->classes($enrolledStudent->id, $addedIds),
                    'removed' => $removed,
                ]);
            }

            DB::commit();

            return response()->json([
                'message' => 'success'
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Failed to save staged subjects: ' . $e->getMessage());

            // Return the actual error message so you can see it in your browser's Network tab
            return response()->json([
                'message' => 'Something went wrong, so nothing was saved. Please try again.',
                'error'   => $e->getMessage(),
                'file'    => $e->getFile(),
                'line'    => $e->getLine()
            ], 500);
        }
    }

    public function deleteSubject($studentSubjectId, OwnDepartment $ownDepartment, SubjectChanges $changes, EnrollmentSemester $semesters)
    {
        $enrolledStudent = EnrolledStudent::with('YearSection')->find(StudentSubject::whereKey($studentSubjectId)->value('enrolled_students_id'));
        $ownDepartment->guardEnrollment($enrolledStudent?->id);
        $semesters->guardEnrollment($enrolledStudent?->id);
        $changes->guardRemoval([(int) $studentSubjectId]);

        if ($enrolledStudent) {
            DB::transaction(function () use ($studentSubjectId, $enrolledStudent, $changes) {
                $changes->record('edited', $enrolledStudent->student_id, $enrolledStudent->YearSection->school_year_id, [
                    'added' => [],
                    'removed' => $changes->taken([(int) $studentSubjectId]),
                ]);
                StudentSubject::whereKey($studentSubjectId)->delete();
            });
        }

        return response()->json(['message' => 'success'], 200);
    }

    public function deleteMainSchedule($id, ScheduleLocks $locks, OwnDepartment $ownDepartment)
    {
        $sectionId = YearSectionSubjects::whereKey($id)->value('year_section_id');
        $ownDepartment->guardSection($sectionId);
        $locks->guardClasses($sectionId);

        if ($students = StudentSubject::where('year_section_subjects_id', $id)->count()) {
            $this->refuseDeleting('This class has', $students);
        }

        $this->deleteClasses([$id]);

        return response()->json(['message' => 'success'], 200);
    }

    public function deleteSecondSchedule($id, ScheduleLocks $locks, OwnDepartment $ownDepartment)
    {
        $classId = SubjectSecondarySchedule::whereKey($id)->value('year_section_subjects_id');
        $sectionId = YearSectionSubjects::whereKey($classId)->value('year_section_id');
        $ownDepartment->guardSection($sectionId);
        $locks->guardClasses($sectionId);

        SubjectSecondarySchedule::where('id', '=', $id)
            ->delete();

        return response()->json(['message' => 'success'], 200);
    }

    public function addSecondSchedule($id, ScheduleLocks $locks, OwnDepartment $ownDepartment)
    {
        $sectionId = YearSectionSubjects::whereKey($id)->value('year_section_id');
        $ownDepartment->guardSection($sectionId);
        $locks->guardClasses($sectionId);

        $schedule = SubjectSecondarySchedule::create([
            'year_section_subjects_id' => $id,
            'day' => 'TBA',
            'start_time' => 'TBA',
            'end_time' => 'TBA',
        ]);

        return response()->json([
            'message' => 'success',
        ]);
    }

    public function addClassSubject($yearSectionId, $subject_code, ScheduleLocks $locks, OwnDepartment $ownDepartment)
    {
        $ownDepartment->guardSection($yearSectionId);
        $locks->guardClasses($yearSectionId);

        $matches = Subject::where('subject_code', '=', $subject_code)->limit(2)->get();
        if ($matches->count() > 1) {
            return back()->withErrors([
                'subject_code' => 'Multiple subject definitions use this code. Add subjects through the applicable curriculum.',
            ]);
        }
        $subject = $matches->first();

        if (!$subject) {
            return back()->withErrors([
                'subject_code' => 'Subject not found',
            ]);
        }

        $alreadyExist = YearSectionSubjects::where('year_section_id', '=', $yearSectionId)
            ->where('subject_id', '=', $subject->id)
            ->first();

        if ($alreadyExist) {
            return back()->withErrors([
                'subject_code' => 'Subject already existed in class',
            ]);
        }

        $yearSection = YearSection::where('year_section.id', '=', $yearSectionId)
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->first();

        YearSectionSubjects::create([
            'year_section_id' => $yearSectionId,
            'subject_id' => $subject->id,
            'class_code' => $yearSection->course_name_abbreviation . '-' . $yearSection->year_level_id . $yearSection->section,
            'day' => 'TBA',
            'start_time' => 'TBA',
            'end_time' => 'TBA',
        ]);
    }

    public function enrollStudent($studID, $yearSectionID, $typeID, $startDate, Request $request, OwnDepartment $ownDepartment, EnrollmentSemester $semesters)
    {
        $yearSection = YearSection::find($yearSectionID);

        if (!$yearSection) {
            return response()->json([
                'success' => false,
                'message' => 'Year section not found.'
            ], 404);
        }

        $ownDepartment->guardStudentsOfSection($yearSection->id);
        $semesters->guardEnrolling($yearSection->school_year_id);

        $enrolledCount = EnrolledStudent::where('year_section_id', $yearSectionID)->count();

        if ($enrolledCount >= $yearSection->max_students) {
            return response()->json([
                'success' => false,
                'message' => 'Maximum number of students has been reached for this section.',
            ], 400);
        }

        $isEnrolled = EnrolledStudent::where('student_id', '=', $studID)
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->where('school_year_id', '=', $yearSection->school_year_id)
            ->first();

        if ($isEnrolled) {
            return response()->json([
                'success' => false,
                'message' => 'Student is already enrolled in this school year.',
            ], 400);
        }

        // Not the same subject twice in a term, also under another code (Curriculum > Same subjects).
        $classIds = array_map('intval', (array) $request->input('classID', []));
        $duplicates = app(EnrollmentCheck::class)->duplicates($classIds, $classIds);
        if ($duplicates !== []) {
            return response()->json([
                'success' => false,
                'message' => $duplicates[0],
            ], 400);
        }

        if ($full = app(EnrollmentCheck::class)->filledUp($classIds, $yearSection->id, $request->input('shownFull'))) {
            return response()->json(['success' => false, 'message' => $full], 409);
        }

        $studentInfo = UserInformation::select('first_name', 'middle_name', 'last_name')
            ->where('user_id', '=', $studID)
            ->first();

        $firstInitial = $studentInfo->first_name[0] ?? '';
        $middleInitial = $studentInfo->middle_name[0] ?? '';
        $lastInitial = $studentInfo->last_name[0] ?? '';
        $yearLastTwoDigits = substr($startDate, 2, 2);

        $regNo = $firstInitial . $middleInitial . $lastInitial . $yearLastTwoDigits . rand(100, 999);

        $evaluatorId = $request->user()->id;

        $enrolledStudent = EnrolledStudent::create([
            'student_id' => $studID,
            'year_section_id' => $yearSectionID,
            'enroll_type' => 'on-time',
            'student_type_id' => $typeID,
            'evaluator_id' => $evaluatorId,
            'registration_number' => $regNo,
            'date_enrolled' => now()
        ]);

        foreach ($request->classID as $subjectID) {
            StudentSubject::create([
                'enrolled_students_id' => $enrolledStudent->id,
                'year_section_subjects_id' => $subjectID,
            ]);
        }

        $yearSection = YearSection::where('id', '=', $yearSectionID)->first();

        $course = Course::addSelect(DB::raw("MD5(course.id) as hashed_course_id"))
            ->where('id', '=', $yearSection->course_id)
            ->first();

        $yearLevel = str_replace(' ', '-', YearLevel::where('year_level', '=', $yearSection->year_level_id)->first()->year_level_name);

        $studIdNo = User::where('id', '=', $studID)->first()->user_id_no;

        return response()->json([
            'success' => true,
            'redirect' => "/enrollment/{$course->hashed_course_id}/students/{$yearLevel}/cor?id-no={$studIdNo}&section=" . urlencode($yearSection->section) . "&semester={$yearSection->school_year_id}",
        ]);
    }

    public function unenroll($id, OwnDepartment $ownDepartment, SubjectChanges $changes, EnrollmentSemester $semesters)
    {
        $ownDepartment->guardEnrollment($id);
        $semesters->guardEnrollment($id);

        $subjectIds = StudentSubject::where('enrolled_students_id', $id)->pluck('id')->all();
        $changes->guardRemoval($subjectIds);

        // Nothing to do, or to record, when the student is already unenrolled.
        if ($enrolledStudent = EnrolledStudent::with('YearSection')->find($id)) {
            DB::transaction(function () use ($enrolledStudent, $subjectIds, $changes) {
                $section = $enrolledStudent->YearSection;
                $changes->record('unenrolled', $enrolledStudent->student_id, $section->school_year_id, [
                    'from' => $changes->sectionName($section->id),
                    'removed' => $changes->taken($subjectIds),
                ]);
                StudentSubject::whereIn('id', $subjectIds)->delete();
                $enrolledStudent->delete();
            });
        }

        return back()->with('message', 'Student unenrolled successfully.');
    }

    public function getSections($yearSectionId, OwnDepartment $ownDepartment)
    {
        $ownDepartment->guardStudentsOfSection($yearSectionId);

        $yearSection = YearSection::where('id', '=', $yearSectionId)->first();

        return YearSection::select('id', 'year_level_id', 'section')
            ->where('course_id', '=', $yearSection->course_id)
            ->where('school_year_id', '=', $yearSection->school_year_id)
            ->orderBy('year_level_id', 'ASC')
            ->orderBy('section', 'ASC')
            ->get();
    }

    // Option 1: Only enroll in subjects that match between old and new sections
    public function moveStudent($enrolledStudentId, $newYearSectionId, OwnDepartment $ownDepartment, SubjectChanges $changes, EnrollmentSemester $semesters)
    {
        $ownDepartment->guardEnrollment($enrolledStudentId);
        $ownDepartment->guardStudentsOfSection($newYearSectionId);
        $semesters->guardEnrollment($enrolledStudentId);
        $semesters->guardSection($newYearSectionId);

        // Moving replaces the subjects of the old section, also the ones that match.
        $changes->guardRemoval(StudentSubject::where('enrolled_students_id', $enrolledStudentId)
            ->whereRelation('YearSectionSubjects', 'year_section_id', EnrolledStudent::whereKey($enrolledStudentId)->value('year_section_id'))
            ->pluck('id')->all());

        try {
            DB::beginTransaction();

            // 1. Get the student's current year section
            $enrolledStudent = EnrolledStudent::findOrFail($enrolledStudentId);
            $currentYearSectionId = $enrolledStudent->year_section_id;

            // 2. Get ALL student's current subjects
            $allStudentSubjects = StudentSubject::with('yearSectionSubjects')
                ->where('enrolled_students_id', '=', $enrolledStudentId)
                ->get();

            // 3. Separate subjects by section
            $subjectsFromCurrentSection = $allStudentSubjects->where('yearSectionSubjects.year_section_id', $currentYearSectionId);
            $subjectsFromOtherSections = $allStudentSubjects->where('yearSectionSubjects.year_section_id', '!=', $currentYearSectionId);

            // 4. Get subject IDs from current section only
            $currentSectionSubjectIds = $subjectsFromCurrentSection->pluck('yearSectionSubjects.subject_id')->toArray();

            // 5. Get available subjects in the new section
            $newSectionSubjects = YearSectionSubjects::where('year_section_id', '=', $newYearSectionId)->get();
            $newSectionSubjectIds = $newSectionSubjects->pluck('subject_id')->toArray();

            // 6. Find matching subjects between current section and new section
            $matchingSubjectIds = array_intersect($currentSectionSubjectIds, $newSectionSubjectIds);
            $matchingNewSectionSubjects = $newSectionSubjects->whereIn('subject_id', $matchingSubjectIds);

            // 7. Create grades map for preservation (only from current section subjects)
            $subjectGrades = [];
            foreach ($subjectsFromCurrentSection as $studentSubject) {
                $subjectId = $studentSubject->yearSectionSubjects->subject_id;
                $subjectGrades[$subjectId] = [
                    'dropped' => $studentSubject->dropped,
                    'midterm_grade' => $studentSubject->midterm_grade,
                    'final_grade' => $studentSubject->final_grade,
                    'remarks' => $studentSubject->remarks,
                ];
            }

            // For the history: the subjects the new section doesn't have are lost, with their grades.
            $notMoved = $subjectsFromCurrentSection->whereNotIn('yearSectionSubjects.subject_id', $matchingSubjectIds);
            $changes->record('moved', $enrolledStudent->student_id, YearSection::whereKey($newYearSectionId)->value('school_year_id'), [
                'from' => $changes->sectionName($currentYearSectionId),
                'to' => $changes->sectionName($newYearSectionId),
                'moved' => $matchingNewSectionSubjects->count(),
                'removed' => $changes->taken($notMoved->pluck('id')->all()),
            ]);

            // 8. Update student's year section
            $enrolledStudent->update(['year_section_id' => $newYearSectionId]);

            // 9. Remove ONLY subjects from the current section (keep subjects from other sections)
            StudentSubject::where('enrolled_students_id', '=', $enrolledStudentId)
                ->whereHas('yearSectionSubjects', function ($query) use ($currentYearSectionId) {
                    $query->where('year_section_id', $currentYearSectionId);
                })
                ->delete();

            // 10. Enroll student in matching subjects from new section
            $movedIds = [];
            foreach ($matchingNewSectionSubjects as $yearSectionSubject) {
                $subjectId = $yearSectionSubject->subject_id;
                $preservedGrades = $subjectGrades[$subjectId];

                $movedIds[] = StudentSubject::create([
                    'enrolled_students_id' => $enrolledStudentId,
                    'year_section_subjects_id' => $yearSectionSubject->id,
                    'dropped' => $preservedGrades['dropped'],
                    'midterm_grade' => $preservedGrades['midterm_grade'],
                    'final_grade' => $preservedGrades['final_grade'],
                    'remarks' => $preservedGrades['remarks'],
                ])->id;
            }

            // The carried grades' saved rating follows the new class's release.
            FinalRating::sync($movedIds);

            DB::commit();

            // Calculate what happened
            $currentSectionSubjectsNotMoved = array_diff($currentSectionSubjectIds, $matchingSubjectIds);

            return response()->json([
                'message' => 'success'
            ], 200);
        } catch (\Exception $e) {
            DB::rollback();

            return response()->json([
                'message' => 'Failed to move student',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function downloadSectionStudents($schoolYearId, $courseId, $yearlevel, $section, OwnDepartment $ownDepartment)
    {
        $user = Auth::user();
        $userRole = $user->user_role;

        $course = DB::table('course')
            ->where(DB::raw('MD5(id)'), '=', $courseId)
            ->first();

        $ownDepartment->guardStudents($course->department_id);

        $yearSection = YearSection::where('school_year_id', $schoolYearId)
            ->where('course_id', $course->id)
            ->where('year_level_id', $yearlevel)
            ->where('section', $section)
            ->first();

        $students = EnrolledStudent::select(
            'enrolled_students.id',
            'user_id_no',
            'last_name',
            'first_name',
            'middle_name',
            'gender',
            'email_address',
            'contact_number',
            'birthday',
            'present_address',
            'date_enrolled'
        )
            ->where('year_section_id', $yearSection->id)
            ->join('users', 'users.id', '=', 'enrolled_students.student_id')
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->orderBy('last_name', 'ASC')
            ->orderBy('first_name', 'ASC')
            ->with('Subjects.Section.Subject')
            ->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Headers
        $sheet->setCellValue('A1', 'ID Number');
        $sheet->setCellValue('B1', 'Last Name');
        $sheet->setCellValue('C1', 'First Name');
        $sheet->setCellValue('D1', 'Middle Name');

        if ($userRole == 'registrar') {
            $sheet->setCellValue('E1', 'Lec Hours');
            $sheet->setCellValue('F1', 'Lab Hours');
            $sheet->setCellValue('G1', 'Tuition Fee');
        }

        $sheet->setCellValue('H1', 'Sex');
        $sheet->setCellValue('I1', 'Email Address');
        $sheet->setCellValue('J1', 'Phone Number');
        $sheet->setCellValue('K1', 'Date of Birth');
        $sheet->setCellValue('L1', 'Age');
        $sheet->setCellValue('M1', 'Civil Status');
        $sheet->setCellValue('N1', 'Address');
        $sheet->setCellValue('O1', 'Date Enrolled');

        $sheet->getColumnDimension('A')->setWidth(20); // ID Number
        $sheet->getColumnDimension('B')->setWidth(25); // Last Name
        $sheet->getColumnDimension('C')->setWidth(25); // First Name
        $sheet->getColumnDimension('D')->setWidth(25); // Middle Name

        if ($userRole == 'registrar') {
            $sheet->getColumnDimension('E')->setWidth(10); // Lec Hours
            $sheet->getColumnDimension('F')->setWidth(10); // Lab Hours
            $sheet->getColumnDimension('G')->setWidth(20); // Tuition Fee
            $sheet->getStyle('G')->getNumberFormat()->setFormatCode('#,##0.00');
        }

        $sheet->getColumnDimension('H')->setWidth(10); // Sex
        $sheet->getColumnDimension('I')->setWidth(35); // Email Address
        $sheet->getColumnDimension('J')->setWidth(20); // Phone Number
        $sheet->getColumnDimension('K')->setWidth(20); // Date of Birth
        $sheet->getColumnDimension('L')->setWidth(10); // Age
        $sheet->getColumnDimension('M')->setWidth(15); // Civil Status
        $sheet->getColumnDimension('N')->setWidth(20); // Address
        $sheet->getColumnDimension('O')->setWidth(20); // Date Enrolled

        // Data
        $row = 2;
        foreach ($students as $student) {
            $totalLecture = 0;
            $totalLab = 0;

            foreach ($student->subjects as $subj) {
                $subject = $subj->section->subject ?? null;
                if ($subject) {
                    $totalLecture += $subject->lecture_hours;
                    $totalLab += $subject->laboratory_hours;
                }
            }

            $sheet->setCellValue("A$row", $student->user_id_no);
            $sheet->setCellValue("B$row", $student->last_name);
            $sheet->setCellValue("C$row", $student->first_name);
            $sheet->setCellValue("D$row", $student->middle_name);
            if ($userRole == 'registrar') {
                $sheet->setCellValue("E$row", $totalLecture == 0 ? '' : $totalLecture);
                $sheet->setCellValue("F$row", $totalLab == 0 ? '' : $totalLab);
                $formatted = number_format(($totalLecture + $totalLab) * 150, 2);
                $sheet->setCellValueExplicit("G$row", $formatted, DataType::TYPE_STRING);
            }
            $sheet->setCellValue("H$row", $student->gender);
            $sheet->setCellValue("I$row", $student->email_address);
            $sheet->setCellValue("J$row", $student->contact_number);
            $sheet->setCellValue("K$row", $student->birthday);

            $age = $student->birthday ? Carbon::parse($student->birthday)->age : '';

            $sheet->setCellValue("L$row", $age);
            $sheet->setCellValue("M$row", $student->civil_status);
            $sheet->setCellValue("N$row", $student->present_address);
            $sheet->setCellValue("O$row", $student->date_enrolled);
            $row++;
        }

        $filename = "{$course->course_name_abbreviation}-{$yearlevel}{$section}.xlsx";

        $writer = new Xlsx($spreadsheet);

        $tempPath = tempnam(sys_get_temp_dir(), $filename);
        $writer->save($tempPath);

        return response()->download($tempPath, $filename)->deleteFileAfterSend(true);
    }

    public function getSubjects($schoolYearId)
    {
        return YearSection::where('school_year_id', $schoolYearId)
            ->join('year_section_subjects', 'year_section.id', '=', 'year_section_subjects.year_section_id')
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->select('subjects.id', 'subjects.subject_code', 'subjects.descriptive_title')
            ->distinct()
            ->get();
    }

    public function viewSubjectStudents($schoolYearId, Request $request)
    {
        $search = $request->query('search', '');

        $students = YearSectionSubjects::query()
            ->join('year_section as subject_section', 'subject_section.id', '=', 'year_section_subjects.year_section_id')
            ->join('student_subjects', 'year_section_subjects.id', '=', 'student_subjects.year_section_subjects_id')
            ->join('enrolled_students', 'enrolled_students.id', '=', 'student_subjects.enrolled_students_id')
            ->join('year_section as student_section', 'student_section.id', '=', 'enrolled_students.year_section_id')
            ->join('course', 'course.id', '=', 'student_section.course_id')
            ->join('users', 'users.id', '=', 'enrolled_students.student_id')
            ->join('users as instructor', 'instructor.id', '=', 'year_section_subjects.faculty_id')
            ->join('user_information as instructor_information', 'instructor_information.user_id', '=', 'instructor.id')
            ->join('user_information', 'user_information.user_id', '=', 'enrolled_students.student_id')
            ->where('year_section_subjects.subject_id', $request->subjectId)
            ->where('subject_section.school_year_id', $schoolYearId)
            ->select([
                'users.user_id_no',
                'user_information.last_name',
                'user_information.first_name',
                'user_information.middle_name',
                'student_section.section',
                'student_section.year_level_id',
                'course.course_name_abbreviation',
                'instructor_information.first_name as instructor_first_name',
                'instructor_information.last_name as instructor_last_name',
                'instructor_information.middle_name as instructor_middle_name',
            ])
            ->when(!empty($search), function ($query) use ($search) {
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('users.user_id_no', 'like', '%' . $search . '%')
                        ->orWhere('user_information.first_name', 'like', '%' . $search . '%')
                        ->orWhere('user_information.last_name', 'like', '%' . $search . '%')
                        ->orWhere('instructor_information.first_name', 'like', '%' . $search . '%')
                        ->orWhere('instructor_information.last_name', 'like', '%' . $search . '%');
                });
            })
            ->orderBy('last_name', 'asc')
            ->paginate(10);

        return response()->json($students);
    }

    public function downloadSubjectStudents($schoolYearId, $subjectId)
    {
        $subject = Subject::findOrFail($subjectId);

        $students = YearSectionSubjects::query()
            ->join('year_section as subject_section', 'subject_section.id', '=', 'year_section_subjects.year_section_id') // for school year filtering
            ->join('student_subjects', 'year_section_subjects.id', '=', 'student_subjects.year_section_subjects_id')
            ->join('enrolled_students', 'enrolled_students.id', '=', 'student_subjects.enrolled_students_id')
            ->join('year_section as student_section', 'student_section.id', '=', 'enrolled_students.year_section_id') // actual section of student
            ->join('course', 'course.id', '=', 'student_section.course_id')
            ->join('users', 'users.id', '=', 'enrolled_students.student_id')
            ->join('users as instructor', 'instructor.id', '=', 'year_section_subjects.faculty_id')
            ->join('user_information as instructor_information', 'instructor_information.user_id', '=', 'instructor.id')
            ->join('user_information', 'user_information.user_id', '=', 'enrolled_students.student_id')
            ->where('year_section_subjects.subject_id', $subjectId)
            ->where('subject_section.school_year_id', $schoolYearId)
            ->select([
                'users.user_id_no',
                'user_information.last_name',
                'user_information.first_name',
                'user_information.middle_name',
                'student_section.section',
                'student_section.year_level_id',
                'course.course_name_abbreviation',
                'instructor_information.first_name as instructor_first_name',
                'instructor_information.last_name as instructor_last_name',
                'instructor_information.middle_name as instructor_middle_name',
            ])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Set headers
        $sheet->setCellValue('A1', 'ID Number');
        $sheet->setCellValue('B1', 'Last Name');
        $sheet->setCellValue('C1', 'First Name');
        $sheet->setCellValue('D1', 'Middle Name');
        $sheet->setCellValue('E1', 'Course');
        $sheet->setCellValue('F1', 'Year & Section');
        $sheet->setCellValue('G1', 'Instructor');


        // Set column widths
        $sheet->getColumnDimension('A')->setWidth(20);
        $sheet->getColumnDimension('B')->setWidth(25);
        $sheet->getColumnDimension('C')->setWidth(25);
        $sheet->getColumnDimension('D')->setWidth(25);
        $sheet->getColumnDimension('E')->setWidth(20);
        $sheet->getColumnDimension('F')->setWidth(15);
        $sheet->getColumnDimension('G')->setWidth(30);

        // Fill data
        $row = 2;
        foreach ($students as $student) {
            $name = format_name([
                'first_name' => $student->instructor_first_name,
                'middle_name' => $student->instructor_middle_name,
                'last_name' => $student->instructor_last_name,
            ], [
                'format' => 'LFM'
            ]);

            $sheet->setCellValue("A{$row}", $student->user_id_no);
            $sheet->setCellValue("B{$row}", $student->last_name);
            $sheet->setCellValue("C{$row}", $student->first_name);
            $sheet->setCellValue("D{$row}", $student->middle_name);
            $sheet->setCellValue("E{$row}", $student->course_name_abbreviation);
            $sheet->setCellValue("F{$row}", $student->year_level_id . $student->section);
            $sheet->setCellValue("G{$row}", $name);
            $row++;
        }

        // Sanitize filename
        $filename = ("{$subject->subject_code} - {$subject->descriptive_title}") . '.xlsx';

        // Save to temporary path
        $tempPath = tempnam(sys_get_temp_dir(), 'subject_');
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        return response()->download($tempPath, $filename)->deleteFileAfterSend(true);
    }
}
