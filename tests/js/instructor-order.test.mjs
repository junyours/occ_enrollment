import assert from 'node:assert/strict';
import test from 'node:test';
import { byDepartment, bySubject } from '../../resources/js/Lib/instructorOrder.js';

// From A to Z, as the server sends them: 1, 2 and 4 are of department 1, 3 and 5 of department 2.
const INSTRUCTORS = [[1, 1], [2, 1], [3, 2], [4, 1], [5, 2]].map(([id, department_id]) => ({ id, department_id }));
const ETHICS = 7;
const NEW_SUBJECT = 8;

// 98 and 99 know the subject but have left, so they are not among the instructors.
const TEACHING = {
    department: 1,
    subjects: {
        [ETHICS]: { now: [{ id: 5, sections: 3 }, { id: 99, sections: 1 }], before: [4, 98] },
        [NEW_SUBJECT]: { now: [], before: [] },
    },
};

const shown = (groups) => groups.map(({ heading, instructors }) => [heading, instructors.map(({ id }) => id)]);

test('who knows the subject comes first, and nobody is listed twice or left out', () => {
    const groups = bySubject(INSTRUCTORS, TEACHING, ETHICS);

    assert.deepEqual(shown(groups), [
        ['Teaching this subject now', [5]],
        ['Taught this subject before', [4]],
        ['Others in your department', [1, 2]],
        ['Other departments', [3]],
    ]);
    assert.equal(groups[0].instructors[0].sections, 3);
});

test('a subject that nobody has taught yet only has the departments', () => {
    const departments = [['Your department', [1, 2, 4]], ['Other departments', [3, 5]]];

    assert.deepEqual(shown(bySubject(INSTRUCTORS, TEACHING, NEW_SUBJECT)), departments);
    assert.deepEqual(shown(bySubject(INSTRUCTORS, TEACHING, 123)), departments);
});

test('the GenEd office has no department of its own', () => {
    const teaching = { ...TEACHING, department: null };

    assert.deepEqual(shown(bySubject(INSTRUCTORS, teaching, ETHICS)).at(-1), ['All others', [1, 2, 3]]);
    assert.deepEqual(shown(bySubject(INSTRUCTORS, teaching, NEW_SUBJECT)), [['All instructors', [1, 2, 3, 4, 5]]]);
});

test('without knowing who teaches what they stay from A to Z', () => {
    assert.deepEqual(shown(bySubject(INSTRUCTORS, undefined, ETHICS)), [[undefined, [1, 2, 3, 4, 5]]]);
});

test('by department only', () => {
    assert.deepEqual(shown(byDepartment(INSTRUCTORS, 2)), [['Your department', [3, 5]], ['Other departments', [1, 2, 4]]]);
    assert.deepEqual(byDepartment([], 1), []);
});
