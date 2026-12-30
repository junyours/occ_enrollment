<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who changed an enrolled student's subjects, and what they changed: one row for each save
 * (see App\Services\SubjectChanges). Kept by student and school year, not by enrollment,
 * so it stays after the student is unenrolled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_subject_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('school_year_id')->constrained('school_years')->cascadeOnDelete();
            // The name and role as they were then: the account can change or be deleted later.
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name');
            $table->string('user_role')->nullable();
            // edited, moved or unenrolled
            $table->string('type', 20);
            $table->json('details');
            $table->timestamp('created_at')->nullable();

            $table->index(['student_id', 'school_year_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_subject_changes');
    }
};
