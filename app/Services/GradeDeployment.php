<?php

namespace App\Services;

use App\Models\GradeSubmission;
use App\Models\NstpGradeSubmission;
use App\Models\SchoolYear;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Verified midterm grades are deployed by themselves after the school year's
 * number of working days (Monday to Friday; the SIS knows no holidays). Until
 * then they can be unverified, and the registrar can deploy them earlier or
 * hold them. Final grades always wait for the registrar, who deploys them one
 * by one or many at once.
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

    /**
     * The verified classes and NSTP sections of a school year (or of one
     * teacher), with whether "Deploy all" takes them. `state`:
     * - ready: it does;
     * - dated: midterm grades that go out by themselves on their date, which
     *   the program head was told they can unverify until;
     * - held: the registrar held them or took them back;
     * - missing: a student has no grade.
     */
    public function verified(int $schoolYearId, string $period, ?int $teacherId = null): Collection
    {
        return $this->verifiedClasses($period)->where('sec.school_year_id', $schoolYearId)
            ->when($teacherId, fn ($query) => $query->where('ys.faculty_id', $teacherId))->get()
            ->concat($this->verifiedSections($period)->where('ns.school_year_id', $schoolYearId)
                ->when($teacherId, fn ($query) => $query->where('nss.faculty_id', $teacherId))->get())
            ->map(fn ($row) => $this->withState($row));
    }

    /**
     * Deploys these classes and NSTP sections, except any that isn't ready
     * (any more). Returns how many it deployed.
     */
    public function deployMany(string $period, array $classIds, array $sectionIds): int
    {
        $ready = fn ($query, string $key, array $ids) => $query->whereIn($key, $ids)->get()
            ->map(fn ($row) => $this->withState($row))->where('state', 'ready')->pluck('id');
        $details = ["{$period}_deployed_at" => now()];
        $undated = fn ($query) => $period === 'midterm' ? $query->whereNull('midterm_deploy_at') : $query;
        $deployed = 0;

        foreach ($ready($this->verifiedClasses($period), 'ys.id', $classIds) as $id) {
            // Looked up again: it may just have been unverified or held.
            $class = $undated(GradeSubmission::where('year_section_subjects_id', $id)->where("{$period}_held", false));
            if ($this->review->take('deploy', $class, $period, $details) === null) {
                $this->afterDeploy((int) $id, $period);
                $deployed++;
            }
        }

        foreach ($ready($this->verifiedSections($period), 'ns.id', $sectionIds) as $id) {
            if ($this->review->take('deploy', $undated(NstpGradeSubmission::where('nstp_section_id', $id)), $period, $details) === null) {
                $this->afterNstpDeploy((int) $id, $period);
                $deployed++;
            }
        }

        return $deployed;
    }

    private function verifiedClasses(string $period): Builder
    {
        $taking = fn () => DB::table('student_subjects as ss')->whereColumn('ss.year_section_subjects_id', 'ys.id');

        return $this->withTeacher(DB::table('grade_submissions as gs')
            ->join('year_section_subjects as ys', 'ys.id', '=', 'gs.year_section_subjects_id')
            ->join('year_section as sec', 'sec.id', '=', 'ys.year_section_id')
            ->join('course as c', 'c.id', '=', 'sec.course_id')
            ->join('subjects as sub', 'sub.id', '=', 'ys.subject_id'), 'ys.faculty_id')
            ->where("gs.{$period}_status", 'verified')
            ->orderBy('ys.id')
            ->select('ys.id', 'sub.descriptive_title as title', 'c.course_name_abbreviation as program', 'sec.year_level_id as year_level', 'sec.section', "gs.{$period}_held as held", "gs.{$period}_verified_at as verified_at")
            ->selectRaw("'class' as kind")
            ->selectRaw($period === 'midterm' ? 'gs.midterm_deploy_at as deploy_at' : 'null as deploy_at')
            ->addSelect(['u.id as teacher_id', 'u.user_id_no as teacher_id_no', 'ui.first_name', 'ui.middle_name', 'ui.last_name'])
            ->selectSub($taking()->selectRaw('count(*)'), 'students')
            ->selectSub($this->withoutGrade($taking(), $period), 'missing');
    }

    private function verifiedSections(string $period): Builder
    {
        $taking = fn () => DB::table('student_subjects as ss')->whereIn('ss.id', DB::table('student_subject_nstp_schedule as link')
            ->join('nstp_section_schedules as own', 'own.id', '=', 'link.nstp_section_schedule_id')
            ->whereColumn('own.nstp_section_id', 'ns.id')
            ->select('link.student_subject_id'));

        return $this->withTeacher(DB::table('nstp_grade_submissions as gs')
            ->join('nstp_sections as ns', 'ns.id', '=', 'gs.nstp_section_id')
            ->join('nstp_components as comp', 'comp.id', '=', 'ns.nstp_component_id')
            // Each section has one schedule, with the same id (see GradeUploadGate::nstpSchedule).
            ->leftJoin('nstp_section_schedules as nss', 'nss.id', '=', 'ns.id'), 'nss.faculty_id')
            ->where("gs.{$period}_status", 'verified')
            ->orderBy('ns.id')
            ->select('ns.id', 'comp.component_name as program', 'ns.section', "gs.{$period}_verified_at as verified_at")
            ->selectRaw("'nstp' as kind, 'NSTP' as title, null as year_level, 0 as held")
            ->selectRaw($period === 'midterm' ? 'gs.midterm_deploy_at as deploy_at' : 'null as deploy_at')
            ->addSelect(['u.id as teacher_id', 'u.user_id_no as teacher_id_no', 'ui.first_name', 'ui.middle_name', 'ui.last_name'])
            ->selectSub($taking()->selectRaw('count(*)'), 'students')
            ->selectSub($this->withoutGrade($taking(), $period), 'missing');
    }

    private function withTeacher(Builder $query, string $teacher): Builder
    {
        // The latest profile row per user, so old rows don't repeat a class.
        $profiles = DB::table('user_information')->select('user_id')->selectRaw('MAX(id) AS id')->groupBy('user_id');

        return $query->leftJoin('users as u', 'u.id', '=', $teacher)
            ->leftJoinSub($profiles, 'profile', 'profile.user_id', '=', 'u.id')
            ->leftJoin('user_information as ui', 'ui.id', '=', 'profile.id');
    }

    /** Students who dropped by midterm (0.0) have no final grade to wait for. */
    private function withoutGrade(Builder $taking, string $period): Builder
    {
        return $taking->whereNull("ss.{$period}_grade")
            ->where(fn ($query) => $query->whereNull('ss.dropped')->orWhere('ss.dropped', 0))
            ->when($period === 'final', fn ($query) => $query
                ->where(fn ($query) => $query->whereNull('ss.midterm_grade')->orWhere('ss.midterm_grade', '<>', 0)))
            ->selectRaw('count(*)');
    }

    private function withState(object $row): object
    {
        $row->state = match (true) {
            (bool) $row->held => 'held',
            $row->deploy_at !== null => 'dated',
            $row->missing > 0 => 'missing',
            default => 'ready',
        };

        return $row;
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
