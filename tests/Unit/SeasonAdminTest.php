<?php

namespace Tests\Unit;

use App\Models\Season;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The super admin's Seasons page (SeasonController) and the season shared
 * with every page (Season::sharedFor).
 *
 * Lives in tests/Unit so Pest's RefreshDatabase (applied to tests/Feature)
 * never runs against the real database. Everything here uses in-memory SQLite.
 */
class SeasonAdminTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => [
                'driver' => 'sqlite', 'url' => null, 'database' => ':memory:',
                'prefix' => '', 'foreign_key_constraints' => false,
            ],
            'session.driver' => 'array', 'cache.default' => 'array',
        ]);
        DB::purge('sqlite');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('user_id_no')->unique();
            $table->string('email')->nullable();
            $table->string('password');
            $table->string('user_role');
            $table->boolean('password_change')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('user_information', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('first_name')->nullable();
            $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email_address')->nullable();
        });
        Schema::create('site_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('maintenance_mode')->default(false);
            $table->json('blocked_roles')->nullable();
            $table->timestamps();
        });
        Schema::create('user_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('method')->nullable();
            $table->string('endpoint')->nullable();
            $table->string('ip_address')->nullable();
            $table->integer('status_code')->nullable();
            $table->text('payload')->nullable();
            $table->timestamps();
        });
        Schema::create('school_years', function (Blueprint $table) {
            $table->id();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
        });
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('target_type')->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->text('description')->nullable();
            $table->json('properties')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });

        (require base_path('database/migrations/2026_12_09_100000_create_seasons_table.php'))->up();

        // Dec 15 in school time.
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', Season::TIMEZONE));
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeUser(string $role, string $idNo): User
    {
        return User::create([
            'user_id_no' => $idNo,
            'password' => Hash::make('secret-password'),
            'user_role' => $role,
            // Already changed: no detour to the change-password screen.
            'password_change' => true,
        ]);
    }

    private function seasonData(array $overrides = []): array
    {
        $base = [
            'name' => 'Christmas',
            'template' => 'christmas',
            'starts_on' => '2026-12-01',
            'ends_on' => '2026-12-31',
            'audience' => ['instructors', 'students', 'staff'],
            'greeting' => 'Merry Christmas, {name}! 🎄',
            'student_greeting' => null,
            'decorations' => [
                'ribbon' => true, 'logo' => 'tree', 'avatar' => true,
                'effect' => 'snow', 'effect_frequency' => 'daily', 'palette' => 'christmas',
                'art' => 'christmas', 'art_spots' => ['header', 'greeting', 'sidebar', 'background', 'pages', 'card'],
            ],
        ];

        // Lists are replaced whole; decorations are merged key by key.
        return [
            ...$base,
            ...array_diff_key($overrides, ['decorations' => true, 'published' => true]),
            'decorations' => [...$base['decorations'], ...($overrides['decorations'] ?? [])],
        ];
    }

    private function makeSeason(array $overrides = []): Season
    {
        return Season::create([...$this->seasonData($overrides), 'published' => $overrides['published'] ?? false]);
    }

    public function test_only_the_super_admin_can_manage_seasons(): void
    {
        foreach (['mis', 'faculty', 'student'] as $index => $role) {
            $user = $this->makeUser($role, "U-{$index}");

            $this->actingAs($user)->post('/super-admin/seasons', $this->seasonData())->assertStatus(403);
        }

        $this->assertSame(0, Season::count());
    }

    public function test_a_new_season_is_a_draft_and_is_logged(): void
    {
        $admin = $this->makeUser('super_admin', 'SA-1');

        $this->actingAs($admin)
            ->post('/super-admin/seasons', $this->seasonData(['greeting' => '<b>Merry</b>   Christmas, {name}!']))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $season = Season::sole();
        $this->assertFalse($season->published);
        $this->assertSame('draft', $season->status());
        // Plain text only.
        $this->assertSame('Merry Christmas, {name}!', $season->greeting);
        $this->assertSame($admin->id, $season->created_by);
        $this->assertSame(1, DB::table('activity_logs')->where('action', 'season.created')->count());
    }

    public function test_bad_choices_are_refused(): void
    {
        $admin = $this->makeUser('super_admin', 'SA-1');

        $this->actingAs($admin)
            ->post('/super-admin/seasons', $this->seasonData([
                'ends_on' => '2026-11-30',
                'audience' => [],
                'decorations' => ['effect' => 'fireworks', 'palette' => 'neon'],
            ]))
            ->assertSessionHasErrors(['ends_on', 'audience', 'decorations.effect', 'decorations.palette']);

        $this->assertSame(0, Season::count());
    }

    public function test_pictures_are_checked_and_kept_in_order(): void
    {
        $admin = $this->makeUser('super_admin', 'SA-1');

        $this->actingAs($admin)
            ->post('/super-admin/seasons', $this->seasonData(['decorations' => [
                'art' => 'halloween', 'art_spots' => ['footer'], 'background_fit' => 'stretch', 'background_strength' => 'loud',
            ]]))
            ->assertSessionHasErrors(['decorations.art', 'decorations.art_spots.0', 'decorations.background_fit', 'decorations.background_strength']);
        $this->assertSame(0, Season::count());

        $this->actingAs($admin)
            ->post('/super-admin/seasons', $this->seasonData(['decorations' => ['art' => 'fiesta', 'art_spots' => ['card', 'pages', 'header']]]))
            ->assertSessionHasNoErrors();
        $decorations = Season::sole()->decorations;
        $this->assertSame('fiesta', $decorations['art']);
        $this->assertSame(['header', 'pages', 'card'], $decorations['art_spots']);
    }

    public function test_own_pictures_are_stored_and_shared_as_urls(): void
    {
        Storage::fake('local');
        $admin = $this->makeUser('super_admin', 'SA-1');

        $this->actingAs($admin)
            ->post('/super-admin/seasons', [
                ...$this->seasonData(['decorations' => ['background_fit' => 'fill', 'background_strength' => 'faint']]),
                'uploads' => ['sidebar' => UploadedFile::fake()->image('trees.png', 512, 300)],
            ])
            ->assertSessionHasNoErrors();

        $season = Season::sole();
        $path = $season->decorations['images']['sidebar'];
        $this->assertStringStartsWith('seasons/', $path);
        Storage::disk('local')->assertExists($path);
        $this->assertSame(['fill', 'faint'], [$season->decorations['background_fit'], $season->decorations['background_strength']]);

        // The pages get a relative URL, never the file path.
        $season->update(['published' => true]);
        $this->assertSame('/season-images/'.basename($path), Season::sharedFor('faculty')['decorations']['images']['sidebar']);
    }

    public function test_pictures_have_to_be_small_png_jpg_or_webp(): void
    {
        Storage::fake('local');
        $admin = $this->makeUser('super_admin', 'SA-1');

        $this->actingAs($admin)
            ->post('/super-admin/seasons', [
                ...$this->seasonData(),
                'uploads' => [
                    // SVG can carry scripts.
                    'card' => UploadedFile::fake()->createWithContent('star.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
                    'header' => UploadedFile::fake()->image('garland.png', 400, 80)->size(3000),
                    'greeting' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
                ],
            ])
            ->assertSessionHasErrors(['uploads.card', 'uploads.header', 'uploads.greeting']);

        $this->assertSame(0, Season::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_picture_paths_from_the_browser_are_ignored(): void
    {
        Storage::fake('local');
        $admin = $this->makeUser('super_admin', 'SA-1');

        $this->actingAs($admin)
            ->post('/super-admin/seasons', $this->seasonData(['decorations' => ['images' => ['sidebar' => '../../.env']]]))
            ->assertSessionHasNoErrors();

        $this->assertSame([], Season::sole()->decorations['images']);
    }

    public function test_a_picture_is_deleted_once_no_season_uses_it(): void
    {
        Storage::fake('local');
        $admin = $this->makeUser('super_admin', 'SA-1');
        $nextYear = ['starts_on' => '2027-12-01', 'ends_on' => '2027-12-31'];

        $this->actingAs($admin)->post('/super-admin/seasons', [
            ...$this->seasonData(),
            'uploads' => ['sidebar' => UploadedFile::fake()->image('first.png', 512, 300)],
        ]);
        $first = Season::sole();
        $old = $first->decorations['images']['sidebar'];

        // Copy for next year shares the picture.
        $this->actingAs($admin)
            ->post('/super-admin/seasons', [...$this->seasonData($nextYear), 'copy_images_from' => $first->id])
            ->assertSessionHasNoErrors();
        $copy = Season::query()->latest('id')->first();
        $this->assertSame($old, $copy->decorations['images']['sidebar']);

        // Replaced on the first season: the copy still uses it, so it stays.
        $this->actingAs($admin)
            ->put("/super-admin/seasons/{$first->id}", [
                ...$this->seasonData(),
                'uploads' => ['sidebar' => UploadedFile::fake()->image('second.png', 512, 300)],
            ])
            ->assertSessionHasNoErrors();
        $new = $first->fresh()->decorations['images']['sidebar'];
        $this->assertNotSame($old, $new);
        Storage::disk('local')->assertExists($old);

        // Removed from the copy: nothing uses it now.
        $this->actingAs($admin)
            ->put("/super-admin/seasons/{$copy->id}", [...$this->seasonData($nextYear), 'remove_images' => ['sidebar']])
            ->assertSessionHasNoErrors();
        $this->assertSame([], $copy->fresh()->decorations['images']);
        Storage::disk('local')->assertMissing($old);

        // Deleting a season takes its pictures with it.
        $this->actingAs($admin)->delete("/super-admin/seasons/{$first->id}")->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($new);
    }

    public function test_pictures_are_served_to_people_signed_in(): void
    {
        Storage::fake('local');
        $png = UploadedFile::fake()->image('star.png', 8, 8);
        Storage::disk('local')->put('seasons/abcdefghijklmnopqrstuvwxyz0123456789.png', file_get_contents($png->getRealPath()));
        $url = '/season-images/abcdefghijklmnopqrstuvwxyz0123456789.png';

        $this->get($url)->assertRedirect();

        $student = $this->makeUser('student', 'S-1');
        $this->actingAs($student)->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($student)->get('/season-images/missingmissingmissing0000.png')->assertNotFound();
        // Only picture names: nothing else on the disk.
        $this->actingAs($student)->get('/season-images/..%2F..%2F.env')->assertNotFound();
    }

    public function test_a_season_without_pictures_gets_none(): void
    {
        $admin = $this->makeUser('super_admin', 'SA-1');
        $data = $this->seasonData();
        unset($data['decorations']['art'], $data['decorations']['art_spots']);

        $this->actingAs($admin)->post('/super-admin/seasons', $data)->assertSessionHasNoErrors();

        $decorations = Season::sole()->decorations;
        $this->assertSame('none', $decorations['art']);
        $this->assertSame([], $decorations['art_spots']);
    }

    public function test_publishing_over_another_published_season_is_refused(): void
    {
        $admin = $this->makeUser('super_admin', 'SA-1');
        $this->makeSeason(['published' => true]);
        $newYear = $this->makeSeason(['name' => 'New Year', 'template' => 'new_year', 'starts_on' => '2026-12-31', 'ends_on' => '2027-01-06']);

        $this->actingAs($admin)
            ->patch("/super-admin/seasons/{$newYear->id}/publish", ['published' => true])
            ->assertSessionHasErrors('starts_on');
        $this->assertFalse($newYear->fresh()->published);

        // Starting the day after is fine.
        $newYear->update(['starts_on' => '2027-01-01']);
        $this->actingAs($admin)
            ->patch("/super-admin/seasons/{$newYear->id}/publish", ['published' => true])
            ->assertSessionHasNoErrors();
        $this->assertTrue($newYear->fresh()->published);
        $this->assertSame(1, DB::table('activity_logs')->where('action', 'season.published')->count());
    }

    public function test_a_live_season_has_to_be_turned_off_before_deleting(): void
    {
        $admin = $this->makeUser('super_admin', 'SA-1');
        $season = $this->makeSeason(['published' => true]);

        $this->actingAs($admin)->delete("/super-admin/seasons/{$season->id}")->assertSessionHasErrors('season');
        $this->assertNotNull($season->fresh());

        $this->actingAs($admin)->patch("/super-admin/seasons/{$season->id}/publish", ['published' => false]);
        $this->actingAs($admin)->delete("/super-admin/seasons/{$season->id}")->assertSessionHasNoErrors();
        $this->assertSoftDeleted('seasons', ['id' => $season->id]);
    }

    public function test_the_live_season_is_shared_with_its_audience(): void
    {
        $this->makeSeason([
            'published' => true,
            'audience' => ['instructors', 'students'],
            'student_greeting' => 'Merry Christmas, {name}! Enjoy the break.',
        ]);

        $faculty = Season::sharedFor('faculty');
        $this->assertSame('Merry Christmas, {name}! 🎄', $faculty['greeting']);
        $this->assertSame('tree', $faculty['decorations']['logo']);

        $this->assertSame('Merry Christmas, {name}! Enjoy the break.', Season::sharedFor('student')['greeting']);
        // Not for staff.
        $this->assertNull(Season::sharedFor('registrar'));
    }

    public function test_drafts_and_other_dates_are_not_shared(): void
    {
        $this->makeSeason();
        $this->makeSeason(['name' => 'Teachers’ Day', 'starts_on' => '2026-10-05', 'ends_on' => '2026-10-05', 'published' => true]);
        $this->makeSeason(['name' => 'New Year', 'starts_on' => '2027-01-01', 'ends_on' => '2027-01-06', 'published' => true]);

        $this->assertNull(Season::sharedFor('faculty'));
    }

    public function test_changes_show_at_once(): void
    {
        $season = $this->makeSeason(['published' => true]);
        $this->assertNotNull(Season::sharedFor('faculty'));

        // Turning it off clears the cached copy.
        $season->update(['published' => false]);
        $this->assertNull(Season::sharedFor('faculty'));
    }
}
