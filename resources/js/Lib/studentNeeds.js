// The "Needs to take again" box of a student's subjects page (App\Services\SubjectsToRetake):
// which classes fit what the student has on the page right now, saved or not.
import { daysOf, meetsText, minutesOf, overlap } from './scheduleForm.js';
import { placesText } from './subjectsToRetake.js';

/** When a class meets, without the parts that have no day or time yet. */
export const meetingsOf = (item) => [item, item.secondary_schedule]
    .filter(Boolean)
    .map(({ day, start_time, end_time }) => ({ days: daysOf(day), start: minutesOf(start_time), end: minutesOf(end_time) }))
    .filter(({ days, start, end }) => days.length > 0 && start !== null && end !== null);

export const scheduleText = (item) => meetingsOf(item).map(meetsText).join(', and ') || 'No schedule yet';

const hasSchedule = (item) => meetingsOf(item).length > 0;

const clashes = (one, two) => meetingsOf(one).some((mine) => meetingsOf(two).some((other) => overlap(mine, other)));

/** To sort classes with those of the student's own program first. */
export const ownFirst = (program) => (one, other) => (other.program === program) - (one.program === program);

/** The subject on the page that is at the same time as a class, if any. */
export const clashWith = (item, kept) => kept.find((subject) => subject.id !== item.id && clashes(item, subject));

/** What is said beside a class: the places left, or why it can't be added. */
export function readClass(item, kept) {
    const clash = clashWith(item, kept);
    const places = Math.max(0, item.max_students - item.student_count);

    return { ...item, fits: !clash && places > 0, note: clash ? `Same time as ${clash.descriptive_title}` : placesText(places) };
}

/**
 * The needs to show beside the subjects on the page. One with a saved class is left out, and
 * `added` is the class that was added but not saved. The classes that fit come first,
 * and of those the ones of the student's own program, where staff mostly put them. Then the ones
 * with a schedule: one without can still get in the way later.
 */
export function needsToShow(needs, subjects, program) {
    const kept = subjects.filter((subject) => !subject.isPendingRemoval);

    return needs
        .map((need) => ({ ...need, taken: kept.find(({ id }) => need.classes.some((item) => item.id === id)) }))
        .filter(({ taken }) => !taken || taken.isPendingAdd)
        .map(({ taken, classes, ...need }) => ({
            ...need,
            added: taken ?? null,
            classes: classes
                .map((item) => readClass(item, kept))
                .sort((one, other) => other.fits - one.fits || ownFirst(program)(one, other) || hasSchedule(other) - hasSchedule(one)),
        }));
}

/**
 * What the box asks for: 'todo' while a class can still be added, 'done' once all that could
 * be added was, and 'none' when nothing can be.
 */
export function needsState(needs) {
    const added = needs.filter((need) => need.added).length;
    const waiting = needs.some((need) => !need.added && !need.again && need.classes.length > 0);

    if (waiting || added === 0) return { state: waiting ? 'todo' : 'none', text: `Needs to take again (${needs.length})` };

    return { state: 'done', text: `Needs to take again: ${added === needs.length ? 'all added' : `${added} added, nothing else to add now`}` };
}
