<?php

namespace App\Services;

use App\Models\Faculty;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Keeps program heads to the schedules and grades of their own department, and
 * program heads and evaluators to its students. Their menus only list their own
 * programs and instructors, but the addresses behind them take any program,
 * section, class, instructor or enrollment.
 *
 * Grades are checked by the head of the group the instructor belongs to: a
 * department, the GenEd faculty or the NSTP faculty.
 *
 * The other roles that share these pages are not limited here.
 */
class OwnDepartment
{
    /** The roles that only open the students of their own department. */
    private const LIMITED_FOR_STUDENTS = ['program_head', 'evaluator'];

    /** Instructors who belong to an office instead of a department, and who checks their grades. */
    public const OFFICES = ['gened_faculty' => 'gened_coordinator', 'nstp_faculty' => 'nstp_director'];

    /** Everyone who checks grades, each those of their own instructors. */
    private const CHECKERS = [
        'program_head' => 'program head',
        'gened_coordinator' => 'GenEd coordinator',
        'nstp_director' => 'NSTP director',
    ];

    /** Stops a program head from another department's sections and schedules. */
    public function guardDepartment(?int $departmentId): void
    {
        $this->guard(['program_head'], $departmentId, 'open and change the schedules');
    }

    /** The same, by section. One that no longer exists is left to the action itself. */
    public function guardSection(?int $yearSectionId): void
    {
        if ($section = $this->section($yearSectionId)) {
            $this->guardDepartment($section->department_id);
        }
    }

    /** Stops a program head or evaluator from the students of another department. */
    public function guardStudents(?int $departmentId): void
    {
        $this->guard(self::LIMITED_FOR_STUDENTS, $departmentId, 'open and enroll the students');
    }

    /** The same as a question, for lists that also have students of other departments. */
    public function canOpenStudents(?int $departmentId): bool
    {
        return $this->allows(self::LIMITED_FOR_STUDENTS, $departmentId);
    }

    /** The same, by section. One that no longer exists is left to the action itself. */
    public function guardStudentsOfSection(?int $yearSectionId): void
    {
        if ($section = $this->section($yearSectionId)) {
            $this->guardStudents($section->department_id);
        }
    }

    /**
     * The same, by a student's enrollment: the section they are enrolled in
     * decides, not their classes, since a student can take some of those with
     * another department.
     */
    public function guardEnrollment(?int $enrolledStudentId): void
    {
        $this->guardStudentsOfSection(
            DB::table('enrolled_students')->where('id', $enrolledStudentId)->value('year_section_id')
        );
    }

    /**
     * Stops those who check grades from the instructors of someone else. The instructor
     * decides, not the subject or the program the class is for: that's how Submitted
     * Grades lists them.
     */
    public function guardGradesOfInstructor(?int $instructorId): void
    {
        $role = Auth::user()?->user_role;

        if (! isset(self::CHECKERS[$role])) {
            return;
        }

        $checker = self::checkerOf(User::whereKey($instructorId)->value('user_role'));

        if ($checker !== $role) {
            $name = self::CHECKERS[$checker].($checker === 'program_head' ? ' of their department' : '');

            throw new AuthorizationException("The grades of this instructor go to the {$name}.");
        }

        // The GenEd coordinator and the NSTP director have no department.
        $this->guard(
            ['program_head'],
            Faculty::where('faculty_id', $instructorId)->value('department_id'),
            'open and review the grades'
        );
    }

    /** The role that checks the grades of an instructor with this role. */
    public static function checkerOf(?string $instructorRole): string
    {
        return self::OFFICES[$instructorRole] ?? 'program_head';
    }

    /** The same in words, for the messages to the instructor: "The ... checks them next." */
    public static function checkerName(?string $instructorRole): string
    {
        return self::CHECKERS[self::checkerOf($instructorRole)];
    }

    /** The same, by class. One that no longer exists is left to the action itself. */
    public function guardGradesOfClass(?int $classId): void
    {
        if ($class = DB::table('year_section_subjects')->where('id', $classId)->first(['faculty_id'])) {
            $this->guardGradesOfInstructor($class->faculty_id);
        }
    }

    /**
     * Which of these students are in the signed-in person's department. A student's latest
     * enrollment decides, so one who shifted belongs to the new department only, and one who
     * was never enrolled belongs to none.
     */
    public function studentIds(Collection $studentIds): Collection
    {
        $departmentIds = Faculty::where('faculty_id', Auth::id())->whereNotNull('department_id')->pluck('department_id');

        return DB::table('enrolled_students')
            ->join('year_section', 'year_section.id', '=', 'enrolled_students.year_section_id')
            ->join('school_years', 'school_years.id', '=', 'year_section.school_year_id')
            ->leftJoin('course', 'course.id', '=', 'year_section.course_id')
            ->whereIn('enrolled_students.student_id', $studentIds)
            ->orderByDesc('school_years.start_year')
            ->orderByDesc('school_years.semester_id')
            ->orderByDesc('enrolled_students.id')
            ->get(['enrolled_students.student_id', 'course.department_id'])
            ->unique('student_id')
            ->whereIn('department_id', $departmentIds)
            ->pluck('student_id');
    }

    /** The departments whose students the signed-in person can list, or null for every department. */
    public function departmentIds(): ?Collection
    {
        return in_array(Auth::user()?->user_role, self::LIMITED_FOR_STUDENTS, true)
            ? Faculty::where('faculty_id', Auth::id())->whereNotNull('department_id')->pluck('department_id')
            : null;
    }

    private function section(?int $yearSectionId): ?object
    {
        return DB::table('year_section')
            ->leftJoin('course', 'course.id', '=', 'year_section.course_id')
            ->where('year_section.id', $yearSectionId)
            ->first(['course.department_id']);
    }

    private function guard(array $roles, ?int $departmentId, string $what): void
    {
        if (! $this->allows($roles, $departmentId)) {
            throw new AuthorizationException("This belongs to another department. You can only {$what} of your own department.");
        }
    }

    /** Only these roles are limited to their own department. */
    private function allows(array $roles, ?int $departmentId): bool
    {
        $user = Auth::user();

        if (! in_array($user?->user_role, $roles, true)) {
            return true;
        }

        // Nobody's department is not everybody's: a program or a person without one is refused.
        return $departmentId !== null
            && Faculty::where('faculty_id', $user->id)->where('department_id', $departmentId)->exists();
    }
}
