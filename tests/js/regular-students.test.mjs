import assert from 'node:assert/strict';
import test from 'node:test';
import { bySection, findStudents, loadText, standingColumns, standingRows, whenText } from '../../resources/js/Lib/regularStudents.js';

const juan = {
    id: 1, user_id_no: '2026-1-12345', last_name: 'Dela Peña', first_name: 'Juan', middle_name: 'Diaz', section: 'BSIT-2A', list: 'failed',
    taken: 8, of: 8, missing: [], outside: [], failing_midterm: ['Networking'],
    open: [{ title: 'Programming 1', status: 'failed', term: '1st sem 2025–2026', again: true }, { title: 'Ethics', status: 'dropped', term: null, again: false }],
};
const ana = {
    ...juan, id: 2, user_id_no: '2026-1-12346', last_name: 'Abad', first_name: 'Ana', middle_name: null, section: 'BSIT-1B', list: 'other',
    taken: 6, missing: ['Ethics', 'Art Appreciation'], outside: ['Programming 1 (BSIT-1A)'], open: [], failing_midterm: [],
};

test('says when, and how much of the section they take', () => {
    assert.deepEqual(juan.open.map(whenText), ['1st sem 2025–2026, taking it again now', 'This semester']);
    assert.deepEqual([juan, ana, { taken: 0, of: 0 }].map(loadText), ['All 8 subjects', '6 of 8 subjects', 'None of their section’s subjects']);
});

test('searches names without accents, ID numbers, sections and the listed subjects', () => {
    const found = (search) => findStudents([juan, ana], search).map(({ id }) => id);

    assert.deepEqual(found('  '), [1, 2]);
    assert.deepEqual(found('pena'), [1]);
    assert.deepEqual(found('12346'), [2]);
    assert.deepEqual(found('ethics'), [1, 2]);
    assert.deepEqual(found('networking'), [1]);
    assert.deepEqual(found('bsit-1b art'), [2]);
});

test('keeps the order of the sections', () => {
    assert.deepEqual(bySection([juan, ana, { ...juan, id: 3 }]).map(([section, all]) => [section, all.map(({ id }) => id)]), [['BSIT-2A', [1, 3]], ['BSIT-1B', [2]]]);
});

test('the files have a row for each student, or for each failed or dropped subject', () => {
    const failed = standingRows('failed', [juan]);

    assert.deepEqual(failed.map((row) => [row['Last Name'], row['Failed or dropped'], row.Result, row.When, row['Taking it again now'], row['Failing at midterm']]), [
        ['Dela Peña', 'Programming 1', 'Failed', '1st sem 2025–2026', 'Yes', 'Networking'],
        ['Dela Peña', 'Ethics', 'Dropped', 'This semester', 'No', 'Networking'],
    ]);
    const [other] = standingRows('other', [ana]);
    assert.deepEqual([other.Subjects, other['Does not take'], other['With other sections']], ['6 of 8 subjects', 'Ethics, Art Appreciation', 'Programming 1 (BSIT-1A)']);

    for (const [list, rows] of [['regular', standingRows('regular', [juan])], ['failed', failed], ['other', [other]]]) {
        assert.deepEqual(Object.keys(rows[0]), Object.keys(standingColumns[list]));
    }
});
