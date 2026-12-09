<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Holiday and school seasons (Christmas, Teachers' Day...), set up by the
 * super admin: the dates they run (school time), who sees them, the
 * dashboard greeting and which decorations show. Only one published season
 * runs at a time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seasons', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            // The template it started from (christmas, new_year...), for its look.
            $table->string('template', 30);
            $table->date('starts_on');
            $table->date('ends_on');
            // Who sees it: any of instructors, students, staff.
            $table->json('audience');
            // Shown in place of "Good morning" on the dashboards; {name} is the first name.
            $table->string('greeting', 80)->nullable();
            // For students, when it should differ; empty uses the greeting.
            $table->string('student_greeting', 80)->nullable();
            // ribbon, logo, avatar, effect, effect_frequency, palette.
            $table->json('decorations');
            $table->boolean('published')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['published', 'starts_on', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seasons');
    }
};
