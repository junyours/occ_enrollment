<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Verified grades the registrar held or took back, so "Deploy all" leaves
 * them alone until they're deployed one by one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('grade_submissions', function (Blueprint $table) {
            $table->boolean('midterm_held')->default(false);
            $table->boolean('final_held')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('grade_submissions', fn (Blueprint $table) => $table->dropColumn(['midterm_held', 'final_held']));
    }
};
