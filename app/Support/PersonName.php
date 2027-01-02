<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * People's names as the mobile app shows them: each word capitalized and the
 * middle name as an initial, such as "Juan D. Dela Cruz" or "John T. Doe",
 * however the name was typed into the SIS ("JUAN", "dela cruz"). A word typed
 * with capitals inside on purpose ("McDonald") is kept as it is.
 */
class PersonName
{
    /** "Juan D. Dela Cruz", or null without a first or a last name. */
    public static function display(?string $first, ?string $middle, ?string $last): ?string
    {
        $first = self::part($first);
        $last = self::part($last);

        if ($first === null && $last === null) {
            return null;
        }

        return implode(' ', array_filter([$first, self::initial($middle), $last]));
    }

    /** One part of a name, capitalized: "DELA CRUZ" → "Dela Cruz", "o'neil" → "O'Neil". */
    public static function part(?string $value): ?string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        if ($value === '') {
            return null;
        }

        return implode(' ', array_map(self::word(...), explode(' ', $value)));
    }

    /** A suffix: "jr" → "Jr.", "III". Null for "None", which the student information form used to save as a word. */
    public static function suffix(?string $value): ?string
    {
        $suffix = self::part($value);

        return $suffix === 'None' ? null : $suffix;
    }

    /** The letters after a name as they print after it: " ,LPT,MIT" → "LPT, MIT". Null for none. */
    public static function postNominals(?string $value): ?string
    {
        $letters = array_filter(array_map('trim', explode(',', preg_replace('/\s+/u', ' ', (string) $value))));

        return implode(', ', $letters) ?: null;
    }

    /** The middle name as an initial: "Torres" → "T.", "dela Cruz" → "D.". */
    public static function initial(?string $middle): ?string
    {
        return preg_match('/\p{L}/u', (string) $middle, $letter) ? mb_strtoupper($letter[0]).'.' : null;
    }

    /**
     * Names for a few users at once (one query), by user id. Users without a
     * name are left out.
     *
     * @param  array<int, int|string|null>  $ids
     * @return array<int, string>
     */
    public static function forUsers(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($ids))));

        if ($ids === []) {
            return [];
        }

        return DB::table('user_information')
            ->whereIn('user_id', $ids)
            ->get(['user_id', 'first_name', 'middle_name', 'last_name'])
            ->mapWithKeys(fn ($row) => [(int) $row->user_id => self::display($row->first_name, $row->middle_name, $row->last_name)])
            ->filter()
            ->all();
    }

    private static function word(string $word): string
    {
        $bare = rtrim($word, '.');

        // "JR" or "jr." → "Jr.", and "III" stays in capitals.
        if (preg_match('/^(jr|sr)$/i', $bare)) {
            return ucfirst(strtolower($bare)).'.';
        }
        if (preg_match('/^(ii|iii|iv|vi|vii|viii|ix)$/i', $bare)) {
            return strtoupper($word);
        }

        // Typed with capitals inside on purpose: "McDonald", "DeGuzman".
        if (preg_match('/^\p{Lu}/u', $word) && preg_match('/\p{Lu}/u', mb_substr($word, 1)) && preg_match('/\p{Ll}/u', $word)) {
            return $word;
        }

        // "anne-marie" → "Anne-Marie", "D'ANGELO" → "D'Angelo".
        return (string) preg_replace_callback(
            "/(^|[-'’])(\p{L})/u",
            fn (array $match) => $match[1].mb_strtoupper($match[2]),
            mb_strtolower($word),
        );
    }
}
