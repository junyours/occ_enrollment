<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\GradesReleased;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Tells a class's students that their midterm or final grades are out.
 * Each student hears once per class and period, so deploying again (say,
 * after an undeploy to fix something) doesn't repeat it. Dropped students
 * aren't told.
 */
class GradeReleaseNotices
{
    /** Sends the notices; returns how many students were told. */
    public function send(int $classId, string $period): int
    {
        $title = DB::table('year_section_subjects as ys')
            ->join('subjects as sub', 'sub.id', '=', 'ys.subject_id')
            ->where('ys.id', $classId)
            ->value('sub.descriptive_title');

        if ($title === null) {
            return 0;
        }

        return $this->tell($classId, $period, $title, DB::table('student_subjects as ss')->where('ss.year_section_subjects_id', $classId));
    }

    /**
     * The same for an NSTP section. Its students come from many classes (each
     * takes NSTP with their own section), so the notice is about their own.
     */
    public function sendNstp(int $sectionId, string $period): int
    {
        $inSection = fn() => DB::table('student_subjects as ss')
            ->whereIn('ss.id', DB::table('student_subject_nstp_schedule as link')
                ->join('nstp_section_schedules as nss', 'nss.id', '=', 'link.nstp_section_schedule_id')
                ->where('nss.nstp_section_id', $sectionId)
                ->select('link.student_subject_id'));

        $titles = DB::table('year_section_subjects as ys')
            ->join('subjects as sub', 'sub.id', '=', 'ys.subject_id')
            ->whereIn('ys.id', $inSection()->select('ss.year_section_subjects_id'))
            ->pluck('sub.descriptive_title', 'ys.id');

        return $titles->map(fn($title, $classId) => $this->tell($classId, $period, $title, $inSection()->where('ss.year_section_subjects_id', $classId)))->sum();
    }

    /** Tells the students who take these `student_subjects` ("ss"), unless they were told before. */
    private function tell(int $classId, string $period, string $title, Builder $taken): int
    {
        $alreadyTold = DB::table('notifications')
            ->where('type', GradesReleased::TYPE)
            ->where('subject_type', 'year_section_subject')
            ->where('subject_id', $classId)
            ->where('data->link->params->period', $period)
            ->pluck('notifiable_id');

        $students = User::query()
            ->whereIn('id', $taken
                ->join('enrolled_students as e', 'e.id', '=', 'ss.enrolled_students_id')
                ->where(fn($query) => $query->whereNull('ss.dropped')->orWhere('ss.dropped', 0))
                ->select('e.student_id'))
            ->whereNotIn('id', $alreadyTold)
            ->get();

        // Saved together: one at a time is slow when many classes go out at once.
        DB::transaction(fn () => Notification::send($students, new GradesReleased($classId, $period, $title)));

        return $students->count();
    }
}
