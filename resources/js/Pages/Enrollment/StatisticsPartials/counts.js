// What the Enrollment Statistics page adds up from app/Services/EnrollmentStatistics.php, for
// every program together or for the one that was picked.

export const YEARS = [
    { id: 1, name: "1st year" },
    { id: 2, name: "2nd year" },
    { id: 3, name: "3rd year" },
    { id: 4, name: "4th year" },
];

// The ids of the student_type table, in the order that the page lists them.
const TYPES = [
    { id: 3, name: "Old" },
    { id: 1, name: "Freshman" },
    { id: 2, name: "Transferee" },
    { id: 4, name: "Returnee" },
];

const ALMOST_FULL = 0.95;
const DAY = 24 * 60 * 60 * 1000;

const sum = (list, value) => list.reduce((total, item) => total + value(item), 0);

export const percent = (part, whole) => (whole ? Math.round((part / whole) * 100) : 0);

export const isFull = (section) => section.students >= section.places;

/** How full these sections are. A section over its limit has no places left, not fewer than none. */
export function countPlaces(sections) {
    const places = sum(sections, (section) => section.places);
    const left = sum(sections, (section) => Math.max(section.places - section.students, 0));
    const taken = places - left;

    return {
        sections: sections.length,
        students: sum(sections, (section) => section.students),
        places,
        taken,
        left,
        full: sections.filter(isFull).length,
        empty: sections.filter((section) => section.students === 0).length,
        almostFull: places > 0 && taken / places >= ALMOST_FULL,
    };
}

export function countTypes(programs) {
    const people = programs.flatMap((program) => program.people);
    const total = sum(people, (row) => row.students);

    return TYPES.map(({ id, name }) => {
        const students = sum(people.filter((row) => row.type === id), (row) => row.students);

        return { name, students, share: percent(students, total) };
    });
}

export function countGenders(programs) {
    const people = programs.flatMap((program) => program.people);
    const count = (gender, rows) => sum(rows.filter((row) => row.gender === gender), (row) => row.students);
    const both = (rows) => ({ male: count("Male", rows), female: count("Female", rows) });

    return {
        years: YEARS.map((year) => ({ ...year, ...both(people.filter((row) => row.year === year.id)) })),
        all: both(people),
    };
}

/** How many of last semester's 1st to 3rd years are back, or null when there is nobody to expect. */
export function countReturning(programs) {
    const expected = sum(programs, (program) => program.returning?.expected ?? 0);
    const back = sum(programs, (program) => program.returning?.back ?? 0);

    return expected ? { expected, back, missing: expected - back, share: percent(back, expected) } : null;
}

/** The programs by department, in the order they come: [["CIT", [...]], ...]. */
export function byDepartment(programs) {
    const departments = new Map();
    programs.forEach((program) => departments.set(program.department, [...(departments.get(program.department) ?? []), program]));

    return [...departments];
}

/** The days of these programs together, by date. Only the days that anyone enrolled on. */
function addUpDays(lists) {
    const days = new Map();
    lists.flat().forEach(({ date, students }) => days.set(date, (days.get(date) ?? 0) + students));

    return [...days].sort(([a], [b]) => a.localeCompare(b)).map(([date, students]) => ({ date, students }));
}

const daysBetween = (from, to) => Math.round((Date.parse(to) - Date.parse(from)) / DAY);

const addDays = (date, count) => new Date(Date.parse(date) + count * DAY).toISOString().slice(0, 10);

export const showDate = (date, options = { month: "short", day: "numeric" }) =>
    new Date(`${date}T00:00`).toLocaleDateString("en-US", options);

/** The total after each of these days, with the day counted from the first one: [{ day, total }]. */
function runningTotal(days, firstDay) {
    let total = 0;

    return days.map(({ date, students }) => ({ day: daysBetween(firstDay, date), total: (total += students) }));
}

/**
 * The day that a chart ends at. A few students can enroll months after everyone else, which would
 * squeeze the weeks that matter, so then it ends once nearly all of them were in.
 */
