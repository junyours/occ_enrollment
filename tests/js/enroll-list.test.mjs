import assert from 'node:assert/strict';
import test from 'node:test';
import { editIssues, passedIn, searchRows, toneOf, unitsOf, weekOf, whyNot } from '../../resources/js/Lib/enrollList.js';

const item = (id, subject_code, day, more = {}) => ({ id, subject_code, descriptive_title: subject_code, day, start_time: '08:00', end_time: '10:00', credit_units: 3, max_students: 40, student_count: 30, secondary_schedule: null, ...more });

test('finds the subjects that were passed already, with the reason', () => {
    const issues = { 1: [{ type: 'passed', severity: 'warn', message: 'Already passed (1.6).' }], 2: [{ type: 'passed', severity: 'note', message: 'Possibly passed.' }], 3: [{ type: 'full', severity: 'warn', message: 'Full.' }] };
    const classes = [1, 2, 3].map((id) => item(id, `IT${id}`, 'Monday'));

    assert.deepEqual(passedIn(classes, (id) => issues[id]), [{ item: classes[0], why: 'Already passed (1.6).' }]);
});

test('says why a class cannot be added', () => {
    const list = [item(1, 'IT1', 'Monday'), item(2, 'IT2', 'Tuesday')];

    assert.equal(whyNot(list[0], list), 'In the list');
    assert.equal(whyNot(item(3, 'IT1', 'Friday'), list), 'Another class of it is in the list');
    assert.equal(whyNot(item(4, 'IT4', 'Friday', { secondary_schedule: { day: 'Tue,Thu', start_time: '09:00', end_time: '11:00' } }), list), 'Same time as IT2');
    assert.equal(whyNot(item(5, 'IT5', 'TBA'), list), '');
});

test('puts what can be added first, then the full ones', () => {
    const found = [item(3, 'IT3', 'Monday'), item(4, 'IT3', 'Friday', { student_count: 40 }), item(5, 'IT3', 'Friday')];

    assert.deepEqual(searchRows(found, [item(1, 'IT1', 'Monday')]).map(({ id, why }) => [id, why]), [[5, ''], [4, ''], [3, 'Same time as IT1']]);
});

test('fills the week with every day and both schedules', () => {
    const web = item(1, 'IT1', 'Mon,Wed', { secondary_schedule: { day: 'Friday', start_time: '13:00', end_time: '14:30' } });

    assert.deepEqual(weekOf([web, item(2, 'IT2', 'TBA')]).map(({ day, start, end }) => [day, start, end]), [['Monday', 480, 600], ['Wednesday', 480, 600], ['Friday', 780, 870]]);
    assert.equal(unitsOf([web, item(2, 'IT2', 'TBA', { credit_units: '2' }), item(3, 'IT3', 'TBA', { credit_units: '' })]), 5);
});

test('marks a class that someone has to decide about', () => {
    const full = [{ type: 'full', severity: 'warn' }];
    const passed = [{ type: 'curriculum', severity: 'note' }, { type: 'passed', severity: 'warn' }];

    assert.equal(toneOf({}, passed), 'warn');
    assert.equal(toneOf({}, [passed[0]]), '');
    assert.equal(toneOf({}, full), 'warn');
    assert.equal(toneOf({ addedFull: true }, full), ''); // asked when it was added
    assert.equal(toneOf({ addedFull: true }, [...full, ...passed]), 'warn');
    assert.equal(toneOf({}, [...passed, { type: 'duplicate', severity: 'block' }]), 'stop');
});

test('warns about saved subjects at the same time, and about what was added', () => {
    const list = [item(1, 'IT1', 'Mon,Wed'), item(2, 'IT2', 'Wednesday', { start_time: '09:00' }), item(3, 'IT3', 'Friday'), item(4, 'IT4', 'Tuesday', { isAdded: true })];
    const check = { issuesOf: () => [{ type: 'passed', severity: 'warn', message: 'Already passed (1.6).' }] };
    const issuesOf = editIssues(list, check);

    // The check is only for what was added: the rest was decided before.
    assert.deepEqual(list.map(({ id }) => issuesOf(id).map(({ message }) => message)), [['Same time as IT2.'], ['Same time as IT1.'], [], ['Already passed (1.6).']]);
    assert.equal(toneOf(list[0], issuesOf(1)), 'warn'); // it can still be saved
    assert.deepEqual(editIssues([list[0]], check)(1), []); // once the other is taken out
});
