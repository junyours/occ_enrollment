<?php

namespace App\Http\Controllers;

use App\Models\SchoolYear;
use App\Services\GradeDeployment;
use App\Services\GradeUploadExtensions;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * When teachers can upload midterm and final grades, per school year. The
 * registrar sets the opening and closing times on the Grade Submission page
 * or in the semester's settings on the School Year page;
 * "Open now" and "Close now" just fill them in. Times are school time.
 */
class GradeUploadController extends Controller
{
    public function show(int $schoolYearId)
    {
        return response()->json($this->present(SchoolYear::findOrFail($schoolYearId)));
    }

    public function update(Request $request, int $schoolYearId)
    {
        $data = $request->validate([
            'period' => ['required', 'in:midterm,final'],
            'action' => ['nullable', 'in:open_now,close_now'],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['nullable', 'date'],
        ]);

        $period = $data['period'];
        $label = ucfirst($period);

        $schoolYear = DB::transaction(function () use ($data, $period, $label, $schoolYearId) {
            $schoolYear = SchoolYear::whereKey($schoolYearId)->lockForUpdate()->firstOrFail();
            $now = now();
            $opens = "{$period}_upload_opens_at";
            $closes = "{$period}_upload_closes_at";

            if (($data['action'] ?? null) === 'open_now') {
                // Opens now; a closing time already past is cleared, so it
                // stays open until it's closed again.
                $schoolYear->{$opens} = $now;
                if ($schoolYear->{$closes} !== null && $schoolYear->{$closes}->lte($now)) {
                    $schoolYear->{$closes} = null;
                }
            } elseif (($data['action'] ?? null) === 'close_now') {
                if ($schoolYear->gradeUploadStatus($period, $now) !== 'open') {
                    throw ValidationException::withMessages(['action' => "{$label} grade upload isn’t open."]);
                }
                $schoolYear->{$closes} = $now;
            } else {
                $opensAt = $this->time($data['opens_at'] ?? null);
                $closesAt = $this->time($data['closes_at'] ?? null);

                if ($closesAt && ! $opensAt) {
                    throw ValidationException::withMessages(['opens_at' => 'Set when grade upload opens first.']);
                }
                if ($opensAt && $closesAt && $closesAt->lte($opensAt)) {
                    throw ValidationException::withMessages(['closes_at' => 'The closing time must be after the opening time.']);
                }

                $schoolYear->{$opens} = $opensAt;
                $schoolYear->{$closes} = $closesAt;
            }

            $schoolYear->save();

            return $schoolYear;
        });

        return response()->json($this->present($schoolYear));
    }

    /** How many working days verified midterm grades wait before they deploy; null for the default. */
    public function updateMidtermDeploy(Request $request, int $schoolYearId)
    {
        $data = $request->validate(
            ['days' => ['present', 'nullable', 'integer', 'between:0,'.GradeDeployment::MAX_DAYS]],
            ['days' => 'Enter a whole number from 0 to '.GradeDeployment::MAX_DAYS.'.'],
        );

        $schoolYear = SchoolYear::findOrFail($schoolYearId);
        $schoolYear->update(['midterm_deploy_days' => $data['days']]);

        return response()->json($this->present($schoolYear));
    }

    /** Who still has grades of a period to submit, to choose who gets more time. */
    public function waiting(SchoolYear $schoolYear, string $period, GradeUploadExtensions $extensions)
    {
        return response()->json($extensions->waiting($schoolYear->id, $period));
    }

    /** Lets some teachers enter and submit grades after upload has closed, until the end of a day. */
    public function giveMoreTime(Request $request, SchoolYear $schoolYear, string $period, GradeUploadExtensions $extensions)
    {
        $data = $request->validate([
            'teachers' => ['required', 'array', 'max:500'],
            'teachers.*' => ['required', 'integer', 'distinct'],
            'until' => ['required', 'date_format:Y-m-d'],
        ], ['teachers.required' => 'Choose at least one instructor.', 'until.required' => 'Choose until when.']);

        $extensions->give($schoolYear, $period, array_map(intval(...), $data['teachers']), $this->time($data['until']), $request->user()->id);

        return response()->json($this->present($schoolYear));
    }

    /** Closes upload now for a teacher who was given more time. */
    public function endMoreTime(SchoolYear $schoolYear, string $period, int $teacherId, GradeUploadExtensions $extensions)
    {
        $extensions->end($schoolYear, $period, $teacherId);

        return response()->json($this->present($schoolYear));
    }

    // A time from the page's date-and-time field, read as school time.
    private function time(?string $value): ?Carbon
    {
        return $value === null || $value === '' ? null : Carbon::parse($value, config('app.timezone'));
    }

    private function present(SchoolYear $schoolYear): array
    {
        return [
            'school_year_id' => (int) $schoolYear->id,
            'time_zone' => config('app.timezone'),
            'periods' => $schoolYear->gradeUploadWindows(),
            'more_time' => app(GradeUploadExtensions::class)->current($schoolYear),
            'midterm_deploy' => [
                'days' => (int) ($schoolYear->midterm_deploy_days ?? GradeDeployment::DEFAULT_DAYS),
                'is_default' => $schoolYear->midterm_deploy_days === null,
                'default' => GradeDeployment::DEFAULT_DAYS,
                'max' => GradeDeployment::MAX_DAYS,
            ],
        ];
    }
}
