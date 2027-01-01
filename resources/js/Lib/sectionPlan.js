// What the planner of a section works out: its classes as they are planned now, where each
// can go, what is in the way and what has to be saved. Times are minutes after midnight.
import { DAYS, DAY_END, clashOf, dayMoved, daysOf, daysText, freeSpans, lengthText, minutesOf, timeOf } from './scheduleForm.js';

const [MON, TUE, WED, THU, FRI, SAT, SUN] = DAYS;

// How classes meet here: on how many days, and for how many minutes.
export const MEETINGS = [[2, 90], [1, 180], [1, 120], [2, 60], [1, 300], [2, 150]].map(([count, length]) => ({ count, length }));

// The days and times that most classes have here, by how they meet (counted in the First
// Semester of 2026-2027). They are only offered: a class can be dragged to any other time.
const USUAL_DAYS = { 1: [MON, TUE, WED, THU, FRI, SAT].map((day) => [day]), 2: [[MON, WED], [TUE, THU]] };
const USUAL_STARTS = {
    60: ['8:00', '9:00', '10:00', '11:00', '13:00', '14:00', '15:00', '16:30', '17:30', '18:30'],
    90: ['7:30', '9:00', '10:30', '12:00', '13:30', '15:00', '17:00', '18:30'],
    120: ['7:30', '9:30', '11:30', '13:30', '15:30', '17:30'],
    150: ['7:30', '10:00', '13:00', '17:00'],
    180: ['7:30', '10:30', '13:30', '17:00'],
    300: ['7:30', '13:30'],
};

// The two days of a class that meets twice, by the day it is dragged to.
const PAIRS = { [MON]: [MON, WED], [TUE]: [TUE, THU], [WED]: [MON, WED], [THU]: [TUE, THU], [FRI]: [WED, FRI], [SAT]: [FRI, SAT], [SUN]: [SAT, SUN] };

const isSame = (days, others) => days.join() === others.join();

// Never past the end of the day.
const fitted = (start, length) => ({ start: Math.min(start, DAY_END - length), length });

/** "Twice a week, 1h 30m" */
export const meetingText = ({ count, length }) => `${['Once', 'Twice'][count - 1] ?? `${count} times`} a week, ${lengthText(length)}`;

export const isTimed = ({ days, start }) => days.length > 0 && start !== null;
export const meetingOf = ({ days, start, length }) => ({ days, start, end: start + length });
export const isSamePlace = (one, other) => one === other
    || (!!one && !!other && isSame(one.days, other.days) && one.start === other.start && one.length === other.length);

/** Back to the list: without a day and time, but still as long as it was. */
export const offTheWeek = ({ count, length }) => ({ days: [], start: null, count, length });

/** How many hours a week a subject has. */
export const hoursOfSubject = (subject) => Number(subject?.lecture_hours ?? 0) + Number(subject?.laboratory_hours ?? 0);

/** The schedules of a section, a second one after its class, each as it is saved. */
export const schedulesOf = (classes) => classes.flatMap((cls) => [['main', cls], ['second', cls.secondary_schedule]]
    .filter(([, schedule]) => schedule)
    .map(([type, schedule]) => {
        const start = minutesOf(schedule.start_time);

        return {
            key: `${type === 'second' ? 'second' : 'class'}-${schedule.id}`,
            type,
            id: schedule.id,
            classId: cls.id,
            name: cls.subject.descriptive_title,
            code: cls.subject.subject_code,
            isNstp: cls.subject.type === 'nstp',
            isGened: cls.subject.type === 'gened',
            subject: cls.subject.id,
            hours: hoursOfSubject(cls.subject),
            weekly: hoursOfSubject(cls.subject) * 60 || 180,
            room: schedule.room,
            instructor: cls.instructor && { ...cls.instructor.instructor_info, id: cls.faculty_id },
            saved: {
                days: daysOf(schedule.day),
                start,
                length: start === null ? null : minutesOf(schedule.end_time) - start,
                room: schedule.room_id ?? null,
                instructor: cls.faculty_id ?? null,
            },
        };
    }));

