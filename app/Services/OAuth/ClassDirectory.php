<?php

namespace App\Services\OAuth;

use App\Models\User;
use App\Support\PublicClassId;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Classes and class lists for school apps ("Continue with SIS-OCC").
 *
 * A class is identified by its public ID ("cls_…" or "nstp_…"), the same for
 * the teacher and every student, and people by `sub` (users.id), the same as
 * /api/oauth/me. That's all an app needs to put a teacher and their students
 * in the same class. Only the school year marked current is covered, dropped
 * subjects are left out, and nothing about grades, attendance or billing is
 * ever included.
 *
 * An NSTP class is the NSTP schedule a student is assigned to, not the NSTP
 * subject listed in their section, so students and their NSTP instructor see
 * the same "nstp_…" class.
 */
class ClassDirectory
{
    /**
     * The classes this person teaches or takes this semester, or null until
     * the public class IDs exist (the migration hasn't run).
     *
     * @return array<int, array<string, mixed>>|null
     */
    public function classesOf(User $user): ?array
    {
        if (! PublicClassId::ready()) {
            return null;
        }

        $current = $this->currentSchoolYears();
        if ($current === []) {
            return [];
        }

        $taught = $this->regularClasses($current)->where('yss.faculty_id', $user->id)->get()
            ->map(fn ($row) => $this->regularClass($row, 'teacher'))
            ->merge($this->nstpClasses($current)->where('nss.faculty_id', $user->id)->get()
                ->map(fn ($row) => $this->nstpClass($row, 'teacher')));

        $taken = $this->takenClasses($user, $current);

        return $this->finish($taught->merge($taken))->all();
    }

    /**
     * A class this person teaches this semester, with its students, or null
     * when there's no such class or it isn't theirs.
     *
     * @return array{class: array<string, mixed>, students: array<int, array<string, mixed>>}|null
     */
    public function rosterFor(User $teacher, string $publicId, bool $withEmail): ?array
    {
        if (! PublicClassId::ready()) {
            return null;
        }

        $current = $this->currentSchoolYears();
        if ($current === []) {
            return null;
        }

        if (str_starts_with($publicId, PublicClassId::NSTP_PREFIX)) {
            $row = $this->nstpClasses($current)->where('nss.public_id', $publicId)->where('nss.faculty_id', $teacher->id)->first();
            $class = $row ? $this->nstpClass($row, 'teacher') : null;
            $students = $row ? $this->activeStudents()
                ->join('student_subject_nstp_schedule as link', 'link.student_subject_id', '=', 'ss.id')
                ->where('link.nstp_section_schedule_id', $row->id) : null;
        } elseif (str_starts_with($publicId, PublicClassId::CLASS_PREFIX)) {
            $row = $this->regularClasses($current)->where('yss.public_id', $publicId)->where('yss.faculty_id', $teacher->id)->first();
            $class = $row ? $this->regularClass($row, 'teacher') : null;
            $students = $row ? $this->activeStudents()->where('ss.year_section_subjects_id', $row->id) : null;
        } else {
            return null;
        }

        if (! $class) {
            return null;
        }

        $students = $students
            ->leftJoin('user_information as ui', 'ui.user_id', '=', 'u.id')
            ->select('u.id', 'u.user_id_no', 'u.email', 'ui.first_name', 'ui.middle_name', 'ui.last_name', 'ui.email_address')
            ->orderBy('ui.last_name')->orderBy('ui.first_name')->orderBy('u.id')
            ->get()
            ->unique('id')
            ->map(function ($student) use ($withEmail) {
                $person = [
                    'sub' => (string) $student->id,
                    'user_id_no' => $student->user_id_no,
                    'name' => self::fullName($student->first_name, $student->middle_name, $student->last_name) ?? $student->user_id_no,
                    'given_name' => $student->first_name,
                    'middle_name' => $student->middle_name,
                    'family_name' => $student->last_name,
                ];

                if ($withEmail) {
                    $person['email'] = $student->email ?: $student->email_address;
                }

                return $person;
            })
            ->values();

        return [
            'class' => $this->finish(collect([$class]))->first(),
            'students' => $students->all(),
        ];
    }

    /** "First Middle Last", or null without any of them. */
    public static function fullName(?string $first, ?string $middle, ?string $last): ?string
    {
        $name = trim(collect([$first, $middle, $last])->filter()->implode(' '));

        return $name === '' ? null : $name;
    }

    /* ------------------------------------------------------------ queries */

