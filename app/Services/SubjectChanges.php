<?php

namespace App\Services;

use App\Models\StudentSubjectChange;
use App\Models\User;
use App\Models\UserInformation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The history of an enrolled student's subjects, and what is lost when one is removed.
 *
 * Describe the subjects before they are deleted, and record in the same transaction as the
 * change itself: then there is never a change without its history, or the other way around.
 */
class SubjectChanges
{
    /** What a save takes away or adds, as the history keeps it. */
    public function taken(array $studentSubjectIds): array
    {
        return $this->subjects('student_subjects.id', $studentSubjectIds)
            ->map(fn ($subject) => [
                ...$this->label($subject),
                'midterm' => $subject->midterm_grade,
                'final' => $subject->final_grade,
            ])->all();
    }

    /** The same for classes the student now has, without grades. */
    public function classes(int $enrolledStudentId, array $classIds): array
    {
        return $this->subjects('year_section_subjects.id', $classIds)
            ->where('enrolled_students_id', $enrolledStudentId)
            ->map(fn ($subject) => $this->label($subject))
            ->values()->all();
    }

    /** What removing each of these subjects would delete, or why it can't be removed. */
    public function removals(int $enrolledStudentId, array $studentSubjectIds): array
    {
        $subjects = $this->subjects('student_subjects.id', $studentSubjectIds)->where('enrolled_students_id', $enrolledStudentId);
        $ids = $subjects->pluck('id')->all();
        $exams = $this->count('exam_scores', $ids);
        $assessments = $this->count('assessment_scores', $ids);
        $answers = $this->count('student_answers', $ids);
        $reasons = $this->reasons($ids);

        return $subjects->map(fn ($subject) => [
            'id' => $subject->id,
            ...$this->label($subject),
            'midterm' => $subject->midterm_grade,
            'final' => $subject->final_grade,
            'scores' => ($exams[$subject->id] ?? 0) + ($assessments[$subject->id] ?? 0),
            'evaluated' => isset($answers[$subject->id]),
            'blocked' => $reasons[$subject->id] ?? null,
        ])->values()->all();
    }

    /** Stops the whole change when one of these subjects can't be removed. The database refuses it too, but without a reason. */
    public function guardRemoval(array $studentSubjectIds): void
    {
        if ($reasons = $this->reasons($studentSubjectIds)) {
            $id = array_key_first($reasons);
            $code = $this->subjects('student_subjects.id', [$id])->first()?->subject_code;

            throw ValidationException::withMessages(['subjects' => "{$code} can't be removed. {$reasons[$id]}"]);
        }
    }

    public function record(string $type, int $studentId, int $schoolYearId, array $details): void
    {
        $user = Auth::user();

        // A super admin signed in as someone else: the history names the super admin.
        $impersonatorId = request()->hasSession() ? request()->session()->get('impersonator_id') : null;
        if ($impersonatorId && $impersonator = User::find($impersonatorId)) {
            $details['signed_in_as'] = $this->name($user);
            $user = $impersonator;
        }

        StudentSubjectChange::create([
            'student_id' => $studentId,
            'school_year_id' => $schoolYearId,
            'user_id' => $user->id,
            'user_name' => $this->name($user),
            'user_role' => $user->user_role,
            'type' => $type,
            'details' => $details,
        ]);
    }

    public function history(int $studentId, int $schoolYearId): Collection
    {
        return StudentSubjectChange::where('student_id', $studentId)
            ->where('school_year_id', $schoolYearId)
            ->latest('id')
            ->get(['id', 'user_name', 'user_role', 'type', 'details', 'created_at']);
    }

    /** "BSIT-2A" */
    public function sectionName(int $yearSectionId): string
    {
        $section = DB::table('year_section')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->where('year_section.id', $yearSectionId)
            ->first(['course_name_abbreviation', 'year_level_id', 'section']);

        return $section ? "{$section->course_name_abbreviation}-{$section->year_level_id}{$section->section}" : '';
    }

    private function subjects(string $column, array $ids): Collection
    {
        return DB::table('student_subjects')
            ->join('year_section_subjects', 'year_section_subjects.id', '=', 'student_subjects.year_section_subjects_id')
            ->join('subjects', 'subjects.id', '=', 'year_section_subjects.subject_id')
            ->join('year_section', 'year_section.id', '=', 'year_section_subjects.year_section_id')
            ->join('course', 'course.id', '=', 'year_section.course_id')
            ->whereIn($column, $ids)
            ->orderBy('subjects.subject_code')
            ->get([
                'student_subjects.id', 'enrolled_students_id', 'subject_code', 'descriptive_title', 'midterm_grade', 'final_grade',
                'course_name_abbreviation', 'year_level_id', 'section',
            ]);
    }

    private function label(object $subject): array
    {
        return [
            'code' => $subject->subject_code,
            'title' => $subject->descriptive_title,
            'section' => "{$subject->course_name_abbreviation}-{$subject->year_level_id}{$subject->section}",
        ];
    }

    /** Records the database won't delete with a subject. @return array<int, string> why, by student subject */
    private function reasons(array $ids): array
    {
        $placed = $this->count('student_subject_nstp_schedule', $ids);
        $attendance = $this->count('attendance_records', $ids);
        $work = $this->count('class_submissions', $ids);

        $reasons = [];
        foreach ($ids as $id) {
            $has = array_filter([
                isset($placed[$id]) ? 'an NSTP section' : null,
                isset($attendance[$id]) ? 'attendance records' : null,
                isset($work[$id]) ? 'classwork' : null,
            ]);
            if ($has !== []) {
                $reasons[$id] = 'The student already has '.collect($has)->join(', ', ' and ').' in this class.'
                    .(isset($placed[$id]) ? ' The NSTP director can take them out of the NSTP section first.' : '');
            }
        }

        return $reasons;
    }

    /** @return array<int, int> how many rows, by student subject */
    private function count(string $table, array $ids): array
    {
        return DB::table($table)->whereIn('student_subject_id', $ids)
            ->groupBy('student_subject_id')
            ->selectRaw('student_subject_id, count(*) as total')
            ->pluck('total', 'student_subject_id')->all();
    }

    private function name(User $user): string
    {
        $info = UserInformation::where('user_id', $user->id)->first(['first_name', 'middle_name', 'last_name']);

        return trim(implode(' ', array_filter([
            $info?->first_name,
            $info?->middle_name ? mb_strtoupper(mb_substr($info->middle_name, 0, 1)).'.' : null,
            $info?->last_name,
        ]))) ?: $user->user_id_no;
    }
}