// How many minutes a week a schedule should have: what its subject needs, less what the other
// schedule of the class has. Two schedules are three hours and the rest.
const needsOf = ({ type, weekly }, other) => (!other ? weekly
    : isTimed(other) ? weekly - other.days.length * other.length
        : type === 'second' ? weekly - 180 : 180);

// How a class without a time will likely meet. One of two schedules is mostly twice a week.
const likelyMeeting = (needs, other) =>
    MEETINGS.find(({ count, length }) => count * length === needs && !(other && count === 1)) ?? MEETINGS[0];

// What is planned of one schedule. A part that was locked since is as it is saved, and a
// class is not put on a time without a day.
function planned({ saved }, changes, locked) {
    const plan = { ...saved, ...changes };
    if (locked.includes('day')) plan.days = saved.days;
    if (locked.includes('time') || (!plan.days.length && plan.start !== null)) Object.assign(plan, { start: saved.start, length: saved.length ?? plan.length });
    for (const part of ['room', 'instructor']) if (locked.includes(part)) plan[part] = saved[part];

    return plan;
}

/** The schedules with the changes that were made to them, by their key. */
export function planOf(schedules, edits, locked = []) {
    const items = schedules.map((item) => ({ ...item, plan: planned(item, edits[item.key], locked) }));

    return items.map((item) => {
        const other = items.find(({ classId, key }) => classId === item.classId && key !== item.key)?.plan;
        const { plan } = item;
        const needs = needsOf(item, other);

        return {
            ...item,
            needs,
            plan: {
                ...plan,
                ...(isTimed(plan) ? { count: plan.days.length } : !plan.count && likelyMeeting(needs, other)),
                // A second schedule has the instructor of its class.
                ...(item.type === 'second' && { instructor: other.instructor }),
            },
        };
    });
}

/** What is saved of each schedule that changed, and only the parts that did. */
export const changesOf = (items) => items.map(({ type, id, saved, plan }) => ({
    type,
    id,
    ...(!isSame(plan.days, saved.days) && { day: daysText(plan.days) || 'TBA' }),
    ...((plan.start !== saved.start || (plan.start !== null && plan.length !== saved.length)) && (plan.start === null
        ? { start_time: 'TBA', end_time: 'TBA' }
        : { start_time: timeOf(plan.start), end_time: timeOf(plan.start + plan.length) })),
    ...(plan.room != saved.room && { room_id: plan.room }),
    ...(type === 'main' && plan.instructor != saved.instructor && { faculty_id: plan.instructor }),
})).filter((changes) => Object.keys(changes).length > 2);

/** Also a second schedule whose class gets another instructor. */
export const isChanged = (item) => changesOf([item]).length > 0 || item.plan.instructor != item.saved.instructor;

/**
 * All that a schedule of this section can't be at the same time with: the others of the
 * section as they are planned, and those `elsewhere` in its room or with its instructor.
 */
export const rowsAround = ({ key, plan }, items, elsewhere) => [
    ...items.filter((other) => other.key !== key && isTimed(other.plan))
        .map((other) => ({ id: other.key, ...meetingOf(other.plan), what: other.name, parts: ['section'] })),
    ...elsewhere
        .map((row) => ({ ...row, parts: ['room', 'instructor'].filter((part) => plan[part] && row[part] == plan[part]) }))
        .filter(({ parts }) => parts.length),
];

/** Every place where a dragged class fits, by day: { day, start, end }. `from` is the day it is dragged by. */
export function freePlaces(plan, from, rows, locked = []) {
    const starts = locked.includes('time') ? [plan.start] : undefined;

    return DAYS.filter((day) => !locked.includes('day') || plan.days.includes(day)).flatMap((day) => (
        freeSpans(rows, { days: daysAt(plan, day, from), start: 0, end: plan.length }, starts).map((span) => ({ day, ...span }))
    ));
}

