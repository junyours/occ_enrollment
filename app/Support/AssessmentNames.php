<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Default assessment names: the category's name and a number, such as
 * "Quiz 1", "Quiz 2", "Oral 1". A new one takes the number after the
 * highest in its category; names a teacher typed (like "Lab 1") are kept
 * as they are and don't count.
 */
class AssessmentNames
{
    /** "Quiz 1" for a category called Quiz; just "1" if it has no name. */
    public static function numbered(string $category, int $number): string
    {
        $category = trim($category);

        return $category === '' ? (string) $number : "{$category} {$number}";
    }

    /** The number in a default name ("3" or "Quiz 3"), or null. */
    public static function number(string $category, string $name): ?int
    {
        $name = trim($name);
        $category = trim($category);

        if (preg_match('/^\d+$/', $name)) {
            return (int) $name;
        }

        if ($category !== '' && preg_match('/^' . preg_quote($category, '/') . '\s+(\d+)$/iu', $name, $match)) {
            return (int) $match[1];
        }

        return null;
    }

    /** The next default name after the given names. */
    public static function next(string $category, iterable $names): string
    {
        $highest = 0;

        foreach ($names as $name) {
            $highest = max($highest, self::number($category, (string) $name) ?? 0);
        }

        return self::numbered($category, $highest + 1);
    }

    /** The next default name in a category, from its current assessments. */
    public static function nextFor(int $categoryId, string $category): string
    {
        return self::next(
            $category,
            DB::table('assessments')
                ->where('grading_category_id', $categoryId)
                ->whereNull('deleted_at')
                ->pluck('name')
        );
    }
}
