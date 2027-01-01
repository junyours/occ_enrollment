<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SchoolYear extends Model
{
    use HasFactory;

    // Grading periods whose grade upload opens and closes on dates.
    public const GRADE_PERIODS = ['midterm', 'final'];

    protected $table = 'school_years';
    protected $fillable = [
        'semester_id',
        'start_year',
        'end_year',
        'start_date',
        'end_date',
        'is_current',
        'allow_enrollment',
        'allowed_enrollment_roles',
        'evaluating',
        'midterm_upload_opens_at',
        'midterm_upload_closes_at',
        'final_upload_opens_at',
        'final_upload_closes_at',
        'midterm_deploy_days',
    ];

    protected $hidden = [
        'created_at',
        'updated_at'
    ];

    protected $casts = [
        'midterm_upload_opens_at' => 'datetime',
        'midterm_upload_closes_at' => 'datetime',
        'final_upload_opens_at' => 'datetime',
        'final_upload_closes_at' => 'datetime',
    ];

    public function Semester()
    {
        return $this->belongsTo(Semester::class, 'semester_id');
    }

    public function YearSection()
    {
        return $this->hasMany(YearSection::class, 'school_year_id');
    }

    public function evaluations()
    {
        return $this->hasMany(Evaluation::class);
    }

    /** Where enrollment stands: closed, paused (by the registrar, also before its first day), scheduled or open. */
    public function enrollmentStatus(): string
    {
        // Compare date-only values in the school's timezone, including the ending day.
        $today = Carbon::today(config('app.timezone'))->toDateString();
        $start = substr((string) $this->start_date, 0, 10);
        $end = substr((string) $this->end_date, 0, 10);

        return match (true) {
            ! $start || ! $end || $start > $end || $today > $end => 'closed',
            ! $this->allow_enrollment => 'paused',
            $today < $start => 'scheduled',
            default => 'open',
        };
    }

    /**
     * Where a period's grade upload stands: not_set (no opening time yet),
     * scheduled, open, or closed. Open has no end when no closing time is set.
     * `$until`: for a teacher who was given more time.
     */
    public function gradeUploadStatus(string $period, ?CarbonInterface $now = null, ?CarbonInterface $until = null): string
    {
        $now ??= now();
        $opens = $this->getAttribute("{$period}_upload_opens_at");
        $closes = $this->gradeUploadClosesAt($period, $until);

        return match (true) {
            $opens === null => 'not_set',
            $now->lt($opens) => 'scheduled',
            $closes !== null && $now->gte($closes) => 'closed',
            default => 'open',
        };
    }

    /** When a period's grade upload closes, or later for a teacher who was given more time. */
    public function gradeUploadClosesAt(string $period, ?CarbonInterface $until = null): ?CarbonInterface
    {
        $closes = $this->getAttribute("{$period}_upload_closes_at");

        return $closes !== null && $until?->gt($closes) ? $until : $closes;
    }

    /** Whether grades submitted then came in after that. */
    public function isLateSubmission(string $period, ?string $submittedAt, ?CarbonInterface $until = null): bool
    {
        $closes = $this->gradeUploadClosesAt($period, $until);

        return $submittedAt !== null && $closes !== null && Carbon::parse($submittedAt, config('app.timezone'))->gt($closes);
    }

    /** Each period's status and times (ISO 8601, school time zone). */
    public function gradeUploadWindows(?CarbonInterface $now = null): array
    {
        $windows = [];

        foreach (self::GRADE_PERIODS as $period) {
            $windows[$period] = [
                'status' => $this->gradeUploadStatus($period, $now),
                'opens_at' => $this->getAttribute("{$period}_upload_opens_at")?->toIso8601String(),
                'closes_at' => $this->getAttribute("{$period}_upload_closes_at")?->toIso8601String(),
            ];
        }

        return $windows;
    }
}
