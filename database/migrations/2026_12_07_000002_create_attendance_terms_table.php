<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The grading period (Midterm or Final) an instructor last picked on a class's
 * attendance page, so every device opens on it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subject_id')
                ->constrained('year_section_subjects')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('term', ['midterm', 'final']);
            $table->timestamps();

            $table->unique(['year_section_subject_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_terms');
    }
};
