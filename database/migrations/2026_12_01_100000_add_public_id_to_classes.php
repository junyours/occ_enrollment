<?php

use App\Support\PublicClassId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A public ID for every class, regular ("cls_…") and NSTP ("nstp_…"), for the
 * school apps that sign people in through "Continue with SIS-OCC". The two
 * tables number their rows separately, so their own IDs overlap. Existing
 * classes get theirs here; new ones when they're created.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (PublicClassId::TABLES as $table => $prefix) {
            if (! Schema::hasColumn($table, 'public_id')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->string('public_id', 32)->nullable()->after('id');
                });
            }

            DB::table($table)->whereNull('public_id')->orderBy('id')->select('id')
                ->chunkById(500, function ($rows) use ($table, $prefix) {
                    foreach ($rows as $row) {
                        DB::table($table)->where('id', $row->id)->update(['public_id' => PublicClassId::generate($prefix)]);
                    }
                });

            if (! $this->hasUniqueIndex($table)) {
                Schema::table($table, function (Blueprint $blueprint) use ($table) {
                    $blueprint->unique('public_id', "{$table}_public_id_unique");
                });
            }
        }

        PublicClassId::flush();
    }

    public function down(): void
    {
        foreach (array_keys(PublicClassId::TABLES) as $table) {
            if (Schema::hasColumn($table, 'public_id')) {
                Schema::table($table, function (Blueprint $blueprint) use ($table) {
                    if ($this->hasUniqueIndex($table)) {
                        $blueprint->dropUnique("{$table}_public_id_unique");
                    }
                    $blueprint->dropColumn('public_id');
                });
            }
        }

        PublicClassId::flush();
    }

    private function hasUniqueIndex(string $table): bool
    {
        return collect(Schema::getIndexes($table))->contains(fn ($index) => $index['name'] === "{$table}_public_id_unique");
    }
};
