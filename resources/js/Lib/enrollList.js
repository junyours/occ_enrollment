// The list of classes on the Enroll Student page and on a student's subjects page: what can still be added
// to it, and how it fills the week.
import { isFull } from './classPlaces.js';
import { sameSubject } from './sameSubject.js';
import { clashWith, meetingsOf } from './studentNeeds.js';

/** The classes of subjects that the student passed already, with what the check says about it. */
export const passedIn = (classes, issuesOf) => classes
    .map((item) => ({ item, why: issuesOf(item.id).find(({ type, severity }) => type === 'passed' && severity === 'warn')?.message }))
    .filter(({ why }) => why);

/**
 * What a class of the list asks for: 'stop' when it can't be saved, 'warn' when someone has to
 * decide, or nothing. A full class was already asked about when it was added.
 */
export function toneOf({ addedFull }, issues) {
    if (issues.some(({ severity }) => severity === 'block')) return 'stop';

    return issues.some(({ severity, type }) => severity === 'warn' && !(addedFull && type === 'full')) ? 'warn' : '';
}

/** Why a class can't be put in the list, or nothing when it can. A full one still can, after a question. */
export function whyNot(item, classes) {
    const same = classes.find((other) => other.id === item.id) ?? classes.find((other) => sameSubject(other, item));
    if (same) return same.id === item.id ? 'In the list' : 'Another class of it is in the list';

    const clash = clashWith(item, classes);
    return clash ? `Same time as ${clash.descriptive_title}` : '';
}

/**
 * What is said about each class of a student who is enrolled already: the check of the added ones, and
 * saved ones at the same time as another. Those stay until someone decides, so they are only a warning.
 */
export const editIssues = (classes, check) => (id) => {
    const item = classes.find((one) => one.id === id);
    const clash = item && clashWith(item, classes);

    return [
        ...(item?.isAdded ? check.issuesOf(id) : []),
        ...(clash ? [{ type: 'clash', severity: 'warn', message: `Same time as ${clash.descriptive_title}.` }] : []),
    ];
};

/** What the search found, with those that can be added first and the full ones after them. */
export const searchRows = (found, classes) => found
    .map((item) => ({ ...item, why: whyNot(item, classes) }))
    .sort((one, other) => Boolean(one.why) - Boolean(other.why) || isFull(one) - isFull(other));

export const unitsOf = (classes) => classes.reduce((sum, { credit_units }) => sum + (Number(credit_units) || 0), 0);

/** When the classes meet, one for each day. */
export const weekOf = (classes) => classes.flatMap((item) => meetingsOf(item)
    .flatMap(({ days, start, end }) => days.map((day) => ({ day, start, end, item }))));
