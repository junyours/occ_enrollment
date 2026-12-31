import assert from 'node:assert/strict';
import test from 'node:test';
import {
    busyWith, clashFor, hoursWith, instructorOf, instructorsOf, meetingText, stillChanged, withFreeOnes, withInstructor,
} from '../../resources/js/Lib/assignInstructors.js';
import { readBusyTimes } from '../../resources/js/Lib/scheduleForm.js';

const RAMOS = 50;
const SANTOS = 51;

const cls = (id, instructor = null, hours = 3) => ({ id, instructor, hours });
// Days are numbered from Sunday (0), as the server sends them.
const row = (class_id, instructor, days, start, end, more) => ({ id: `class-${class_id}`, class_id, instructor, days, start, end, what: `Class ${class_id}`, ...more });
const busyOf = (...rows) => readBusyTimes(rows, false);

test('when a class meets, with what is missing in words', () => {
    const at = (day, start_time, end_time) => meetingText({ day, start_time, end_time });

    assert.equal(at('Mon,Wed', '08:00', '09:30'), 'Mon, Wed 8:00 - 9:30 AM');
    assert.equal(at('Mon,Wed,Sat', '12:00', '13:00'), 'Mon, Wed, Sat 12:00 - 1:00 PM');
    assert.equal(at('Monday', '10:30', '12:00'), 'Monday 10:30 AM - 12:00 PM');
    assert.equal(at('TBA', '08:00', '09:30'), '8:00 - 9:30 AM, no day yet');
    assert.equal(at('Friday', 'TBA', 'TBA'), 'Friday, no time yet');
    assert.equal(at('TBA', 'TBA', 'TBA'), 'No time yet');
});

test('a class gets another instructor, or none, and goes back to the one it has', () => {
    const [a, b] = [cls(1), cls(2, SANTOS)];
    let edits = withInstructor({}, a, RAMOS);
    edits = withInstructor(edits, b, RAMOS);
    assert.deepEqual(edits, { 1: RAMOS, 2: RAMOS });
    assert.deepEqual([a, b].map((one) => instructorOf(one, edits)), [RAMOS, RAMOS]);

    assert.deepEqual(withInstructor(edits, b, null), { 1: RAMOS, 2: null });
    assert.equal(instructorOf(b, { 2: null }), null);
    assert.deepEqual(withInstructor(edits, b, SANTOS), { 1: RAMOS });
    assert.deepEqual(withInstructor(edits, a, null), { 2: RAMOS });
});

test('what was saved or deleted elsewhere is no change any more', () => {
    assert.deepEqual(stillChanged({ 1: RAMOS, 2: null, 3: RAMOS, 9: RAMOS }, [cls(1, RAMOS), cls(2), cls(3, SANTOS), cls(4)]), { 3: RAMOS });
    assert.deepEqual(stillChanged({ 2: null }, [cls(2, SANTOS)]), { 2: null });
});

test('an instructor is not free when they teach something else then', () => {
    const busy = busyOf(
        row(1, null, [1, 3], '08:00', '09:30'),
        row(2, RAMOS, [3], '09:00', '10:30'),
        row(3, null, [3], '09:30', '11:00'),
        row(4, SANTOS, [1], '08:00', '09:30'),
    );

    assert.equal(clashFor(RAMOS, cls(1), busy).class_id, 2);
    assert.equal(clashFor(SANTOS, cls(1), busy).class_id, 4);
    assert.equal(clashFor(SANTOS, cls(3), busy), undefined);
    // Not with itself, and a class without a time is in nobody's way.
    assert.equal(clashFor(RAMOS, cls(2, RAMOS), busy), undefined);
    assert.equal(clashFor(RAMOS, cls(5), busy), undefined);
});

