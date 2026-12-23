<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use App\Support\PublicClassId;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** The SIS mobile app's class list: GET /api/v1/classes. */
class ClassesTest extends TestCase
{
    private User $juan;      // student in BSIT-3A
    private User $pedro;     // his classmate
    private User $maria;     // enrolled last year only
    private User $ana;       // teaches Data Structures to 3A and 3B
    private User $rosa;      // teaches Ethics and Web Development
    private User $jose;      // NSTP instructor

    use UsesAppDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->travelTo(now()->setDate(2026, 10, 26)->setTime(12, 0));
        $this->seedSchool();
    }

    public function test_a_student_gets_the_classes_they_take_this_semester(): void
    {
        $response = $this->classes($this->juan)
            ->assertOk()
            ->assertJsonPath('term', ['semester' => 'First', 'start_year' => 2026, 'end_year' => 2027])
            ->assertJsonPath('section', 'BSIT-3A');

        $classes = collect($response->json('classes'))->keyBy('subject_code');

        // Web Development was dropped; Ana's 3B class and last year's aren't his.
        $this->assertEqualsCanonicalizing(['IT 201', 'GE 8', 'NSTP'], $classes->keys()->all());

        $this->assertSame([
            'id' => $classes['IT 201']['id'],
            'kind' => 'class',
            'subject_code' => 'IT 201',
            'title' => 'Data Structures',
            'section' => 'BSIT-3A',
            'teacher' => 'Ana Lopez',
            'meetings' => [
                ['days' => ['Monday'], 'start_time' => '07:30', 'end_time' => '09:00', 'room' => 'CL 2'],
                ['days' => ['Thursday'], 'start_time' => '13:00', 'end_time' => '14:30', 'room' => null],
            ],
            'student_count' => null,
            'new_announcements' => 1,
        ], $classes['IT 201']);
        $this->assertStringStartsWith('cls_', $classes['IT 201']['id']);
    }

    public function test_tba_schedules_come_out_as_null(): void
    {
        $ethics = collect($this->classes($this->juan)->json('classes'))->firstWhere('subject_code', 'GE 8');

        $this->assertSame([['days' => [], 'start_time' => null, 'end_time' => null, 'room' => null]], $ethics['meetings']);
        $this->assertSame('Rosa Mendoza', $ethics['teacher']);
        $this->assertSame(0, $ethics['new_announcements']);
    }

    public function test_days_and_times_are_read_however_the_schedule_writes_them(): void
    {
        // 3B meets "Tuesday-Thursday", "1:00 PM" to "2:30 PM".
        $threeB = collect($this->classes($this->ana)->json('classes'))->firstWhere('section', 'BSIT-3B');

        $this->assertSame([[
            'days' => ['Tuesday', 'Wednesday', 'Thursday'], 'start_time' => '13:00', 'end_time' => '14:30', 'room' => 'CL 2',
        ]], $threeB['meetings']);
    }

    public function test_a_students_nstp_class_is_the_nstp_schedule_they_are_assigned_to(): void
    {
        $nstp = collect($this->classes($this->juan)->json('classes'))->firstWhere('kind', 'nstp');

        $this->assertStringStartsWith('nstp_', $nstp['id']);
        $this->assertSame('NSTP – CWTS', $nstp['title']);
        $this->assertSame('CWTS-A', $nstp['section']);
        $this->assertSame('Jose Garcia', $nstp['teacher']);
        $this->assertSame([['days' => ['Saturday'], 'start_time' => '08:00', 'end_time' => '11:00', 'room' => null]], $nstp['meetings']);
        $this->assertSame(0, $nstp['new_announcements']);
    }

    public function test_a_teacher_gets_the_classes_they_teach_with_their_class_sizes(): void
    {
        $response = $this->classes($this->ana)
            ->assertOk()
            ->assertJsonPath('section', null)
            ->assertJsonPath('term.semester', 'First');

        $classes = collect($response->json('classes'))->keyBy('section');

        // Last year's class isn't listed, and dropped students don't count.
        $this->assertEqualsCanonicalizing(['BSIT-3A', 'BSIT-3B'], $classes->keys()->all());
        $this->assertSame(2, $classes['BSIT-3A']['student_count']);
        $this->assertSame(0, $classes['BSIT-3B']['student_count']);
        $this->assertNull($classes['BSIT-3A']['new_announcements']);
        $this->assertSame('Ana Lopez', $classes['BSIT-3A']['teacher']);
    }

    public function test_a_teacher_and_their_students_see_the_same_class_id(): void
    {
        $taught = collect($this->classes($this->ana)->json('classes'))->firstWhere('section', 'BSIT-3A');
        $taken = collect($this->classes($this->juan)->json('classes'))->firstWhere('subject_code', 'IT 201');

        $this->assertSame($taught['id'], $taken['id']);
    }

    public function test_nstp_instructors_get_their_nstp_classes(): void
    {
        $classes = $this->classes($this->jose)->assertOk()->json('classes');

        $this->assertCount(1, $classes);
        $this->assertSame('nstp', $classes[0]['kind']);
        $this->assertSame(1, $classes[0]['student_count']);
    }

    public function test_a_student_who_is_not_enrolled_this_semester_gets_an_empty_list(): void
    {
        $this->classes($this->maria)
            ->assertOk()
            ->assertJsonPath('classes', [])
            ->assertJsonPath('section', null)
            ->assertJsonPath('term.start_year', 2026);
    }

    public function test_the_list_needs_a_token(): void
    {
        $this->getJson('/api/v1/classes')->assertUnauthorized();
    }

    public function test_other_roles_are_turned_away_and_signed_out(): void
    {
        $registrar = $this->person('REG-0001', 'registrar', 'Liza', 'Garcia');
        $token = $registrar->createToken('sis-app')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/classes')
            ->assertForbidden()
            ->assertJsonPath('code', 'ROLE_NOT_ALLOWED');

        $this->assertSame(0, $registrar->tokens()->count());
    }

    public function test_accounts_that_must_change_their_password_get_no_list(): void
    {
        DB::table('users')->where('id', $this->juan->id)->update(['password_change' => false]);
        $token = $this->juan->createToken('sis-app')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/classes')
            ->assertForbidden()
            ->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
    }

    public function test_a_student_opens_one_of_their_classes(): void
    {
        $id = $this->idOf('IT 201');

        $this->as($this->juan)->getJson("/api/v1/classes/{$id}")
            ->assertOk()
            ->assertJsonPath('class.id', $id)
            ->assertJsonPath('class.title', 'Data Structures')
            ->assertJsonPath('class.teacher', 'Ana Lopez')
            ->assertJsonPath('class.new_announcements', 1);
    }

    public function test_a_class_that_is_not_yours_is_not_found(): void
    {
        $webDevelopment = DB::table('year_section_subjects')->where('subject_id', 2)->value('public_id');
        $ethics = $this->idOf('GE 8');

        // Juan dropped Web Development; Pedro never took Ethics; nobody has this ID.
        $this->as($this->juan)->getJson("/api/v1/classes/{$webDevelopment}")->assertNotFound();
        $this->as($this->pedro)->getJson("/api/v1/classes/{$ethics}")->assertNotFound();
        $this->as($this->juan)->getJson('/api/v1/classes/cls_00000000000000000000000000/posts')->assertNotFound();
    }

    public function test_a_student_reads_the_posts_and_they_stop_being_new(): void
    {
        $id = $this->idOf('IT 201');

        $this->as($this->juan)->getJson("/api/v1/classes/{$id}/posts")
            ->assertOk()
            ->assertJsonCount(2, 'items')
            // Newest first: Juan has seen the second post, not the first.
            ->assertJsonPath('items.0.text', 'Quiz on Monday.')
            ->assertJsonPath('items.0.author', 'Ana Lopez')
            ->assertJsonPath('items.0.new', false)
            ->assertJsonPath('items.1.new', true)
            ->assertJsonPath('items.0.seen', null)
            ->assertJsonPath('next_cursor', null);

        $this->as($this->juan)->postJson("/api/v1/classes/{$id}/posts/read")->assertOk();

        $this->as($this->juan)->getJson("/api/v1/classes/{$id}")->assertJsonPath('class.new_announcements', 0);
    }

    public function test_home_gets_the_newest_posts_across_the_students_classes(): void
    {
        $classOf = fn (int $subject) => DB::table('year_section_subjects')->where('subject_id', $subject)->orderBy('id')->value('id');
        $post = fn (int $classId, User $teacher, string $text, ?string $postedAt, array $more = []) => DB::table('class_announcements')->insertGetId([
            'year_section_subject_id' => $classId, 'author_id' => $teacher->id, 'body' => "<p>{$text}</p>",
            'published' => $postedAt !== null, 'posted_at' => $postedAt, ...$more,
        ]);
        $post($classOf(3), $this->rosa, 'Read chapter 2.', '2026-10-26 02:00:00');
        // Not his to see: a dropped class's, and a draft.
        $post($classOf(2), $this->rosa, 'Dropped class', '2026-10-26 03:00:00');
        $post($classOf(1), $this->ana, 'Draft', null);

        $items = $this->as($this->juan)->getJson('/api/v1/posts/latest')
            ->assertOk()
            ->assertJsonCount(3, 'items')
            ->assertJsonPath('items.0.excerpt', 'Read chapter 2.')
            ->assertJsonPath('items.0.author', 'Rosa Mendoza')
            ->assertJsonPath('items.0.class.subject_code', 'GE 8')
            ->assertJsonPath('items.0.posted_at', '2026-10-26T02:00:00+00:00')
            ->json('items');
        $this->assertSame(['GE 8', 'IT 201', 'IT 201'], array_column(array_column($items, 'class'), 'subject_code'));
        $this->assertSame($this->idOf('IT 201'), $items[1]['class']['id']);
        // He has seen the second of the two IT 201 posts, not the first.
        $this->assertSame([false, true], [$items[1]['new'], $items[2]['new']]);
    }

    public function test_a_scheduled_post_shows_on_home_once_its_time_comes(): void
    {
        DB::table('class_announcements')->insert([
            'year_section_subject_id' => DB::table('year_section_subjects')->where('subject_id', 3)->orderBy('id')->value('id'),
            'author_id' => $this->rosa->id, 'body' => '<p>Scheduled</p>', 'published' => false,
            'scheduled_at' => now()->utc()->addHour()->format('Y-m-d H:i:s'),
        ]);

        $this->as($this->juan)->getJson('/api/v1/posts/latest')->assertJsonCount(2, 'items');
        $this->travel(2)->hours();
        $this->as($this->juan)->getJson('/api/v1/posts/latest')->assertJsonPath('items.0.excerpt', 'Scheduled');
    }

    public function test_the_latest_posts_are_for_students_with_classes(): void
    {
        $this->as($this->ana)->getJson('/api/v1/posts/latest')->assertNotFound();
        // Not enrolled this semester.
        $this->as($this->maria)->getJson('/api/v1/posts/latest')->assertOk()->assertExactJson(['items' => []]);
    }

    public function test_opening_one_post_marks_only_that_post_as_seen(): void
    {
        $id = $this->idOf('IT 201');
        $extra = DB::table('class_announcements')->insertGetId([
            'year_section_subject_id' => DB::table('year_section_subjects')->where('subject_id', 1)->value('id'),
            'author_id' => $this->ana->id, 'body' => '<p>Bring your ID.</p>', 'published' => true, 'posted_at' => '2026-10-26 01:00:00',
        ]);
        foreach ([$this->juan, $this->pedro] as $student) {
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(), 'type' => 'announcement.posted',
                'notifiable_type' => $student->getMorphClass(), 'notifiable_id' => $student->id,
                'subject_type' => 'announcement', 'subject_id' => $extra, 'data' => '{}',
            ]);
        }

        $this->as($this->juan)->postJson("/api/v1/classes/{$id}/posts/{$extra}/read")->assertOk()->assertJsonPath('updated', 1);

        $this->as($this->juan)->getJson('/api/v1/posts/latest')
            ->assertJsonPath('items.0.id', $extra)
            ->assertJsonPath('items.0.new', false);
        // His other new post still counts, and so does Pedro's copy of this one.
        $this->as($this->juan)->getJson("/api/v1/classes/{$id}")->assertJsonPath('class.new_announcements', 1);
        $this->as($this->pedro)->getJson("/api/v1/classes/{$id}")->assertJsonPath('class.new_announcements', 3);
    }

    public function test_post_text_keeps_paragraphs_and_lists(): void
    {
        DB::table('class_announcements')->insert([
            'year_section_subject_id' => DB::table('year_section_subjects')->where('subject_id', 1)->value('id'),
            'author_id' => $this->ana->id, 'published' => true, 'posted_at' => '2026-10-26 01:00:00',
            'body' => '<p>Bring these &amp; be on time:</p><ul><li>Laptop</li><li>ID</li></ul><p>See you!</p>',
        ]);

        $this->as($this->juan)->getJson('/api/v1/classes/'.$this->idOf('IT 201').'/posts')
            ->assertJsonPath('items.0.text', "Bring these & be on time:\n• Laptop\n• ID\n\nSee you!");
    }

    public function test_a_teacher_sees_how_many_students_saw_each_post(): void
    {
        $this->as($this->ana)->getJson('/api/v1/classes/'.$this->idOf('IT 201', $this->ana).'/posts')
            ->assertOk()
            ->assertJsonPath('items.0.seen', ['seen' => 1, 'total' => 2])
            ->assertJsonPath('items.1.seen', ['seen' => 0, 'total' => 2])
            ->assertJsonPath('items.0.new', false);
    }

    public function test_a_student_sees_their_own_attendance(): void
    {
        $class = DB::table('year_section_subjects')->where('subject_id', 1)->where('year_section_id', 1)->value('id');
        $juans = DB::table('student_subjects')->where('year_section_subjects_id', $class)->orderBy('id')->value('id');
        foreach ([['2026-10-19', 'present'], ['2026-10-22', 'late'], ['2026-10-23', 'absent']] as $i => [$date, $status]) {
            $session = DB::table('attendance_sessions')->insertGetId([
                'year_section_subject_id' => $class, 'attendance_date' => $date, 'session_number' => 1, 'period' => 'midterm', 'status' => 'closed',
            ]);
            DB::table('attendance_records')->insert(['attendance_session_id' => $session, 'student_subject_id' => $juans, 'status' => $status]);
        }

        $this->as($this->juan)->getJson('/api/v1/classes/'.$this->idOf('IT 201').'/attendance')
            ->assertOk()
            ->assertJsonPath('periods.0.period', 'midterm')
            ->assertJsonPath('periods.0.totals.present', 1)
            ->assertJsonPath('periods.0.totals.late', 1)
            ->assertJsonPath('periods.0.totals.absent', 1)
            ->assertJsonPath('periods.0.totals.rate', 67)
            ->assertJsonPath('periods.0.meetings.0.date', '2026-10-23');
    }

    public function test_a_teacher_gets_the_students_in_their_class(): void
    {
        $this->as($this->ana)->getJson('/api/v1/classes/'.$this->idOf('IT 201', $this->ana).'/students')
            ->assertOk()
            // By last name; Pedro's dropped 3B class isn't this one.
            ->assertJsonPath('students', [
                ['id' => (string) $this->pedro->id, 'id_number' => '2023-00124', 'name' => 'Pedro Cruz', 'first_name' => 'Pedro', 'middle_name' => null, 'last_name' => 'Cruz'],
                ['id' => (string) $this->juan->id, 'id_number' => '2023-00123', 'name' => 'Juan Dela Cruz', 'first_name' => 'Juan', 'middle_name' => null, 'last_name' => 'Dela Cruz'],
            ]);
    }

    public function test_names_typed_in_capitals_come_out_capitalized_with_a_middle_initial(): void
    {
        DB::table('user_information')->where('user_id', $this->ana->id)
            ->update(['first_name' => 'ANA', 'middle_name' => 'TORRES', 'last_name' => 'LOPEZ']);
        DB::table('user_information')->where('user_id', $this->juan->id)
            ->update(['first_name' => 'juan', 'middle_name' => 'diaz', 'last_name' => 'DELA CRUZ']);

        // The teacher in the student's class list.
        $dataStructures = collect($this->classes($this->juan)->json('classes'))->firstWhere('subject_code', 'IT 201');
        $this->assertSame('Ana T. Lopez', $dataStructures['teacher']);

        // The teacher's list of students: the name, and its parts for "Dela Cruz, Juan D.".
        $this->as($this->ana)->getJson('/api/v1/classes/'.$this->idOf('IT 201', $this->ana).'/students')
            ->assertOk()
            ->assertJsonPath('students.1.name', 'Juan D. Dela Cruz')
            ->assertJsonPath('students.1.first_name', 'Juan')
            ->assertJsonPath('students.1.middle_name', 'Diaz')
            ->assertJsonPath('students.1.last_name', 'Dela Cruz');

        // A comment's author and the person a reply answers.
        $postId = DB::table('class_announcements')->orderBy('id')->value('id');
        $comment = DB::table('class_announcement_comments')->insertGetId([
            'announcement_id' => $postId, 'user_id' => $this->juan->id, 'body' => 'Open notes?', 'created_at' => '2026-10-25 01:00:00',
        ]);
        DB::table('class_announcement_comments')->insert([
            'announcement_id' => $postId, 'parent_id' => $comment, 'user_id' => $this->ana->id, 'reply_to_user_id' => $this->juan->id,
            'body' => 'No.', 'created_at' => '2026-10-25 02:00:00',
        ]);
        $this->as($this->juan)->getJson('/api/v1/classes/'.$this->idOf('IT 201')."/posts/{$postId}")
            ->assertOk()
            ->assertJsonPath('comments.0.author', 'Juan D. Dela Cruz')
            ->assertJsonPath('comments.0.replies.0.author', 'Ana T. Lopez')
            ->assertJsonPath('comments.0.replies.0.reply_to', 'Juan D. Dela Cruz');

        // The signed-in person's own name parts.
        $this->as($this->juan)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.first_name', 'Juan')
            ->assertJsonPath('user.middle_name', 'Diaz')
            ->assertJsonPath('user.last_name', 'Dela Cruz');
    }

    public function test_a_student_opens_a_post_with_its_comments_and_replies(): void
    {
        $postId = DB::table('class_announcements')->orderBy('id')->value('id');
        $comment = DB::table('class_announcement_comments')->insertGetId([
            'announcement_id' => $postId, 'user_id' => $this->pedro->id, 'body' => 'Is it open notes?', 'created_at' => '2026-10-25 01:00:00',
        ]);
        DB::table('class_announcement_comments')->insert([
            'announcement_id' => $postId, 'parent_id' => $comment, 'user_id' => $this->ana->id, 'reply_to_user_id' => $this->pedro->id,
            'body' => 'No, closed notes.', 'created_at' => '2026-10-25 02:00:00',
        ]);

        $this->as($this->juan)->getJson('/api/v1/classes/'.$this->idOf('IT 201')."/posts/{$postId}")
            ->assertOk()
            ->assertJsonPath('post.id', $postId)
            ->assertJsonPath('post.text', 'Quiz on Monday.')
            ->assertJsonPath('post.comments_count', 2)
            ->assertJsonPath('post.new', true)
            ->assertJsonPath('comments.0.text', 'Is it open notes?')
            ->assertJsonPath('comments.0.author', 'Pedro Cruz')
            ->assertJsonPath('comments.0.mine', false)
            ->assertJsonPath('comments.0.replies.0.text', 'No, closed notes.')
            ->assertJsonPath('comments.0.replies.0.by_teacher', true)
            ->assertJsonPath('comments.0.replies.0.reply_to', 'Pedro Cruz')
            ->assertJsonPath('can_comment', true)
            ->assertJsonPath('seen_by', null);
    }

    public function test_a_teacher_sees_who_has_seen_a_post_by_last_name(): void
    {
        $second = DB::table('class_announcements')->orderByDesc('id')->value('id');

        $this->as($this->ana)->getJson('/api/v1/classes/'.$this->idOf('IT 201', $this->ana)."/posts/{$second}")
            ->assertOk()
            ->assertJsonPath('post.seen', ['seen' => 1, 'total' => 2])
            ->assertJsonPath('seen_by.seen', [['first_name' => 'Juan', 'middle_name' => null, 'last_name' => 'Dela Cruz']])
            ->assertJsonPath('seen_by.not_seen', [['first_name' => 'Pedro', 'middle_name' => null, 'last_name' => 'Cruz']]);
    }

    public function test_a_student_comments_and_replies_to_a_post(): void
    {
        $postId = DB::table('class_announcements')->orderBy('id')->value('id');
        $url = '/api/v1/classes/'.$this->idOf('IT 201')."/posts/{$postId}";

        $comment = $this->as($this->pedro)->postJson("{$url}/comments", ['body' => '  Is it open notes?  '])
            ->assertCreated()
            ->json('id');
        $this->as($this->juan)->postJson("{$url}/comments", ['body' => 'Yes, one page.', 'parent_id' => $comment, 'mention' => true])
            ->assertCreated()
            ->assertJsonPath('parent_id', $comment);

        $this->as($this->juan)->getJson($url)
            ->assertJsonPath('post.comments_count', 2)
            ->assertJsonPath('comments.0.text', 'Is it open notes?')
            ->assertJsonPath('comments.0.mine', false)
            ->assertJsonPath('comments.0.can_delete', false)
            ->assertJsonPath('comments.0.replies.0.text', 'Yes, one page.')
            ->assertJsonPath('comments.0.replies.0.reply_to', 'Pedro Cruz')
            ->assertJsonPath('comments.0.replies.0.mine', true)
            ->assertJsonPath('comments.0.replies.0.can_delete', true);
    }

    public function test_an_empty_comment_is_refused(): void
    {
        $postId = DB::table('class_announcements')->orderBy('id')->value('id');

        $this->as($this->juan)->postJson('/api/v1/classes/'.$this->idOf('IT 201')."/posts/{$postId}/comments", ['body' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');
    }

    public function test_students_cannot_comment_when_comments_are_off_but_the_teacher_can(): void
    {
        $postId = DB::table('class_announcements')->orderBy('id')->value('id');
        DB::table('class_announcements')->where('id', $postId)->update(['comments_enabled' => false]);

        $this->as($this->juan)->postJson('/api/v1/classes/'.$this->idOf('IT 201')."/posts/{$postId}/comments", ['body' => 'Hello'])
            ->assertForbidden();
        $this->as($this->juan)->getJson('/api/v1/classes/'.$this->idOf('IT 201')."/posts/{$postId}")
            ->assertJsonPath('can_comment', false);
        $this->as($this->ana)->postJson('/api/v1/classes/'.$this->idOf('IT 201', $this->ana)."/posts/{$postId}/comments", ['body' => 'Reminder: bring IDs.'])
            ->assertCreated();
    }

    public function test_students_delete_only_their_own_comments_and_the_teacher_any(): void
    {
        $postId = DB::table('class_announcements')->orderBy('id')->value('id');
        $add = fn (User $user, string $body) => DB::table('class_announcement_comments')->insertGetId([
            'announcement_id' => $postId, 'user_id' => $user->id, 'body' => $body, 'created_at' => '2026-10-25 01:00:00',
        ]);
        [$juans, $pedros] = [$add($this->juan, 'Mine'), $add($this->pedro, 'Not Juan\'s')];
        $url = fn (User $as, int $comment) => '/api/v1/classes/'.$this->idOf('IT 201', $as)."/posts/{$postId}/comments/{$comment}";

        $this->as($this->juan)->deleteJson($url($this->juan, $pedros))->assertForbidden();
        $this->as($this->juan)->deleteJson($url($this->juan, $juans))->assertOk();
        $this->as($this->ana)->deleteJson($url($this->ana, $pedros))->assertOk();

        $this->assertSame(0, DB::table('class_announcement_comments')->count());
    }

    public function test_students_cannot_open_a_post_that_is_not_out_yet(): void
    {
        $draft = DB::table('class_announcements')->insertGetId([
            'year_section_subject_id' => DB::table('year_section_subjects')->where('subject_id', 1)->value('id'),
            'author_id' => $this->ana->id, 'body' => '<p>Draft</p>', 'published' => false,
        ]);

        $this->as($this->juan)->getJson('/api/v1/classes/'.$this->idOf('IT 201')."/posts/{$draft}")->assertNotFound();
        $this->as($this->ana)->getJson('/api/v1/classes/'.$this->idOf('IT 201', $this->ana)."/posts/{$draft}")
            ->assertOk()
            ->assertJsonPath('post.published', false)
            ->assertJsonPath('comments', [])
            ->assertJsonPath('seen_by', null);
    }

    public function test_attendance_is_for_students_and_the_class_list_for_teachers(): void
    {
        $this->as($this->ana)->getJson('/api/v1/classes/'.$this->idOf('IT 201', $this->ana).'/attendance')->assertNotFound();
        $this->as($this->juan)->getJson('/api/v1/classes/'.$this->idOf('IT 201').'/students')->assertNotFound();
        // NSTP classes have no posts in the app.
        $nstp = collect($this->classes($this->juan)->json('classes'))->firstWhere('kind', 'nstp')['id'];
        $this->as($this->juan)->getJson("/api/v1/classes/{$nstp}/posts")->assertNotFound();
    }

    /** A request signed in as this person. */
    private function as(User $user): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('sis-app')->plainTextToken);
    }

    /**
     * The ID of one of the person's classes (Juan's by default) by subject code.
     * It signs in as that person to read their list, so for a request as someone
     * else, get the ID first: `$this->as($other)->getJson(...idOf(...))` runs as() first.
     */
    private function idOf(string $subjectCode, ?User $user = null): string
    {
        return collect($this->classes($user ?? $this->juan)->json('classes'))
            ->firstWhere('subject_code', $subjectCode)['id'];
    }

    private function classes(User $user): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('sis-app')->plainTextToken)->getJson('/api/v1/classes');
    }

    private function person(string $idNo, string $role, string $first, string $last): User
    {
        $id = DB::table('users')->insertGetId([
            'user_id_no' => $idNo, 'user_role' => $role, 'email' => strtolower($idNo).'@example.test',
            'password' => Hash::make('OldPassword123'), 'password_change' => true, 'active' => true,
            'created_at' => '2026-10-26 09:00:00', 'updated_at' => '2026-10-26 09:00:00',
        ]);
        DB::table('user_information')->insert(['user_id' => $id, 'first_name' => $first, 'last_name' => $last]);

        return User::findOrFail($id);
    }

    private function seedSchool(): void
    {
        $this->juan = $this->person('2023-00123', 'student', 'Juan', 'Dela Cruz');
        $this->pedro = $this->person('2023-00124', 'student', 'Pedro', 'Cruz');
        $this->maria = $this->person('2022-00456', 'student', 'Maria', 'Reyes');
        $this->ana = $this->person('FAC-0042', 'faculty', 'Ana', 'Lopez');
        $this->rosa = $this->person('FAC-0043', 'faculty', 'Rosa', 'Mendoza');
        $this->jose = $this->person('NSTP-0001', 'nstp_faculty', 'Jose', 'Garcia');

        $semester = DB::table('semesters')->insertGetId(['semester_name' => 'First']);
        $lastYear = DB::table('school_years')->insertGetId(['semester_id' => $semester, 'start_year' => 2025, 'end_year' => 2026, 'is_current' => false]);
        $thisYear = DB::table('school_years')->insertGetId(['semester_id' => $semester, 'start_year' => 2026, 'end_year' => 2027, 'is_current' => true]);
        $course = DB::table('course')->insertGetId(['course_name' => 'Bachelor of Science in Information Technology', 'course_name_abbreviation' => 'BSIT']);

        $section = fn (int $schoolYear, string $letter) => DB::table('year_section')->insertGetId([
            'school_year_id' => $schoolYear, 'course_id' => $course, 'year_level_id' => 3, 'section' => $letter,
        ]);
        [$threeA, $threeB, $oldThreeA] = [$section($thisYear, 'A'), $section($thisYear, 'B'), $section($lastYear, 'A')];

        $enroll = fn (User $student, int $section) => DB::table('enrolled_students')->insertGetId([
            'student_id' => $student->id, 'year_section_id' => $section,
        ]);
        [$juan, $pedro, $maria] = [$enroll($this->juan, $threeA), $enroll($this->pedro, $threeA), $enroll($this->maria, $oldThreeA)];

        DB::table('subjects')->insert([
            ['id' => 1, 'type' => null, 'subject_code' => 'IT 201', 'descriptive_title' => 'Data Structures'],
            ['id' => 2, 'type' => null, 'subject_code' => 'IT 202', 'descriptive_title' => 'Web Development'],
            ['id' => 3, 'type' => 'gened', 'subject_code' => 'GE 8', 'descriptive_title' => 'Ethics'],
            ['id' => 4, 'type' => 'nstp', 'subject_code' => 'NSTP 1', 'descriptive_title' => 'National Service Training Program 1'],
        ]);
        DB::table('rooms')->insert(['id' => 1, 'room_name' => 'CL 2']);

        $class = fn (int $section, ?User $teacher, int $subject, string $day, string $start = '07:30', string $end = '09:00', ?int $room = 1) => DB::table('year_section_subjects')->insertGetId([
            'year_section_id' => $section, 'faculty_id' => $teacher?->id, 'room_id' => $room, 'subject_id' => $subject,
            'day' => $day, 'start_time' => $start, 'end_time' => $end,
        ]);
        $dataStructures = $class($threeA, $this->ana, 1, 'Monday');
        $dataStructuresB = $class($threeB, $this->ana, 1, 'Tuesday-Thursday', '1:00 PM', '2:30 PM');
        $webDevelopment = $class($threeA, $this->rosa, 2, 'Tuesday');
        $ethics = $class($threeA, $this->rosa, 3, 'TBA', 'TBA', 'TBA', null);
        $nstpSubject = $class($threeA, null, 4, 'TBA', 'TBA', 'TBA', null);
        $lastYearsEthics = $class($oldThreeA, $this->ana, 3, 'Friday');

        DB::table('subject_secondary_schedule')->insert([
            'year_section_subjects_id' => $dataStructures, 'room_id' => null, 'day' => 'Thursday', 'start_time' => '13:00', 'end_time' => '14:30',
        ]);

        $take = fn (int $enrollment, int $classId, bool $dropped = false) => DB::table('student_subjects')->insertGetId([
            'enrolled_students_id' => $enrollment, 'year_section_subjects_id' => $classId, 'dropped' => $dropped,
        ]);
        $take($juan, $dataStructures);
        $take($juan, $webDevelopment, dropped: true);
        $take($juan, $ethics);
        $juanNstp = $take($juan, $nstpSubject);
        $take($pedro, $dataStructures);
        $take($pedro, $dataStructuresB, dropped: true);
        $take($maria, $lastYearsEthics);

        // Stored in lowercase, as the NSTP migration seeds it.
        $component = DB::table('nstp_components')->insertGetId(['component_name' => 'cwts']);
        $nstpSection = DB::table('nstp_sections')->insertGetId(['nstp_component_id' => $component, 'school_year_id' => $thisYear, 'section' => 'A']);
        $schedule = DB::table('nstp_section_schedules')->insertGetId([
            'nstp_section_id' => $nstpSection, 'faculty_id' => $this->jose->id, 'day' => 'Saturday', 'start_time' => '08:00', 'end_time' => '11:00',
        ]);
        DB::table('student_subject_nstp_schedule')->insert(['student_subject_id' => $juanNstp, 'nstp_section_schedule_id' => $schedule]);

        // Two posts in Data Structures: Juan has seen one, Pedro neither.
        $post = fn () => DB::table('class_announcements')->insertGetId([
            'year_section_subject_id' => $dataStructures, 'author_id' => $this->ana->id, 'body' => '<p>Quiz on Monday.</p>',
            'published' => true, 'posted_at' => '2026-10-25 08:00:00',
        ]);
        [$first, $second] = [$post(), $post()];
        $tell = fn (User $student, int $postId, ?string $readAt) => DB::table('notifications')->insert([
            'id' => (string) Str::uuid(), 'type' => 'announcement.posted',
            'notifiable_type' => $this->juan->getMorphClass(), 'notifiable_id' => $student->id,
            'subject_type' => 'announcement', 'subject_id' => $postId, 'data' => '{}', 'read_at' => $readAt,
        ]);
        $tell($this->juan, $first, null);
        $tell($this->juan, $second, '2026-10-25 09:00:00');
        $tell($this->pedro, $first, null);
        $tell($this->pedro, $second, null);

        // Existing classes get their public IDs from the migration.
        (require database_path('migrations/2026_12_01_100000_add_public_id_to_classes.php'))->up();
        PublicClassId::flush();
    }
}
