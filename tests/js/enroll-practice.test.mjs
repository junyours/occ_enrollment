// The made-up list that the guide of the Enroll Student page lets people try things on.
import assert from 'node:assert/strict';
import test from 'node:test';
import { passedIn, toneOf, unitsOf, weekOf, whyNot } from '../../resources/js/Lib/enrollList.js';
import { needsState, needsToShow, scheduleText } from '../../resources/js/Lib/studentNeeds.js';
import { practiceCheck, practiceFor } from '../../resources/js/Pages/Enrollment/EnrollPartials/practice.js';

const example = practiceFor({ courseName: 'BSIT', yearlevel: 1, section: 'A' });
const [need] = needsToShow(example.needs, example.classes, 'BSIT');

test('the subject to take again can be added, and turns the box green', () => {
    assert.deepEqual([needsState([need]).state, need.classes[0].fits, need.classes[0].note], ['todo', true, '12 places left']);
    assert.equal(need.classes[0].class_code, 'BSIT-1B'); // Another section than the one on the page.
    assert.equal(scheduleText(need.classes[0]), 'Saturday 8:00 AM to 11:00 AM');

    const after = needsToShow(example.needs, [...example.classes, { ...need.classes[0], isAdded: true, isPendingAdd: true }], 'BSIT');
    assert.equal(needsState(after).text, 'Needs to take again: all added');
});

test('one class is yellow, and can be taken out and put back', () => {
    const { issuesOf, warned } = practiceCheck(example.classes);
    const [{ item }, ...others] = passedIn(example.classes, issuesOf);
    const left = example.classes.filter(({ id }) => id !== item.id);

    assert.deepEqual([item.descriptive_title, others.length, warned.length], ['Programming 1', 0, 1]);
    assert.deepEqual(example.classes.map(({ id }) => toneOf({}, issuesOf(id))), ['warn', '', '']);
    assert.equal(practiceCheck(left).warned.length, 0);
    assert.equal(whyNot(item, left), '');
});

test('the week and the units can be counted', () => {
    assert.equal(unitsOf(example.classes), 9);
    assert.equal(weekOf([...example.classes, need.classes[0]]).length, 6);
});
