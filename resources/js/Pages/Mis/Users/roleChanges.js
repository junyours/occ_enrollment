const TEACH = 'teach classes and submit grades';
const ENROLL = 'enroll students and change their subjects';

// What each role is for, in the words of "They can now …" and "They can no longer …".
const WORK = {
    academic_dean: ['see the schedules and the submitted grades of every department'],
    billing: ['look after the student balances and the fees'],
    evaluator: [TEACH, ENROLL],
    faculty: [TEACH],
    gened_coordinator: ['make the schedules of the GenEd classes', 'look after the GenEd faculty and check their grades'],
    gened_faculty: [TEACH],
    guidance: ['run the faculty evaluation'],
    librarian: ['look after the approval sheets'],
    nstp_director: ['look after the NSTP: its sections, schedules, teachers and grades'],
    president: ['see the enrollment numbers'],
    program_head: [TEACH, ENROLL, 'make the schedules of their department', 'look after its teachers and check their grades'],
    registrar: [TEACH, ENROLL, 'look after the school year, the student records and the deployed grades'],
    vpaa: ['see the results of the faculty evaluation'],
};

export const IN_DEPARTMENT = ['evaluator', 'faculty', 'program_head'];

const teaches = (role) => WORK[role]?.includes(TEACH) ?? false;
const checkerOf = ({ role, department }) => {
    if (role === 'gened_faculty') return 'The GenEd coordinator';

    return ['faculty', 'evaluator'].includes(role) ? `The program head of ${department}` : null;
};
const classesInWords = (count) => `${count} ${count === 1 ? 'class' : 'classes'}`;

/**
 * What another role means for somebody: `{ blocked, changes }`. `from` and `to` are `{ role, label, department }`,
 * with the short name of the department. A change that takes something away has `warns`.
 */
export function whatChanges({ from, to, classes, isOnlyOne, headOfDepartment }) {
    const before = WORK[from.role] ?? [];
    const after = WORK[to.role] ?? [];
    const changes = [];
    const good = (text) => changes.push({ text });
    const warn = (text) => changes.push({ text, warns: true });

    if (classes > 0 && !teaches(to.role)) {
        return {
            blocked: `They still teach ${classesInWords(classes)} and could not submit the grades anymore. Give ${classes === 1 ? 'it' : 'those'} to somebody else first.`,
            changes: [],
        };
    }

    after.filter((work) => !before.includes(work)).forEach((work) => good(`They can now ${work}`));
    if (after.length === 0) warn('This role has no page of its own in the SIS yet');

    const checker = checkerOf(to);
    if (checker && checker !== checkerOf(from)) good(`${checker} checks the grades of all their classes`);
    if (classes > 0) good(`They keep their ${classesInWords(classes)} and the students in ${classes === 1 ? 'it' : 'them'}`);

    before.filter((work) => !after.includes(work)).forEach((work) => warn(`They can no longer ${work}`));

    if (from.role === 'program_head' && !(to.role === 'program_head' && to.department === from.department) && from.department) {
        warn(`${from.department} has no program head until you or the registrar choose one`);
    }
    if (to.role === 'program_head' && headOfDepartment) warn(`${headOfDepartment} is the program head of ${to.department} now, and goes back to Faculty`);
    if (isOnlyOne && !IN_DEPARTMENT.includes(from.role) && from.role !== 'gened_faculty') {
        warn(`Nobody else is ${from.label}, so nobody can do that work until you give somebody this role`);
    }

    return { blocked: null, changes };
}
