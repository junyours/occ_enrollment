<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePasswordChanged;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** Guides and "New" labels are remembered for the person who saw them, not for who is impersonated. */
class SeenItemsTest extends TestCase
{
    use UsesAppDatabase;

    private int $headId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->withoutMiddleware(EnsurePasswordChanged::class);
        Schema::create('user_seen_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->string('key', 100);
            $table->timestamp('seen_at')->nullable();
            $table->unique(['user_id', 'key']);
        });

        $this->headId = DB::table('users')->insertGetId([
            'user_id_no' => 'FAC-12345', 'password' => 'x', 'user_role' => 'program_head', 'password_change' => true,
        ]);
        $this->actingAs(User::findOrFail($this->headId));
    }

    public function test_a_guide_is_remembered_once_for_the_person_who_saw_it(): void
    {
        $this->markSeen()->assertOk()->assertJson(['seen' => true]);
        $this->markSeen()->assertOk()->assertJson(['seen' => true]);

        $this->assertSame([$this->headId], DB::table('user_seen_items')->where('key', 'guide:enroll-student')->pluck('user_id')->all());
    }

    public function test_nothing_is_remembered_while_impersonating(): void
    {
        $this->withSession(['impersonator_id' => 99])->markSeen()->assertOk()->assertJson(['seen' => false]);

        $this->assertSame(0, DB::table('user_seen_items')->count());
    }

    private function markSeen()
    {
        return $this->postJson('/seen-items', ['key' => 'guide:enroll-student']);
    }
}
