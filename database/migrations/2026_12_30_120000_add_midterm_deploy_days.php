<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Verified midterm grades are deployed by themselves some working days later.
 * The registrar sets how many per school year; empty means the default
 * (GradeDeployment::DEFAULT_DAYS). Grades verified before this have no deploy
 * date, so they still wait for the registrar.
 */
return new class extends Migration
{
    private const SUBMISSIONS = ['grade_submissions', 'nstp_grade_submissions'];

    public function up(): void
    {
        Schema::table('school_years', function (Blueprint $table) {
            $table->unsignedTinyInteger('midterm_deploy_days')->nullable();
        });

        foreach (self::SUBMISSIONS as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dateTime('midterm_deploy_at')->nullable()->after('midterm_verified_at');
            });
        }
    }

    public function down(): void
    {
        foreach (self::SUBMISSIONS as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('midterm_deploy_at'));
        }

        Schema::table('school_years', fn (Blueprint $table) => $table->dropColumn('midterm_deploy_days'));
    }
};
