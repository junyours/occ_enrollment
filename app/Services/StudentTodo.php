<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A student's unfinished classwork across their classes in one school year,
 * for the To-do on the student's Classes page.
 *
 * An assignment is to do while it is published and the student has neither
 * turned it in nor been given a score (a teacher may score work handed in on
 * paper). Dropped classes and assignments whose assessment or grading
 * category was deleted are left out, as on the class's own Classwork list.
 */
class StudentTodo
{
    // Work that can no longer be turned in stays listed this long after its
    // deadline, so the student still sees what they missed.
    public const CLOSED_SHOWN_DAYS = 7;

    /**
     * @return array<int, array<string, mixed>> Missing work first (oldest
     *     deadline first), then upcoming work by deadline, then work with no
     *     deadline, newest first.
     */
    public function forStudent(int $studentId, int $schoolYearId, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->utc();

        $rows = DB::table('student_subjects as ss')
            ->join('enrolled_students as es', 'es.id', '=', 'ss.enrolled_students_id')
            ->join('year_section as ys', 'ys.id', '=', 'es.year_section_id')
            ->join('year_section_subjects as class', 'class.id', '=', 'ss.year_section_subjects_id')
            ->join('subjects as subject', 'subject.id', '=', 'class.subject_id')
            ->join('class_assignments as item', 'item.year_section_subject_id', '=', 'class.id')
            ->join('assessments as a', 'a.id', '=', 'item.assessment_id')
            ->join('grading_categories as gc', 'gc.id', '=', 'a.grading_category_id')
            ->leftJoin('class_submissions as sub', function ($join) {
                $join->on('sub.assignment_id', '=', 'item.id')
                    ->on('sub.student_subject_id', '=', 'ss.id');
            })
            ->leftJoin('assessment_scores as sc', function ($join) {
                $join->on('sc.assessment_id', '=', 'a.id')
                    ->on('sc.student_subject_id', '=', 'ss.id')
                    ->whereNull('sc.deleted_at')
                    ->whereNotNull('sc.score');
            })
            ->where('es.student_id', $studentId)
            ->where('ys.school_year_id', $schoolYearId)
            ->where(fn ($query) => $query->whereNull('ss.dropped')->orWhere('ss.dropped', 0))
            ->where('item.published', true)
            ->whereColumn('gc.year_section_subject_id', 'class.id')
            ->whereNull('a.deleted_at')
            ->whereNull('gc.deleted_at')
            ->whereNull('sub.submitted_at')
            ->whereNull('sc.id')
            ->get([
                'item.id',
                'item.title',
                'item.due_at',
                'item.allow_late',
                'item.created_at',
                'a.name as assessment_name',
                'a.max_score',
                'class.id as class_id',
                'subject.subject_code',
                'subject.descriptive_title',
                'sub.id as submission_id',
            ])
            // A class listed twice for the student would list its work twice.
            ->unique('id');

        $closedSince = $now->subDays(self::CLOSED_SHOWN_DAYS);

        $items = $rows->map(function ($row) use ($now, $closedSince) {
            $due = $row->due_at ? CarbonImmutable::parse($row->due_at, 'UTC') : null;
            $allowLate = (bool) $row->allow_late;
            $status = match (true) {
                $due === null => 'no_due',
                $due->greaterThanOrEqualTo($now) => 'upcoming',
                $allowLate => 'missing',
                default => 'closed',
            };

            if ($status === 'closed' && $due->lessThan($closedSince)) {
                return null;
            }

            return [
                'assignment_id' => (int) $row->id,
                'title' => $row->title ?: $row->assessment_name,
                'max_score' => (int) $row->max_score,
                'due_at' => $due?->toIso8601String(),
                'allow_late' => $allowLate,
                'started' => $row->submission_id !== null,
                'status' => $status,
                'class' => [
                    'id' => (int) $row->class_id,
                    'key' => hash('sha256', (string) $row->class_id),
                    'code' => $row->subject_code,
                    'title' => $row->descriptive_title,
                ],
                'created_at' => $row->created_at,
            ];
        })->filter();

        $rank = ['missing' => 0, 'closed' => 0, 'upcoming' => 1, 'no_due' => 2];

        return $items
            ->sort(function ($a, $b) use ($rank) {
                return [$rank[$a['status']], $a['status'] === 'no_due' ? 0 : $a['due_at'], $b['status'] === 'no_due' ? $b['created_at'] : 0, $a['assignment_id']]
                    <=> [$rank[$b['status']], $b['status'] === 'no_due' ? 0 : $b['due_at'], $a['status'] === 'no_due' ? $a['created_at'] : 0, $b['assignment_id']];
            })
            ->map(function ($item) {
                unset($item['created_at']);

                return $item;
            })
            ->values()
            ->all();
    }
}
