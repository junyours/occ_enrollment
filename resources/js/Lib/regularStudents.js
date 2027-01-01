// The three lists of the Regular Students page (app/Services/StudentStanding.php), its search and its Excel files.
import { plain } from './search.js';

export const LISTS = [
    { id: 'regular', name: 'Regular', about: 'All subjects of their section, no failure or drop' },
    { id: 'failed', name: 'Failed or dropped', about: 'Until they take the subject again and pass it' },
    { id: 'other', name: 'Other students', about: 'No failure or drop, but not exactly the subjects of their section' },
];

export const RESULT = { failed: 'Failed', dropped: 'Dropped' };

/** "This semester", or "2nd sem 2025–2026, taking it again now". */
export const whenText = ({ term, again }) => (term === null ? 'This semester' : `${term}${again ? ', taking it again now' : ''}`);

/** "All 8 subjects", "6 of 8 subjects", and for someone who takes everything elsewhere "None of their section's subjects". */
export const loadText = ({ taken, of }) => (taken === 0 ? 'None of their section’s subjects' : taken === of ? `All ${of} subjects` : `${taken} of ${of} subjects`);

/** Those whose name, ID number, section or listed subjects have every word of the search. */
export function findStudents(students, search) {
    const words = plain(search).split(/\s+/).filter(Boolean);
    if (words.length === 0) return students;

    return students.filter((student) => {
        const text = plain([
            student.first_name, student.middle_name, student.last_name, student.user_id_no, student.section,
            ...student.open.map(({ title }) => title), ...student.missing, ...student.outside, ...student.failing_midterm,
        ].join(' '));

        return words.every((word) => text.includes(word));
    });
}

/** The students by section, in the order they came. */
export function bySection(students) {
    const sections = new Map();
    students.forEach((student) => sections.set(student.section, [...(sections.get(student.section) ?? []), student]));

    return [...sections];
}

const WHO = { 'ID Number': 16, 'Last Name': 22, 'First Name': 24, 'Middle Name': 20, 'Enrolled in': 16 };
const MIDTERM = { 'Failing at midterm': 44 };

// The headings of each list's Excel file, with their width.
export const standingColumns = {
    regular: { ...WHO, Subjects: 18, ...MIDTERM },
    failed: { ...WHO, 'Failed or dropped': 44, Result: 12, When: 24, 'Taking it again now': 20, ...MIDTERM },
    other: { ...WHO, Subjects: 18, 'Does not take': 60, 'With other sections': 60, ...MIDTERM },
};

/** A row for each student, or for each failed or dropped subject. */
export const standingRows = (list, students) => students.flatMap((student) => {
    const who = {
        'ID Number': student.user_id_no,
        'Last Name': student.last_name,
        'First Name': student.first_name,
        'Middle Name': student.middle_name,
        'Enrolled in': student.section,
    };
    const midterm = { 'Failing at midterm': student.failing_midterm.join(', ') };

    if (list === 'failed') {
        return student.open.map((subject) => ({
            ...who,
            'Failed or dropped': subject.title,
            Result: RESULT[subject.status],
            When: subject.term ?? 'This semester',
            'Taking it again now': subject.again ? 'Yes' : 'No',
            ...midterm,
        }));
    }

    return [{
        ...who,
        Subjects: loadText(student),
        ...(list === 'other' && { 'Does not take': student.missing.join(', '), 'With other sections': student.outside.join(', ') }),
        ...midterm,
    }];
});
