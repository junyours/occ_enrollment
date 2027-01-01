import assert from 'node:assert/strict';
import test from 'node:test';
import { byGroup, classesText, findSubjects, placesText, retakeColumns, retakeRows, scheduleText, usualText } from '../../resources/js/Lib/subjectsToRetake.js';

const juan = { id: 1, user_id_no: '2026-1-12345', last_name: 'Dela Peña', first_name: 'Juan', middle_name: null, section: 'BSIT-2A', status: 'failed', term: '2nd sem 2025–2026' };
const ana = { ...juan, id: 2, user_id_no: '2026-1-12346', last_name: 'Abad', first_name: 'Ana', section: 'BSIT-1B', status: 'dropped' };
const classes = [
    { id: 7, code: 'BSIT-1A', places: 1, meets: [{ days: [1, 3], start: '08:00', end: '09:30' }, { days: [5], start: '13:00', end: '14:00' }] },
    { id: 8, code: 'BSIT-1B', places: 0, meets: [] },
];
const programming = { id: 0, title: 'Programming 1', status: 'few', usual: [1], retaking: 0, places: 1, classes, students: [juan, ana] };
const ethics = { id: 1, title: 'Ethics', status: 'later', usual: [1, 3], retaking: 2, places: 0, classes: [], students: [ana] };

test('says when a subject is usually given, and what its classes have left', () => {
    assert.deepEqual([[1, 3], [2], [1, 2], []].map(usualText), ['Usually in the first semester and the summer', 'Usually in the second semester', 'Usually in both semesters', '']);
    assert.deepEqual([0, 1, 9].map(placesText), ['Full', '1 place left', '9 places left']);
    assert.equal(classesText(programming), '2 classes, 1 place left');
    assert.deepEqual(classes.map(scheduleText), ['Monday and Wednesday 8:00 AM to 9:30 AM, and Friday 1:00 PM to 2:00 PM', 'No schedule yet']);
});

test('searches subjects, and the students who need them', () => {
    const found = (search) => findSubjects([programming, ethics], search).map(({ id }) => id);

    assert.deepEqual([' ', 'ethic', 'pena juan', '12346', 'juan abad'].map(found), [[0, 1], [1], [0], [0, 1], []]);
});

test('puts what needs a class first', () => {
    assert.deepEqual(byGroup([ethics, programming, { ...ethics, id: 2, status: 'none' }]).map(({ id, subjects }) => [id, subjects.map((subject) => subject.id)]), [['none', [2]], ['few', [0]], ['later', [1]]]);
});

test('the file has a row for each student of each subject', () => {
    const rows = retakeRows([programming, ethics]);

    assert.deepEqual(rows.map((row) => [row.Subject, row['Last Name'], row.Result, row['Class this semester']]), [
        ['Programming 1', 'Dela Peña', 'Failed', '2 classes, 1 place left'],
        ['Programming 1', 'Abad', 'Dropped', '2 classes, 1 place left'],
        ['Ethics', 'Abad', 'Dropped', 'Another semester'],
    ]);
    assert.deepEqual(Object.keys(rows[0]), Object.keys(retakeColumns));
});
