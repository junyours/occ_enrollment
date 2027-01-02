<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The letters after a name, such as "LPT, MIT". They had no field of their own, so some staff had them in
 * their last name ("DELA CRUZ, LPT, MIT"): those move here. "Jr." is part of the name and stays.
 */
return new class extends Migration
{
    /** Only letters known for sure are moved. Any others stay in the last name, for the registrar to move. */
    private const KNOWN = [
        'LPT', 'CPA', 'RN', 'RM', 'RL', 'RGC', 'RPM', 'RSW', 'RMT', 'CE', 'ECE', 'EE', 'ME', 'JD', 'LLB', 'MD',
        'PHD', 'EDD', 'DBA', 'DPA', 'DIT', 'DM', 'DENG',
        'MA', 'MAED', 'MAT', 'MAN', 'MBA', 'MPA', 'MPM', 'MPH', 'MM', 'MED', 'MS', 'MSC', 'MSIT', 'MSCS', 'MSCRIM', 'MST', 'MSW', 'MIT', 'MCS', 'MIS', 'MENG',
    ];

    public function up(): void
    {
        Schema::table('user_information', function (Blueprint $table) {
            $table->string('post_nominals')->nullable()->after('suffix');
        });

        DB::transaction(function () {
            $staff = DB::table('user_information')
                ->join('users', 'users.id', '=', 'user_information.user_id')
                ->where('user_role', '!=', 'student')
                ->where('last_name', 'like', '%,%')
                ->get(['user_information.id', 'last_name']);

            foreach ($staff as $person) {
                $name = array_values(array_filter(array_map('trim', explode(',', $person->last_name))));
                $letters = [];

                while (count($name) > 1 && $this->isPostNominal(end($name))) {
                    array_unshift($letters, array_pop($name));
                }

                if ($letters) {
                    DB::table('user_information')->where('id', $person->id)->update([
                        'last_name' => implode(', ', $name),
                        'post_nominals' => implode(', ', $letters),
                    ]);
                }
            }
        });
    }

    /** The letters go back after the last name. */
    public function down(): void
    {
        DB::transaction(function () {
            foreach (DB::table('user_information')->whereNotNull('post_nominals')->get(['id', 'last_name', 'post_nominals']) as $person) {
                DB::table('user_information')->where('id', $person->id)
                    ->update(['last_name' => "{$person->last_name}, {$person->post_nominals}"]);
            }
        });

        Schema::table('user_information', fn (Blueprint $table) => $table->dropColumn('post_nominals'));
    }

    /** "MIT", "Ph. D." and "DM-HRM" are; "Jr." and "Juan" are not. */
    private function isPostNominal(string $part): bool
    {
        $letters = str_replace(['. ', '.'], '', $part);

        return in_array(strtoupper(preg_split('/[\s(-]/', $letters)[0]), self::KNOWN, true);
    }
};
