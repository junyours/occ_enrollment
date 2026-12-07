<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saved student groups. A class can have several sets ("Lab groups",
 * "Reporting groups"); each set has its groups, and a student is in at most
 * one group per set. Students see only their own group, and only in sets
 * the instructor shows to them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_group_sets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_section_subject_id')
                ->constrained('year_section_subjects')->cascadeOnDelete();
            $table->string('name', 100);
            $table->boolean('visible_to_students')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['year_section_subject_id', 'deleted_at']);
        });

        Schema::create('class_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_group_set_id')
                ->constrained('class_group_sets')->cascadeOnDelete();
            $table->string('name', 100);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('class_group_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_group_set_id')
                ->constrained('class_group_sets')->cascadeOnDelete();
            $table->foreignId('class_group_id')
                ->constrained('class_groups')->cascadeOnDelete();
            $table->foreignId('student_subject_id')
                ->constrained('student_subjects')->cascadeOnDelete();
            $table->timestamps();

            // One group per student in each set.
            $table->unique(['class_group_set_id', 'student_subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_group_members');
        Schema::dropIfExists('class_groups');
        Schema::dropIfExists('class_group_sets');
    }
};
