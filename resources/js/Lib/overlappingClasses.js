// The students who have two classes at the same time, ready for their page and its Excel file.
import { meetsText, readBusyTimes } from './scheduleForm.js';
import { plain } from './search.js';

/** When both meet: the days they share, from the later start to the earlier end. */
const sharedBy = (one, two) => ({
    days: one.days.filter((day) => two.days.includes(day)),
    start: Math.max(one.start, two.start),
    end: Math.min(one.end, two.end),
});

/** The students from the server. Each of their `pairs` becomes its two `classes` and the time that `both` meet. */
export const readOverlaps = (students) => students.map((student) => ({
    ...student,
    pairs: student.pairs.map((pair) => {
        const classes = readBusyTimes(pair);

        return { classes, both: sharedBy(...classes) };
    }),
}));

/** Where a time is on a line from the first start to the last end of two classes, in percent. */
export function placeOnLine({ start, end }, classes) {
    const first = Math.min(...classes.map((item) => item.start));
    const whole = Math.max(...classes.map((item) => item.end)) - first;

    return { left: `${((start - first) / whole) * 100}%`, width: `${((end - start) / whole) * 100}%` };
}

/** Those whose name, ID number, section or classes have every word of the search. */
export function findStudents(students, search) {
    const words = plain(search).split(/\s+/).filter(Boolean);

    return students.filter((student) => {
        const classes = student.pairs.flatMap((pair) => pair.classes.map(({ what }) => what));
        const text = plain([student.first_name, student.middle_name, student.last_name, student.user_id_no, student.section, ...classes].join(' '));

        return words.every((word) => text.includes(word));
    });
}

// The Excel file: its headings with their width, and a row for each two classes.
export const overlapColumns = {
    'ID Number': 16, 'Last Name': 22, 'First Name': 24, 'Middle Name': 20, 'Enrolled in': 16,
    'First class': 44, 'Time of the first class': 38, 'Second class': 44, 'Time of the second class': 38, 'Both at': 38,
};

export const overlapRows = (students) => students.flatMap((student) => student.pairs.map(({ classes: [one, two], both }) => ({
    'ID Number': student.user_id_no,
    'Last Name': student.last_name,
    'First Name': student.first_name,
    'Middle Name': student.middle_name,
    'Enrolled in': student.section,
    'First class': one.what,
    'Time of the first class': meetsText(one),
    'Second class': two.what,
    'Time of the second class': meetsText(two),
    'Both at': meetsText(both),
})));
