<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\InstructorDashboardController;
use App\Services\ClassAnnouncements;
use App\Services\InstructorDashboard;
use App\Services\OAuth\ClassDirectory;
use App\Support\PersonName;
use App\Support\PublicClassId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * The SIS mobile app's Dashboard for teachers: the website's own
 * (App\Services\InstructorDashboard), with classes under the app's IDs and
 * names, and people's names put together. The app has the week's schedule
 * from /classes already, so of today's meetings it gets only where their
 * attendance stands.
 *
 * `web` is the page on the website for something the app can't do yet
 * (grades, grading). `meeting_id` is the attendance meeting to open in the
 * app; null when that day's isn't there yet.
 */
class DashboardController extends Controller
{
    /** GET /api/v1/dashboard */
    public function show(Request $request, InstructorDashboard $dashboard, ClassDirectory $directory): JsonResponse
    {
        self::teachersOnly($request);

        $data = $dashboard->build((int) $request->user()->id);
        // Nobody to mark in a class without students.
        $students = array_column($data['classes'], 'students', 'key');
        $data['today'] = array_map(fn (array $meeting) => ($students[$meeting['class']['key']] ?? 0) > 0
            ? $meeting
            : [...$meeting, 'attendance' => null], $data['today']);
        $refs = $this->refs($request, $directory, $data['classes']);
        $ref = fn (array $class) => $refs[$class['key']];

        return response()->json([
            'drop_after' => $data['drop_after'],
            'today' => array_map(fn (array $meeting) => [
                'class' => $ref($meeting['class']),
                'start_time' => $meeting['start'],
                // Null for an NSTP class too: the SIS keeps no attendance for those.
                'attendance' => $meeting['attendance'] ? [
                    'status' => $meeting['attendance']['status'],
                    'meeting_id' => $meeting['attendance']['session_id'] ?? null,
                    'unmarked' => $meeting['attendance']['unmarked'] ?? 0,
                    'present' => $meeting['attendance']['present'] ?? 0,
                    'absent' => $meeting['attendance']['absent'] ?? 0,
                ] : null,
                'web' => self::web($meeting['class'], 'attendance'),
            ], $data['today']),
            'todo' => $this->todo($data, $ref),
            'watch' => array_map(fn (array $student) => [
                'student_subject_id' => $student['student_subject_id'],
                'name' => PersonName::display($student['first_name'], $student['middle_name'], $student['last_name']) ?? $student['id_no'],
                'class' => $ref($student['class']),
                'dates' => $student['dates'],
                'reached_limit' => $student['reached_limit'],
                'email' => $student['email'],
                'phone' => $student['phone'],
                'notified_at' => $student['notified_at'],
                'notice' => $student['notice'],
                'web' => self::web($student['class'], 'attendance'),
            ], $data['watch']),
            // Soonest next meeting first.
            'classes' => array_map(fn (array $class) => [
                ...$ref($class),
                'students' => $class['students'],
                'attendance_rate' => $class['attendance_rate'],
                'to_grade' => $class['to_grade'],
                'at_risk' => $class['at_risk'],
            ], $data['classes']),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** POST /api/v1/dashboard/students/{studentSubjectId}/absence-notice: the website's own, once per absence. */
    public function notifyAbsences(Request $request, InstructorDashboard $dashboard, ClassAnnouncements $people, int $studentSubjectId): JsonResponse
    {
        self::teachersOnly($request);

        return app(InstructorDashboardController::class)->notifyAbsences($request, $dashboard, $people, $studentSubjectId);
    }

    /**
     * What's waiting on the teacher, most pressing first: grades sent back,
     * overdue and due, work to grade, then attendance left unfinished. Today's
     * classes that ended without complete attendance lead those; the website
     * marks them in its list of today's classes instead.
     */
    private function todo(array $data, callable $ref): array
    {
        $today = collect($data['today'])
            ->filter(fn (array $meeting) => $meeting['state'] === 'done'
                && in_array($meeting['attendance']['status'] ?? null, ['not_taken', 'unmarked'], true))
            ->map(fn (array $meeting) => [
                'type' => 'attendance',
                'class' => $meeting['class'],
                'session_id' => $meeting['attendance']['session_id'] ?? null,
                'date' => substr($data['now'], 0, 10),
                'number' => 1,
                // Null when nobody was marked at all.
                'count' => $meeting['attendance']['status'] === 'unmarked' ? $meeting['attendance']['unmarked'] : null,
            ]);
        [$attendance, $rest] = collect($data['todo'])->partition(fn (array $item) => $item['type'] === 'attendance');

        return $rest->concat($today)->concat($attendance)->map(function (array $item) use ($ref) {
            $tab = $item['type'] === 'attendance' ? 'attendance' : 'grades';

            return match ($item['type']) {
                'attendance' => [
                    ...Arr::except($item, 'session_id'),
                    'meeting_id' => $item['session_id'],
                    'class' => $ref($item['class']),
                    'web' => self::web($item['class'], $tab),
                ],
                'grades_late', 'grades_due' => [
                    ...$item,
                    'classes' => array_map(fn (array $class) => [...$ref($class), 'web' => self::web($class, $tab)], $item['classes']),
                ],
                'to_grade' => [
                    ...$item,
                    'class' => $ref($item['class']),
                    'web' => "/classes/classroom/{$item['class']['hash']}/assignments/{$item['assignment_id']}",
                ],
                default => [...$item, 'class' => $ref($item['class']), 'web' => self::web($item['class'], $tab)],
            };
        })->values()->all();
    }

    /**
     * Each class as the Classes tab shows it, by the dashboard's key. The id
     * is null for one that isn't on the tab, so the app doesn't open it.
     *
     * @return array<string, array{id: ?string, subject_code: ?string, title: string, section: string}>
     */
    private function refs(Request $request, ClassDirectory $directory, array $classes): array
    {
        $listed = collect($directory->classesOf($request->user()) ?? [])->where('role', 'teacher')->keyBy('id');
        $ids = fn (string $kind) => array_column(array_filter($classes, fn (array $class) => $class['kind'] === $kind), 'id');
        $publicIds = [
            'regular' => PublicClassId::ensure('year_section_subjects', $ids('regular')),
            'nstp' => PublicClassId::ensure('nstp_section_schedules', $ids('nstp')),
        ];

        return collect($classes)->mapWithKeys(function (array $class) use ($listed, $publicIds) {
            $item = $listed->get($publicIds[$class['kind']][$class['id']] ?? '');
            // NSTP components are stored in lowercase ("cwts") and shown in capitals, as on the Classes tab.
            $name = fn (string $text) => $class['kind'] === 'nstp' ? mb_strtoupper($text) : $text;

            return [$class['key'] => [
                'id' => $item['id'] ?? null,
                'subject_code' => $item['subject_code'] ?? $class['code'],
                'title' => $name($item['title'] ?? $class['title']),
                'section' => $name($item['section'] ?? $class['section']),
            ]];
        })->all();
    }

    /** A class's page on the website, open on a tab. An NSTP class has only Students and Grades there. */
    private static function web(array $class, string $tab): string
    {
        if ($class['kind'] === 'nstp') {
            return "/classes/nstp-classroom/{$class['hash']}".($tab === 'grades' ? '?tab=grades' : '');
        }

        return "/classes/classroom/{$class['hash']}?tab={$tab}";
    }

    private static function teachersOnly(Request $request): void
    {
        abort_unless($request->attributes->get('app_role') === 'instructor', 403, 'Only teachers have a dashboard.');
    }
}
