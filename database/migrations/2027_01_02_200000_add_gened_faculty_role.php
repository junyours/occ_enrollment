<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Teachers who belong to the GenEd coordinator instead of a department. */
return new class extends Migration
{
    private const ROLES = [
        'faculty', 'student', 'program_head', 'evaluator', 'registrar', 'mis', 'super_admin', 'president',
        'announcement_admin', 'guidance', 'librarian', 'ojt_coordinator', 'research_coordinator', 'vpaa',
        'gened_coordinator', 'nstp_director', 'cwts_evaluator', 'rotc_evaluator', 'lts_evaluator', 'billing',
        'cashier', 'academic_dean', 'nstp_faculty',
    ];

    public function up(): void
    {
        $this->allow([...self::ROLES, 'gened_faculty']);
    }

    /** They go back to being teachers of their department. */
    public function down(): void
    {
        DB::table('users')->where('user_role', 'gened_faculty')->update(['user_role' => 'faculty']);

        $this->allow(self::ROLES);
    }

    private function allow(array $roles): void
    {
        DB::statement("ALTER TABLE users MODIFY user_role ENUM('".implode("','", $roles)."') NOT NULL");
    }
};
