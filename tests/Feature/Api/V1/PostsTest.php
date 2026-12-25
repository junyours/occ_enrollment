<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use App\Services\ClassworkDrive;
use App\Support\PublicClassId;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** A teacher's own posts in the SIS mobile app: writing, editing and deleting them. */
class PostsTest extends TestCase
{
    use UsesAppDatabase;

    private User $ana;   // teaches Data Structures to 3A and 3B, and NSTP
    private User $rosa;  // teaches Ethics to 3A
    private User $juan;  // student in 3A
    private User $pedro; // student in 3B

    /** @var array<string, int> class ids */
    private array $class = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        // Deleting a post asks for its files' ids in Drive.
        Schema::table('classwork_files', fn ($table) => $table->string('drive_file_id')->nullable());
        $this->travelTo(now()->setDate(2026, 10, 26)->setTime(12, 0));
        $this->seedSchool();
    }

    public function test_a_teacher_posts_to_a_class_and_its_students_are_told(): void
    {
        $post = $this->post_('3A', ['body' => '<p>No class today.</p><p>See you Monday!</p>'])
            ->assertCreated()
            ->assertJsonPath('classes', 1)
            ->json('id');

        $row = DB::table('class_announcements')->find($post);
        $this->assertSame('<p>No class today.</p><p>See you Monday!</p>', $row->body);
        $this->assertSame([$this->class['3A'], $this->ana->id, 1, 1], [
            (int) $row->year_section_subject_id, (int) $row->author_id, (int) $row->published, (int) $row->comments_enabled,
        ]);

        // Juan gets it as new, with an alert; Pedro is in another section.
        $this->as($this->juan)->getJson($this->url('3A'))
            ->assertJsonPath('items.0.text', "No class today.\nSee you Monday!")
            ->assertJsonPath('items.0.html', '<p>No class today.</p><p>See you Monday!</p>')
            ->assertJsonPath('items.0.author', 'Ana Lopez')
            ->assertJsonPath('items.0.new', true);
        $this->assertSame([$this->juan->id], $this->told($post));
        // The teacher sees it as posted, with nobody having seen it yet.
        $this->as($this->ana)->getJson($this->url('3A'))
            ->assertJsonPath('items.0.seen', ['seen' => 0, 'total' => 1])
            ->assertJsonPath('items.0.comments_enabled', true);
    }

    public function test_a_post_goes_to_the_other_classes_picked(): void
    {
        $this->post_('3A', ['body' => '<p>Quiz tomorrow.</p>', 'also_class_ids' => [$this->publicId('3B')], 'comments_enabled' => false])
            ->assertCreated()
            ->assertJsonPath('classes', 2);

        $posts = DB::table('class_announcements')->orderBy('id')->get();
        $this->assertSame([$this->class['3A'], $this->class['3B']], $posts->pluck('year_section_subject_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([[0, 1], [0, 1]], $posts->map(fn ($post) => [(int) $post->comments_enabled, (int) $post->published])->all());
        $this->assertSame([[$this->juan->id], [$this->pedro->id]], $posts->map(fn ($post) => $this->told($post->id))->all());
    }

    public function test_only_the_teachers_own_classes_this_semester_can_be_picked(): void
    {
        foreach (['ethics', 'old', 'nstp'] as $other) {
            $this->post_('3A', ['body' => '<p>Hello</p>', 'also_class_ids' => [$this->publicId($other)]])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('also_class_ids');
        }
        $this->post_('3A', ['body' => '<p>Hello</p>', 'also_class_ids' => ['cls_00000000000000000000000000']])->assertUnprocessable();
        $this->assertSame(0, DB::table('class_announcements')->count());

        // The class itself, picked again, is posted to once.
        $this->post_('3A', ['body' => '<p>Hello</p>', 'also_class_ids' => [$this->publicId('3A')]])->assertJsonPath('classes', 1);
        $this->assertSame(1, DB::table('class_announcements')->count());
    }

    public function test_a_post_sent_again_goes_up_once(): void
    {
        $first = $this->post_('3A', ['body' => '<p>Quiz tomorrow.</p>', 'request_id' => 'abc', 'also_class_ids' => [$this->publicId('3B')]])->json();
        $this->post_('3A', ['body' => '<p>Quiz tomorrow.</p>', 'request_id' => 'abc', 'also_class_ids' => [$this->publicId('3B')]])
            ->assertCreated()
            ->assertExactJson($first);

        $this->assertSame(2, DB::table('class_announcements')->count());
        $this->assertSame(1, count($this->told($first['id'])));

        // The same words on another day are another post, and so is the same id in another class.
        $this->post_('3A', ['body' => '<p>Quiz tomorrow.</p>', 'request_id' => 'def'])->assertCreated();
        $this->post_('3B', ['body' => '<p>Quiz tomorrow.</p>', 'request_id' => 'abc'])->assertCreated();
        $this->assertSame(4, DB::table('class_announcements')->count());
    }

    public function test_a_post_still_being_sent_is_not_sent_again(): void
    {
        $lock = Cache::lock('app-post:'.sha1("{$this->ana->id}|{$this->class['3A']}|abc").':lock', 60);
        $this->assertTrue($lock->get());

        // The waiting takes no real time.
        Sleep::fake(syncWithCarbon: true);
        $this->post_('3A', ['body' => '<p>Quiz tomorrow.</p>', 'request_id' => 'abc'])
            ->assertConflict()
            ->assertJsonPath('code', 'POST_IN_PROGRESS');
        $this->assertSame(0, DB::table('class_announcements')->count());
    }

    public function test_an_empty_or_too_long_post_is_refused(): void
    {
        $this->post_('3A', ['body' => ' '])->assertUnprocessable()->assertJsonPath('errors.body.0', 'Write something to post.');
        foreach (['<p></p>', '<ul><li><p>&nbsp;</p></li></ul>'] as $empty) {
            $this->post_('3A', ['body' => $empty])->assertUnprocessable()->assertJsonPath('errors.body.0', 'Write something to announce.');
        }
        $this->post_('3A', ['body' => str_repeat('a', 20001)])->assertUnprocessable()
            ->assertJsonPath('errors.body.0', 'Keep the announcement under 20,000 characters.');
        $this->assertSame(0, DB::table('class_announcements')->count());
        $this->post_('3A', ['body' => '<p>'.str_repeat('a', 19000).'</p>'])->assertCreated();
        $this->post_('3A', ['body' => '<p>Hello</p>', 'request_id' => null])->assertUnprocessable();
    }

    public function test_formatting_and_links_are_kept_and_the_rest_is_cleaned_out(): void
    {
        // What the app's editor sends.
        $body = '<p>Bring <strong>your <em>ID</em></strong> and <u>a pen</u>.</p><p></p>'
            .'<ul><li><p>Laptop</p></li></ul><ol><li><p>Read <a target="_blank" rel="noopener noreferrer" href="https://x.test/a">this</a></p></li></ol>';
        $id = $this->post_('3A', ['body' => $body])->assertCreated()->json('id');

        $sent = $this->as($this->juan)->getJson($this->url('3A')."/{$id}")
            ->assertJsonPath('post.text', "Bring your ID and a pen.\n\n• Laptop\n\n• Read this")
            ->json('post.html');
        foreach (['<strong>your <em>ID</em></strong>', '<u>a pen</u>', '<p></p>', '<ul><li><p>Laptop</p></li></ul>', 'href="https://x.test/a"'] as $kept) {
            $this->assertStringContainsString($kept, $sent);
        }

        $id = $this->post_('3A', [
            'body' => '<h1 style="color:red">Hi</h1><script>alert(1)</script><img src=x onerror=alert(1)><p onclick="x()">1 &lt; 2 <a href="javascript:alert(1)">tap</a></p>',
        ])->assertCreated()->json('id');
        $sent = $this->as($this->juan)->getJson($this->url('3A')."/{$id}")->json('post.html');
        $this->assertDoesNotMatchRegularExpression('/<(?!\/?(p|a)\b)|script|onclick|onerror|javascript|style/i', $sent);
        $this->assertStringContainsString('1 &lt; 2', $sent);
    }

    public function test_a_teacher_edits_a_post(): void
    {
        $id = $this->post_('3A', ['body' => '<p>Quiz on Monday.</p>'])->json('id');

        $this->as($this->ana)->patchJson($this->url('3A')."/{$id}", ['body' => '<p>Quiz on Tuesday.</p>'])->assertOk();

        $this->as($this->juan)->getJson($this->url('3A')."/{$id}")
            ->assertJsonPath('post.text', 'Quiz on Tuesday.')
            ->assertJsonPath('post.edited', true);
        // Nobody is told again.
        $this->assertCount(1, $this->told($id));

        $this->as($this->ana)->patchJson($this->url('3A')."/{$id}", ['body' => ' '])
            ->assertJsonPath('errors.body.0', 'Write something to post.');
    }

    public function test_a_post_written_on_the_website_keeps_its_formatting_when_edited(): void
    {
        $id = $this->existing('3A', '<p><strong>Quiz</strong> on Monday</p><ul><li><p>Laptop</p></li></ul>');
        $html = $this->as($this->ana)->getJson($this->url('3A')."/{$id}")->json('post.html');

        $this->as($this->ana)->patchJson($this->url('3A')."/{$id}", ['body' => str_replace('Monday', 'Tuesday', $html)])->assertOk();

        $this->assertSame(
            '<p><strong>Quiz</strong> on Tuesday</p><ul><li><p>Laptop</p></li></ul>',
            DB::table('class_announcements')->find($id)->body
        );
    }

    public function test_a_teacher_turns_comments_off_and_on(): void
    {
        $id = $this->post_('3A', ['body' => '<p>Hello</p>'])->json('id');
        $canComment = fn () => $this->as($this->juan)->getJson($this->url('3A')."/{$id}")->json('can_comment');

        $this->assertTrue($canComment());
        $this->as($this->ana)->patchJson($this->url('3A')."/{$id}", ['comments_enabled' => false])->assertOk();
        $this->assertFalse($canComment());
        $this->as($this->juan)->postJson($this->url('3A')."/{$id}/comments", ['body' => 'Hi'])->assertForbidden();
        $this->as($this->ana)->patchJson($this->url('3A')."/{$id}", ['comments_enabled' => true])->assertOk();
        $this->assertTrue($canComment());

        // The text didn't change, so the post isn't marked as edited.
        $this->as($this->juan)->getJson($this->url('3A')."/{$id}")->assertJsonPath('post.edited', false);
    }

    public function test_the_app_cannot_pin_or_schedule_through_an_edit(): void
    {
        $id = $this->post_('3A', ['body' => '<p>Hello</p>'])->json('id');
        $draft = $this->existing('3A', '<p>Draft</p>', published: false);

        $this->as($this->ana)->patchJson($this->url('3A')."/{$id}", ['pinned' => true])->assertOk();
        $this->as($this->ana)->patchJson($this->url('3A')."/{$draft}", ['published' => true, 'body' => '<p>Draft 2</p>'])->assertOk();

        $this->assertNull(DB::table('class_announcements')->find($id)->pinned_at);
        $this->assertSame(['<p>Draft 2</p>', 0], [DB::table('class_announcements')->find($draft)->body, (int) DB::table('class_announcements')->find($draft)->published]);
    }

    public function test_deleting_a_post_takes_its_comments_alerts_and_files_with_it(): void
    {
        $id = $this->post_('3A', ['body' => '<p>Hello</p>'])->json('id');
        $kept = $this->post_('3A', ['body' => '<p>Stays</p>'])->json('id');
        $this->as($this->juan)->postJson($this->url('3A')."/{$id}/comments", ['body' => 'Hi'])->assertCreated();
        DB::table('classwork_files')->insert(['announcement_id' => $id, 'name' => 'a.pdf', 'drive_file_id' => 'drive-1']);
        $this->mock(ClassworkDrive::class, fn (MockInterface $drive) => $drive->shouldReceive('trash')->once()->with('drive-1'));

        $this->as($this->ana)->deleteJson($this->url('3A')."/{$id}")->assertOk()->assertJsonPath('deleted', true);

        $this->assertSame([$kept], DB::table('class_announcements')->pluck('id')->all());
        $this->assertSame([0, 0], [DB::table('class_announcement_comments')->count(), DB::table('classwork_files')->count()]);
        $this->assertSame([[], [$this->juan->id]], [$this->told($id), $this->told($kept)]);
        $this->as($this->ana)->deleteJson($this->url('3A')."/{$id}")
            ->assertNotFound()
            ->assertJsonPath('message', 'This post is no longer here.');
    }

    public function test_only_the_classs_teacher_can_post_edit_or_delete(): void
    {
        $id = $this->post_('3A', ['body' => '<p>Hello</p>'])->json('id');
        $send = ['body' => '<p>Mine now</p>', 'request_id' => 'x'];

        foreach ([[$this->juan, 403], [$this->rosa, 404]] as [$user, $status]) {
            $this->as($user)->postJson($this->url('3A'), $send)->assertStatus($status);
            $this->as($user)->patchJson($this->url('3A')."/{$id}", $send)->assertStatus($status);
            $this->as($user)->deleteJson($this->url('3A')."/{$id}")->assertStatus($status);
        }
        // A post is changed through its own class only, and NSTP classes have none.
        $this->as($this->ana)->patchJson($this->url('3B')."/{$id}", $send)->assertNotFound();
        $this->as($this->ana)->deleteJson($this->url('3B')."/{$id}")->assertNotFound();
        $this->as($this->ana)->postJson($this->url('nstp'), $send)->assertNotFound();
        $this->as($this->ana)->postJson($this->url('old'), $send)->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->postJson($this->url('3A'), $send)->assertUnauthorized();

        $this->assertSame(['<p>Hello</p>'], DB::table('class_announcements')->pluck('body')->all());
    }

    private function post_(string $class, array $data): TestResponse
    {
        static $sent = 0;

        return $this->as($this->ana)->postJson($this->url($class), ['request_id' => 'post-'.++$sent, ...$data]);
    }

    /** Who has an alert about a post. */
    private function told(int $postId): array
    {
        return DB::table('notifications')->where('type', 'announcement.posted')->where('subject_id', $postId)
            ->orderBy('notifiable_id')->pluck('notifiable_id')->map(fn ($id) => (int) $id)->all();
    }

    private function existing(string $class, string $body, bool $published = true): int
    {
        return DB::table('class_announcements')->insertGetId([
            'year_section_subject_id' => $this->class[$class], 'author_id' => $this->ana->id, 'body' => $body,
            'published' => $published, 'posted_at' => $published ? '2026-10-25 08:00:00' : null,
        ]);
    }

    private function url(string $class): string
    {
        return '/api/v1/classes/'.$this->publicId($class).'/posts';
    }

    private function publicId(string $class): string
    {
        return DB::table($class === 'nstp' ? 'nstp_section_schedules' : 'year_section_subjects')->where('id', $this->class[$class])->value('public_id');
    }

    private function as(User $user): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('sis-app')->plainTextToken);
    }

    private function person(string $idNo, string $role, string $first, string $last): User
    {
        $id = DB::table('users')->insertGetId([
            'user_id_no' => $idNo, 'user_role' => $role, 'email' => strtolower($idNo).'@example.test',
            'password' => Hash::make('OldPassword123'), 'password_change' => true, 'active' => true,
        ]);
        DB::table('user_information')->insert(['user_id' => $id, 'first_name' => $first, 'last_name' => $last]);

        return User::findOrFail($id);
    }

    private function seedSchool(): void
    {
        $this->ana = $this->person('FAC-0042', 'faculty', 'Ana', 'Lopez');
        $this->rosa = $this->person('FAC-0043', 'faculty', 'Rosa', 'Mendoza');
        $this->juan = $this->person('2023-00123', 'student', 'Juan', 'Dela Cruz');
        $this->pedro = $this->person('2023-00124', 'student', 'Pedro', 'Cruz');

        $semester = DB::table('semesters')->insertGetId(['semester_name' => 'First']);
        $lastYear = DB::table('school_years')->insertGetId(['semester_id' => $semester, 'start_year' => 2025, 'end_year' => 2026, 'is_current' => false]);
        $thisYear = DB::table('school_years')->insertGetId(['semester_id' => $semester, 'start_year' => 2026, 'end_year' => 2027, 'is_current' => true]);
        $course = DB::table('course')->insertGetId(['course_name' => 'Information Technology', 'course_name_abbreviation' => 'BSIT']);
        DB::table('subjects')->insert([
            ['id' => 1, 'type' => null, 'subject_code' => 'IT 201', 'descriptive_title' => 'Data Structures'],
            ['id' => 2, 'type' => 'gened', 'subject_code' => 'GE 8', 'descriptive_title' => 'Ethics'],
        ]);

        $section = fn (int $schoolYear, string $letter) => DB::table('year_section')->insertGetId([
            'school_year_id' => $schoolYear, 'course_id' => $course, 'year_level_id' => 3, 'section' => $letter,
        ]);
        $class = fn (int $section, User $teacher, int $subject) => DB::table('year_section_subjects')->insertGetId([
            'year_section_id' => $section, 'faculty_id' => $teacher->id, 'subject_id' => $subject,
            'day' => 'Monday', 'start_time' => '07:30', 'end_time' => '09:00',
        ]);
        [$a, $b] = [$section($thisYear, 'A'), $section($thisYear, 'B')];
        $component = DB::table('nstp_components')->insertGetId(['component_name' => 'cwts']);
        $nstpSection = DB::table('nstp_sections')->insertGetId(['nstp_component_id' => $component, 'school_year_id' => $thisYear, 'section' => 'A']);
        $this->class = [
            '3A' => $class($a, $this->ana, 1),
            '3B' => $class($b, $this->ana, 1),
            'ethics' => $class($a, $this->rosa, 2),
            'old' => $class($section($lastYear, 'A'), $this->ana, 1),
            'nstp' => DB::table('nstp_section_schedules')->insertGetId([
                'nstp_section_id' => $nstpSection, 'faculty_id' => $this->ana->id, 'day' => 'Saturday', 'start_time' => '08:00', 'end_time' => '11:00',
            ]),
        ];

        foreach ([[$this->juan, $a, '3A'], [$this->pedro, $b, '3B']] as [$student, $section, $taken]) {
            $enrolled = DB::table('enrolled_students')->insertGetId(['student_id' => $student->id, 'year_section_id' => $section]);
            DB::table('student_subjects')->insert(['enrolled_students_id' => $enrolled, 'year_section_subjects_id' => $this->class[$taken], 'dropped' => false]);
        }

        (require database_path('migrations/2026_12_01_100000_add_public_id_to_classes.php'))->up();
        PublicClassId::flush();
    }
}