/** What is in the way of a schedule: at most one thing for the section, the room and the instructor. */
export function clashesOf(item, items, elsewhere) {
    if (!isTimed(item.plan)) return [];
    const rows = rowsAround(item, items, elsewhere);

    return ['section', 'room', 'instructor']
        .map((part) => ({ part, row: clashOf(rows.filter(({ parts }) => parts.includes(part)), meetingOf(item.plan)) }))
        .filter(({ row }) => row);
}

/** Whether a schedule can go to another day or time while these parts are locked. */
export const canPlace = ({ days, start }, locked) => (locked.includes('day')
    ? days.length > 0 && !locked.includes('time')
    : start !== null || !locked.includes('time'));

/** The usual times where a schedule can go, other than where it is. */
export function freeTimes(item, items, elsewhere, locked = []) {
    const { plan } = item;
    if (!canPlace(plan, locked)) return [];

    const rows = rowsAround(item, items, elsewhere);
    const dayChoices = locked.includes('day') ? [plan.days] : USUAL_DAYS[plan.count] ?? [];
    const starts = locked.includes('time') ? [plan.start] : (USUAL_STARTS[plan.length] ?? []).map(minutesOf);

    return dayChoices
        .flatMap((days) => starts.map((start) => ({ days, start, length: plan.length })))
        .filter((time) => !isSamePlace(time, plan) && !clashOf(rows, meetingOf(time)));
}

/** What is left of these blocks above and below the classes, and where they were cut. */
export const besides = (blocks, classes) => classes.reduce((left, { start, end }) => left.flatMap((block) => [
    { ...block, end: Math.min(block.end, start), isCutBelow: block.isCutBelow || block.end > start },
    { ...block, start: Math.max(block.start, end), isCutAbove: block.isCutAbove || block.start < end },
].filter((piece) => piece.start < piece.end)), blocks);

/** The days of a schedule once it is dragged to `to`, by its block on `from`. Two usual days stay two usual days. */
export function daysAt({ days, count }, to, from) {
    if (days.includes(to)) return days;
    if (count === 1) return [to];
    if (count === 2 && (!days.length || Object.values(PAIRS).some((pair) => isSame(pair, days)))) return PAIRS[to];

    return from ? dayMoved(days, from, to) : days;
}

/** A schedule that meets on another number of days, or longer or shorter. */
export function metAs(plan, { count, length }) {
    if (!isTimed(plan)) return { count, length };
    const days = count === plan.days.length ? plan.days : count === 1 ? [plan.days[0]] : PAIRS[plan.days[0]];

    return { days, ...fitted(plan.start, length) };
}

/**
 * The places of two classes once they trade: each on the days and at the start of the other.
 * One that meets twice and one that meets once also trade how long they meet, when that is
 * as much a week. Otherwise they can't trade.
 */
export function traded(one, other) {
    const isAlike = one.days.length === other.days.length;
    if (!isAlike && one.days.length * one.length !== other.days.length * other.length) return null;
    const as = ({ length }, there) => ({ days: there.days, ...fitted(there.start, isAlike ? length : there.length) });

    return [as(one, other), as(other, one)];
}

/**
 * The trade to offer once a schedule was put where another one of the section is, coming from
 * `was`: the new place of both, by their key. Nothing when one of them would still have
 * something in its way.
 */
export function tradeOf(item, was, other, items, elsewhere) {
    const trade = isTimed(was) && traded(was, other.plan);
    if (!trade) return null;

    const places = { [item.key]: trade[0], [other.key]: trade[1] };
    const after = items.map((one) => ({ ...one, plan: { ...one.plan, ...places[one.key] } }));
    const isFree = after.filter(({ key }) => places[key])
        .every((one) => clashesOf(one, after, elsewhere).every(({ row }) => row.warnsOnly));

    return isFree ? places : null;
}
