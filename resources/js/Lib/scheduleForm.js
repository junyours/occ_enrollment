// What the schedule form works out: which days and times a schedule covers,
// what is in its way and when it would be free. Times are minutes after midnight.
import { convert24HourTimeToMinutes, convertMinutesTo24HourTime, convertToAMPM } from './Utils.js';

export const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

// Classes start on the half hour from 7:00 AM to 8:30 PM, and the day ends at 10:00 PM.
export const DAY_START = 7 * 60;
export const DAY_END = 22 * 60;
export const STEP = 30;
const LAST_START = 20 * 60 + 30;

export const START_TIMES = Array.from({ length: (LAST_START - DAY_START) / STEP + 1 }, (_, i) => DAY_START + i * STEP);
export const LENGTHS = [60, 90, 120, 150, 180, 240, 300, 360, 420, 480, 540, 600, 660];

// The latest a class can end, so that it never runs into the next day.
export const LATEST_END = 24 * 60 - STEP;

export const dayShort = (day) => day.slice(0, 3);

// The days a saved schedule covers: "Monday", "Mon,Wed" or "Mon-Fri", and none for "TBA".
export function daysOf(text) {
    const found = String(text ?? '')
        .split(/[,-]/)
        .map((part) => DAYS.findIndex((day) => dayShort(day).toLowerCase() === part.trim().slice(0, 3).toLowerCase()))
        .filter((index) => index >= 0);

    if (String(text).includes('-') && found.length === 2) {
        const [first, last] = found;
        return DAYS.filter((_, i) => (first <= last ? i >= first && i <= last : i >= first || i <= last));
    }

    return DAYS.filter((_, i) => found.includes(i));
}

// Days the way schedules are saved. Three or more in a row become a range.
export function daysText(days) {
    if (days.length < 2) return days[0] ?? '';

    const first = DAYS.indexOf(days[0]);
    const inARow = days.every((day, i) => DAYS.indexOf(day) === first + i);

    return days.length > 2 && inARow
        ? `${dayShort(days[0])}-${dayShort(days.at(-1))}`
        : days.map(dayShort).join(',');
}

export const minutesOf = (time) => (time?.includes(':') ? convert24HourTimeToMinutes(time) : null);
export const timeOf = (minutes) => convertMinutesTo24HourTime(minutes);
export const timeText = (minutes) => convertToAMPM(timeOf(minutes));

export function lengthText(minutes) {
    const parts = [[Math.floor(minutes / 60), 'h'], [minutes % 60, 'm']];
    return parts.filter(([amount]) => amount).map(([amount, unit]) => `${amount}${unit}`).join(' ');
}

// "Wednesday 12:30 PM to 2:00 PM"
export function meetsText({ days, start, end }) {
    const names = days.length < 3 ? days.join(' and ') : days.map(dayShort).join(', ');
    return `${names} ${timeText(start)} to ${timeText(end)}`;
}

// "Networking (BSIT-2B), Wednesday 12:30 PM to 2:00 PM"
export const busyText = (row) => `${row.what}, ${meetsText(row)}`;

// The busy times from the server, ready to compare. On the program head and
// GenEd pages an NSTP section only warns; the NSTP page is stopped by all.
export const readBusyTimes = (rows, nstpPage) => rows.map((row) => ({
    ...row,
    // The server counts days from Sunday.
    days: DAYS.filter((_, i) => row.days.includes((i + 1) % 7)),
    start: minutesOf(row.start),
    end: minutesOf(row.end),
    warnsOnly: row.nstp && !nstpPage,
}));

export const overlap = (one, two) =>
    one.start < two.end && two.start < one.end && one.days.some((day) => two.days.includes(day));

// What is in the way of a meeting, if anything. What stops it from being saved comes before a warning.
export function clashOf(busy, meeting) {
    const met = busy.filter((row) => overlap(row, meeting));
    return met.find((row) => !row.warnsOnly) ?? met[0];
}

// What is said about something in the way of a class: it stops the save, or only warns.
export function clashText(part, row, nstpPage = false) {
    const [stop, warn] = {
        section: [nstpPage ? 'Same time as' : 'This section already has'],
        room: ['This room is taken by', 'This room is also used by'],
        instructor: ['This instructor already teaches', 'This instructor also teaches'],
    }[part];

    return row.warnsOnly
        ? { tone: 'warn', text: `${warn} ${busyText(row)}. You can still save.` }
        : { tone: 'stop', text: `${stop} ${busyText(row)}.` };
}

