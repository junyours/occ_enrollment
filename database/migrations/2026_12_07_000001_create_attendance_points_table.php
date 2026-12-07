<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional attendance points per class and grading period: what a Present, Late or
 * Excused mark is worth in the Midterm or the Final. Null means that status earns no
 * points; a period with no row uses no points at all.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subject_id')
                ->constrained('year_section_subjects')->cascadeOnDelete();
            $table->enum('period', ['midterm', 'final']);
            $table->decimal('present_points', 6, 2)->nullable();
            $table->decimal('late_points', 6, 2)->nullable();
            $table->decimal('excused_points', 6, 2)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['year_section_subject_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_points');
    }
};
