<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An online room is never full, so the school needs only one. The others (ONLINE 2, ONLINE 3 and so on)
 * were added because the first one was "taken": their classes move to it, and they are deleted.
 */
return new class extends Migration
{
    private const USED_BY = ['year_section_subjects', 'subject_secondary_schedule', 'nstp_section_schedules'];

    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->boolean('is_online')->default(false)->after('room_name');
        });

        // Only ONLINE itself, with or without a number: "ONLINE", "Online 2", "ONLINE-3".
        $online = DB::table('rooms')->orderBy('id')->pluck('room_name', 'id')
            ->filter(fn (string $name) => preg_match('/^\s*online[\W_]*\d*\W*$/i', $name));

        if ($online->isEmpty()) {
            return;
        }

        $kept = $online->search(fn (string $name) => ! preg_match('/\d/', $name)) ?: $online->keys()->first();
        $extra = $online->keys()->reject(fn (int $id) => $id === $kept);

        DB::transaction(function () use ($kept, $extra) {
            // Locked, so nobody puts another class in them meanwhile: deleting a room also deletes its classes.
            DB::table('rooms')->whereIn('id', $extra)->lockForUpdate()->get();

            foreach (self::USED_BY as $table) {
                DB::table($table)->whereIn('room_id', $extra)->update(['room_id' => $kept]);
            }

            DB::table('rooms')->whereIn('id', $extra)->delete();
            DB::table('rooms')->where('id', $kept)->update(['room_name' => 'ONLINE', 'department_id' => null, 'is_online' => true]);
        });
    }

    /** The classes stay in the one online room. */
    public function down(): void
    {
        Schema::table('rooms', fn (Blueprint $table) => $table->dropColumn('is_online'));
    }
};
