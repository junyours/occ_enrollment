<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the registrar has locked in the class schedules, by semester and
 * department, so its program head can't change it. A department with no row
 * for a semester has nothing locked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedule_locks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id')->constrained('school_years')->cascadeOnDelete();
            $table->foreignId('department_id')->constrained('department')->cascadeOnDelete();
            // Any of day, time, room, instructor, classes (see App\Services\ScheduleLocks).
            $table->json('locked_parts');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['school_year_id', 'department_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_locks');
    }
};
