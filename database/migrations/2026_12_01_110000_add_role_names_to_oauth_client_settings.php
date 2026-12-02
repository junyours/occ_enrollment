<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What each app calls the SIS roles it allows, such as {"faculty": "teacher",
 * "program_head": "teacher"}. Sent to the app as `app_role`; a role without a
 * name here is sent as itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('oauth_client_settings', 'role_names')) {
            Schema::table('oauth_client_settings', function (Blueprint $table) {
                $table->json('role_names')->nullable()->after('allowed_roles');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('oauth_client_settings', 'role_names')) {
            Schema::table('oauth_client_settings', function (Blueprint $table) {
                $table->dropColumn('role_names');
            });
        }
    }
};
