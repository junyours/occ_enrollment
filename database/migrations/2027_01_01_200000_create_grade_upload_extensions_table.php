<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Teachers the registrar gave more time: after grade upload has closed, they
 * can still enter and submit a period's grades until this time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grade_upload_extensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id')->constrained('school_years')->cascadeOnDelete();
            $table->foreignId('faculty_id')->constrained('users')->cascadeOnDelete();
            $table->string('period', 10); // midterm or final
            $table->dateTime('until');
            $table->foreignId('given_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['school_year_id', 'faculty_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_upload_extensions');
    }
};
