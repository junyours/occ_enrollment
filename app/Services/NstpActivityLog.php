<?php

namespace App\Services;

use App\Models\NstpSection;
use App\Models\NstpSectionSchedule;
use App\Models\Room;
use App\Models\SchoolYear;
use App\Models\StudentSubject;
use App\Models\StudentSubjectNstpSchedule;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** Writes what is done on the NSTP pages to the activity logs. Never pass it a password. */
class NstpActivityLog
{
    /** $did completes the sentence after the person's name: "added section ROTC-B". */
    public function record(string $action, Model $subject, string $did, array $properties = []): void
    {
        log_activity($action, $subject, $this->person(Auth::user()) . " {$did}.", $properties);
    }

    /** $shown names the results the person was shown, which may be only the first page of them. */
    public function search(string $list, string $term, int $total, array $shown, string $things = 'people'): void
    {
        $found = match ($total) {
            0 => $things === 'people' ? 'no one' : "no {$things}",
            1 => $shown[0] ?? "1 of the {$things}",
            default => "{$total} {$things}",
        };

        $this->record('searches.made', Auth::user(), "searched {$list} for \"" . Str::limit($term, 100) . "\" and found {$found}",
            ['search' => $term, 'total' => $total, 'shown' => $shown]);
    }

    /** "Ana Cruz (2026-1-0001)" */
    public function person(?User $user): string
    {
        if (!$user) {
            return 'an unknown person';
        }

        $identity = $user->activityLogIdentity();

        return $identity['name'] === $identity['user_id_no'] || !$identity['user_id_no']
            ? $identity['name']
            : "{$identity['name']} ({$identity['user_id_no']})";
    }

    /** "ROTC-A" */
    public function section(?NstpSection $section): string
    {
        return $section
            ? strtoupper((string) $section->Component?->component_name) . "-{$section->section}"
            : 'an unknown section';
    }

    /** The label is what the Activity Logs page shows as "School year and semester". */
    public function schoolYear(int|string|null $id): array
    {
        $schoolYear = SchoolYear::with('Semester')->find($id);
        if (!$schoolYear) {
            return ['id' => $id, 'label' => 'an unknown school year'];
        }

        $semester = trim((string) $schoolYear->Semester?->semester_name);

        return [
            'id' => $schoolYear->id,
            'label' => "{$schoolYear->start_year}–{$schoolYear->end_year}" . ($semester !== '' ? " · {$semester} Semester" : ''),
        ];
    }

    /** What a section's log entries have in common. */
    public function sectionProperties(NstpSection $section): array
    {
        return [
            'section_id' => $section->id,
            'section' => $this->section($section),
            'school_year' => $this->schoolYear($section->school_year_id),
        ];
    }

    /** A section's schedule in words, to compare before and after. */
    public function schedule(NstpSectionSchedule $schedule): array
    {
        return [
            'day' => $schedule->day,
            'start_time' => $schedule->start_time,
            'end_time' => $schedule->end_time,
            'room' => $schedule->room_id ? Room::find($schedule->room_id)?->room_name : null,
            'instructor' => $schedule->faculty_id ? $this->person(User::find($schedule->faculty_id)) : null,
        ];
    }

    /** The student and the section of a student's place in an NSTP section. */
    public function placement(?StudentSubjectNstpSchedule $placement): array
    {
        return [
            $this->studentOf(StudentSubject::find($placement?->student_subject_id)),
            NstpSectionSchedule::find($placement?->nstp_section_schedule_id)?->NstpSection,
        ];
    }

    public function studentOf(?StudentSubject $studentSubject): ?User
    {
        return $studentSubject?->EnrolledStudent?->Student;
    }

    /** Only the fields that differ: ['room' => ['from' => 'R101', 'to' => 'R102']] */
    public function changes(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $field => $value) {
            $old = $before[$field] ?? null;
            if ((string) $old !== (string) $value) {
                $changes[$field] = ['from' => $old, 'to' => $value];
            }
        }

        return $changes;
    }

    /** "room from R101 to R102, day from none to Monday" */
    public function describe(array $changes): string
    {
        $text = fn ($value) => (string) $value === '' ? 'none' : $value;

        return collect($changes)
            ->map(fn ($change, $field) => str_replace('_', ' ', $field) . " from {$text($change['from'])} to {$text($change['to'])}")
            ->implode(', ');
    }
}
