<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogNstpDirectorActivity;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** What someone who isn't signed in, and Google, can open. */
class VisitorAccessTest extends TestCase
{
    use UsesAppDatabase;

    /** The only addresses without a sign-in check. Add one here only if everyone may open it. */
    private const OPEN = [
        // Signing in and forgotten passwords: the website, the phone app and the other school apps.
        'login', 'find-user', 'forgot-password', 'forgot-password/restart', 'reset-password', 'reset-password/{token}', 'reset-password/verify',
        'api/mobile/login', 'api/csg-attendance/login', 'api/v1/auth/login', 'api/v1/auth/forgot-password/find', 'api/v1/auth/forgot-password/code',
        'api/v1/auth/forgot-password/verify', 'api/v1/auth/forgot-password/reset', 'oauth/authorize', 'oauth/token', 'sanctum/csrf-cookie',
        // The public enrollment page and the school website: totals only.
        'enrollment-dashboard', 'enrollment-data', 'guest/enrollment-data', 'school-years', 'api/v1/public/enrollment',
        // "/" goes on to the sign-in page. The two file addresses need a signed link.
        '/', 'up', 'api/v1/app/config', 'api/questions/exists', 'api/v1/files/{fileId}', 'storage/{path}',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->withoutMiddleware([EnsurePasswordChanged::class, HandleInertiaRequests::class, LogNstpDirectorActivity::class]);
    }

    public function test_every_other_address_asks_to_sign_in(): void
    {
        $open = collect(Route::getRoutes()->getRoutes())
            ->reject(fn (RegisteredRoute $route) => collect($route->gatherMiddleware())->contains(
                fn ($name) => is_string($name) && preg_match('/^auth(:|$)/', $name)
            ))
            ->map(fn (RegisteredRoute $route) => $route->uri())->unique()->values()->all();

        $this->assertEqualsCanonicalizing(self::OPEN, $open);
    }

    public function test_the_signatures_are_for_signed_in_people(): void
    {
        $storage = sys_get_temp_dir().'/sis-visitor-access-'.uniqid();
        File::makeDirectory("{$storage}/app/signatures", 0755, true);
        File::put("{$storage}/app/signatures/registrar.png", 'registrar signature');
        File::put("{$storage}/app/signatures/billing.png", 'billing signature');
        $this->app->useStoragePath($storage);

        try {
            $files = ['registrar' => 'registrar signature', 'billing-assessment' => 'billing signature'];
            foreach ($files as $address => $content) {
                $this->get("/api/signature/{$address}")->assertRedirect('/login');
                $this->getJson("/api/signature/{$address}")->assertUnauthorized();
            }

            // A student's own COR shows them.
            $this->actingAs($this->person('student'));
            foreach ($files as $address => $content) {
                $response = $this->get("/api/signature/{$address}")->assertOk()->assertHeader('Content-Type', 'image/png');
                $this->assertSame($content, $response->getFile()->getContent());
            }
        } finally {
            File::deleteDirectory($storage);
        }
    }

    public function test_only_guidance_sees_and_deletes_the_words_from_student_comments(): void
    {
        foreach (['languages', 'feedback_categories'] as $table) {
            Schema::create($table, fn (Blueprint $table) => $table->id());
        }
        Schema::create('unknown_feedback_keywords', function (Blueprint $table) {
            $table->id();
            $table->string('term');
            $table->text('sample_text');
            $table->string('status');
            $table->timestamps();
        });
        $word = DB::table('unknown_feedback_keywords')->insertGetId(['term' => 'word', 'sample_text' => 'a whole comment', 'status' => 'rejected']);

        $this->get('/unknown-keywords/rejected')->assertRedirect('/login');
        $this->delete("/unknown-keywords/{$word}")->assertRedirect('/login');
        foreach (['student', 'faculty', 'registrar'] as $role) {
            $this->actingAs($this->person($role));
            $this->get('/unknown-keywords/rejected')->assertForbidden()->assertDontSee('a whole comment');
            $this->delete("/unknown-keywords/{$word}")->assertForbidden();
        }
        $this->assertDatabaseCount('unknown_feedback_keywords', 1);

        $this->actingAs($this->person('guidance'));
        $this->get('/unknown-keywords/rejected', ['X-Inertia' => 'true'])->assertOk()->assertJsonPath('props.unknownKeywords.0.sample_text', 'a whole comment');
        $this->delete("/unknown-keywords/{$word}")->assertRedirect();
        $this->assertDatabaseCount('unknown_feedback_keywords', 0);
    }

    public function test_google_may_list_the_sign_in_page_only(): void
    {
        $this->withoutVite();

        $this->get('/login')->assertOk()->assertHeaderMissing('X-Robots-Tag');
        $this->get('/')->assertRedirect('/login')->assertHeaderMissing('X-Robots-Tag');

        foreach (['/forgot-password', '/enrollment-dashboard'] as $address) {
            $this->get($address)->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
        }
        $this->get('/no-such-page')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex');
    }

    public function test_a_shared_link_has_a_description_and_a_picture(): void
    {
        $page = $this->withoutVite()->get('/login')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<meta name="description" content="[^"]{70,160}">/', $page);
        $this->assertMatchesRegularExpression('/<meta property="og:title" content="[^"]+">/', $page);
        // Chat apps need the whole address of the picture.
        $this->assertStringContainsString('<meta property="og:image" content="'.url('link-preview.jpg').'">', $page);
        $this->assertSame([1200, 630], array_slice(getimagesize(public_path('link-preview.jpg')), 0, 2));
    }

    private function person(string $role): User
    {
        $id = DB::table('users')->insertGetId(['user_id_no' => uniqid($role), 'user_role' => $role, 'password' => 'not-a-real-password']);

        return User::findOrFail($id);
    }
}
