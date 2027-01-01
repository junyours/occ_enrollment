import assert from 'node:assert/strict';
import test from 'node:test';
import { needsToShow, scheduleText } from '../../resources/js/Lib/studentNeeds.js';

const item = (id, day, start_time, end_time, more = {}) => ({ id, class_code: `BSIT-${id}`, descriptive_title: 'Programming 1', day, start_time, end_time, max_students: 40, student_count: 30, secondary_schedule: null, ...more });
const networking = { id: 50, descriptive_title: 'Networking', day: 'Mon,Wed', start_time: '13:00', end_time: '14:30', secondary_schedule: null };
const need = (classes, more = {}) => ({ title: 'Programming 1', status: 'failed', term: '1st sem 2025–2026', again: false, usual: [1], classes, ...more });
const notes = (needs, subjects) => needsToShow(needs, subjects)[0].classes.map(({ id, fits, note }) => [id, fits, note]);

test('the classes that fit come first, and the others say why not', () => {
    const second = { day: 'Wednesday', start_time: '14:00', end_time: '15:00' };
    const classes = [
        item(5, 'TBA', 'TBA', 'TBA'),
        item(1, 'Monday', '14:00', '16:00'),
        item(2, 'Friday', '08:00', '09:00', { student_count: 40 }),
        item(3, 'Tuesday', '08:00', '09:00', { secondary_schedule: second }),
        item(4, 'Monday', '14:30', '16:00', { student_count: 39 }),
    ];

    assert.deepEqual(notes([need(classes)], [networking]), [
        [4, true, '1 place left'], [5, true, '10 places left'], [1, false, 'Same time as Networking'], [2, false, 'Full'], [3, false, 'Same time as Networking'],
    ]);
    // Once Networking is being removed, it is no longer in the way.
    assert.deepEqual(notes([need([classes[1]])], [{ ...networking, isPendingRemoval: true }]), [[1, true, '10 places left']]);
});

test('a saved class takes the need away, an added one can still be undone', () => {
    const own = item(1, 'Friday', '08:00', '09:00');
    const shown = (subject) => needsToShow([need([own])], [networking, subject].filter(Boolean)).map(({ added }) => added?.id ?? null);

    assert.deepEqual(shown(null), [null]);
    assert.deepEqual(shown({ ...own, student_subject_id: 9 }), []);
    assert.deepEqual(shown({ ...own, isPendingAdd: true }), [1]);
    assert.deepEqual(shown({ ...own, student_subject_id: 9, isPendingRemoval: true }), [null]);
    assert.deepEqual(needsToShow([], [networking]), []);
});

test('says when a class meets', () => {
    assert.equal(scheduleText(item(1, 'Tuesday', '08:00', '09:00', { secondary_schedule: { day: 'Thu,Fri', start_time: '13:00', end_time: '14:30' } })), 'Tuesday 8:00 AM to 9:00 AM, and Thursday and Friday 1:00 PM to 2:30 PM');
    assert.equal(scheduleText(item(1, 'TBA', 'TBA', 'TBA')), 'No schedule yet');
});
