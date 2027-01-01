// Which students would have two classes at the same time. They only warn: one student with
// subjects of another section doesn't stop a class from moving.
import { meetsText, overlap } from './scheduleForm.js';

/**
 * From what the server knows of the students of a section and the busy times of the semester,
 * a function that says who of a class has something else at a meeting: how many they are, out
 * of how many, and `groups`, each with what is on then (a busy row) and its students.
 */
export function studentClashes({ counts, students }, busy) {
    const rows = new Map(busy.map((row) => [row.id, row]));
    const others = students.map((student) => ({ ...student, rows: student.busy.map((id) => rows.get(id)).filter(Boolean) }));

    return (classId, meeting) => {
        const groups = new Map();
        const met = others.filter((student) => {
            if (!student.classes.includes(classId)) return false;

            const inTheWay = student.rows.filter((row) => overlap(row, meeting)
                // Their NSTP section and its subject are one class, not two.
                && !(row.nstp && student.nstp_class === classId));
            inTheWay.forEach((row) => groups.set(row.id, { row, students: [...(groups.get(row.id)?.students ?? []), student] }));
            return inTheWay.length > 0;
        });

        return {
            count: met.length,
            total: counts[classId] ?? 0,
            groups: [...groups.values()].sort((one, other) => other.students.length - one.students.length),
        };
    };
}

const have = (count) => `${count === 1 ? 'has' : 'have'} another class`;

export const studentsText = (count) => `${count} ${count === 1 ? 'student' : 'students'}`;

/** "2 students have another class then", where there is little room. */
export const clashShort = (count) => `${studentsText(count)} ${have(count)} then`;

export const clashMessage = ({ count, total }) => ({
    tone: 'warn',
    text: `${count} of ${studentsText(total)} ${have(count)} at this time. You can still save.`,
});

// The Excel file of them: its headings with their width, and a row for each class in the way.
export const clashColumns = {
    'ID Number': 16, 'Last Name': 22, 'First Name': 24, 'Middle Name': 20, 'Enrolled in': 16,
    'This class': 44, 'Its time': 38, 'Other class then': 44, 'Time of the other class': 38,
};

const byName = (one, other) => `${one.last_name} ${one.first_name}`.localeCompare(`${other.last_name} ${other.first_name}`);

export const clashRows = (groups, name, meeting) => groups
    .flatMap(({ row, students }) => students.map((student) => ({ student, row })))
    .sort((one, other) => byName(one.student, other.student))
    .map(({ student, row }) => ({
        'ID Number': student.user_id_no,
        'Last Name': student.last_name,
        'First Name': student.first_name,
        'Middle Name': student.middle_name,
        'Enrolled in': student.section,
        'This class': name,
        'Its time': meetsText(meeting),
        'Other class then': row.what,
        'Time of the other class': meetsText(row),
    }));

// Without them the rest of the form still works.
export const NOT_CHECKED = { tone: 'plain', text: 'The students’ other classes could not be loaded, so they are not checked.' };
