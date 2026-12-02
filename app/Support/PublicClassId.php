<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Public class IDs: "cls_" + a ULID for a regular class (year_section_subjects),
 * "nstp_" + a ULID for an NSTP class (nstp_section_schedules). The two tables
 * number their rows separately, so their own IDs overlap; these never do.
 */
final class PublicClassId
{
    public const CLASS_PREFIX = 'cls_';
    public const NSTP_PREFIX = 'nstp_';

    /** table => prefix */
    public const TABLES = [
        'year_section_subjects' => self::CLASS_PREFIX,
        'nstp_section_schedules' => self::NSTP_PREFIX,
    ];

    private static ?bool $ready = null;

    public static function generate(string $prefix): string
    {
        return $prefix.Str::lower((string) Str::ulid());
    }

    /** Whether the public_id columns exist yet (the migration may not have run). */
    public static function ready(): bool
    {
        return self::$ready ??= collect(array_keys(self::TABLES))
            ->every(fn (string $table) => Schema::hasColumn($table, 'public_id'));
    }

    /** Forget the cached column check (tests, and right after migrating). */
    public static function flush(): void
    {
        self::$ready = null;
    }

    /**
     * Gives these rows a public ID if they somehow have none (say, added
     * outside the app), and returns id => public_id for all of them.
     *
     * @param  int[]  $ids
     * @return array<int, string>
     */
    public static function ensure(string $table, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === [] || ! self::ready()) {
            return [];
        }

        $known = DB::table($table)->whereIn('id', $ids)->pluck('public_id', 'id')->all();

        foreach ($known as $id => $publicId) {
            if (! $publicId) {
                $publicId = self::generate(self::TABLES[$table]);
                // Only if still empty, so two requests can't give one class two IDs.
                $updated = DB::table($table)->where('id', $id)->whereNull('public_id')->update(['public_id' => $publicId]);
                $known[$id] = $updated ? $publicId : DB::table($table)->where('id', $id)->value('public_id');
            }
        }

        return $known;
    }
}
