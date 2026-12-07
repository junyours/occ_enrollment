<?php

namespace App\Support;

/**
 * Reads class schedules the way the attendance tab does, for the teacher's
 * and the student's dashboards.
 */
class ClassSchedule
{
    /**
     * Weekly meetings whose days are known, from rows with day, start_time,
     * end_time and room_name. Times are "HH:MM", or null when TBA.
     *
     * @return array<int, array{days: int[], start: ?string, end: ?string, room: ?string}>
     */
    public static function meetings(array $rows): array
    {
        $meetings = [];

        foreach ($rows as $row) {
            $days = self::days($row->day);

            if ($days !== []) {
                $meetings[] = [
                    'days' => $days,
                    'start' => self::clock($row->start_time),
                    'end' => self::clock($row->end_time),
                    'room' => $row->room_name,
                ];
            }
        }

        return $meetings;
    }

    /**
     * The weekdays (0 = Sunday) a schedule's day covers: "Monday",
     * "Mon,Wed,Fri", "Monday-Thursday", or none for "TBA".
     */
    public static function days(?string $text): array
    {
        $text = strtolower(str_replace(['–', '—'], '-', (string) $text));
        $pattern = '/\b(sun(?:day)?|mon(?:day)?|tue(?:s(?:day)?)?|wed(?:nesday)?|thu(?:rs(?:day)?)?|fri(?:day)?|sat(?:urday)?)\b/';
        $numbers = ['sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6];

        preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE);
        $tokens = $matches[0];
        $days = array_map(fn($token) => $numbers[substr($token[0], 0, 3)], $tokens);

        if (count($days) === 2) {
            $afterFirst = $tokens[0][1] + strlen($tokens[0][0]);
            $between = substr($text, $afterFirst, $tokens[1][1] - $afterFirst);

            if (preg_match('/^\s*(?:-|to)\s*$/', $between)) {
                $range = [];

                for ($day = $days[0]; count($range) < 7; $day = ($day + 1) % 7) {
                    $range[] = $day;

                    if ($day === $days[1]) {
                        break;
                    }
                }

                return $range;
            }
        }

        return array_values(array_unique($days));
    }

    /** "7:30", "07:30:00" or "1:00 PM" as "HH:MM"; null when it isn't a time (TBA). */
    public static function clock(?string $value): ?string
    {
        if (! preg_match('/^\s*(\d{1,2}):(\d{2})(?::\d{2})?\s*([ap]\.?m\.?)?\s*$/i', (string) $value, $parts)) {
            return null;
        }

        $hour = (int) $parts[1];
        $suffix = strtolower($parts[3][0] ?? '');

        if ($suffix === 'p' && $hour < 12) {
            $hour += 12;
        } elseif ($suffix === 'a' && $hour === 12) {
            $hour = 0;
        }

        return $hour > 23 || (int) $parts[2] > 59 ? null : sprintf('%02d:%s', $hour, $parts[2]);
    }

    /** upcoming, ongoing or done at a "HH:MM" clock; unknown when the time is TBA. */
    public static function state(array $meeting, string $clock): string
    {
        return match (true) {
            $meeting['start'] === null => 'unknown',
            $clock < $meeting['start'] => 'upcoming',
            $meeting['end'] === null || $clock < $meeting['end'] => 'ongoing',
            default => 'done',
        };
    }
}
