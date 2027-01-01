<?php

use App\Services\ScheduleLocks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The registrar turns scheduling on and off for each department, whatever the enrollment dates
 * are. Enrollment opens and closes by its dates, unless the registrar pauses it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedule_locks', function (Blueprint $table) {
            $table->boolean('is_open')->default(true)->after('department_id');
        });

        $now = now();
        $today = $now->toDateString();

        // A department with every part locked had scheduling off.
        foreach (DB::table('schedule_locks')->get(['id', 'locked_parts']) as $lock) {
            if (array_diff(array_keys(ScheduleLocks::PARTS), json_decode($lock->locked_parts, true)) === []) {
                DB::table('schedule_locks')->where('id', $lock->id)->update(['is_open' => false, 'locked_parts' => '[]']);
            }
        }

        // The semesters whose enrollment ended could not be changed anymore, so they start with it off.
        foreach (DB::table('school_years')->where('end_date', '<', $today)->pluck('id') as $schoolYearId) {
            foreach (DB::table('department')->pluck('id') as $departmentId) {
                DB::table('schedule_locks')->updateOrInsert(
                    ['school_year_id' => $schoolYearId, 'department_id' => $departmentId],
                    fn (bool $exists) => ['is_open' => false, 'updated_at' => $now] + ($exists ? [] : ['locked_parts' => '[]', 'created_at' => $now]),
                );
            }
        }

        // The ones still to come were only waiting for the registrar to allow enrollment. They open on their first day.
        DB::table('school_years')->where('start_date', '>', $today)->update(['allow_enrollment' => true]);
    }

    public function down(): void
    {
        DB::table('schedule_locks')->where('is_open', false)->update(['locked_parts' => json_encode(array_keys(ScheduleLocks::PARTS))]);

        Schema::table('schedule_locks', fn (Blueprint $table) => $table->dropColumn('is_open'));
    }
};
