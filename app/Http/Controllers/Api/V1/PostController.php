<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\FindsAppClass;
use App\Http\Controllers\ClassworkController;
use App\Http\Controllers\Controller;
use App\Services\ClassAnnouncements;
use App\Services\ClassworkDrive;
use App\Services\OAuth\ClassDirectory;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A teacher's own posts in the SIS mobile app
 * (/api/v1/classes/{classId}/posts…): writing one for one or several classes,
 * editing it, turning its comments on or off, and deleting it. Reading them
 * is in ClassController.
 *
 * The website's ClassworkController does the work, so students are notified
 * and the post looks the same in both. The app writes with the same editor as
 * the website and sends the same HTML, which is cleaned there. Files, pinning,
 * drafts and scheduling are done on the website.
 */
class PostController extends Controller
{
    use FindsAppClass;

    private const MESSAGES = [
        'body.required' => 'Write something to post.',
        'also_class_ids.max' => 'Pick up to 30 classes.',
    ];

    public function __construct(
        private ClassworkController $web,
        private ClassDirectory $directory,
        private ClassAnnouncements $announcements,
        private ClassworkDrive $drive,
    ) {}

    /**
     * POST …/posts: posts it now, here and in `also_class_ids` (each class
     * gets its own copy). A post sent again with the same `request_id`,
     * because the phone never got the answer, goes up once.
     */
    public function store(Request $request, string $classId): JsonResponse
    {
        $id = $this->taughtClassId($request, $classId);
        $data = $request->validate([
            'body' => ['required', 'string'],
            'comments_enabled' => ['sometimes', 'boolean'],
            'also_class_ids' => ['sometimes', 'array', 'max:30'],
            'also_class_ids.*' => ['string', 'distinct'],
            'request_id' => ['required', 'string', 'max:64'],
        ], self::MESSAGES);

        $also = $this->otherClassIds($request, $classId, $data['also_class_ids'] ?? []);
        $key = 'app-post:'.sha1($request->user()->id."|{$id}|".$data['request_id']);

        try {
            $post = Cache::lock("{$key}:lock", 60)->block(10, function () use ($request, $id, $data, $also, $key) {
                if ($sent = Cache::get($key)) {
                    return $sent;
                }

                $request->replace([
                    'body' => $data['body'],
                    'published' => true,
                    'comments_enabled' => $data['comments_enabled'] ?? true,
                    'also_class_ids' => $also,
                ]);
                $made = $this->web->storeAnnouncement($request, $this->drive, $this->announcements, $id)->getData(true);
                $post = ['id' => $made['id'], 'classes' => 1 + count($made['copies'])];
                Cache::put($key, $post, now()->addDay());

                return $post;
            });
        } catch (LockTimeoutException) {
            return response()->json([
                'message' => 'Your post is still being sent. Check the class’s posts in a moment.',
                'code' => 'POST_IN_PROGRESS',
            ], 409);
        }

        return response()->json($post, 201);
    }

    /**
     * PATCH …/posts/{postId}: changes the text (students see it marked as
     * edited), or turns its comments on or off.
     */
    public function update(Request $request, string $classId, int $postId): JsonResponse
    {
        $id = $this->taughtClassId($request, $classId);
        $data = $request->validate([
            'body' => ['sometimes', 'required', 'string'],
            'comments_enabled' => ['sometimes', 'boolean'],
        ], self::MESSAGES);
        $this->mustExist($id, $postId);

        $request->replace($data);
        $this->web->updateAnnouncement($request, $this->drive, $this->announcements, $id, $postId);

        return response()->json(['id' => $postId]);
    }

    /** DELETE …/posts/{postId}: with its comments, alerts and files (these go to the Drive trash). */
    public function destroy(Request $request, string $classId, int $postId): JsonResponse
    {
        $id = $this->taughtClassId($request, $classId);
        $this->mustExist($id, $postId);
        $this->web->destroyAnnouncement($request, $this->drive, $this->announcements, $id, $postId);

        return response()->json(['deleted' => true]);
    }

    private function taughtClassId(Request $request, string $classId): int
    {
        abort_unless($request->attributes->get('app_role') === 'instructor', 403, 'Only the class’s teacher can do this.');

        return $this->regularClassId($request, $this->directory, $classId);
    }

    private function mustExist(int $classId, int $postId): void
    {
        abort_unless(
            DB::table('class_announcements')->where('year_section_subject_id', $classId)->where('id', $postId)->exists(),
            404,
            'This post is no longer here.'
        );
    }

    /**
     * The year_section_subjects ids of the other classes picked. Each must be
     * on the teacher's list this semester.
     *
     * @param  array<int, string>  $classIds
     * @return array<int, int>
     */
    private function otherClassIds(Request $request, string $classId, array $classIds): array
    {
        $classIds = array_values(array_diff($classIds, [$classId]));
        if ($classIds === []) {
            return [];
        }

        $taught = collect($this->directory->classesOf($request->user()) ?? [])
            ->filter(fn (array $class) => $class['role'] === 'teacher' && $class['kind'] === 'class')
            ->pluck('id')
            ->all();
        if (array_diff($classIds, $taught) !== []) {
            throw ValidationException::withMessages([
                'also_class_ids' => 'One of the other classes isn’t on your list anymore. Check them, then post again.',
            ]);
        }

        return DB::table('year_section_subjects')->whereIn('public_id', $classIds)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