    /** @return int[] */
    private function currentSchoolYears(): array
    {
        return DB::table('school_years')->where('is_current', 1)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Regular classes this semester (NSTP subjects are taught as NSTP classes instead). */
    private function regularClasses(array $schoolYears): Builder
    {
        return DB::table('year_section_subjects as yss')
            ->join('year_section as ys', 'ys.id', '=', 'yss.year_section_id')
            ->join('subjects as s', 's.id', '=', 'yss.subject_id')
            ->leftJoin('course as c', 'c.id', '=', 'ys.course_id')
            ->leftJoin('rooms as r', 'r.id', '=', 'yss.room_id')
            ->whereIn('ys.school_year_id', $schoolYears)
            ->whereRaw("LOWER(COALESCE(s.type, '')) <> 'nstp'")
            ->select(
                'yss.id', 'yss.public_id', 'yss.faculty_id', 'yss.day', 'yss.start_time', 'yss.end_time',
                'r.room_name', 's.subject_code', 's.descriptive_title',
                'c.course_name_abbreviation', 'ys.year_level_id', 'ys.section', 'ys.school_year_id',
            );
    }

    /** NSTP classes (schedules) this semester. */
    private function nstpClasses(array $schoolYears): Builder
    {
        return DB::table('nstp_section_schedules as nss')
            ->join('nstp_sections as ns', 'ns.id', '=', 'nss.nstp_section_id')
            ->join('nstp_components as nc', 'nc.id', '=', 'ns.nstp_component_id')
            ->leftJoin('rooms as r', 'r.id', '=', 'nss.room_id')
            ->whereIn('ns.school_year_id', $schoolYears)
            ->select(
                'nss.id', 'nss.public_id', 'nss.faculty_id', 'nss.day', 'nss.start_time', 'nss.end_time',
                'r.room_name', 'nc.component_name', 'ns.section', 'ns.school_year_id',
            );
    }

    /** Student subjects that count: not dropped, with the student's account. */
    private function activeStudents(): Builder
    {
        return DB::table('student_subjects as ss')
            ->join('enrolled_students as es', 'es.id', '=', 'ss.enrolled_students_id')
            ->join('users as u', 'u.id', '=', 'es.student_id')
            ->where(fn ($query) => $query->whereNull('ss.dropped')->orWhere('ss.dropped', 0));
    }

    /** The classes a student takes this semester. */
    private function takenClasses(User $user, array $schoolYears): Collection
    {
        $subjects = DB::table('student_subjects as ss')
            ->join('enrolled_students as es', 'es.id', '=', 'ss.enrolled_students_id')
            ->join('year_section_subjects as yss', 'yss.id', '=', 'ss.year_section_subjects_id')
            ->join('year_section as ys', 'ys.id', '=', 'yss.year_section_id')
            ->join('subjects as s', 's.id', '=', 'yss.subject_id')
            ->where('es.student_id', $user->id)
            ->whereIn('ys.school_year_id', $schoolYears)
            ->where(fn ($query) => $query->whereNull('ss.dropped')->orWhere('ss.dropped', 0))
            ->select('ss.id as student_subject_id', 'yss.id as class_id', 's.type')
            ->get();

        // A subject linked to an NSTP schedule is that NSTP class. An NSTP subject
        // without one has no class (and no instructor) to share yet.
        $schedules = $subjects->isEmpty() ? collect() : DB::table('student_subject_nstp_schedule')
            ->whereIn('student_subject_id', $subjects->pluck('student_subject_id')->all())
            ->pluck('nstp_section_schedule_id', 'student_subject_id');

        $regular = $subjects->reject(fn ($row) => $schedules->has($row->student_subject_id)
            || strtolower((string) $row->type) === 'nstp');

        $regularClasses = $regular->isEmpty() ? collect() : $this->regularClasses($schoolYears)
            ->whereIn('yss.id', $regular->pluck('class_id')->all())->get()
            ->map(fn ($row) => $this->regularClass($row, 'student'));

        $scheduleIds = $schedules->values()->unique()->all();

        $nstpClasses = $scheduleIds === [] ? collect() : $this->nstpClasses($schoolYears)
            ->whereIn('nss.id', $scheduleIds)->get()
            ->map(fn ($row) => $this->nstpClass($row, 'student'));

        return $regularClasses->merge($nstpClasses);
    }

    /* ------------------------------------------------------------ shaping */

    private function regularClass(object $row, string $role): array
    {
        return [
            '_table' => 'year_section_subjects', '_id' => (int) $row->id, '_public_id' => $row->public_id,
            '_faculty_id' => $row->faculty_id ? (int) $row->faculty_id : null, '_school_year_id' => (int) $row->school_year_id,
            'kind' => 'class',
            'role' => $role,
            'subject_code' => $row->subject_code,
            'title' => $row->descriptive_title,
            'section' => trim(($row->course_name_abbreviation ?? '').'-'.$row->year_level_id.$row->section, '-'),
            'schedule' => [self::meeting($row)],
        ];
    }

    private function nstpClass(object $row, string $role): array
    {
        return [
            '_table' => 'nstp_section_schedules', '_id' => (int) $row->id, '_public_id' => $row->public_id,
            '_faculty_id' => $row->faculty_id ? (int) $row->faculty_id : null, '_school_year_id' => (int) $row->school_year_id,
            'kind' => 'nstp',
            'role' => $role,
            'subject_code' => 'NSTP',
            'title' => 'NSTP – '.$row->component_name,
            'section' => $row->component_name.'-'.$row->section,
            'schedule' => [self::meeting($row)],
        ];
    }

    private static function meeting(object $row): array
    {
        return [
            'day' => $row->day,
            'start_time' => $row->start_time,
            'end_time' => $row->end_time,
            'room' => $row->room_name,
        ];
    }

    /**
     * Fills in what the rows above leave out (public IDs, second meetings,
     * school year, teacher, class size), drops the working fields, and puts
     * the list in a steady order.
     *
     * @param  Collection<int, array<string, mixed>>  $classes
     */
    private function finish(Collection $classes): Collection
    {
        if ($classes->isEmpty()) {
            return $classes;
        }

        // A class someone both teaches and takes would be listed once, as taught.
        $classes = $classes->unique(fn ($class) => $class['_table'].':'.$class['_id'])->values();

        $publicIds = [];
        foreach ($classes->groupBy('_table') as $table => $rows) {
            $missing = $rows->whereNull('_public_id')->pluck('_id')->all();
            $publicIds[$table] = $missing === [] ? [] : PublicClassId::ensure($table, $missing);
        }

        $regularIds = $classes->where('_table', 'year_section_subjects')->pluck('_id')->all();
        $nstpIds = $classes->where('_table', 'nstp_section_schedules')->pluck('_id')->all();

        $secondMeetings = $regularIds === [] ? collect() : DB::table('subject_secondary_schedule as sss')
            ->leftJoin('rooms as r', 'r.id', '=', 'sss.room_id')
            ->whereIn('sss.year_section_subjects_id', $regularIds)
            ->select('sss.year_section_subjects_id', 'sss.day', 'sss.start_time', 'sss.end_time', 'r.room_name')
            ->get()->groupBy('year_section_subjects_id');

        $schoolYears = DB::table('school_years as sy')
            ->leftJoin('semesters as sem', 'sem.id', '=', 'sy.semester_id')
            ->whereIn('sy.id', $classes->pluck('_school_year_id')->unique()->all())
            ->get(['sy.id', 'sy.start_year', 'sy.end_year', 'sem.semester_name'])->keyBy('id');

        $teachers = DB::table('users as u')
            ->leftJoin('user_information as ui', 'ui.user_id', '=', 'u.id')
            ->whereIn('u.id', $classes->pluck('_faculty_id')->filter()->unique()->all())
            ->get(['u.id', 'u.user_id_no', 'ui.first_name', 'ui.middle_name', 'ui.last_name'])->keyBy('id');

        $taughtRegular = $classes->where('_table', 'year_section_subjects')->where('role', 'teacher')->pluck('_id')->all();
        $taughtNstp = $classes->where('_table', 'nstp_section_schedules')->where('role', 'teacher')->pluck('_id')->all();

        $regularCounts = $taughtRegular === [] ? collect() : $this->activeStudents()
            ->whereIn('ss.year_section_subjects_id', $taughtRegular)
            ->groupBy('ss.year_section_subjects_id')
            ->selectRaw('ss.year_section_subjects_id as class_id, COUNT(DISTINCT u.id) as students')
            ->pluck('students', 'class_id');

        $nstpCounts = $taughtNstp === [] ? collect() : $this->activeStudents()
            ->join('student_subject_nstp_schedule as link', 'link.student_subject_id', '=', 'ss.id')
            ->whereIn('link.nstp_section_schedule_id', $taughtNstp)
            ->groupBy('link.nstp_section_schedule_id')
            ->selectRaw('link.nstp_section_schedule_id as class_id, COUNT(DISTINCT u.id) as students')
            ->pluck('students', 'class_id');

        return $classes
            ->map(function (array $class) use ($publicIds, $secondMeetings, $schoolYears, $teachers, $regularCounts, $nstpCounts) {
                $schoolYear = $schoolYears->get($class['_school_year_id']);
                $teacher = $class['_faculty_id'] ? $teachers->get($class['_faculty_id']) : null;

                if ($class['_table'] === 'year_section_subjects') {
                    foreach ($secondMeetings->get($class['_id'], []) as $meeting) {
                        $class['schedule'][] = self::meeting($meeting);
                    }
                }

                $result = [
                    'id' => $class['_public_id'] ?? ($publicIds[$class['_table']][$class['_id']] ?? null),
                    'kind' => $class['kind'],
                    'role' => $class['role'],
                    'subject_code' => $class['subject_code'],
                    'title' => $class['title'],
                    'section' => $class['section'],
                    'school_year' => $schoolYear ? "{$schoolYear->start_year}-{$schoolYear->end_year}" : null,
                    'semester' => $schoolYear?->semester_name,
                    'schedule' => $class['schedule'],
                    'teacher' => $teacher ? [
                        'sub' => (string) $teacher->id,
                        'name' => self::fullName($teacher->first_name, $teacher->middle_name, $teacher->last_name) ?? $teacher->user_id_no,
                    ] : null,
                ];

                if ($class['role'] === 'teacher') {
                    $counts = $class['_table'] === 'year_section_subjects' ? $regularCounts : $nstpCounts;
                    $result['student_count'] = (int) ($counts[$class['_id']] ?? 0);
                }

                return $result;
            })
            ->filter(fn ($class) => $class['id'] !== null)
            ->sortBy([['role', 'desc'], ['kind', 'asc'], ['subject_code', 'asc'], ['section', 'asc']])
            ->values();
    }
}
