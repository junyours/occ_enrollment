<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\ClassAnnouncements;
use App\Services\OAuth\ClassDirectory;
use App\Support\ClassSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The SIS mobile app's class list (its Classes tab): GET /api/v1/classes.
 *
 * A student gets the classes they take this semester, a teacher the classes
 * they teach. The list comes from ClassDirectory, so a class has the same ID
 * here ("cls_…", or "nstp_…" for an NSTP class) as in "Continue with SIS-OCC".
 * Dropped subjects are left out, and so is an NSTP subject that has no NSTP
 * schedule yet.
 */
class ClassController extends Controller
{
    // ClassSchedule numbers weekdays from Sunday.
    private const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    public function index(Request $request, ClassDirectory $directory, ClassAnnouncements $announcements): JsonResponse
    {
        $user = $request->user();
        $isStudent = $request->attributes->get('app_role') === 'student';

        $classes = $directory->classesOf($user);

        // The class IDs don't exist until their migration has run.
        if ($classes === null) {
            return response()->json([
                'message' => "Classes aren't available in the app yet. Please try again later.",
                'code' => 'CLASSES_UNAVAILABLE',
            ], 503);
        }

        // Someone who both teaches and takes classes gets the side they signed in as.
        $classes = collect($classes)->where('role', $isStudent ? 'student' : 'teacher')->values();

        $newAnnouncements = $isStudent ? $this->newAnnouncements((int) $user->id, $classes, $announcements) : [];

        return response()->json([
            'term' => $this->currentTerm(),
            'section' => $isStudent ? $this->sectionOf((int) $user->id) : null,
            'classes' => $classes->map(fn (array $class) => [
                'id' => $class['id'],
                'kind' => $class['kind'],
                'subject_code' => $class['subject_code'],
                // NSTP components are stored in lowercase ("cwts"); the website shows them in capitals.
                'title' => $class['kind'] === 'nstp' ? mb_strtoupper($class['title']) : $class['title'],
                'section' => $class['kind'] === 'nstp' ? mb_strtoupper($class['section']) : $class['section'],
                'teacher' => $class['teacher']['name'] ?? null,
                'meetings' => array_map(fn (array $meeting) => self::meeting($meeting), $class['schedule']),
                // Teachers only.
                'student_count' => $isStudent ? null : ($class['student_count'] ?? 0),
                // Students only; NSTP classes have no announcements.
                'new_announcements' => $isStudent ? ($newAnnouncements[$class['id']] ?? 0) : null,
            ])->all(),
        ]);
    }

    /** The semester marked current, or null when none is. */
    private function currentTerm(): ?array
    {
        $term = DB::table('school_years as sy')
            ->leftJoin('semesters as sem', 'sem.id', '=', 'sy.semester_id')
            ->where('sy.is_current', 1)
            ->orderByDesc('sy.id')
            ->first(['sy.start_year', 'sy.end_year', 'sem.semester_name']);

        return $term ? [
            'semester' => $term->semester_name,
            'start_year' => (int) $term->start_year,
            'end_year' => (int) $term->end_year,
        ] : null;
    }

    /** The student's own section this semester ("BSIT-3A"), or null when they aren't enrolled. */
    private function sectionOf(int $studentId): ?string
    {
        $section = DB::table('enrolled_students as es')
            ->join('year_section as ys', 'ys.id', '=', 'es.year_section_id')
            ->join('school_years as sy', 'sy.id', '=', 'ys.school_year_id')
            ->leftJoin('course as c', 'c.id', '=', 'ys.course_id')
            ->where('es.student_id', $studentId)
            ->where('sy.is_current', 1)
            ->orderByDesc('es.id')
            ->first(['c.course_name_abbreviation', 'ys.year_level_id', 'ys.section']);

        // Written like ClassDirectory's class sections.
        return $section
            ? trim(($section->course_name_abbreviation ?? '').'-'.$section->year_level_id.$section->section, '-')
            : null;
    }

    /**
     * Announcements the student hasn't seen, as [class ID => count]. Like the
     * website's class list, posts whose time has come go up first. A failure
     * here only hides the counts, never the list.
     */
    private function newAnnouncements(int $studentId, Collection $classes, ClassAnnouncements $announcements): array
    {
        $publicIds = $classes->where('kind', 'class')->pluck('id')->all();
        if ($publicIds === []) {
            return [];
        }

        try {
            $ids = DB::table('year_section_subjects')->whereIn('public_id', $publicIds)->pluck('id', 'public_id')
                ->map(fn ($id) => (int) $id);

            $announcements->releaseDue();
            $unread = $announcements->unreadByClass($studentId, $ids->values()->all());

            return $ids->map(fn (int $id) => $unread[$id] ?? 0)->all();
        } catch (Throwable $error) {
            report($error);

            return [];
        }
    }

    /**
     * One meeting of a class, read like the dashboards read schedules: a day
     * written "Monday", "Mon,Wed" or "Tuesday-Thursday" becomes its weekdays
     * (Monday first), a time "HH:MM". TBA comes out as no days or a null time.
     */
    private static function meeting(array $meeting): array
    {
        $days = ClassSchedule::days($meeting['day']);
        usort($days, fn (int $a, int $b) => ($a + 6) % 7 <=> ($b + 6) % 7);
        $room = trim((string) $meeting['room']);

        return [
            'days' => array_map(fn (int $day) => self::DAYS[$day], $days),
            'start_time' => ClassSchedule::clock($meeting['start_time']),
            'end_time' => ClassSchedule::clock($meeting['end_time']),
            'room' => $room === '' ? null : $room,
        ];
    }
}