// When a new instructor of a class is not free for its second schedule.
export const secondClashText = (row) => ({
    tone: row.warnsOnly ? 'warn' : 'stop',
    text: `This instructor already teaches ${busyText(row)}, when the second schedule of this class meets.`,
});

// And when nothing is, for the room and instructor that are chosen. Some students may still
// have another class then (see studentClashes).
export function freeMessages({ room, instructor }, studentsToo = true) {
    const unknown = [!room && 'room', !instructor && 'instructor'].filter(Boolean);
    const free = {
        0: studentsToo ? 'Free: nothing else is on at this time.' : 'The section, room and instructor are free at this time.',
        1: `The section and ${room ? 'room' : 'instructor'} are free at this time.`,
        2: 'The section is free at this time.',
    }[unknown.length];

    return [
        { tone: 'good', text: free },
        ...(unknown.length ? [{ tone: 'plain', text: `No ${unknown.join(' or ')} yet.` }] : []),
    ];
}

// The times a class gets by moving it on the strip or the week, in half-hour steps and within
// the school day. Its length stays the same when it moves.
export function movedTo(start, length) {
    const latest = Math.min(LAST_START, DAY_END - length);
    return { start: Math.max(DAY_START, Math.min(latest, Math.round(start / STEP) * STEP)), length };
}

// The same after dragging it, or the edge where it ends, by some minutes. Less than half a step changes nothing.
export function dragged({ start, end }, minutes, byEdge = false) {
    const length = end - start;
    if (Math.abs(minutes) < STEP / 2) return { start, length };
    if (!byEdge) return movedTo(start + minutes, length);

    const longest = Math.floor((DAY_END - start) / STEP) * STEP;
    return { start, length: Math.max(LENGTHS[0], Math.min(longest, Math.round((length + minutes) / STEP) * STEP)) };
}

// The days of a class after one of its days is dragged to another. It never meets twice on one day.
export const dayMoved = (days, from, to) =>
    days.includes(to) ? days : DAYS.filter((day) => day === to || (day !== from && days.includes(day)));

const isFreeAt = (busy, meeting, length) => (start) =>
    start + length <= DAY_END && !clashOf(busy, { ...meeting, start, end: start + length });

// The parts of the day where the whole class fits, out of these start times.
export function freeSpans(busy, meeting, starts = START_TIMES) {
    const length = meeting.end - meeting.start;

    return starts.filter(isFreeAt(busy, meeting, length)).reduce((spans, start) => {
        const last = spans.at(-1);
        if (last && start <= last.end) last.end = start + length;
        else spans.push({ start, end: start + length });
        return spans;
    }, []);
}

// The times of one day in groups that touch each other. `places` says where each is when
// they sit side by side, out of `lanes`.
function groupsOf(rows) {
    const groups = [];

    [...rows].sort((a, b) => a.start - b.start).forEach((row) => {
        const last = groups.at(-1);
        if (!last || row.start >= last.end) return groups.push({ rows: [row], start: row.start, end: row.end });

        last.rows.push(row);
        last.end = Math.max(last.end, row.end);
    });

    return groups.map((group) => {
        const laneEnds = [];
        const places = group.rows.map((row) => {
            const open = laneEnds.findIndex((end) => end <= row.start);
            const lane = open < 0 ? laneEnds.length : open;
            laneEnds[lane] = row.end;
            return lane;
        });

        return { ...group, places, lanes: laneEnds.length };
    });
}

// How the busy times of one day are drawn. Those at the same time sit side by side,
// and where three or more meet (online rooms), they become one block.
export const blocksOf = (rows) => groupsOf(rows).flatMap(({ rows, start, end, places, lanes }, group) => (lanes > 2
    ? [{ rows, start, end, group, lane: 0, lanes: 1 }]
    : rows.map((row, i) => ({ rows: [row], start: row.start, end: row.end, group, lane: places[i], lanes }))));

// The same for times that each keep a block of their own, however many there are.
export const sideBySide = (rows) => groupsOf(rows).flatMap(({ rows, places, lanes }) => rows.map((row, i) => ({ row, lane: places[i], lanes })));

// The free start times nearest to the meeting's own, earliest first.
export function freeStarts(busy, meeting, limit = 2) {
    const length = meeting.end - meeting.start;

    return START_TIMES
        .filter(isFreeAt(busy, meeting, length))
        .sort((a, b) => Math.abs(a - meeting.start) - Math.abs(b - meeting.start))
        .slice(0, limit)
        .sort((a, b) => a - b);
}
