<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

/**
 * A holiday or school season (Christmas, Teachers' Day...): its dates in
 * school time, who sees it, the dashboard greeting and its decorations.
 * Managed by the super admin (SuperAdmin\SeasonController); the live one is
 * shared with every page (HandleInertiaRequests).
 */
class Season extends Model
{
    use SoftDeletes;

    public const TIMEZONE = 'Asia/Manila';

    public const TEMPLATES = ['christmas', 'new_year', 'teachers_day', 'independence_day', 'buwan_ng_wika', 'foundation_day', 'custom'];

    public const AUDIENCES = ['instructors', 'students', 'staff'];

    // The badge by the logo in the sidebar.
    public const LOGOS = ['tree', 'star', 'snowflake', 'gift', 'party', 'flag', 'sparkles', 'heart', 'apple', 'book'];

    public const EFFECTS = ['none', 'snow', 'confetti'];

    public const FREQUENCIES = ['daily', 'visit'];

    // The colours of the ribbon, the logo badge and the avatar ring.
    public const PALETTES = ['christmas', 'gold', 'flag', 'confetti', 'school'];

    // The built-in pictures (resources/js/Components/Season/SeasonArt.jsx)...
    public const ART_SETS = ['none', 'christmas', 'party', 'teachers', 'fiesta'];

    // ...and where they go: the top of the dashboard, a hat on the greeting,
    // the bottom of the sidebar, the dashboard background, the background of
    // the other pages (not attendance), the first card's corner.
    public const ART_SPOTS = ['header', 'greeting', 'sidebar', 'background', 'pages', 'card'];

    // The spots that can have the super admin's own picture instead of the
    // built-in one (the other pages use the background's).
    public const IMAGE_SPOTS = ['header', 'greeting', 'sidebar', 'background', 'card'];

    // An own background picture repeats as a pattern or fills the screen...
    public const BACKGROUND_FITS = ['pattern', 'fill'];

    // ...and a filling one is faded into the page by this much.
    public const BACKGROUND_STRENGTHS = ['faint', 'soft', 'full'];

    // Own pictures, on the local disk (storage/app/private/seasons), served by SeasonImageController.
    public const IMAGE_FOLDER = 'seasons';

    // Roles that teach (their menu is the instructor one).
    public const INSTRUCTOR_ROLES = ['faculty', 'evaluator', 'nstp_faculty', 'gened_faculty'];

    private const CACHE_KEY = 'seasons.published';

    protected $fillable = [
        'name', 'template', 'starts_on', 'ends_on', 'audience', 'greeting',
        'student_greeting', 'decorations', 'published', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'starts_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
        'audience' => 'array',
        'decorations' => 'array',
        'published' => 'boolean',
    ];

    protected static function booted(): void
    {
        // The shared season is cached: any change shows on the next page.
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /** Today in school time, as Y-m-d. */
    public static function today(): string
    {
        return Carbon::now(self::TIMEZONE)->toDateString();
    }

    /** Whether two date ranges (Y-m-d, both ends included) share a day. */
    public static function rangesOverlap(string $startA, string $endA, string $startB, string $endB): bool
    {
        return $startA <= $endB && $startB <= $endA;
    }

    /** draft, scheduled, live or ended. */
    public static function statusFor(bool $published, string $startsOn, string $endsOn, string $today): string
    {
        if (! $published) {
            return 'draft';
        }
        if ($today < $startsOn) {
            return 'scheduled';
        }

        return $today > $endsOn ? 'ended' : 'live';
    }

    /** Which audience a role is in: instructors, students or staff. */
    public static function audienceOf(?string $role): string
    {
        if ($role === 'student') {
            return 'students';
        }

        return in_array($role, self::INSTRUCTOR_ROLES, true) ? 'instructors' : 'staff';
    }

    public function status(?string $today = null): string
    {
        return self::statusFor($this->published, $this->starts_on->toDateString(), $this->ends_on->toDateString(), $today ?? self::today());
    }

    /** Another published season sharing a day with this one's dates, if any. */
    public function clashingSeason(string $startsOn, string $endsOn): ?self
    {
        return self::query()
            ->where('published', true)
            ->when($this->exists, fn ($query) => $query->whereKeyNot($this->getKey()))
            ->whereDate('starts_on', '<=', $endsOn)
            ->whereDate('ends_on', '>=', $startsOn)
            ->first();
    }

    /**
     * What the pages get for the season live today for this role, or null:
     * its look, and the greeting for this person's audience.
     */
    public static function sharedFor(?string $role): ?array
    {
        $today = self::today();
        $audience = self::audienceOf($role);

        // Published seasons that haven't ended, for a few minutes at a time.
        $seasons = Cache::remember(self::CACHE_KEY, now()->addMinutes(10), fn () => self::query()
            ->where('published', true)
            ->whereDate('ends_on', '>=', $today)
            ->orderBy('starts_on')
            ->get()
            ->map->toShared()
            ->all());

        foreach ($seasons as $season) {
            if ($season['starts_on'] > $today || $season['ends_on'] < $today) {
                continue;
            }
            if (! in_array($audience, $season['audience'], true)) {
                return null;
            }

            $greeting = $audience === 'students' && $season['student_greeting']
                ? $season['student_greeting']
                : $season['greeting'];

            return [
                'id' => $season['id'],
                'template' => $season['template'],
                'name' => $season['name'],
                'greeting' => $greeting,
                'ends_on' => $season['ends_on'],
                'decorations' => $season['decorations'],
            ];
        }

        return null;
    }

    /** The decorations as the pages get them: own pictures as URLs instead of file paths. */
    public static function clientDecorations(?array $decorations): array
    {
        $decorations ??= [];
        $decorations['images'] = array_map(
            fn (string $path) => self::imageUrl($path),
            array_intersect_key($decorations['images'] ?? [], array_flip(self::IMAGE_SPOTS)),
        );

        return $decorations;
    }

    /** A relative URL, so it works whatever host the school is reached at. */
    public static function imageUrl(string $path): string
    {
        return route('season-images.show', ['file' => basename($path)], false);
    }

    /** This season as cached for sharedFor. */
    public function toShared(): array
    {
        return [
            'id' => $this->id,
            'template' => $this->template,
            'name' => $this->name,
            'starts_on' => $this->starts_on->toDateString(),
            'ends_on' => $this->ends_on->toDateString(),
            'audience' => $this->audience ?? [],
            'greeting' => $this->greeting,
            'student_greeting' => $this->student_greeting,
            'decorations' => self::clientDecorations($this->decorations),
        ];
    }
}
