<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A reply belongs to one top-level comment on the same announcement
        // (one level deep). Deleting the comment deletes its replies.
        Schema::table('class_announcement_comments', function (Blueprint $table) {
            $table->foreignId('parent_id')
                ->nullable()
                ->after('announcement_id')
                ->constrained('class_announcement_comments')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('class_announcement_comments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
        });
    }
};
