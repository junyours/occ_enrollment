// The Subjects to Take Again page (app/Services/SubjectsToRetake.php): its groups, its search and its Excel file.
import { RESULT } from './regularStudents.js';
import { meetsText, readBusyTimes } from './scheduleForm.js';
import { plain } from './search.js';

// Who makes the schedules can do something about the first two.
export const GROUPS = [
    { id: 'none', name: 'No class yet', about: 'No section has it this semester' },
    { id: 'few', name: 'Not enough places', about: 'Fewer places left than students who need it' },
    { id: 'has', name: 'Has places', about: 'They can join a class of any section' },
    { id: 'later', name: 'Another semester', about: 'No class, but their programs have it in another semester' },
];

const TERMS = { 1: 'first semester', 2: 'second semester', 3: 'summer' };

/** "Usually in the first semester", or nothing when their programs don't say. */
export function usualText(usual) {
    if (usual.length === 0) return '';
    if (usual.includes(1) && usual.includes(2)) return `Usually in both semesters${usual.includes(3) ? ' and the summer' : ''}`;

    return `Usually in the ${usual.map((id) => TERMS[id]).join(' and the ')}`;
}

export const placesText = (places) => (places === 0 ? 'Full' : `${places} ${places === 1 ? 'place' : 'places'} left`);

export const classesText = ({ classes, places }) => `${classes.length} ${classes.length === 1 ? 'class' : 'classes'}, ${placesText(places).toLowerCase()}`;

/** "Monday 8:00 AM to 11:00 AM", for each time that the class meets. */
export const scheduleText = ({ meets }) => (meets.length === 0 ? 'No schedule yet' : readBusyTimes(meets).map(meetsText).join(', and '));

/** Those whose title, or the name, ID number or section of one of its students, has every word of the search. */
export function findSubjects(subjects, search) {
    const words = plain(search).split(/\s+/).filter(Boolean);
    if (words.length === 0) return subjects;

    const has = (text) => words.every((word) => plain(text).includes(word));

    return subjects.filter(({ title, students }) => has(title)
        || students.some((student) => has([student.first_name, student.middle_name, student.last_name, student.user_id_no, student.section].join(' '))));
}

/** The groups that have a subject, each with its own. */
export const byGroup = (subjects) => GROUPS
    .map((group) => ({ ...group, subjects: subjects.filter(({ status }) => status === group.id) }))
    .filter((group) => group.subjects.length > 0);

// The headings of the Excel file, with their width.
export const retakeColumns = {
    Subject: 50, 'ID Number': 16, 'Last Name': 22, 'First Name': 24, 'Middle Name': 20, 'Was enrolled in': 16, Result: 12, When: 24, 'Class this semester': 24,
};

/** A row for each student of each subject. */
export const retakeRows = (subjects) => subjects.flatMap((subject) => subject.students.map((student) => ({
    Subject: subject.title,
    'ID Number': student.user_id_no,
    'Last Name': student.last_name,
    'First Name': student.first_name,
    'Middle Name': student.middle_name,
    'Was enrolled in': student.section,
    Result: RESULT[student.status],
    When: student.term,
    'Class this semester': subject.classes.length > 0 ? classesText(subject) : GROUPS.find(({ id }) => id === subject.status).name,
})));
