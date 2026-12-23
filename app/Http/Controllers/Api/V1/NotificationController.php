<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\ClassAnnouncements;
use App\Services\OAuth\ClassDirectory;
use App\Support\PersonName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The SIS mobile app's Alerts: the same notifications as the website's bell,
 * newest first. Counting them and marking all read use the website's own
 * NotificationController.
 */
class NotificationController extends Controller
{
    private const PER_PAGE = 20;

    /** GET /api/v1/notifications?cursor=…: a page of them; next_cursor gets the older ones. */
    public function index(Request $request, ClassDirectory $directory, ClassAnnouncements $announcements): JsonResponse
    {
        // Posts whose time has come go up first, as on the website; trouble there is only logged.
        rescue(fn () => $announcements->releaseDue());

        $page = $request->user()->notifications()->orderByDesc('id')->cursorPaginate(self::PER_PAGE);
        $items = collect($page->items());
        $classes = $this->classesOf($request, $directory, $items);
        $actors = PersonName::forUsers($items->map(fn ($item) => $item->data['actor']['id'] ?? null)->all());

        return response()->json([
            'items' => $items->map(fn (DatabaseNotification $item) => [
                'id' => $item->id,
                'type' => $item->type,
                'category' => $item->category,
                'title' => $item->data['title'] ?? '',
                'body' => $item->data['body'] ?? '',
                'actor' => $actors[$item->data['actor']['id'] ?? 0] ?? $item->data['actor']['name'] ?? null,
                // Their class's teacher, not a classmate.
                'by_teacher' => isset($item->data['actor']['id'])
                    && ($classes[$item->data['link']['params']['class_id'] ?? 0]['teacher_id'] ?? null) === (int) $item->data['actor']['id'],
                'comment' => self::comment($item),
                'link' => self::link($item->data['link'] ?? null, $classes),
                'read' => $item->read_at !== null,
                'created_at' => $item->created_at?->toIso8601String(),
            ])->all(),
            'next_cursor' => $page->nextCursor()?->encode(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** POST /api/v1/notifications/read {ids}: marks these read; the app shows several on one post as one row. */
    public function read(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['uuid'],
        ]);

        $updated = $request->user()->unreadNotifications()->whereIn('id', $data['ids'])->update(['read_at' => now()]);

        return response()->json(['updated' => $updated]);
    }

    /**
     * For a comment or a reply: its post, so the app can put those on the
     * same post in one row, and the parts AnnouncementCommented and
     * AnnouncementCommentReplied write as "… · IT 201" and "Ana Cruz: …".
     */
    private static function comment(DatabaseNotification $item): ?array
    {
        if (! in_array($item->type, ['announcement.commented', 'announcement.replied'], true)) {
            return null;
        }

        return [
            'post_id' => (int) $item->subject_id,
            'class' => Str::after($item->data['title'] ?? '', ' · '),
            'text' => Str::after($item->data['body'] ?? '', ($item->data['actor']['name'] ?? '').': '),
        ];
    }

    /**
     * The classes these are about, by year_section_subjects id: the teacher,
     * and the app's ID ("cls_…") when the person can open the class in the
     * app (on their list this semester, on the side they signed in as).
     *
     * @return Collection<int, array{id: string|null, teacher_id: int}>
     */
    private function classesOf(Request $request, ClassDirectory $directory, Collection $items): Collection
    {
        $ids = $items->map(fn ($item) => $item->data['link']['params']['class_id'] ?? null)->filter()->unique();
        if ($ids->isEmpty()) {
            return collect();
        }

        $role = $request->attributes->get('app_role') === 'student' ? 'student' : 'teacher';
        $listed = collect($directory->classesOf($request->user()) ?? [])
            ->filter(fn (array $class) => $class['role'] === $role && $class['kind'] === 'class')
            ->pluck('id');

        // Without public IDs (their migration hasn't run) nothing is on the list.
        return DB::table('year_section_subjects')
            ->whereIn('id', $ids)
            ->get($listed->isEmpty() ? ['id', 'faculty_id'] : ['id', 'faculty_id', 'public_id'])
            ->mapWithKeys(fn ($class) => [(int) $class->id => [
                'id' => $listed->contains($class->public_id ?? null) ? $class->public_id : null,
                'teacher_id' => (int) $class->faculty_id,
            ]]);
    }

    /**
     * What it opens: a screen's name with its params, as SisNotification
     * writes them, but with the app's own class ID. Null when it opens
     * nothing, or a class that's no longer on the person's list.
     */
    private static function link(?array $link, Collection $classes): ?array
    {
        if (! isset($link['screen'])) {
            return null;
        }

        $params = $link['params'] ?? [];
        if (isset($params['class_id'])) {
            $params['class_id'] = $classes[(int) $params['class_id']]['id'] ?? null;

            // A class's own screens need the class. The student's grades don't.
            if ($params['class_id'] === null && str_starts_with($link['screen'], 'class.')) {
                return null;
            }
        }

        return ['screen' => $link['screen'], 'params' => (object) $params];
    }
}
