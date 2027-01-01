// The guide of the schedule form. Run with: node --test tests/js/schedule-guide.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { cardPlace, guideSteps, spotOf } from '../../resources/js/Components/ScheduleForm/guideSteps.js';

const steps = (changes) => guideSteps({
    isWide: true, isFull: false, isTimed: true, days: ['Monday'], nstp: false, groupName: 'Section', keepsInstructor: false, locked: [], closeName: 'Cancel', ...changes,
});
const targets = (changes) => steps(changes).map(({ target }) => target).join();
const words = (changes) => JSON.stringify(steps(changes));

test('the steps go from the top of the form down, in every view', () => {
    assert.equal(targets(), 'fields,status,days,week,week,save,full');
    assert.equal(targets({ isFull: true }), 'fields,status,days,week,week,save,list');
    assert.equal(targets({ isWide: false }), 'days,fields,week,status,save');
});

test('only the parts that are safe to try can be used', () => {
    for (const view of [{}, { isFull: true }, { isWide: false }]) {
        const locked = steps(view).filter(({ isUsable }) => !isUsable).map(({ target }) => target);
        assert.ok(locked.includes('save'));
        assert.ok(locked.every((target) => ['save', 'full', 'list'].includes(target)));
    }
});

test('what is locked is not explained as if it could change', () => {
    assert.equal(targets({ locked: ['day', 'time'] }), 'fields,status,week,save,full');
    assert.doesNotMatch(words({ locked: ['day', 'time', 'room'] }), /ocked|registrar/);
    assert.match(words({ locked: ['day'] }), /up or down to another time/);
    assert.match(words({ locked: ['time'] }), /to another day\./);
    assert.doesNotMatch(words({ locked: ['time'] }), /bottom edge/);
    // Without a time there is nothing to drag, and nowhere to put it once these are locked.
    assert.equal(targets({ isTimed: false, days: [], locked: ['time'] }), 'fields,status,days,week,save,full');
    assert.equal(targets({ isTimed: false, days: [], locked: ['day'] }), 'fields,status,week,save,full');
    assert.match(words({ isTimed: false, days: ['Monday'], locked: ['day'] }), /Click a green spot/);
});

test('a class on more days is only moved by a click under its own days', () => {
    assert.match(words(), /click a free spot\./);
    assert.match(words({ days: ['Monday', 'Wednesday'] }), /click a free spot under one of its days\./);
    assert.doesNotMatch(words({ days: ['Monday', 'Wednesday'], locked: ['time'] }), /free spot/);
});

test('green is explained the way it shows', () => {
    assert.match(words(), /Shown while you drag/);
    assert.match(words({ isTimed: false, days: [] }), /The class fits here/);
    assert.match(words({ isTimed: false, days: [] }), /no time yet\. Click a green spot/);
});

test('NSTP sections have one day, and yellow is only about their students', () => {
    const nstp = { nstp: true, groupName: 'CWTS' };
    assert.match(words(nstp), /It can have only one/);
    assert.match(words(nstp), /The icon shows if it is CWTS, the room or the instructor/);
    assert.match(words(nstp), /Yellow","Some of its students have another class at the same time/);
    assert.doesNotMatch(words(nstp), /NSTP class|this class|This class/);
    assert.match(words(), /Yellow","An NSTP class is at the same time/);
});

test('the light stays in the window', () => {
    const view = { width: 1000, height: 600 };
    const box = (left, top, right, bottom) => ({ left, top, right, bottom });
    assert.deepEqual(spotOf([box(100, 100, 200, 150), box(210, 100, 300, 150)], view), { left: 94, top: 94, width: 212, height: 62 });
    assert.deepEqual(spotOf([box(0, 0, 250, 600)], view), { left: 3, top: 3, width: 253, height: 594 });
    // Scrolled out of sight.
    assert.equal(spotOf([box(100, 700, 200, 750)], view).height, 0);
});

test('the card goes where there is room, and always stays in sight', () => {
    const view = { width: 1000, height: 600 };
    const card = { width: 250, height: 200 };
    const sides = ['left', 'below', 'above'];
    const at = (left, top, width, height) => cardPlace({ left, top, width, height }, card, view, sides);

    assert.deepEqual(at(300, 100, 600, 60), { left: 38, top: 100 });
    assert.deepEqual(at(300, 500, 600, 60), { left: 38, top: 392 }, 'moved up to stay in sight');
    assert.deepEqual(at(20, 100, 600, 60), { left: 20, top: 172 }, 'below');
    assert.deepEqual(at(20, 400, 600, 100), { left: 20, top: 188 }, 'above');
    assert.deepEqual(at(900, 100, 90, 60).left, 638);
    assert.deepEqual(cardPlace({ left: 900, top: 20, width: 90, height: 40 }, card, view, ['below']), { left: 742, top: 72 });
    // No room anywhere: over the part, but whole.
    assert.deepEqual(at(20, 60, 900, 480), { left: 20, top: 8 });
});