function lastDayToShow(points) {
    const last = points.at(-1);

    if (!last) return 0;

    const nearlyAll = points.find((point) => point.total >= last.total * 0.995).day;

    return last.day - nearlyAll > nearlyAll / 2 ? nearlyAll : last.day;
}

/**
 * One entry for each day of enrollment, also the days without any, and how many enrolled later
 * than those. `every` holds all the programs of the page, so the dates stay the same from tab to tab.
 */
export function countPerDay(programs, every) {
    const all = addUpDays(every.map((program) => program.days));
    const own = addUpDays(programs.map((program) => program.days));
    const students = new Map(own.map((day) => [day.date, day.students]));
    const end = all.length ? lastDayToShow(runningTotal(all, all[0].date)) : -1;

    const days = Array.from({ length: end + 1 }, (_, index) => {
        const date = addDays(all[0].date, index);

        return { date, students: students.get(date) ?? 0 };
    });

    return { days, later: sum(own, (day) => day.students) - sum(days, (day) => day.students) };
}

/** The day that most students enrolled on; the earliest one when two are the same. */
export const busiestDay = (programs) =>
    addUpDays(programs.map((program) => program.days)).reduce((most, day) => (day.students > most.students ? day : most));

export const enrolledOn = (programs, date) =>
    sum(programs.flatMap((program) => program.days).filter((day) => day.date === date), (day) => day.students);

/** Round numbers for the side of a chart, from 0 to just over the highest: 0, 50, 100, 150. */
export function axisTicks(highest) {
    const size = 10 ** Math.floor(Math.log10(Math.max(highest, 1)));
    const step = Math.max([0.1, 0.2, 0.5, 1, 2].map((part) => part * size).find((part) => highest / part <= 5) ?? size, 1);

    return Array.from({ length: Math.ceil(highest / step) + 1 }, (_, index) => Math.round(index * step));
}

/**
 * How many had enrolled last year. While enrollment is open that is by the same day, counted from
 * the day that each of them started; once it is closed, in the end. Null without a last year.
 */
export function countLastYear(programs, statistics) {
    if (!statistics.last_year_first_day) return null;

    return sum(lastYearSoFar(programs, statistics), (day) => day.students);
}

/** Whether more enrolled last year after this day, so its number is not the final one yet. */
export const lastYearGoesOn = (programs, statistics) =>
    lastYearSoFar(programs, statistics).length < programs.flatMap((program) => program.last_year_days).length;

function lastYearSoFar(programs, { closed, today, first_day, last_year_first_day }) {
    const through = closed || !first_day ? Infinity : daysBetween(first_day, today);

    return programs.flatMap((program) => program.last_year_days).filter((day) => daysBetween(last_year_first_day, day.date) <= through);
}

/**
 * The total after each day of enrollment, this year's and last year's from their own first day.
 * This year's line stops at its last enrollment. The last point of a line has everyone who
 * enrolled after it too.
 */
export function countSoFar(programs, { first_day, last_year_first_day }) {
    const now = runningTotal(addUpDays(programs.map((program) => program.days)), first_day);
    const before = last_year_first_day
        ? runningTotal(addUpDays(programs.map((program) => program.last_year_days)), last_year_first_day)
        : [];
    const totals = { now: now.at(-1)?.total ?? 0, before: before.at(-1)?.total ?? 0 };
    const lastDay = lastDayToShow(now);
    const end = Math.max(lastDay, lastDayToShow(before), 1);
    const after = (points, day) => points.reduce((total, point) => (point.day <= day ? point.total : total), 0);

    return {
        totals,
        lastDay,
        end,
        hasLastYear: before.length > 0,
        days: Array.from({ length: end + 1 }, (_, day) => ({
            day,
            date: addDays(first_day, day),
            now: day < lastDay ? after(now, day) : day === lastDay ? totals.now : null,
            nowGoesOn: day === lastDay && now.at(-1)?.day > lastDay,
            lastYearDate: before.length > 0 ? addDays(last_year_first_day, day) : null,
            before: before.length === 0 ? null : day === end ? totals.before : after(before, day),
            beforeGoesOn: day === end && before.at(-1)?.day > end,
        })),
    };
}
