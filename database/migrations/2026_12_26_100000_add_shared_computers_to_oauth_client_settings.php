<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Apps used in computer labs, the library or kiosks. SIS-OCC asks for the password at every
 * sign-in to them and doesn't stay signed in, so nobody continues as the person before them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('oauth_client_settings', 'shared_computers')) {
            Schema::table('oauth_client_settings', function (Blueprint $table) {
                $table->boolean('shared_computers')->default(false)->after('skips_consent');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('oauth_client_settings', 'shared_computers')) {
            Schema::table('oauth_client_settings', function (Blueprint $table) {
                $table->dropColumn('shared_computers');
            });
        }
    }
};
