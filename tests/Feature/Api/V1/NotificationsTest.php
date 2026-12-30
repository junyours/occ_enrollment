<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use App\Notifications\AbsenceNotice;
use App\Notifications\AnnouncementCommented;
use App\Notifications\AnnouncementCommentReplied;
use App\Notifications\AnnouncementPosted;
use App\Notifications\FeedbackGiven;
use App\Notifications\GradesReleased;
use App\Notifications\GradeUploadClosing;
use App\Notifications\SisNotification;
use App\Support\PublicClassId;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Api\V1\Concerns\UsesAppDatabase;
use Tests\TestCase;

/** The SIS mobile app's Alerts: /api/v1/notifications. */
class NotificationsTest extends TestCase
{
    use UsesAppDatabase;

    private User $juan;    // student in Data Structures this semester, Ethics last year
    private User $pedro;   // his classmate
    private User $ana;     // teaches both
    private int $class;
    private int $oldClass;
    private int $post;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAppDatabase();
        $this->travelTo(now()->setDate(2026, 10, 26)->setTime(12, 0));
        $this->seedClasses();
    }

    public function test_a_student_gets_their_alerts_newest_first_with_what_each_opens(): void
    {
        $this->tell($this->juan, new AnnouncementPosted($this->post, $this->class, 'IT 201', 'Quiz on Monday.', $this->teacher()), minutesAgo: 50);
        $this->tell($this->juan, new AbsenceNotice(1, $this->class, 'Data Structures', 'BSIT-3A', ['2026-10-19', '2026-10-22'], $this->teacher()), minutesAgo: 40);
        $this->tell($this->juan, new FeedbackGiven(5, $this->class, 9, 'Lab 1', 'IT 201', 'Nice work.', $this->teacher()), minutesAgo: 30);
        $this->tell($this->juan, new GradesReleased($this->class, 'midterm', 'Data Structures'), minutesAgo: 20);
        $this->tell($this->pedro, new GradesReleased($this->class, 'midterm', 'Data Structures'), minutesAgo: 10);

        $response = $this->as($this->juan)->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('next_cursor', null);
        $id = $this->publicId($this->class);

        $this->assertSame(
            ['grades.released', 'classwork.feedback', 'attendance.absence_notice', 'announcement.posted'],
            array_column($response->json('items'), 'type'),
        );
        $this->assertSame([
            ['screen' => 'enrollment.record', 'params' => ['class_id' => $id, 'period' => 'midterm']],
            ['screen' => 'class.assignment', 'params' => ['class_id' => $id, 'assignment_id' => 9]],
            ['screen' => 'class.attendance', 'params' => ['class_id' => $id]],
            ['screen' => 'class.announcements', 'params' => ['class_id' => $id, 'announcement_id' => $this->post]],
        ], array_column($response->json('items'), 'link'));

        $response->assertJsonPath('items.0.title', 'Midterm grade released')
            ->assertJsonPath('items.0.category', 'grades')
            ->assertJsonPath('items.0.actor', null)
            ->assertJsonPath('items.0.read', false)
            ->assertJsonPath('items.0.created_at', '2026-10-26T11:40:00+08:00')
            ->assertJsonPath('items.3.title', 'New announcement · IT 201')
            ->assertJsonPath('items.3.body', 'Quiz on Monday.')
            // As the app shows names, however the SIS has it ("ANA").
            ->assertJsonPath('items.3.actor', 'Ana T. Lopez')
            ->assertJsonPath('items.3.by_teacher', true);
    }

    public function test_a_teacher_gets_comments_and_grade_reminders(): void
    {
        $this->tell($this->ana, new GradeUploadClosing(1, 'midterm', 1, 2, 'Oct 27, 2026, 5:00 PM'), minutesAgo: 20);
        $this->tell($this->ana, new AnnouncementCommented($this->post, $this->class, 'IT 201', 'Is it open notes?', $this->student()), minutesAgo: 10);

        $this->as($this->ana)->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.type', 'announcement.commented')
            ->assertJsonPath('items.0.body', 'Pedro Cruz: Is it open notes?')
            ->assertJsonPath('items.0.comment', ['post_id' => $this->post, 'class' => 'IT 201', 'text' => 'Is it open notes?'])
            ->assertJsonPath('items.0.by_teacher', false)
            ->assertJsonPath('items.0.link.params.class_id', $this->publicId($this->class))
            ->assertJsonPath('items.1.type', 'grades.upload_closing')
            ->assertJsonPath('items.1.comment', null)
            ->assertJsonPath('items.1.link.screen', 'classes');
    }

    public function test_a_class_no_longer_on_the_list_opens_nothing(): void
    {
        $this->tell($this->juan, new AnnouncementPosted($this->post, $this->oldClass, 'GE 8', 'See you next year.', $this->teacher()), minutesAgo: 20);
        $this->tell($this->juan, new GradesReleased($this->oldClass, 'final', 'Ethics'), minutesAgo: 10);

        $this->as($this->juan)->getJson('/api/v1/notifications')
            ->assertOk()
            // Grades from any semester stay on the student's record.
            ->assertJsonPath('items.0.link', ['screen' => 'enrollment.record', 'params' => ['class_id' => null, 'period' => 'final']])
            ->assertJsonPath('items.1.title', 'New announcement · GE 8')
            ->assertJsonPath('items.1.link', null);
    }

    public function test_older_alerts_come_a_page_at_a_time_without_repeats(): void
    {
        // All at the same second, as when grades come out for every class.
        for ($count = 0; $count < 45; $count++) {
            $this->tell($this->juan, new GradesReleased($this->class, 'midterm', "Class {$count}"), minutesAgo: 5);
        }

        $ids = collect();
        $cursor = null;
        foreach ([20, 20, 5] as $size) {
            $page = $this->as($this->juan)->getJson('/api/v1/notifications'.($cursor ? '?cursor='.urlencode($cursor) : ''))->assertOk()->assertJsonCount($size, 'items');
            // New ones meanwhile don't push older ones onto the next page.
            $this->tell($this->juan, new GradesReleased($this->class, 'final', 'Later'), minutesAgo: 0);
            $ids->push(...array_column($page->json('items'), 'id'));
            $cursor = $page->json('next_cursor');
        }

        $this->assertNull($cursor);
        $this->assertCount(45, $ids->unique());
    }

    public function test_reading_some_and_then_all(): void
    {
        $this->tell($this->juan, new GradesReleased($this->class, 'midterm', 'Data Structures'), minutesAgo: 30);
        $this->tell($this->juan, new AnnouncementPosted($this->post, $this->class, 'IT 201', 'Quiz on Monday.', $this->teacher()), minutesAgo: 20);
        $this->tell($this->juan, new AnnouncementCommentReplied($this->post, $this->class, 'IT 201', 'No, closed notes.', $this->teacher()), minutesAgo: 10);
        $this->tell($this->pedro, new GradesReleased($this->class, 'midterm', 'Data Structures'), minutesAgo: 10);
        $items = $this->as($this->juan)->getJson('/api/v1/notifications')->json('items');

        $this->as($this->juan)->getJson('/api/v1/notifications/counts')->assertOk()->assertJsonPath('unread', 3);
        $this->as($this->juan)->postJson('/api/v1/notifications/read', ['ids' => [$items[1]['id'], $items[2]['id']]])->assertOk()->assertJsonPath('updated', 2);
        $this->as($this->juan)->getJson('/api/v1/notifications/counts')->assertJsonPath('unread', 1);
        $this->as($this->juan)->getJson('/api/v1/notifications')->assertJsonPath('items.2.read', true)->assertJsonPath('items.0.read', false);

        // Not somebody else's.
        $this->as($this->pedro)->postJson('/api/v1/notifications/read', ['ids' => [$items[0]['id']]])->assertOk()->assertJsonPath('updated', 0);
        $this->as($this->juan)->postJson('/api/v1/notifications/read', ['ids' => ['not-an-id']])->assertUnprocessable();
        $this->as($this->juan)->postJson('/api/v1/notifications/read')->assertUnprocessable();

        $this->as($this->juan)->postJson('/api/v1/notifications/read-all')->assertOk()->assertJsonPath('updated', 1);
        $this->as($this->juan)->getJson('/api/v1/notifications/counts')->assertJsonPath('unread', 0);
        $this->as($this->pedro)->getJson('/api/v1/notifications/counts')->assertJsonPath('unread', 1);
    }

    public function test_an_nstp_sections_students_hear_once_about_their_own_class(): void
    {
        // Juan takes NSTP with this semester's class, Pedro with another, and only they are in the section.
        DB::table('nstp_components')->insert(['id' => 1, 'component_name' => 'cwts']);
        DB::table('nstp_sections')->insert(['id' => 5, 'nstp_component_id' => 1, 'school_year_id' => 2, 'section' => 'B']);
        DB::table('nstp_section_schedules')->insert(['id' => 7, 'nstp_section_id' => 5]);
        $taken = fn (User $student, int $class) => DB::table('student_subjects as ss')
            ->join('enrolled_students as e', 'e.id', '=', 'ss.enrolled_students_id')
            ->where(['e.student_id' => $student->id, 'ss.year_section_subjects_id' => $class])->value('ss.id');
        foreach ([$taken($this->juan, $this->class), $taken($this->pedro, $this->oldClass)] as $id) {
            DB::table('student_subject_nstp_schedule')->insert(['student_subject_id' => $id, 'nstp_section_schedule_id' => 7]);
        }

        $notices = app(\App\Services\GradeReleaseNotices::class);
        $this->assertSame(2, $notices->sendNstp(5, 'midterm'));
        // Taken back and deployed again.
        $this->assertSame(0, $notices->sendNstp(5, 'midterm'));

        $this->as($this->juan)->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.body', 'Your midterm grade in Data Structures is now available.');
        $this->as($this->pedro)->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.body', 'Your midterm grade in Ethics is now available.');

        // A regular class still tells everyone who takes it.
        $this->assertSame(1, $notices->send($this->class, 'midterm'));
    }

    public function test_opening_a_post_clears_every_alert_about_it(): void
    {
        // Pedro commented twice; Ana also has a reminder about something else.
        $this->tell($this->ana, new AnnouncementCommented($this->post, $this->class, 'IT 201', 'Is it open notes?', $this->student()), minutesAgo: 20);
        $this->tell($this->ana, new AnnouncementCommented($this->post, $this->class, 'IT 201', 'And calculators?', $this->student()), minutesAgo: 10);
        $this->tell($this->ana, new GradeUploadClosing(1, 'midterm', 1, 2, 'Oct 27, 2026, 5:00 PM'), minutesAgo: 5);
        $url = "/api/v1/classes/{$this->publicId($this->class)}/posts/{$this->post}";

        $this->as($this->ana)->getJson($url)->assertOk()->assertJsonPath('unread_alerts', true)->assertJsonPath('post.new', false);
        $this->as($this->ana)->postJson("{$url}/read")->assertOk()->assertJsonPath('updated', 2);
        $this->as($this->ana)->getJson($url)->assertJsonPath('unread_alerts', false);
        $this->as($this->ana)->getJson('/api/v1/notifications/counts')->assertJsonPath('unread', 1);
    }

    public function test_a_scheduled_post_alerts_the_class_once_its_time_comes(): void
    {
        DB::table('class_announcements')->insert([
            'year_section_subject_id' => $this->class, 'author_id' => $this->ana->id, 'body' => '<p>Class starts at 8.</p>',
            // 11:59 AM in Manila.
            'published' => false, 'scheduled_at' => '2026-10-26 03:59:00',
        ]);

        $this->as($this->juan)->getJson('/api/v1/notifications/counts')->assertOk()->assertJsonPath('unread', 1);
        $this->as($this->juan)->getJson('/api/v1/notifications')->assertJsonPath('items.0.body', 'Class starts at 8.');
    }

    public function test_alerts_need_a_token(): void
    {
        $this->getJson('/api/v1/notifications')->assertUnauthorized();
        $this->getJson('/api/v1/notifications/counts')->assertUnauthorized();
        $this->postJson('/api/v1/notifications/read-all')->assertUnauthorized();
    }

    /** Sends a notification the SIS's own way, some minutes ago. */
    private function tell(User $user, SisNotification $notification, int $minutesAgo): void
    {
        $now = now();
        $this->travelTo($now->copy()->subMinutes($minutesAgo));
        $user->notify($notification);
        $this->travelTo($now);
    }

    private function teacher(): array
    {
        return ['id' => $this->ana->id, 'name' => 'ANA LOPEZ'];
    }

    private function student(): array
    {
        return ['id' => $this->pedro->id, 'name' => 'Pedro Cruz'];
    }

    private function publicId(int $classId): string
    {
        return DB::table('year_section_subjects')->where('id', $classId)->value('public_id');
    }

    private function as(User $user): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('sis-app')->plainTextToken);
    }

    private function person(string $idNo, string $role, string $first, ?string $middle, string $last): User
    {
        $id = DB::table('users')->insertGetId([
            'user_id_no' => $idNo, 'user_role' => $role, 'email' => strtolower($idNo).'@example.test',
            'password' => Hash::make('OldPassword123'), 'password_change' => true, 'active' => true,
            'created_at' => '2026-10-26 09:00:00', 'updated_at' => '2026-10-26 09:00:00',
        ]);
        DB::table('user_information')->insert(['user_id' => $id, 'first_name' => $first, 'middle_name' => $middle, 'last_name' => $last]);

        return User::findOrFail($id);
    }

    private function seedClasses(): void
    {
        $this->juan = $this->person('2023-00123', 'student', 'Juan', null, 'Dela Cruz');
        $this->pedro = $this->person('2023-00124', 'student', 'Pedro', null, 'Cruz');
        $this->ana = $this->person('FAC-0042', 'faculty', 'ANA', 'TORRES', 'LOPEZ');

        $semester = DB::table('semesters')->insertGetId(['semester_name' => 'First']);
        $course = DB::table('course')->insertGetId(['course_name' => 'Bachelor of Science in Information Technology', 'course_name_abbreviation' => 'BSIT']);
        DB::table('subjects')->insert([
            ['id' => 1, 'type' => null, 'subject_code' => 'IT 201', 'descriptive_title' => 'Data Structures'],
            ['id' => 2, 'type' => 'gened', 'subject_code' => 'GE 8', 'descriptive_title' => 'Ethics'],
        ]);

        $class = function (int $startYear, bool $current, int $subject) use ($semester, $course): int {
            $schoolYear = DB::table('school_years')->insertGetId([
                'semester_id' => $semester, 'start_year' => $startYear, 'end_year' => $startYear + 1, 'is_current' => $current,
            ]);
            $section = DB::table('year_section')->insertGetId([
                'school_year_id' => $schoolYear, 'course_id' => $course, 'year_level_id' => 3, 'section' => 'A',
            ]);
            $classId = DB::table('year_section_subjects')->insertGetId([
                'year_section_id' => $section, 'faculty_id' => $this->ana->id, 'subject_id' => $subject,
                'day' => 'Monday', 'start_time' => '07:30', 'end_time' => '09:00',
            ]);
            foreach ([$this->juan, $this->pedro] as $student) {
                $enrollment = DB::table('enrolled_students')->insertGetId(['student_id' => $student->id, 'year_section_id' => $section]);
                DB::table('student_subjects')->insert(['enrolled_students_id' => $enrollment, 'year_section_subjects_id' => $classId, 'dropped' => false]);
            }

            return $classId;
        };
        $this->oldClass = $class(2025, false, 2);
        $this->class = $class(2026, true, 1);
        $this->post = DB::table('class_announcements')->insertGetId([
            'year_section_subject_id' => $this->class, 'author_id' => $this->ana->id, 'body' => '<p>Quiz on Monday.</p>',
            'published' => true, 'posted_at' => '2026-10-26 02:00:00',
        ]);

        (require database_path('migrations/2026_12_01_100000_add_public_id_to_classes.php'))->up();
        PublicClassId::flush();
    }
}
