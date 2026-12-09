<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Season;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Holiday and school seasons, for the super admin: set one up from a
 * template, publish it, turn it off early, copy it for next year.
 * Each change is in the activity logs.
 *
 * Own pictures come with the save (uploads[spot]); remove_images[] puts a
 * spot back to the built-in picture; copy_images_from takes another season's
 * pictures (Copy for next year). A picture no season uses any more is deleted.
 */
class SeasonController extends Controller
{
    public function index()
    {
        $today = Season::today();

        return Inertia::render('SuperAdmin/Seasons/Index', [
            'today' => $today,
            'seasons' => Season::query()
                ->orderByDesc('starts_on')
                ->get()
                ->map(fn (Season $season) => [
                    'id' => $season->id,
                    'name' => $season->name,
                    'template' => $season->template,
                    'starts_on' => $season->starts_on->toDateString(),
                    'ends_on' => $season->ends_on->toDateString(),
                    'audience' => $season->audience ?? [],
                    'greeting' => $season->greeting,
                    'student_greeting' => $season->student_greeting,
                    'decorations' => Season::clientDecorations($season->decorations),
                    'published' => $season->published,
                    'status' => $season->status($today),
                    'updated_at' => $season->updated_at?->toIso8601String(),
                ]),
        ]);
    }

    public function store(Request $request)
    {
        $season = new Season();
        $season->fill([...$this->validated($request, $season), 'created_by' => Auth::id(), 'updated_by' => Auth::id()]);
        $season->save();

        log_activity('season.created', $season, "Set up the season {$season->name}", $this->summary($season));

        return back()->with('success', "{$season->name} is saved as a draft.");
    }

    public function update(Request $request, Season $season)
    {
        $before = $season->decorations['images'] ?? [];
        $season->fill([...$this->validated($request, $season), 'updated_by' => Auth::id()]);
        $season->save();
        $this->pruneImages(array_diff($before, $season->decorations['images'] ?? []));

        log_activity('season.updated', $season, "Changed the season {$season->name}", $this->summary($season));

        return back()->with('success', "{$season->name} is saved.");
    }

    /** Publishes a draft (it shows on its dates), or turns a published one off. */
    public function publish(Request $request, Season $season)
    {
        $request->validate(['published' => ['required', 'boolean']]);
        $publish = $request->boolean('published');

        if ($publish) {
            $this->ensureNoClash($season, $season->starts_on->toDateString(), $season->ends_on->toDateString());
        }

        $season->forceFill(['published' => $publish, 'updated_by' => Auth::id()])->save();

        log_activity(
            $publish ? 'season.published' : 'season.unpublished',
            $season,
            $publish ? "Published the season {$season->name}" : "Turned off the season {$season->name}",
            $this->summary($season),
        );

        return back()->with('success', $publish ? "{$season->name} is published." : "{$season->name} is turned off.");
    }

    public function destroy(Season $season)
    {
        if ($season->status() === 'live') {
            throw ValidationException::withMessages(['season' => 'Turn this season off before deleting it.']);
        }

        log_activity('season.deleted', $season, "Deleted the season {$season->name}", $this->summary($season));
        $season->delete();
        $this->pruneImages($season->decorations['images'] ?? [], except: $season);

        return back()->with('success', "{$season->name} is deleted.");
    }