test('the second schedule of a class counts too, and NSTP only warns', () => {
    const busy = busyOf(
        row(1, null, [1], '08:00', '09:30'),
        row(1, null, [5], '13:00', '16:00', { id: 'second-1' }),
        row(2, RAMOS, [5], '15:00', '17:00'),
        row(null, RAMOS, [1], '08:00', '11:00', { id: 'nstp-1', nstp: true }),
        row(null, SANTOS, [1], '08:00', '11:00', { id: 'nstp-2', nstp: true }),
    );

    assert.equal(clashFor(RAMOS, cls(1), busy).class_id, 2);
    assert.equal(clashFor(SANTOS, cls(1), busy).id, 'nstp-2');
    assert.equal(clashFor(SANTOS, cls(1), busy).warnsOnly, true);
});

test('what is not saved yet is looked at as if it was', () => {
    const busy = busyOf(row(1, null, [1], '08:00', '09:30'), row(2, null, [1], '08:00', '09:30'), row(3, SANTOS, [1], '08:00', '09:30'));

    assert.equal(clashFor(RAMOS, cls(1), busyWith(busy, { 2: RAMOS })).class_id, 2);
    assert.equal(clashFor(SANTOS, cls(1), busyWith(busy, {})).class_id, 3);
    assert.equal(clashFor(SANTOS, cls(1), busyWith(busy, { 3: null })), undefined);
    assert.equal(clashFor(SANTOS, cls(1), busyWith(busy, { 3: RAMOS })), undefined);
});

test('all free classes without an instructor go to one, but never two at the same time', () => {
    const classes = [cls(1), cls(2), cls(3, SANTOS), cls(4), cls(5), cls(6)];
    const busy = busyOf(
        row(1, null, [1], '08:00', '09:30'),
        row(2, null, [1], '09:00', '10:30'),
        row(4, null, [2], '08:00', '09:30'),
        row(5, null, [4], '08:00', '09:30'),
        row(20, RAMOS, [2], '08:00', '09:30'),
        row(null, RAMOS, [4], '08:00', '12:00', { id: 'nstp-1', nstp: true }),
    );

    // 2 is at the same time as 1, 3 has someone, 4 is when they have class 20, 5 is when they have NSTP, and 6 has no time.
    assert.deepEqual(withFreeOnes({}, classes, RAMOS, busy), { 1: RAMOS, 6: RAMOS });
    assert.deepEqual(withFreeOnes({ 1: SANTOS, 3: null, 9: SANTOS }, classes, RAMOS, busy), { 1: SANTOS, 2: RAMOS, 3: RAMOS, 6: RAMOS, 9: SANTOS });
});

test('the hours follow the changes', () => {
    const classes = [cls(1, null, 5), cls(2, SANTOS, 3), cls(3, RAMOS, 2)];
    const hours = { [RAMOS]: 12, [SANTOS]: 3 };

    assert.equal(hoursWith(hours, classes, {}, RAMOS), 12);
    assert.equal(hoursWith(hours, classes, { 1: RAMOS, 2: RAMOS, 3: null }, RAMOS), 18);
    assert.equal(hoursWith(hours, classes, { 2: RAMOS }, SANTOS), 0);
    // Somebody without a class yet. Without any, the server sends an empty list.
    assert.equal(hoursWith([], classes, { 1: 99 }, 99), 5);
});

test('the instructors of a subject keep their place while sections are selected', () => {
    const classes = [cls(1, SANTOS), cls(2), cls(3, RAMOS), cls(4), cls(5, RAMOS)];
    const CRUZ = 52;

    assert.deepEqual(instructorsOf(classes, {}, null), [{ id: RAMOS, count: 2 }, { id: SANTOS, count: 1 }]);
    assert.deepEqual(instructorsOf(classes, { 2: SANTOS, 3: SANTOS, 5: null }, SANTOS), [{ id: RAMOS, count: 0 }, { id: SANTOS, count: 3 }]);
    // A new one is added when the sections of someone else are selected.
    assert.deepEqual(instructorsOf(classes, { 2: CRUZ }, CRUZ), [{ id: RAMOS, count: 2 }, { id: SANTOS, count: 1 }]);
    assert.deepEqual(instructorsOf(classes, { 2: CRUZ }, SANTOS), [{ id: RAMOS, count: 2 }, { id: SANTOS, count: 1 }, { id: CRUZ, count: 1 }]);
    assert.deepEqual(instructorsOf([cls(2)], {}, null), []);
});
