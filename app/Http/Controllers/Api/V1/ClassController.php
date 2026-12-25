<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\FindsAppClass;
use App\Http\Controllers\ClassworkController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\StudentAttendanceController;
use App\Models\User;
use App\Services\ClassAnnouncements;
use Carbon\CarbonImmutable;
use App\Services\OAuth\ClassDirectory;
use App\Support\ClassSchedule;
use App\Support\ClassworkHtml;
use App\Support\PersonName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The SIS mobile app's classes: the Classes tab (GET /api/v1/classes) and
 * each class's page (/api/v1/classes/{classId}/…).
 *
 * A student gets the classes they take this semester, a teacher the classes
 * they teach. The list comes from ClassDirectory, so a class has the same ID
 * here ("cls_…", or "nstp_…" for an NSTP class) as in "Continue with SIS-OCC".
 * Dropped subjects are left out, and so is an NSTP subject that has no NSTP
 * schedule yet. A class page answers only for a class on the person's list,
 * and reuses the website's own code for what it shows. A teacher's own posts
 * are written, edited and deleted in PostController.
 */
class ClassController extends Controller
{
    use FindsAppClass;

    // How many posts the student's Home shows.
    private const LATEST_POSTS = 3;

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
        $teachers = self::teacherNames($classes);

        return response()->json([
            'term' => $this->currentTerm(),
            'section' => $isStudent ? $this->sectionOf((int) $user->id) : null,
            'classes' => $classes->map(fn (array $class) => self::item($class, $isStudent, $newAnnouncements, $teachers))->all(),
        ]);
    }

    /**
     * GET /api/v1/classes/{classId}: one class from the list, for the top of
     * its page. A class that isn't the person's this semester is a 404.
     */
    public function show(Request $request, ClassDirectory $directory, ClassAnnouncements $announcements, string $classId): JsonResponse
    {
        [$class] = $this->find($request, $directory, $classId);
        $isStudent = $class['role'] === 'student';
        $newAnnouncements = $isStudent
            ? $this->newAnnouncements((int) $request->user()->id, collect([$class]), $announcements)
            : [];

        return response()->json(['class' => self::item($class, $isStudent, $newAnnouncements, self::teacherNames(collect([$class])))]);
    }

    /**
     * GET /api/v1/classes/{classId}/posts: the class's announcements, newest
     * first (pinned ones and, for the teacher, unposted ones at the top), 20
     * at a time; pass next_cursor back as ?before= for more. The website's
     * own list (ClassworkController::announcements), with the rich text as
     * plain text and names put together.
     */
    public function posts(Request $request, ClassDirectory $directory, ClassAnnouncements $announcements, string $classId): JsonResponse
    {
        $id = $this->regularClassId($request, $directory, $classId);
        $data = app(ClassworkController::class)->announcements($request, $announcements, $id)->getData(true);

        return response()->json([
            'items' => array_map(fn (array $post) => self::post($post), $data['items']),
            'next_cursor' => $data['next_cursor'],
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * GET /api/v1/classes/{classId}/posts/{postId}: one announcement with its
     * comments (oldest first, replies under them; the website's own list),
     * and for the teacher, who has seen it and who hasn't (by last name).
     */
    public function showPost(Request $request, ClassDirectory $directory, ClassAnnouncements $announcements, string $classId, int $postId): JsonResponse
    {
        $id = $this->regularClassId($request, $directory, $classId);
        $teacher = $request->attributes->get('app_role') === 'instructor';
        $userId = (int) $request->user()->id;

        $row = DB::table('class_announcements')->where('year_section_subject_id', $id)->where('id', $postId)->first();
        // Students see posted ones only; drafts and scheduled posts are the teacher's.
        abort_unless($row && ($row->published || $teacher), 404, 'This post is no longer here.');

        $comments = $row->published
            ? app(ClassworkController::class)->announcementComments($request, $id, $postId)->getData(true)
            : ['items' => [], 'can_comment' => false];

        $author = $row->author_id ? DB::table('user_information')->where('user_id', $row->author_id)->first() : null;
        $iso = fn (?string $value, string $zone = 'UTC') => $value ? CarbonImmutable::parse($value, $zone)->toIso8601String() : null;

        // In the website list's own shape, so it comes out like the posts list.
        $post = self::post([
            'id' => (int) $row->id,
            'body' => $row->body,
            'author' => $author ? ['first_name' => $author->first_name, 'middle_name' => $author->middle_name, 'last_name' => $author->last_name] : null,
            'published' => (bool) $row->published,
            'posted_at' => $iso($row->posted_at),
            'scheduled_at' => $iso($row->scheduled_at),
            'edited_at' => $iso($row->edited_at),
            'pinned' => $row->pinned_at !== null,
            'comments_enabled' => (bool) $row->comments_enabled,
            'comments_count' => DB::table('class_announcement_comments')->where('announcement_id', $postId)->count(),
            'files' => DB::table('classwork_files')->where('announcement_id', $postId)->orderBy('id')
                ->get(['id', 'name', 'size'])
                ->map(fn ($file) => ['id' => (int) $file->id, 'name' => $file->name, 'size' => (int) $file->size])
                ->all(),
            'seen' => $teacher && $row->published ? ($announcements->seenCounts([$postId])[$postId] ?? ['seen' => 0, 'total' => 0]) : null,
            'unread' => ! $teacher && in_array($postId, $announcements->unreadPostIds($userId, $id), true),
        ]);

        return response()->json([
            'post' => $post,
            'comments' => array_map(fn (array $comment) => self::comment($comment), $comments['items']),
            'can_comment' => (bool) $comments['can_comment'],
            'seen_by' => $teacher && $row->published ? $this->seenBy($postId) : null,
            // Alerts about this post, its comments or replies are unread: the app marks them read.
            'unread_alerts' => $announcements->hasUnreadAbout($userId, $postId),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * POST /api/v1/classes/{classId}/posts/{postId}/comments: a comment, or
     * with parent_id a reply (with mention, it starts "@Name" of who it
     * answers). The website's own rules: students only while comments are
     * on, replies two levels deep, and the people concerned are notified.
     */
    public function storeComment(Request $request, ClassDirectory $directory, ClassAnnouncements $announcements, string $classId, int $postId): JsonResponse
    {
        $id = $this->regularClassId($request, $directory, $classId);

        return app(ClassworkController::class)->storeAnnouncementComment($request, $announcements, $id, $postId);
    }

    /**
     * DELETE /api/v1/classes/{classId}/posts/{postId}/comments/{commentId}:
     * one's own comment, or for the teacher any; its replies go with it.
     */
    public function destroyComment(Request $request, ClassDirectory $directory, string $classId, int $postId, int $commentId): JsonResponse
    {
        $id = $this->regularClassId($request, $directory, $classId);

        return app(ClassworkController::class)->destroyAnnouncementComment($request, $id, $postId, $commentId);
    }

    /** One post from the website's list, for the app. */
    private static function post(array $post): array
    {
        return [
            'id' => $post['id'],
            'text' => self::plainText($post['body']),
            // The same with its bold text, lists and links: only the tags ClassworkHtml::clean allows.
            'html' => $post['body'],
            'author' => $post['author']
                ? PersonName::display($post['author']['first_name'], $post['author']['middle_name'], $post['author']['last_name'])
                : null,
            'posted_at' => $post['posted_at'],
            // Teachers: a draft or a scheduled post isn't out yet.
            'published' => $post['published'],
            'scheduled_at' => $post['scheduled_at'],
            'edited' => $post['edited_at'] !== null,
            'pinned' => $post['pinned'],
            // Off: only the teacher can comment.
            'comments_enabled' => $post['comments_enabled'],
            'comments_count' => $post['comments_count'],
            'files' => array_map(fn (array $file) => [
                'id' => $file['id'],
                'name' => $file['name'],
                'size' => $file['size'],
            ], $post['files']),
            // Teachers: how many of the students told about it have seen it.
            'seen' => $post['seen'],
            // Students: not seen yet.
            'new' => $post['unread'],
        ];
    }

    /** One comment from the website's list, with its replies, for the app. */
    private static function comment(array $comment): array
    {
        $name = fn (?array $person) => $person
            ? PersonName::display($person['first_name'], $person['middle_name'], $person['last_name'])
            : null;

        return [
            'id' => $comment['id'],
            'text' => (string) $comment['body'],
            'author' => $name($comment['author']),
            'by_teacher' => $comment['is_teacher'],
            'mine' => $comment['mine'],
            // One's own; the teacher, any.
            'can_delete' => $comment['can_delete'],
            'created_at' => $comment['created_at'],
            // A reply answering someone: "@Name".
            'reply_to' => $name($comment['reply_to']),
            'replies' => array_map(fn (array $reply) => self::comment($reply), $comment['replies']),
        ];
    }

    /**
     * The students told about a post, those who've seen it and those who
     * haven't, by last name. Like ClassAnnouncements::seenBy, with the name
     * in parts so the app can show "Last, First M.".
     */
    private function seenBy(int $postId): array
    {
        $rows = DB::table('notifications as n')
            ->leftJoin('user_information as info', 'info.user_id', '=', 'n.notifiable_id')
            ->where('n.subject_type', ClassAnnouncements::SUBJECT)
            ->where('n.subject_id', $postId)
            ->where('n.type', 'announcement.posted')
            ->where('n.notifiable_type', (new User)->getMorphClass())
            ->orderBy('info.last_name')
            ->orderBy('info.first_name')
            ->get(['n.read_at', 'info.first_name', 'info.middle_name', 'info.last_name']);

        // Capitalized (the app shows them "Cruz, Ana E.").
        $person = fn ($row) => [
            'first_name' => PersonName::part($row->first_name),
            'middle_name' => PersonName::part($row->middle_name),
            'last_name' => PersonName::part($row->last_name),
        ];

        return [
            'seen' => $rows->whereNotNull('read_at')->map($person)->values()->all(),
            'not_seen' => $rows->whereNull('read_at')->map($person)->values()->all(),
        ];
    }

    /**
     * GET /api/v1/posts/latest: the newest posts across the student's classes
     * this semester, for Home: the start of each one's text, who posted it,
     * and its class.
     */
    public function latestPosts(Request $request, ClassDirectory $directory, ClassAnnouncements $announcements): JsonResponse
    {
        abort_unless($request->attributes->get('app_role') === 'student', 404, 'The latest posts are for students.');
        $userId = (int) $request->user()->id;

        $classes = collect($directory->classesOf($request->user()) ?? [])
            ->filter(fn (array $class) => $class['role'] === 'student' && $class['kind'] === 'class')
            ->keyBy('id');
        $ids = DB::table('year_section_subjects')->whereIn('public_id', $classes->keys())->pluck('public_id', 'id');

        // Posts whose time has come go up first, as on the website; trouble there is only logged.
        rescue(fn () => $announcements->releaseDue());

        $posts = DB::table('class_announcements')
            ->whereIn('year_section_subject_id', $ids->keys())
            ->where('published', true)
            ->orderByDesc('posted_at')
            ->orderByDesc('id')
            ->limit(self::LATEST_POSTS)
            ->get(['id', 'year_section_subject_id', 'author_id', 'body', 'posted_at']);

        $authors = PersonName::forUsers($posts->pluck('author_id')->all());
        $files = DB::table('classwork_files')->whereIn('announcement_id', $posts->pluck('id'))
            ->groupBy('announcement_id')
            ->selectRaw('announcement_id, count(*) as total')
            ->pluck('total', 'announcement_id');
        $unread = $posts->pluck('year_section_subject_id')->unique()
            ->flatMap(fn ($classId) => $announcements->unreadPostIds($userId, (int) $classId));

        return response()->json([
            'items' => $posts->map(function ($post) use ($classes, $ids, $authors, $files, $unread) {
                $class = $classes[$ids[$post->year_section_subject_id]];

                return [
                    'id' => (int) $post->id,
                    'excerpt' => ClassworkHtml::excerpt($post->body, 160),
                    'author' => $authors[(int) $post->author_id] ?? null,
                    'posted_at' => $post->posted_at ? CarbonImmutable::parse($post->posted_at, 'UTC')->toIso8601String() : null,
                    'files' => (int) ($files[$post->id] ?? 0),
                    // Not seen yet.
                    'new' => $unread->contains((int) $post->id),
                    'class' => ['id' => $class['id'], 'subject_code' => $class['subject_code'], 'title' => $class['title']],
                ];
            })->all(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * POST /api/v1/classes/{classId}/posts/{postId}/read: the student has
     * seen this one post (opened from Home, without the class's list).
     */
    public function readPost(Request $request, ClassDirectory $directory, ClassAnnouncements $announcements, string $classId, int $postId): JsonResponse
    {
        $id = $this->regularClassId($request, $directory, $classId);

        return response()->json(['updated' => $announcements->markPostRead((int) $request->user()->id, $id, $postId)]);
    }

    /** POST /api/v1/classes/{classId}/posts/read: the student has seen the class's posts. */
    public function readPosts(Request $request, ClassDirectory $directory, ClassAnnouncements $announcements, string $classId): JsonResponse
    {
        $id = $this->regularClassId($request, $directory, $classId);

        return app(ClassworkController::class)->readAnnouncements($request, $announcements, $id);
    }

    /**
     * GET /api/v1/classes/{classId}/attendance: a student's own attendance in
     * the class, by grading period with totals (StudentAttendanceController,
     * as on the website).
     */
    public function attendance(Request $request, ClassDirectory $directory, string $classId): JsonResponse
    {
        abort_unless($request->attributes->get('app_role') === 'student', 404, 'This is a student’s own attendance.');
        $id = $this->regularClassId($request, $directory, $classId);

        return app(StudentAttendanceController::class)->show($request, $id);
    }

    /**
     * GET /api/v1/classes/{classId}/students: a teacher's class list, by last
     * name, dropped students left out (ClassDirectory::rosterFor, the same
     * list "Continue with SIS-OCC" gives).
     */
    public function students(Request $request, ClassDirectory $directory, string $classId): JsonResponse
    {
        abort_unless($request->attributes->get('app_role') === 'instructor', 404, 'Only the class’s teacher sees its list of students.');
        $roster = $directory->rosterFor($request->user(), $classId, false);
        abort_unless($roster, 404, "This class isn't on your list this semester.");

        return response()->json([
            'students' => array_map(fn (array $student) => [
                'id' => $student['sub'],
                'id_number' => $student['user_id_no'],
                'name' => PersonName::display($student['given_name'], $student['middle_name'], $student['family_name']) ?? $student['name'],
                'first_name' => PersonName::part($student['given_name']),
                'middle_name' => PersonName::part($student['middle_name']),
                'last_name' => PersonName::part($student['family_name']),
            ], $roster['students']),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** One class as the list and the class page show it. */
    /**
     * Each class's teacher's name as the app shows it ("Maria E. Santos"),
     * by teacher id, in one query.
     *
     * @return array<int, string>
     */
    private static function teacherNames(Collection $classes): array
    {
        return PersonName::forUsers($classes->pluck('teacher.sub')->all());
    }

    /** @param array<int, string> $teachers  names by teacher id (teacherNames) */
    private static function item(array $class, bool $isStudent, array $newAnnouncements, array $teachers = []): array
    {
        return [
            'id' => $class['id'],
            'kind' => $class['kind'],
            'subject_code' => $class['subject_code'],
            // NSTP components are stored in lowercase ("cwts"); the website shows them in capitals.
            'title' => $class['kind'] === 'nstp' ? mb_strtoupper($class['title']) : $class['title'],
            'section' => $class['kind'] === 'nstp' ? mb_strtoupper($class['section']) : $class['section'],
            'teacher' => isset($class['teacher']) ? ($teachers[(int) $class['teacher']['sub']] ?? $class['teacher']['name']) : null,
            'meetings' => array_map(fn (array $meeting) => self::meeting($meeting), $class['schedule']),
            // Teachers only.
            'student_count' => $isStudent ? null : ($class['student_count'] ?? 0),
            // Students only; NSTP classes have no announcements.
            'new_announcements' => $isStudent ? ($newAnnouncements[$class['id']] ?? 0) : null,
        ];
    }

    /**
     * Rich text (the cleaned HTML posts are saved as) as plain text the app
     * can show: paragraphs and line breaks kept, list items bulleted.
     */
    public static function plainText(?string $html): string
    {
        $text = preg_replace(
            ['/<li[^>]*>/i', '/<\/(p|li|ul|ol)>|<br\s*\/?>/i'],
            ['• ', "\n"],
            (string) $html,
        );
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        $text = preg_replace(["/[ \t]+\n/", "/\n{3,}/"], ["\n", "\n\n"], $text);

        return trim($text);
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
