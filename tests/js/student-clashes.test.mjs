import assert from 'node:assert/strict';
import test from 'node:test';
import { readBusyTimes } from '../../resources/js/Lib/scheduleForm.js';
import { clashColumns, clashMessage, clashRows, clashShort, studentClashes } from '../../resources/js/Lib/studentClashes.js';

const busy = readBusyTimes([
    { id: 'class-1', class_id: 1, days: [1, 3], start: '09:00', end: '10:30', what: 'Data Structures (BSIT-2A)' },
    { id: 'class-7', class_id: 7, days: [1, 3], start: '13:00', end: '14:30', what: 'Programming 2 (BSIT-1C)' },
    { id: 'second-4', class_id: 8, days: [1], start: '14:00', end: '17:00', what: 'Networking (BSIT-1B)' },
    { id: 'nstp-3', class_id: null, days: [6], start: '08:00', end: '11:00', what: 'CWTS section B', nstp: true },
]);
const students = [
    { id: 11, last_name: 'Dela Cruz', classes: [1], busy: ['class-7', 'second-4'] },
    { id: 12, last_name: 'Ramos', classes: [1, 2], busy: ['class-7', 'class-99'] },
    { id: 13, last_name: 'Santos', classes: [2], busy: ['nstp-3', 'class-7'] },
];
const at = studentClashes({ counts: { 1: 42, 2: 30 }, students }, busy);
const meeting = (days, start, length) => ({ days, start: start * 60, end: start * 60 + length });
const seen = ({ count, total, groups }) => [count, total, ...groups.map(({ row, students }) => `${row.id}: ${students.map(({ id }) => id).join()}`)];

test('says who of a class has something else at a time, by what that is', () => {
    assert.deepEqual(seen(at(1, meeting(['Monday', 'Wednesday'], 13, 90))), [2, 42, 'class-7: 11,12', 'second-4: 11']);
    assert.deepEqual(seen(at(1, meeting(['Monday'], 15, 60))), [1, 42, 'second-4: 11']);
    // One class right after another is fine, and so is another day.
    assert.deepEqual(seen(at(1, meeting(['Monday'], 17, 60))), [0, 42]);
    assert.deepEqual(seen(at(1, meeting(['Tuesday', 'Thursday'], 13, 90))), [0, 42]);
});

test('an NSTP section and its own subject are one class', () => {
    const at4 = studentClashes({ counts: {}, students: [{ id: 14, classes: [4, 5], busy: ['nstp-3'], nstp_class: 4 }] }, busy);

    assert.equal(at4(4, meeting(['Saturday'], 9, 60)).count, 0);
    assert.equal(at4(5, meeting(['Saturday'], 9, 60)).count, 1);
});

test('only looks at the students of that class, and NSTP counts too', () => {
    assert.deepEqual(seen(at(1, meeting(['Saturday'], 9, 60))), [0, 42]);
    assert.deepEqual(seen(at(2, meeting(['Saturday'], 9, 60))), [1, 30, 'nstp-3: 13']);
    assert.deepEqual(seen(at(3, meeting(['Monday'], 13, 90))), [0, 0]);
});

test('an NSTP section goes by the id of its busy time', () => {
    const atNstp = studentClashes({ counts: { 'nstp-3': 42 }, students: [{ id: 15, classes: ['nstp-3'], busy: ['class-7'], nstp_class: null }] }, busy);

    assert.deepEqual(seen(atNstp('nstp-3', meeting(['Monday'], 14, 180))), [1, 42, 'class-7: 15']);
    assert.deepEqual(seen(atNstp('nstp-3', meeting(['Saturday'], 8, 180))), [0, 42]);
});

test('the file has a row for each class in the way, by last name', () => {
    const juan = { id: 1, user_id_no: '2026-1-12345', last_name: 'Dela Cruz', first_name: 'Juan', middle_name: 'Diaz', section: 'BSIT-2A' };
    const ana = { ...juan, id: 2, last_name: 'Abad', first_name: 'Ana', middle_name: null };
    const at1 = studentClashes({ counts: {}, students: [{ ...juan, classes: [1], busy: ['class-7', 'second-4'] }, { ...ana, classes: [1], busy: ['second-4'] }] }, busy);
    const monday = meeting(['Monday'], 13, 90);
    const rows = clashRows(at1(1, monday).groups, 'Data Structures (BSIT-2A)', monday);

    assert.deepEqual(rows.map((row) => [row['Last Name'], row['Other class then']]), [
        ['Abad', 'Networking (BSIT-1B)'], ['Dela Cruz', 'Networking (BSIT-1B)'], ['Dela Cruz', 'Programming 2 (BSIT-1C)'],
    ]);
    assert.deepEqual(rows[2], {
        'ID Number': '2026-1-12345', 'Last Name': 'Dela Cruz', 'First Name': 'Juan', 'Middle Name': 'Diaz', 'Enrolled in': 'BSIT-2A',
        'This class': 'Data Structures (BSIT-2A)', 'Its time': 'Monday 1:00 PM to 2:30 PM',
        'Other class then': 'Programming 2 (BSIT-1C)', 'Time of the other class': 'Monday and Wednesday 1:00 PM to 2:30 PM',
    });
    assert.deepEqual(Object.keys(rows[0]), Object.keys(clashColumns));
});

test('reads well for one student and for more', () => {
    assert.deepEqual(clashMessage({ count: 2, total: 42 }), { tone: 'warn', text: '2 of 42 students have another class at this time. You can still save.' });
    assert.equal(clashMessage({ count: 1, total: 1 }).text, '1 of 1 student has another class at this time. You can still save.');
    assert.equal(clashShort(1), '1 student has another class then');
});
