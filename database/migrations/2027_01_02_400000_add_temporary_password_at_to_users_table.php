<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When the MIS last gave the account a temporary password. While `password_change` is 0, the person must
 * choose their own at the next sign-in, also when the account is older than that rule (RequiresPasswordChange).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('temporary_password_at')->nullable()->after('password_change');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('temporary_password_at'));
    }
};
