<?php

namespace App\Services;

/**
 * A password to read out to somebody, such as "mango-4827-river". It only has to last until they sign in,
 * because they must choose their own right after (see RequiresPasswordChange).
 */
class TemporaryPassword
{
    /** Short words that are easy to say, to spell and to type on a phone. */
    private const WORDS = [
        'anchor', 'apple', 'april', 'arrow', 'autumn', 'bamboo', 'banana', 'basket', 'beach', 'bicycle',
        'blanket', 'bottle', 'bread', 'breeze', 'bridge', 'bronze', 'butter', 'button', 'cabin', 'candle',
        'canoe', 'carpet', 'carrot', 'castle', 'cedar', 'cherry', 'circle', 'cloud', 'clover', 'cocoa',
        'coffee', 'comet', 'copper', 'coral', 'cotton', 'cousin', 'crayon', 'dancer', 'desert', 'dolphin',
        'dragon', 'drum', 'eagle', 'east', 'engine', 'evening', 'falcon', 'feather', 'ferry', 'field',
        'flower', 'forest', 'garden', 'ginger', 'glass', 'globe', 'grape', 'guitar', 'hammer', 'harbor',
        'honey', 'horizon', 'island', 'jacket', 'jungle', 'kettle', 'kitten', 'ladder', 'lagoon', 'lantern',
        'lemon', 'letter', 'lily', 'lion', 'magnet', 'mango', 'maple', 'marble', 'market', 'meadow',
        'melon', 'mirror', 'monsoon', 'morning', 'mountain', 'music', 'north', 'ocean', 'olive', 'onion',
        'orange', 'orchid', 'paddle', 'palm', 'panda', 'papaya', 'paper', 'parrot', 'peanut', 'pebble',
        'pencil', 'pepper', 'picnic', 'pillow', 'planet', 'pocket', 'potato', 'prairie', 'puzzle', 'rabbit',
        'radio', 'rainbow', 'ribbon', 'river', 'rocket', 'saddle', 'sailor', 'sandal', 'silver', 'singer',
        'sparrow', 'spring', 'star', 'stone', 'summer', 'sunset', 'table', 'tiger', 'timber', 'tomato',
        'tulip', 'tunnel', 'turtle', 'valley', 'velvet', 'violet', 'walnut', 'water', 'whistle', 'window',
        'winter', 'yellow', 'zebra',
    ];

    public static function make(): string
    {
        return implode('-', [self::word(), random_int(1000, 9999), self::word()]);
    }

    private static function word(): string
    {
        return self::WORDS[random_int(0, count(self::WORDS) - 1)];
    }
}
