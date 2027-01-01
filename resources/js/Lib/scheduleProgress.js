// How far the schedules of sections are: what each one still needs, and which to plan next.
// The program's own subjects decide. GenEd is counted apart, because the GenEd office schedules
// most of it, and NSTP not at all (App\Services\ScheduleProgress does the same on the server).
import { isTimed } from './sectionPlan.js';

const PARTS = ['time', 'room', 'instructor'];

/** "1 time, 2 rooms, 1 instructor" */
const needsText = (count) => PARTS
    .filter((part) => count[part] > 0)
    .map((part) => `${count[part]} ${part}${count[part] === 1 ? '' : 's'}`)
    .join(', ');

/** The same numbers as from the server, for the schedules in the planner as they are planned now. */
export function progressOf(items) {
    const count = (schedules) => {
        const without = (part) => schedules.filter(({ plan }) => !plan[part]);
        const untimed = schedules.filter(({ plan }) => !isTimed(plan));

        return {
            total: schedules.length,
            done: schedules.filter(({ plan }) => isTimed(plan) && plan.room && plan.instructor).length,
            time: untimed.length,
            room: without('room').length,
            // A second schedule has the instructor of its class.
            instructor: without('instructor').filter(({ type }) => type === 'main').length,
            started: schedules.some(({ plan }) => isTimed(plan) || plan.room || plan.instructor),
        };
    };

    return {
        own: count(items.filter(({ isNstp, isGened }) => !isNstp && !isGened)),
        gened: count(items.filter(({ isGened }) => isGened)),
    };
}

const TEXTS = { complete: 'Complete', untouched: 'Not started', gened: 'Only GenEd subjects', empty: 'No classes to schedule' };

/**
 * Where the schedule of a section stands: "complete", "started" or "untouched". It is "gened" or
 * "empty" when the section has no subjects of the program to schedule.
 */
export function statusOf({ own, gened }) {
    const state = !own.total ? (gened.total ? 'gened' : 'empty')
        : own.done === own.total ? 'complete' : own.started ? 'started' : 'untouched';
    // Nothing more to say of a section without anything yet.
    const showsGened = gened.done < gened.total && (state !== 'untouched' || gened.started);

    return {
        state,
        text: TEXTS[state] ?? `${own.done} of ${own.total} done`,
        needs: needsText(own),
        gened: showsGened ? `GenEd: ${gened.done} of ${gened.total} done` : null,
    };
}

export const isUnfinished = ({ schedule }) => ['started', 'untouched'].includes(statusOf(schedule).state);

/** "1A" */
export const sectionName = ({ year_level_id, section }) => `${year_level_id}${section}`;

export const byName = (one, other) => one.section.localeCompare(other.section);

/** The sections of all year levels, in the order of the page. */
export const sectionsOf = (yearLevels = []) => yearLevels.flatMap(({ year_section }) => [...year_section].sort(byName));

/** The section to plan next: the first unfinished one after this, starting over at the end. Without `id`, the first of all. */
export function nextSection(sections, id) {
    const at = sections.findIndex((section) => section.id == id);

    return [...sections.slice(at + 1), ...sections.slice(0, Math.max(at, 0))].find(isUnfinished);
}
