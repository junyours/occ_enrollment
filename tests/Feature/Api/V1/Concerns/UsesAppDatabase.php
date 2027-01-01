<?php

namespace Tests\Feature\Api\V1\Concerns;

use App\Http\Middleware\DatabaseBasedMaintenance;
use App\Http\Middleware\LogAuthenticatedUserActivity;
use App\Support\PublicClassId;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An in-memory SQLite database with the tables the mobile app's routes read,
 * for the /api/v1 tests. Never runs the legacy MySQL migrations and never
 * touches the application's database.
 */
trait UsesAppDatabase
{
    protected function setUpAppDatabase(): void
    {
        config([
            'app.timezone' => 'Asia/Manila',
            'database.default' => 'sqlite',
            'database.connections.sqlite' => [
                'driver' => 'sqlite', 'url' => null, 'database' => ':memory:',
                'prefix' => '', 'foreign_key_constraints' => false,
            ],
            'session.driver' => 'array', 'cache.default' => 'array',
            'mail.default' => 'array', 'hashing.bcrypt.rounds' => 4,
        ]);
        DB::purge('sqlite');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        PublicClassId::flush();

        $this->createAppTables();
        $this->withoutMiddleware([LogAuthenticatedUserActivity::class, DatabaseBasedMaintenance::class]);
    }

    private function createAppTables(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('user_id_no')->unique();
            $table->string('email')->nullable();
            $table->string('password');
            $table->string('user_role')->default('student');
            $table->boolean('password_change')->nullable()->default(false);
            $table->timestamp('first_login_at')->nullable();
            $table->boolean('active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('user_information', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->string('first_name')->nullable();
            $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable();
            // Older accounts' email; the class list falls back to it.
            $table->string('email_address')->nullable();
            $table->timestamps();
        });
        (require database_path('migrations/2019_12_14_000001_create_personal_access_tokens_table.php'))->up();

        Schema::create('site_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('maintenance_mode')->default(false);
            $table->json('blocked_roles')->nullable();
            $table->timestamps();
        });
        Schema::create('semesters', function (Blueprint $table) {
            $table->id();
            $table->string('semester_name');
            $table->timestamps();
        });
        Schema::create('school_years', function (Blueprint $table) {
            $table->id();
            $table->foreignId('semester_id');
            $table->integer('start_year');
            $table->integer('end_year');
            $table->boolean('is_current')->default(false);
            $table->timestamps();
        });
        (require database_path('migrations/2027_01_01_200000_create_grade_upload_extensions_table.php'))->up();
        Schema::create('department', function (Blueprint $table) {
            $table->id();
            $table->string('department_name');
            $table->string('department_name_abbreviation');
            $table->timestamps();
        });
        Schema::create('course', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->nullable();
            $table->string('course_name');
            $table->string('course_name_abbreviation')->nullable();
            $table->timestamps();
        });
        Schema::create('faculty', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faculty_id');
            $table->foreignId('department_id')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('year_section', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id');
            $table->foreignId('course_id');
            $table->foreignId('year_level_id');
            $table->string('section');
            $table->timestamps();
        });
        Schema::create('enrolled_students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id');
            $table->foreignId('year_section_id');
            $table->timestamps();
        });
        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('type')->nullable();
            $table->string('subject_code');
            $table->string('descriptive_title');
        });
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('room_name');
            $table->boolean('is_online')->default(false);
        });
        Schema::create('year_section_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_id');
            $table->foreignId('faculty_id')->nullable();
            $table->foreignId('room_id')->nullable();
            $table->foreignId('subject_id');
            $table->string('day');
            $table->string('start_time');
            $table->string('end_time');
            $table->timestamps();
        });
        Schema::create('subject_secondary_schedule', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subjects_id');
            $table->foreignId('room_id')->nullable();
            $table->string('day');
            $table->string('start_time');
            $table->string('end_time');
        });
        Schema::create('student_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrolled_students_id');
            $table->foreignId('year_section_subjects_id');
            $table->boolean('dropped')->nullable()->default(0);
            $table->timestamps();
        });
        Schema::create('nstp_components', function (Blueprint $table) {
            $table->id();
            $table->string('component_name');
        });
        Schema::create('nstp_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nstp_component_id');
            $table->foreignId('school_year_id');
            $table->string('section');
        });
        Schema::create('nstp_section_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nstp_section_id');
            $table->foreignId('faculty_id')->nullable();
            $table->foreignId('room_id')->nullable();
            $table->string('day')->nullable();
            $table->string('start_time')->nullable();
            $table->string('end_time')->nullable();
            $table->timestamps();
        });
        Schema::create('student_subject_nstp_schedule', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_subject_id');
            $table->foreignId('nstp_section_schedule_id');
        });
        Schema::create('class_announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subject_id');
            $table->foreignId('author_id')->nullable();
            $table->text('body');
            $table->boolean('published')->default(false);
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->timestamp('pinned_at')->nullable();
            $table->boolean('comments_enabled')->default(true);
            $table->timestamps();
        });
        Schema::create('class_announcement_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id');
            $table->foreignId('parent_id')->nullable();
            $table->foreignId('user_id')->nullable();
            $table->foreignId('reply_to_user_id')->nullable();
            $table->text('body')->nullable();
            $table->timestamps();
        });
        Schema::create('classwork_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id')->nullable();
            $table->string('name');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();
        });
        Schema::create('attendance_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subject_id');
            $table->date('attendance_date');
            $table->unsignedInteger('session_number')->default(1);
            $table->string('period')->default('midterm');
            $table->string('status')->default('open');
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();
        });
        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_session_id');
            $table->foreignId('student_subject_id');
            $table->string('status')->nullable();
            $table->time('time_in')->nullable();
            $table->timestamps();
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->string('notifiable_type');
            $table->unsignedBigInteger('notifiable_id');
            $table->string('category', 30)->default('system');
            $table->nullableMorphs('subject');
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }
}
