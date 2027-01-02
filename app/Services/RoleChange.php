<?php

namespace App\Services;

use App\Models\Faculty;
use App\Models\SchoolYear;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gives a member of the staff another role, for the MIS. Students stay students, because their grades and
 * enrollments belong to the account, and the NSTP director takes care of the accounts of the NSTP.
 */
class RoleChange
{
    /** The roles the MIS can give. */
    public const ROLES = [
        'academic_dean', 'announcement_admin', 'billing', 'cashier', 'evaluator', 'faculty',
        'gened_coordinator', 'gened_faculty', 'guidance', 'librarian', 'nstp_director', 'ojt_coordinator',
        'president', 'program_head', 'registrar', 'research_coordinator', 'vpaa',
    ];

    /** Their pages and lists go by their department, so they need one. */
    public const IN_DEPARTMENT = ['evaluator', 'faculty', 'program_head'];

    /** Those who can have classes and submit the grades. */
    private const TEACHING = ['evaluator', 'faculty', 'gened_faculty', 'program_head', 'registrar'];

    public static function isPossibleFor(User $user): bool
    {
        return in_array($user->user_role, self::ROLES, true);
    }

    /** What the MIS should know before choosing. */
    public function details(User $user): array
    {
        return [
            'roles' => self::ROLES,
            'department_id' => Faculty::where('faculty_id', $user->id)->value('department_id'),
            'classes' => $this->classesFromNowOn($user),
            'is_only_one' => User::where('user_role', $user->user_role)->where('active', true)->whereKeyNot($user->id)->doesntExist(),
            // The program heads, by department.
            'heads' => (object) $this->heads()->where('users.id', '<>', $user->id)
                ->leftJoin('user_information', 'user_information.user_id', '=', 'users.id')
                ->get(['faculty.department_id', 'users.user_id_no', 'first_name', 'last_name'])
                ->mapWithKeys(fn (User $head) => [$head->department_id => trim("{$head->first_name} {$head->last_name}") ?: $head->user_id_no])
                ->all(),
        ];
    }

    public function change(User $user, string $role, ?int $departmentId): void
    {
        $inDepartment = in_array($role, self::IN_DEPARTMENT, true);

        DB::transaction(function () use ($user, $role, $departmentId, $inDepartment) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (! self::isPossibleFor($user)) {
                $this->refuse('The role of this account can’t be changed here.');
            }

            $place = Faculty::where('faculty_id', $user->id)->first();

            if ($role === $user->user_role && (! $inDepartment || $place?->department_id === $departmentId)) {
                $this->refuse('They already have this role.');
            }

            // Nobody could submit the grades of these classes anymore.
            if (! in_array($role, self::TEACHING, true) && ($classes = $this->classesFromNowOn($user)) > 0) {
                $this->refuse($classes === 1
                    ? 'They still teach 1 class. Give it to somebody else first.'
                    : "They still teach {$classes} classes. Give those to somebody else first.");
            }

            // A department has one program head. As on the registrar's Department page, the one before
            // goes back to teaching.
            if ($role === 'program_head') {
                User::whereKey($this->heads()->where('faculty.department_id', $departmentId)->pluck('users.id'))
                    ->whereKeyNot($user->id)->get()->each->update(['user_role' => 'faculty']);
            }

            $this->place($user, $role, $inDepartment ? ['department_id' => $departmentId] : []);

            // Saved on the model, not with a query, so AppServiceProvider also ends their sign-ins to
            // the school apps they no longer qualify for.
            $user->update(['user_role' => $role]);
        });

        $user->refresh();
    }

    /**
     * Keeps their place among the teachers in step. Nobody's is deleted: the printed grade sheets of their
     * old classes still go by it, and it is where a GenEd teacher goes back to.
     */
    private function place(User $user, string $role, array $department): void
    {
        $taught = in_array($user->user_role, self::TEACHING, true);

        if (! in_array($role, self::TEACHING, true)) {
            // Out of the lists that teachers are picked from.
            Faculty::where('faculty_id', $user->id)->update(['active' => false]);

            return;
        }

        $change = $department + ($taught ? [] : ['active' => true]);

        if (Faculty::where('faculty_id', $user->id)->doesntExist()) {
            Faculty::create(['faculty_id' => $user->id, 'department_id' => $department['department_id'] ?? null]);
        } elseif ($change) {
            Faculty::where('faculty_id', $user->id)->update($change);
        }
    }

    /** Their classes of this semester and of those after it, also the ones of the NSTP. */
    private function classesFromNowOn(User $user): int
    {
        $current = SchoolYear::where('is_current', true)->first(['start_year', 'semester_id']);

        if (! $current) {
            return 0;
        }

        $semesters = SchoolYear::where('start_year', '>', $current->start_year)
            ->orWhere(fn ($query) => $query->where('start_year', $current->start_year)->where('semester_id', '>=', $current->semester_id))
            ->pluck('id');

        $classes = DB::table('year_section_subjects as class')
            ->join('year_section', 'year_section.id', '=', 'class.year_section_id')
            ->whereIn('year_section.school_year_id', $semesters)
            ->where(fn ($query) => $query->where('class.faculty_id', $user->id)
                ->orWhereExists(fn ($second) => $second->from('subject_secondary_schedule as second')
                    ->whereColumn('second.year_section_subjects_id', 'class.id')->where('second.faculty_id', $user->id)))
            ->count();

        return $classes + DB::table('nstp_section_schedules as class')
            ->join('nstp_sections', 'nstp_sections.id', '=', 'class.nstp_section_id')
            ->whereIn('nstp_sections.school_year_id', $semesters)
            ->where('class.faculty_id', $user->id)
            ->count();
    }

    private function heads(): Builder
    {
        return User::query()->where('user_role', 'program_head')
            ->join('faculty', 'faculty.faculty_id', '=', 'users.id')
            ->whereNotNull('faculty.department_id');
    }

    private function refuse(string $why): never
    {
        throw ValidationException::withMessages(['user_role' => $why]);
    }
}
