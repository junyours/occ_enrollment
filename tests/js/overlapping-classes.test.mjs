import assert from 'node:assert/strict';
import test from 'node:test';
import { findStudents, overlapColumns, overlapRows, placeOnLine, readOverlaps } from '../../resources/js/Lib/overlappingClasses.js';

const [juan, ana] = readOverlaps([
    {
        id: 1, user_id_no: '2026-1-12345', last_name: 'Dela Peña', first_name: 'Juan', middle_name: 'Diaz', program: 'BSIT', section: 'BSIT-2A',
        pairs: [[
            { id: 'class-1', what: 'Data Structures (BSIT-2A)', nstp: false, days: [1, 3], start: '13:00', end: '14:30' },
            { id: 'class-7', what: 'Programming 2 (BSIT-1C)', nstp: false, days: [3, 5], start: '14:00', end: '16:00' },
        ]],
    },
    {
        id: 2, user_id_no: '2026-1-12346', last_name: 'Abad', first_name: 'Ana', middle_name: null, program: 'BSIT', section: 'BSIT-1B',
        pairs: [[
            { id: 'class-2', what: 'Networking (BSIT-1B)', nstp: false, days: [6], start: '07:30', end: '10:30' },
            { id: 'nstp-3', what: 'CWTS section B', nstp: true, days: [6], start: '08:00', end: '10:00' },
        ]],
    },
]);

test('finds the days and the time that both classes share', () => {
    assert.deepEqual(juan.pairs[0].both, { days: ['Wednesday'], start: 14 * 60, end: 14 * 60 + 30 });
    assert.deepEqual(ana.pairs[0].both, { days: ['Saturday'], start: 8 * 60, end: 10 * 60 });
});

test('draws them on one line from the first start to the last end', () => {
    const { classes, both } = juan.pairs[0];
    const placed = (item) => Object.values(placeOnLine(item, classes)).map((place) => Math.round(parseFloat(place)));

    assert.deepEqual([...classes, both].map(placed), [[0, 50], [33, 67], [33, 17]]);
});

test('searches names without accents, ID numbers, sections and classes', () => {
    const found = (search) => findStudents([juan, ana], search).map(({ id }) => id);

    assert.deepEqual(found(' '), [1, 2]);
    assert.deepEqual(found('pena juan'), [1]);
    assert.deepEqual(found('12346'), [2]);
    assert.deepEqual(found('cwts'), [2]);
    assert.deepEqual(found('bsit-1'), [1, 2]);
    assert.deepEqual(found('nobody'), []);
});

test('the file has a row for each two classes', () => {
    const [row] = overlapRows([juan]);

    assert.deepEqual(row, {
        'ID Number': '2026-1-12345', 'Last Name': 'Dela Peña', 'First Name': 'Juan', 'Middle Name': 'Diaz', 'Enrolled in': 'BSIT-2A',
        'First class': 'Data Structures (BSIT-2A)', 'Time of the first class': 'Monday and Wednesday 1:00 PM to 2:30 PM',
        'Second class': 'Programming 2 (BSIT-1C)', 'Time of the second class': 'Wednesday and Friday 2:00 PM to 4:00 PM',
        'Both at': 'Wednesday 2:00 PM to 2:30 PM',
    });
    assert.deepEqual(Object.keys(row), Object.keys(overlapColumns));
});
