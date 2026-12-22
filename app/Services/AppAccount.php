<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What the SIS mobile app learns about the signed-in person besides their
 * name (Api\V1\AuthController): their student or teacher details and the
 * semesters they have classes in.
 */
final class AppAccount
{
    /**
     * @param  'student'|'instructor'  $role  the app role (AuthController::roleOf)
     * @return array{student: ?array, instructor: ?array, terms: array}
     */
    public static function details(User $user, string $role): array
    {
        return [
            'student' => $role === 'student' ? self::student($user) : null,
            'instructor' => $role === 'instructor' ? self::instructor($user) : null,
            'terms' => self::terms($user, $role),
        ];
    }

    /** The student's course and section: this semester's, or their latest when not enrolled now. */
    private static function student(User $user): array
    {
        $enrollment = DB::table('enrolled_students as es')
            ->join('year_section as ys', 'ys.id', '=', 'es.year_section_id')
            ->join('school_years as sy', 'sy.id', '=', 'ys.school_year_id')
            ->leftJoin('course as c', 'c.id', '=', 'ys.course_id')
            ->leftJoin('department as d', 'd.id', '=', 'c.department_id')
            ->where('es.student_id', $user->id)
            ->orderByDesc('sy.is_current')
            ->orderByDesc('sy.start_year')
            ->orderByDesc('sy.semester_id')
            ->orderByDesc('es.id')
            ->first([
                'sy.is_current', 'c.course_name_abbreviation', 'ys.year_level_id', 'ys.section',
                'd.department_name_abbreviation',
            ]);

        return [
            'student_number' => $user->user_id_no,
            'enrolled' => (bool) $enrollment?->is_current,
            'course' => $enrollment?->course_name_abbreviation,
            'year_level' => $enrollment ? (int) $enrollment->year_level_id : null,
            // Written like the class list's sections: "BSIT-3A".
            'section' => $enrollment
                ? trim(($enrollment->course_name_abbreviation ?? '').'-'.$enrollment->year_level_id.$enrollment->section, '-')
                : null,
            'department' => $enrollment?->department_name_abbreviation,
        ];
    }

    private static function instructor(User $user): array
    {
        return [
            'department' => DB::table('faculty as f')
                ->leftJoin('department as d', 'd.id', '=', 'f.department_id')
                ->where('f.faculty_id', $user->id)
                ->value('d.department_name_abbreviation'),
        ];
    }

    /**
     * The semester marked current, and every semester the person was
     * enrolled in or taught in (newest first), for a semester picker.
     */
    private static function terms(User $user, string $role): array
    {
        $current = DB::table('school_years')->where('is_current', 1)->orderByDesc('id')->value('id');

        $ids = $role === 'student'
            ? DB::table('enrolled_students as es')
                ->join('year_section as ys', 'ys.id', '=', 'es.year_section_id')
                ->where('es.student_id', $user->id)
                ->pluck('ys.school_year_id')
            : DB::table('year_section_subjects as yss')
                ->join('year_section as ys', 'ys.id', '=', 'yss.year_section_id')
                ->where('yss.faculty_id', $user->id)
                ->pluck('ys.school_year_id')
                ->merge(DB::table('nstp_section_schedules as nss')
                    ->join('nstp_sections as ns', 'ns.id', '=', 'nss.nstp_section_id')
                    ->where('nss.faculty_id', $user->id)
                    ->pluck('ns.school_year_id'));

        $terms = DB::table('school_years as sy')
            ->leftJoin('semesters as sem', 'sem.id', '=', 'sy.semester_id')
            ->whereIn('sy.id', $ids->push($current)->filter()->map(fn ($id) => (int) $id)->unique()->values())
            ->orderByDesc('sy.start_year')
            ->orderByDesc('sy.semester_id')
            ->get(['sy.id', 'sy.start_year', 'sy.end_year', 'sem.semester_name'])
            ->map(fn ($term) => [
                'id' => (int) $term->id,
                'semester' => $term->semester_name,
                'start_year' => (int) $term->start_year,
                'end_year' => (int) $term->end_year,
            ]);

        return [
            'current' => $current ? $terms->firstWhere('id', (int) $current) : null,
            'available' => $terms->values()->all(),
        ];
    }
}
