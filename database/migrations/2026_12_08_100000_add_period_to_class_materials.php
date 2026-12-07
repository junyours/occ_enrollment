<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Materials can sit under Midterm or Final, like assignments do through
 * their grading category. Null is General: existing materials stay there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_materials', function (Blueprint $table) {
            $table->enum('period', ['midterm', 'final'])
                ->nullable()
                ->after('year_section_subject_id');
        });
    }

    public function down(): void
    {
        Schema::table('class_materials', function (Blueprint $table) {
            $table->dropColumn('period');
        });
    }
};
