<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Whose comment a reply answers, when the writer kept the "@Name"
        // the reply box suggests; shown before the reply.
        Schema::table('class_announcement_comments', function (Blueprint $table) {
            $table->foreignId('reply_to_user_id')
                ->nullable()
                ->after('parent_id')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('class_announcement_comments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reply_to_user_id');
        });
    }
};
