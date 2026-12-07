<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\FeedbackGiven;
use Illuminate\Support\Facades\DB;

/**
 * Tells a student their teacher left feedback on their work. Only new or
 * changed feedback is sent; clearing it or saving only a score sends
 * nothing. A student who hasn't read the last notice about the same work
 * gets the new one in its place, so editing feedback a few times doesn't
 * stack up notices.
 */
class FeedbackNotices
{
    public function __construct(private ClassAnnouncements $people) {}

    public static function changed(?string $before, ?string $after): bool
    {
        $after = trim((string) $after);

        return $after !== '' && $after !== trim((string) $before);
    }

    /** Sends the notice; returns whether one was sent. */
    public function send(int $submissionId, int $teacherId): bool
    {
        $row = DB::table('class_submissions as sub')
            ->join('class_assignments as ca', 'ca.id', '=', 'sub.assignment_id')
            ->join('assessments as a', 'a.id', '=', 'ca.assessment_id')
            ->join('student_subjects as ss', 'ss.id', '=', 'sub.student_subject_id')
            ->join('enrolled_students as e', 'e.id', '=', 'ss.enrolled_students_id')
            ->join('year_section_subjects as ys', 'ys.id', '=', 'ca.year_section_subject_id')
            ->join('subjects as s', 's.id', '=', 'ys.subject_id')
            ->where('sub.id', $submissionId)
            ->first([
                'sub.feedback',
                'ca.id as assignment_id',
                'ca.title',
                'a.name as assessment_name',
                'ys.id as class_id',
                's.subject_code',
                's.descriptive_title',
                'e.student_id',
            ]);

        $student = $row ? User::find($row->student_id) : null;

        if (! $student || trim((string) $row->feedback) === '') {
            return false;
        }

        // Replace the last notice about this work if it's still unread.
        DB::table('notifications')
            ->where('notifiable_type', $student->getMorphClass())
            ->where('notifiable_id', $student->id)
            ->where('type', FeedbackGiven::TYPE)
            ->where('subject_type', 'class_submission')
            ->where('subject_id', $submissionId)
            ->whereNull('read_at')
            ->delete();

        $student->notify(new FeedbackGiven(
            $submissionId,
            (int) $row->class_id,
            (int) $row->assignment_id,
            $row->title ?: $row->assessment_name,
            $row->subject_code ?: $row->descriptive_title,
            $this->people->excerpt(e((string) $row->feedback)),
            ['id' => $teacherId, 'name' => $this->people->personName($this->people->person($teacherId))],
        ));

        return true;
    }
}
