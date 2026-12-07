<?php

namespace Tests\Unit;

use App\Http\Controllers\NotificationController;
use App\Models\User;
use App\Notifications\FeedbackGiven;
use App\Services\FeedbackNotices;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Feedback notices to students. In-memory SQLite only, never the real
 * database.
 */
class FeedbackNoticesTest extends TestCase
{
    private User $student;

    private int $submission;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => [
                'driver' => 'sqlite', 'url' => null, 'database' => ':memory:',
                'prefix' => '', 'foreign_key_constraints' => false,
            ],
        ]);
        DB::purge('sqlite');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        $schema = DB::getSchemaBuilder();
        $schema->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('user_id_no');
            $table->string('password');
            $table->string('user_role');
            $table->timestamps();
        });
        $schema->create('user_information', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('first_name')->nullable();
            $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable();
        });
        $schema->create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->string('category')->nullable();
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        foreach ([
            'subjects' => ['subject_code', 'descriptive_title'],
            'year_section_subjects' => ['subject_id'],
            'assessments' => ['name'],
            'class_assignments' => ['year_section_subject_id', 'assessment_id', 'title'],
            'enrolled_students' => ['student_id'],
            'student_subjects' => ['enrolled_students_id'],
            'class_submissions' => ['assignment_id', 'student_subject_id', 'feedback'],
        ] as $name => $columns) {
            $schema->create($name, function (Blueprint $table) use ($columns) {
                $table->id();
                foreach ($columns as $column) {
                    $table->string($column)->nullable();
                }
            });
        }

        $teacher = User::forceCreate(['user_id_no' => 'T-1', 'password' => 'x', 'user_role' => 'faculty']);
        $this->student = User::forceCreate(['user_id_no' => 'S-1', 'password' => 'x', 'user_role' => 'student']);
        DB::table('user_information')->insert(['user_id' => $teacher->id, 'first_name' => 'wilson', 'middle_name' => 'joseph', 'last_name' => 'hinacay']);

        DB::table('subjects')->insert(['id' => 1, 'subject_code' => 'IT306', 'descriptive_title' => 'Fundamentals of Database Systems']);
        DB::table('year_section_subjects')->insert(['id' => 40, 'subject_id' => 1]);
        DB::table('assessments')->insert(['id' => 5, 'name' => 'Quiz 1']);
        DB::table('class_assignments')->insert(['id' => 9, 'year_section_subject_id' => 40, 'assessment_id' => 5, 'title' => 'Lab 3: ER diagram']);
        DB::table('enrolled_students')->insert(['id' => 2, 'student_id' => $this->student->id]);
        DB::table('student_subjects')->insert(['id' => 3, 'enrolled_students_id' => 2]);
        $this->submission = DB::table('class_submissions')->insertGetId(['assignment_id' => 9, 'student_subject_id' => 3, 'feedback' => 'Good work. Check <relationship> names.']);
    }

    private function notices()
    {
        return DB::table('notifications')->where('notifiable_id', $this->student->id)->where('type', FeedbackGiven::TYPE)->get();
    }

    public function test_only_new_or_changed_feedback_counts(): void
    {
        $this->assertTrue(FeedbackNotices::changed(null, 'Nice'));
        $this->assertTrue(FeedbackNotices::changed('Nice', 'Nice work'));
        $this->assertFalse(FeedbackNotices::changed('Nice', ' Nice '), 'Only spaces changed.');
        $this->assertFalse(FeedbackNotices::changed('Nice', ''), 'Feedback was cleared.');
        $this->assertFalse(FeedbackNotices::changed(null, null), 'Only the score was saved.');
    }

    public function test_sends_the_student_a_notice_that_opens_the_assignment(): void
    {
        $this->assertTrue(app(FeedbackNotices::class)->send($this->submission, 1));

        $notice = $this->notices()->sole();
        $data = json_decode($notice->data, true);

        $this->assertSame('classes', $notice->category);
        $this->assertSame('class_submission', $notice->subject_type);
        $this->assertSame($this->submission, (int) $notice->subject_id);
        $this->assertSame('Feedback on Lab 3: ER diagram · IT306', $data['title']);
        $this->assertSame('Good work. Check <relationship> names.', $data['body']);
        $this->assertSame(['id' => 1, 'name' => 'Wilson J. Hinacay'], $data['actor']);
        $this->assertSame(['screen' => 'class.assignment', 'params' => ['class_id' => 40, 'assignment_id' => 9]], $data['link']);

        $url = (new \ReflectionMethod(NotificationController::class, 'webUrl'))->invoke(new NotificationController(), $data['link']);
        $this->assertSame('/classes/classroom/' . hash('sha256', '40') . '/assignments/9', $url);
    }

    public function test_an_unread_notice_is_replaced_and_a_read_one_kept(): void
    {
        $notices = app(FeedbackNotices::class);

        $notices->send($this->submission, 1);
        DB::table('class_submissions')->where('id', $this->submission)->update(['feedback' => 'Updated: fix the cardinality.']);
        $notices->send($this->submission, 1);

        $this->assertCount(1, $this->notices());
        $this->assertStringContainsString('cardinality', $this->notices()->first()->data);

        DB::table('notifications')->update(['read_at' => now()]);
        $notices->send($this->submission, 1);

        $this->assertCount(2, $this->notices());
    }

    public function test_nothing_is_sent_without_feedback(): void
    {
        DB::table('class_submissions')->where('id', $this->submission)->update(['feedback' => '  ']);

        $this->assertFalse(app(FeedbackNotices::class)->send($this->submission, 1));
        $this->assertFalse(app(FeedbackNotices::class)->send(999, 1));
        $this->assertCount(0, $this->notices());
    }
}
