<?php

namespace App\Services;

use App\Models\GradeSubmission;
use App\Models\NstpGradeSubmission;
use App\Models\SchoolYear;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Verified midterm grades are deployed by themselves after the school year's
 * number of working days (Monday to Friday; the SIS knows no holidays). Until
 * then they can be unverified, and the registrar can deploy them earlier or
 * hold them. Final grades always wait for the registrar.
 */
class GradeDeployment
{
    /** Working days when the registrar hasn't set any for the school year. */
    public const DEFAULT_DAYS = 14;

    public const MAX_DAYS = 30;

    /** They go out in the morning, not at the hour they were verified. */
    private const HOUR = 8;

    public function __construct(private GradeReview $review, private GradeReleaseNotices $notices) {}

    /** How many working days verified midterm grades of this school year wait; 0 is right away. */
    public function days(?int $schoolYearId): int
    {
        return (int) (SchoolYear::whereKey($schoolYearId)->value('midterm_deploy_days') ?? self::DEFAULT_DAYS);
    }

    public function daysOfClass(int $classId): int
    {
        return $this->days(DB::table('year_section_subjects as ys')
            ->join('year_section as sec', 'sec.id', '=', 'ys.year_section_id')
            ->where('ys.id', $classId)
            ->value('sec.school_year_id'));
    }

    /** When grades verified now would be deployed; null for right away. */
    public function date(int $days): ?CarbonInterface
    {
        return $days === 0 ? null : now()->addWeekdays($days)->setTime(self::HOUR, 0);
    }

    /** For the page's warning: the days, and the date they come to. */
    public function plan(int $days): array
    {
        return ['days' => $days, 'at' => $this->date($days)?->toIso8601String()];
    }

    /** What else a class needs once a period's grades are out. */
    public function afterDeploy(int $classId, string $period): void
    {
        // Released final grades keep the rating they were released with.
        FinalRating::syncClass($classId);

        // The grades are out either way; a failed notice is only logged.
        rescue(fn () => $this->notices->send($classId, $period));
    }

    public function afterNstpDeploy(int $sectionId, string $period): void
    {
        rescue(fn () => $this->notices->sendNstp($sectionId, $period));
    }

    /** Deploys the midterm grades whose date has come; returns how many classes. */
    public function deployDue(): int
    {
        return $this->deployDueOf(GradeSubmission::class, 'year_section_subjects_id', $this->afterDeploy(...))
            + $this->deployDueOf(NstpGradeSubmission::class, 'nstp_section_id', $this->afterNstpDeploy(...));
    }

    private function deployDueOf(string $model, string $class, callable $after): int
    {
        $due = fn () => $model::where('midterm_status', 'verified')->where('midterm_deploy_at', '<=', now());
        $deployed = 0;

        foreach ($due()->orderBy('midterm_deploy_at')->pluck($class) as $id) {
            // Looked up again with its date: it may just have been unverified or held.
            $refused = $this->review->take('deploy', $due()->where($class, $id), 'midterm', [
                'midterm_deployed_at' => now(), 'midterm_deploy_at' => null,
            ]);

            if ($refused === null) {
                $after((int) $id, 'midterm');
                $deployed++;
            }
        }

        return $deployed;
    }
}
