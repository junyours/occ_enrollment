// What the page that gives instructors to classes works out. `edits` holds what is not saved
// yet: the new instructor of a class by the id of the class, or null for none.
import { clashOf, daysOf, daysText, minutesOf, timeText } from './scheduleForm.js';

/** "Mon, Wed 8:00 - 9:30 AM", with what is still missing in words. */
export function meetingText({ day, start_time, end_time }) {
    const days = daysText(daysOf(day)).replaceAll(',', ', ');
    const [start, end] = [start_time, end_time].map(minutesOf);
    // The first AM or PM is only there when the second one is another.
    const isSameHalf = (start < 12 * 60) === (end < 12 * 60);
    const time = start === null ? null : `${isSameHalf ? timeText(start).slice(0, -3) : timeText(start)} - ${timeText(end)}`;

    if (days && time) return `${days} ${time}`;
    return time ? `${time}, no day yet` : days ? `${days}, no time yet` : 'No time yet';
}

export const instructorOf = (cls, edits) => (cls.id in edits ? edits[cls.id] : cls.instructor);

/** Another instructor for a class. The one it is saved with is no change. */
export function withInstructor(edits, cls, instructor) {
    const { [cls.id]: _, ...others } = edits;
    return instructor === cls.instructor ? others : { ...others, [cls.id]: instructor };
}

/** The edits that are still changes: the classes may have been saved or deleted elsewhere since. */
export const stillChanged = (edits, classes) => Object.fromEntries(
    classes.filter((cls) => instructorOf(cls, edits) !== cls.instructor).map((cls) => [cls.id, edits[cls.id]]),
);

/** When everyone is busy in the semester, once these edits are saved. */
export const busyWith = (busy, edits) => busy.map((row) => (row.class_id in edits ? { ...row, instructor: edits[row.class_id] } : row));

/**
 * What an instructor already has when a class meets, with its second schedule, if anything.
 * What stops them from getting it comes before a warning.
 */
export function clashFor(instructor, cls, busy) {
    const theirs = busy.filter((row) => row.instructor === instructor && row.class_id !== cls.id);
    const found = busy.filter((row) => row.class_id === cls.id).map((row) => clashOf(theirs, row)).filter(Boolean);

    return found.find((row) => !row.warnsOnly) ?? found[0];
}

/** Gives an instructor every class that has none, as long as they are free. */
export const withFreeOnes = (edits, classes, instructor, busy) => classes.reduce((all, cls) => (
    instructorOf(cls, all) !== null || clashFor(instructor, cls, busyWith(busy, all)) ? all : withInstructor(all, cls, instructor)
), edits);

/** The hours a week an instructor will have: what is saved, with what these edits add and take away. */
export const hoursWith = (hours, classes, edits, instructor) => classes.reduce((sum, cls) => (
    sum + ((instructorOf(cls, edits) === instructor) - (cls.instructor === instructor)) * cls.hours
), hours[instructor] ?? 0);

/**
 * Who teaches these classes now, the one with the most of them first, then who else gets some
 * with these edits, each with how many they will have. The `chosen` one, whose sections are
 * being selected, is not added yet: nothing on the page may move while they are.
 */
export function instructorsOf(classes, edits, chosen) {
    const countWith = (changes) => classes
        .map((cls) => instructorOf(cls, changes))
        .filter((instructor) => instructor !== null)
        .reduce((counts, instructor) => counts.set(instructor, (counts.get(instructor) ?? 0) + 1), new Map());

    const saved = countWith({});
    const planned = countWith(edits);
    const current = [...saved.keys()].sort((a, b) => saved.get(b) - saved.get(a));
    const added = [...planned.keys()].filter((id) => !saved.has(id) && id !== chosen);

    return [...current, ...added].map((id) => ({ id, count: planned.get(id) ?? 0 }));
}
