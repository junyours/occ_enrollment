import assert from 'node:assert/strict';
import test from 'node:test';
import { isFull, othersWithPlaces, placesNote, shownFull } from '../../resources/js/Lib/classPlaces.js';

const item = (id, student_count, day = 'Friday', max_students = 40) => ({ id, class_code: `BSIT-${id}`, descriptive_title: 'Ethics', day, start_time: '08:00', end_time: '11:00', max_students, student_count, secondary_schedule: null });

test('says how many places are left', () => {
    assert.deepEqual([38, 39, 40, 46].map((count) => [isFull(item(1, count)), placesNote(item(1, count))]), [
        [false, '2 places left'], [false, '1 place left'], [true, 'Full'], [true, '6 over the limit'],
    ]);
    assert.equal(isFull(item(1, 5, 'Friday', 0)), false);
});

test('offers the other classes that have places and fit', () => {
    const networking = { id: 50, descriptive_title: 'Networking', day: 'Monday', start_time: '08:00', end_time: '09:00', secondary_schedule: null };
    const seminar = { ...item(5, 10, 'Tuesday'), descriptive_title: 'Seminar' }; // The same code, but another subject.
    const found = [item(1, 40), item(2, 38), item(3, 10, 'Monday'), item(4, 41, 'Tuesday'), seminar];
    const ids = (subjects) => othersWithPlaces(found[0], found, subjects).map(({ id }) => id);

    assert.deepEqual(ids([networking]), [2]);
    assert.deepEqual(ids([{ ...networking, isPendingRemoval: true }]), [2, 3]);
});

test('tells the server which classes were shown as full', () => {
    const result = { classes: [{ class_id: 1, issues: [{ type: 'full' }] }, { class_id: 2, issues: [{ type: 'retake' }] }, { class_id: 3, issues: [] }] };

    assert.deepEqual(shownFull({ result }), [1]);
    assert.equal(shownFull({ result: null }), null);
});