    private function validated(Request $request, Season $season): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'template' => ['required', Rule::in(Season::TEMPLATES)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'audience' => ['required', 'array', 'min:1'],
            'audience.*' => ['distinct', Rule::in(Season::AUDIENCES)],
            // Plain text only: shown as text, never as HTML.
            'greeting' => ['nullable', 'string', 'max:80'],
            'student_greeting' => ['nullable', 'string', 'max:80'],
            'decorations' => ['required', 'array'],
            'decorations.ribbon' => ['required', 'boolean'],
            'decorations.logo' => ['nullable', Rule::in(Season::LOGOS)],
            'decorations.avatar' => ['required', 'boolean'],
            'decorations.effect' => ['required', Rule::in(Season::EFFECTS)],
            'decorations.effect_frequency' => ['required', Rule::in(Season::FREQUENCIES)],
            'decorations.palette' => ['required', Rule::in(Season::PALETTES)],
            'decorations.art' => ['nullable', Rule::in(Season::ART_SETS)],
            'decorations.art_spots' => ['nullable', 'array'],
            'decorations.art_spots.*' => ['distinct', Rule::in(Season::ART_SPOTS)],
            'decorations.background_fit' => ['nullable', Rule::in(Season::BACKGROUND_FITS)],
            'decorations.background_strength' => ['nullable', Rule::in(Season::BACKGROUND_STRENGTHS)],
            // Own pictures: no SVG (it can carry scripts), nothing huge.
            'uploads' => ['nullable', 'array'],
            ...collect(Season::IMAGE_SPOTS)->mapWithKeys(fn (string $spot) => [
                "uploads.{$spot}" => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000'],
            ])->all(),
            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => ['distinct', Rule::in(Season::IMAGE_SPOTS)],
            'copy_images_from' => ['nullable', 'integer'],
        ], [
            'ends_on.after_or_equal' => 'The season has to end on or after the day it starts.',
            'audience.required' => 'Pick at least one group to show it to.',
            'audience.min' => 'Pick at least one group to show it to.',
            'uploads.*.image' => 'Use a PNG, JPG or WebP picture.',
            'uploads.*.mimes' => 'Use a PNG, JPG or WebP picture.',
            'uploads.*.max' => 'Pictures can be up to 2 MB.',
            'uploads.*.dimensions' => 'Pictures can be up to 4000 × 4000 px.',
        ]);

        // A published season keeps clear of the others' dates.
        if ($season->published) {
            $this->ensureNoClash($season, $data['starts_on'], $data['ends_on']);
        }

        // Last: nothing is stored if the checks above fail.
        $images = $this->images($request, $season, $data);

        return [
            // Not columns: the pictures are in decorations.
            ...array_diff_key($data, array_flip(['uploads', 'remove_images', 'copy_images_from'])),
            'greeting' => $this->clean($data['greeting'] ?? null),
            'student_greeting' => $this->clean($data['student_greeting'] ?? null),
            'audience' => array_values(array_intersect(Season::AUDIENCES, $data['audience'])),
            'decorations' => [
                'ribbon' => (bool) $data['decorations']['ribbon'],
                'logo' => $data['decorations']['logo'] ?? null,
                'avatar' => (bool) $data['decorations']['avatar'],
                'effect' => $data['decorations']['effect'],
                'effect_frequency' => $data['decorations']['effect_frequency'],
                'palette' => $data['decorations']['palette'],
                'art' => $data['decorations']['art'] ?? 'none',
                'art_spots' => array_values(array_intersect(Season::ART_SPOTS, $data['decorations']['art_spots'] ?? [])),
                'background_fit' => $data['decorations']['background_fit'] ?? 'pattern',
                'background_strength' => $data['decorations']['background_strength'] ?? 'soft',
                'images' => $images,
            ],
        ];
    }

    /**
     * The season's own pictures after this save, as paths on the local disk:
     * what it had (or the copied season's), less the removed ones, plus the
     * uploads. Paths never come from the browser.
     */
    private function images(Request $request, Season $season, array $data): array
    {
        $images = $season->exists ? ($season->decorations['images'] ?? []) : [];

        if (! $season->exists && ! empty($data['copy_images_from'])) {
            $images = Season::withTrashed()->find($data['copy_images_from'])?->decorations['images'] ?? [];
        }

        foreach ($data['remove_images'] ?? [] as $spot) {
            unset($images[$spot]);
        }

        foreach (Season::IMAGE_SPOTS as $spot) {
            if ($request->hasFile("uploads.{$spot}")) {
                $images[$spot] = $request->file("uploads.{$spot}")->store(Season::IMAGE_FOLDER, 'local');
            }
        }

        // In spot order, and only the season pictures folder.
        return collect(Season::IMAGE_SPOTS)
            ->filter(fn (string $spot) => isset($images[$spot]) && str_starts_with($images[$spot], Season::IMAGE_FOLDER.'/'))
            ->mapWithKeys(fn (string $spot) => [$spot => $images[$spot]])
            ->all();
    }

    /** Deletes pictures no season uses any more (a copied season shares its pictures). */
    private function pruneImages(array $paths, ?Season $except = null): void
    {
        $paths = array_unique(array_filter($paths));
        if (! $paths) {
            return;
        }

        $inUse = Season::withTrashed()
            ->when($except, fn ($query) => $query->whereKeyNot($except->getKey()))
            ->get(['id', 'decorations'])
            ->flatMap(fn (Season $other) => array_values($other->decorations['images'] ?? []))
            ->all();

        foreach (array_diff($paths, $inUse) as $path) {
            if (str_starts_with($path, Season::IMAGE_FOLDER.'/')) {
                Storage::disk('local')->delete($path);
            }
        }
    }

    private function ensureNoClash(Season $season, string $startsOn, string $endsOn): void
    {
        $clash = $season->clashingSeason($startsOn, $endsOn);

        if ($clash) {
            throw ValidationException::withMessages([
                'starts_on' => "These dates overlap {$clash->name} ({$clash->starts_on->format('M j')} – {$clash->ends_on->format('M j, Y')}). Only one season runs at a time.",
            ]);
        }
    }

    private function clean(?string $text): ?string
    {
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $text)));

        return $text === '' ? null : $text;
    }

    private function summary(Season $season): array
    {
        return [
            'name' => $season->name,
            'template' => $season->template,
            'starts_on' => $season->starts_on->toDateString(),
            'ends_on' => $season->ends_on->toDateString(),
            'audience' => $season->audience,
            'published' => $season->published,
            'own_pictures' => array_keys($season->decorations['images'] ?? []),
        ];
    }
}
