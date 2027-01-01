// A made-up student for the guide of the Enroll Student page, to try things on. Nothing here is real or saved.

const PASSED = 'practice-passed';

const ISSUES = {
    [PASSED]: [{ type: 'passed', severity: 'warn', message: 'Already passed (1.9, last semester).' }],
};

/** The classes of the section and one subject to take again, in the shapes of the real ones. */
export function practiceFor({ courseName, yearlevel, section }) {
    const inSection = { class_code: `${courseName}-${yearlevel}${section}`, program: courseName, credit_units: 3, max_students: 40, student_count: 28, secondary_schedule: null };

    return {
        classes: [
            { ...inSection, id: PASSED, subject_code: 'IT111', descriptive_title: 'Programming 1', day: 'Friday', start_time: '08:00', end_time: '11:00' },
            { ...inSection, id: 'practice-2', subject_code: 'IT203', descriptive_title: 'Networking 1', day: 'Mon,Wed', start_time: '09:00', end_time: '10:30' },
            { ...inSection, id: 'practice-3', subject_code: 'ART101', descriptive_title: 'Art Appreciation', day: 'Tue,Thu', start_time: '13:00', end_time: '14:30' },
        ],
        needs: [{
            title: 'Mathematics in the Modern World',
            status: 'failed',
            term: 'last semester',
            usual: [],
            again: false,
            classes: [{
                ...inSection,
                id: 'practice-again',
                class_code: `${courseName}-${yearlevel}${section === 'A' ? 'B' : 'A'}`,
                subject_code: 'MATH101',
                descriptive_title: 'Mathematics in the Modern World',
                day: 'Saturday',
                start_time: '08:00',
                end_time: '11:00',
            }],
        }],
    };
}

/** What the server would say about these classes, like `useEnrollmentCheck`. */
export function practiceCheck(classes) {
    const issuesOf = (id) => ISSUES[id] ?? [];

    return {
        active: true,
        ready: true,
        loading: false,
        error: '',
        result: {},
        issuesOf,
        blocked: [],
        warned: classes.filter(({ id }) => issuesOf(id).length > 0).map(({ id }) => ({ class_id: id, issues: issuesOf(id) })),
    };
}
