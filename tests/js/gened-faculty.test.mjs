import assert from 'node:assert/strict';
import test from 'node:test';
import { beforeText, findTeachers, groupTeachers, jobsText, loadText } from '../../resources/js/Lib/genedFaculty.js';

const teacher = (id, gened, other, more = {}) => ({ id, gened, other, suggested: gened > 0 && other === 0, before: [], first_name: 'Juan', middle_name: 'Dizon', last_name: 'Dela Cruz', user_id_no: `FAC-0000${id}`, ...more });

test('the classes of a teacher in words', () => {
    assert.equal(loadText({ gened: 7, other: 0 }), '7 GenEd classes');
    assert.equal(loadText({ gened: 1, other: 0 }), '1 GenEd class');
    assert.equal(loadText({ gened: 3, other: 1 }), '3 GenEd classes, 1 other');
    assert.equal(loadText({ gened: 1, other: 2 }), '1 GenEd class, 2 others');
    assert.equal(loadText({ gened: 0, other: 2 }), '2 classes, no GenEd');
    assert.equal(loadText({ gened: 0, other: 0 }), 'No classes this semester');
});

test('what else someone taught names the last time and counts the rest', () => {
    const taught = (title) => ({ title, semester_name: 'Second', start_year: 2025, end_year: 2026 });

    assert.equal(beforeText([]), null);
    assert.equal(beforeText([taught('Statistics')]), 'Taught Statistics in Second Semester 2025–2026');
    assert.equal(beforeText([taught('Statistics'), taught('Algebra')]), 'Taught Statistics in Second Semester 2025–2026 and 1 other subject');
    assert.equal(beforeText([{ ...taught('Statistics'), semester_name: 'Summer' }, taught('Algebra'), taught('Logic')]), 'Taught Statistics in Summer 2025–2026 and 2 other subjects');
});

test('a teacher is found by every word of their name, in any order, or by ID number', () => {
    const list = [teacher(1, 1, 0), teacher(2, 1, 0, { first_name: 'Peña', last_name: 'Santos', middle_name: null })];
    const found = (search) => findTeachers(list, search).map(({ id }) => id);

    assert.deepEqual(found(''), [1, 2]);
    assert.deepEqual(found('Dela Cruz, Juan D.'), [1]);
    assert.deepEqual(found('santos pena'), [2]);
    assert.deepEqual(found('fac-00002'), [2]);
    assert.deepEqual(found('juan santos'), []);
});

test('everyone who can be moved is in one group', () => {
    const groups = groupTeachers([teacher(1, 2, 0), teacher(2, 2, 1), teacher(3, 0, 4), teacher(4, 0, 0)]);

    assert.deepEqual(groups.map(({ id, teachers }) => [id, teachers.map((one) => one.id)]), [['only', [1]], ['both', [2]], ['none', [3, 4]]]);
});

test('those who stay are counted by their job', () => {
    const people = (...roles) => roles.map((user_role) => ({ user_role }));

    assert.equal(jobsText(people('registrar', 'evaluator', 'evaluator')), '2 evaluators and 1 registrar');
    assert.equal(jobsText(people('evaluator')), '1 evaluator');
    assert.equal(jobsText(people('registrar', 'evaluator', 'program_head')), '1 evaluator, 1 program head, and 1 registrar');
});
