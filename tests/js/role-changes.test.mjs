import assert from 'node:assert/strict';
import test from 'node:test';
import { whatChanges } from '../../resources/js/Pages/Mis/Users/roleChanges.js';

const LABELS = { registrar: 'Registrar', librarian: 'Librarian' };
const role = (name, department = null) => ({ role: name, label: LABELS[name] ?? name, department });
const change = (from, to, more = {}) => whatChanges({ from, to, classes: 0, isOnlyOne: false, headOfDepartment: undefined, ...more });
const good = ({ changes }) => changes.filter(({ warns }) => !warns).map(({ text }) => text);
const warnings = ({ changes }) => changes.filter(({ warns }) => warns).map(({ text }) => text);

test('an evaluator who moves to the GenEd faculty keeps the classes and stops enrolling', () => {
    const outcome = change(role('evaluator', 'CIT'), role('gened_faculty'), { classes: 4 });

    assert.equal(outcome.blocked, null);
    assert.deepEqual(good(outcome), ['The GenEd coordinator checks the grades of all their classes', 'They keep their 4 classes and the students in them']);
    assert.deepEqual(warnings(outcome), ['They can no longer enroll students and change their subjects']);
});

test('somebody with classes cannot move to a job that does not teach', () => {
    assert.match(change(role('faculty', 'CIT'), role('librarian'), { classes: 1 }).blocked, /^They still teach 1 class and .* Give it to somebody else first\.$/);
    assert.match(change(role('faculty', 'CIT'), role('librarian'), { classes: 3 }).blocked, /^They still teach 3 classes and .* Give those to/);
    assert.equal(change(role('faculty', 'CIT'), role('librarian')).blocked, null);
    assert.equal(change(role('faculty', 'CIT'), role('registrar'), { classes: 3 }).blocked, null);
});

test('only another department changes who checks the grades', () => {
    const outcome = change(role('faculty', 'CIT'), role('faculty', 'TED'), { classes: 1 });

    assert.deepEqual(good(outcome), ['The program head of TED checks the grades of all their classes', 'They keep their 1 class and the students in it']);
    assert.deepEqual(good(change(role('faculty', 'CIT'), role('evaluator', 'CIT'))), ['They can now enroll students and change their subjects']);
});

test('a department has one program head', () => {
    const taken = change(role('faculty', 'CIT'), role('program_head', 'CIT'), { headOfDepartment: 'Ana Santos' });

    assert.deepEqual(warnings(taken), ['Ana Santos is the program head of CIT now, and goes back to Faculty']);
    assert.ok(warnings(change(role('program_head', 'CIT'), role('faculty', 'CIT'))).includes('CIT has no program head until you or the registrar choose one'));
    assert.ok(warnings(change(role('program_head', 'CIT'), role('program_head', 'TED'))).includes('CIT has no program head until you or the registrar choose one'));
});

test('the only one of an office and a role without pages are pointed out', () => {
    const text = 'Nobody else is Registrar, so nobody can do that work until you give somebody this role';

    assert.ok(warnings(change(role('registrar'), role('faculty', 'CIT'), { isOnlyOne: true })).includes(text));
    assert.ok(!warnings(change(role('registrar'), role('faculty', 'CIT'))).includes(text));
    assert.ok(warnings(change(role('librarian'), role('cashier'))).includes('This role has no page of its own in the SIS yet'));
});
