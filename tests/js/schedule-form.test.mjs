// The days, times and conflicts of the schedule form.
// Run: npm run test:js
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    DAYS, START_TIMES, blocksOf, busyText, clashOf, dayMoved, daysOf, daysText, dragged, freeSpans, freeStarts,
    lengthText, minutesOf, movedTo, readBusyTimes, timeText,
} from '../../resources/js/Lib/scheduleForm.js';

const at = (days, start, end) => ({ days, start: minutesOf(start), end: minutesOf(end) });
const row = (days, start, end, more = {}) => ({ days, start, end, what: 'Networking (BSIT-2B)', nstp: false, ...more });

test('days are read in every way they are saved', () => {
    for (const [text, days] of [
        ['Monday', ['Monday']],
        ['Mon,Wed', ['Monday', 'Wednesday']],
        ['Wed, Mon', ['Monday', 'Wednesday']],
        ['Mon-Fri', DAYS.slice(0, 5)],
        ['Tue-Wed', ['Tuesday', 'Wednesday']],
        ['Sat-Mon', ['Monday', 'Saturday', 'Sunday']],
        ['TBA', []], ['', []], [null, []], [undefined, []],
    ]) assert.deepEqual(daysOf(text), days, String(text));
});

test('days are saved the way the rest of the site reads them', () => {
    assert.equal(daysText([]), '');
    assert.equal(daysText(['Saturday']), 'Saturday');
    assert.equal(daysText(['Friday', 'Saturday']), 'Fri,Sat');
    assert.equal(daysText(['Monday', 'Wednesday', 'Friday']), 'Mon,Wed,Fri');
    assert.equal(daysText(DAYS.slice(0, 5)), 'Mon-Fri');

    // Every choice of days comes back the same.
    for (let mask = 0; mask < 128; mask++) {
        const days = DAYS.filter((_, i) => mask & (1 << i));
        assert.deepEqual(daysOf(daysText(days)), days);
    }
});

test('times and lengths are shown in plain words', () => {
    assert.equal(minutesOf('7:30'), 450);
    assert.equal(minutesOf('TBA'), null);
    assert.equal(minutesOf(null), null);
    assert.equal(timeText(810), '1:30 PM');
    assert.deepEqual([60, 90, 180, 50].map(lengthText), ['1h', '1h 30m', '3h', '50m']);
    assert.equal(
        busyText({ what: 'Ethics (BSIT-2A)', ...at(['Monday', 'Wednesday'], '12:30', '14:00') }),
        'Ethics (BSIT-2A), Monday and Wednesday 12:30 PM to 2:00 PM',
    );
});

test('a clash needs a shared day and time, and a stop comes before a warning', () => {
    // The server counts days from Sunday: 1 is Monday, 0 is Sunday.
    const rows = [row([1, 3], '09:00', '10:30', { what: 'CWTS section A', nstp: true }), row([3], '10:00', '12:00'), row([0], '07:30', '10:30')];
    const busy = readBusyTimes(rows, false);
    assert.deepEqual(busy.map((r) => r.days), [['Monday', 'Wednesday'], ['Wednesday'], ['Sunday']]);

    assert.equal(clashOf(busy, at(['Monday'], '10:30', '12:00')), undefined);
    assert.equal(clashOf(busy, at(['Tuesday'], '09:00', '12:00')), undefined);
    assert.equal(clashOf(busy, at([], '09:00', '12:00')), undefined);
    assert.equal(clashOf(busy, at(['Sunday'], '10:00', '11:00')), busy[2]);
    assert.equal(clashOf(busy, at(['Monday'], '10:00', '11:30')).warnsOnly, true);
    assert.equal(clashOf(busy, at(['Wednesday'], '10:00', '11:30')), busy[1]);

    // NSTP sections stop a save only on the NSTP page.
    assert.equal(clashOf(readBusyTimes(rows, true), at(['Monday'], '10:00', '11:30')).warnsOnly, false);
});

test('the nearest free times are offered, within the school day', () => {
    const busy = readBusyTimes([row([3], '12:30', '14:00'), row([3], '09:00', '12:00')], false);
    assert.deepEqual(freeStarts(busy, at(['Wednesday'], '13:30', '15:00')).map(timeText), ['2:00 PM', '2:30 PM']);
    assert.deepEqual(freeStarts(busy, at(['Wednesday'], '09:00', '10:30')).map(timeText), ['7:00 AM', '7:30 AM']);
    // A class that is too long to fit anywhere, and a day that is full.
    assert.deepEqual(freeStarts(busy, at(['Wednesday'], '08:00', '18:00')), []);
    assert.deepEqual(freeStarts(readBusyTimes([row([1], '07:00', '22:00')], false), at(['Monday'], '08:00', '09:00')), []);
});

test('a class dragged on the strip moves in half hours and stays within the school day', () => {
    const plain = ({ start, length }) => [timeText(start), lengthText(length)];
    const drag = (start, end, ...how) => plain(dragged(at(['Monday'], start, end), ...how));

    assert.deepEqual(drag('10:00', '12:30', 40), ['10:30 AM', '2h 30m']);
    assert.deepEqual(drag('10:00', '12:30', -100), ['8:30 AM', '2h 30m']);
    assert.deepEqual(drag('10:00', '12:30', -900), ['7:00 AM', '2h 30m']);
    assert.deepEqual(drag('10:00', '12:30', 900), ['7:30 PM', '2h 30m']);
    assert.deepEqual(drag('10:00', '11:00', 900), ['8:30 PM', '1h']);

    // A time off the half hour stays until it is really moved.
    assert.deepEqual(drag('13:03', '14:03', 10), ['1:03 PM', '1h']);
    assert.deepEqual(drag('13:03', '14:03', 30), ['1:30 PM', '1h']);

    // Its right edge changes the length: an hour at least, and never past 10:00 PM.
    assert.deepEqual(drag('10:00', '12:30', 65, true), ['10:00 AM', '3h 30m']);
    assert.deepEqual(drag('10:00', '12:30', -900, true), ['10:00 AM', '1h']);
    assert.deepEqual(drag('18:00', '19:00', 900, true), ['6:00 PM', '4h']);
    assert.deepEqual(drag('10:00', '12:30', 10, true), ['10:00 AM', '2h 30m']);

    // Clicking a free spot puts its start there, as far as it fits.
    assert.deepEqual(plain(movedTo(minutesOf('13:00'), 90)), ['1:00 PM', '1h 30m']);
    assert.deepEqual(plain(movedTo(minutesOf('21:30'), 180)), ['7:00 PM', '3h']);
});

test('dragging one day of a class to another keeps its other days', () => {
    assert.deepEqual(dayMoved(['Wednesday'], 'Wednesday', 'Friday'), ['Friday']);
    assert.deepEqual(dayMoved(['Tuesday', 'Thursday'], 'Thursday', 'Monday'), ['Monday', 'Tuesday']);
    assert.deepEqual(dayMoved(['Tuesday', 'Thursday'], 'Tuesday', 'Thursday'), ['Tuesday', 'Thursday']);
    assert.deepEqual(dayMoved(['Tuesday', 'Thursday'], 'Tuesday', 'Tuesday'), ['Tuesday', 'Thursday']);
});

test('the green spots are exactly where the whole class fits', () => {
    const busy = readBusyTimes([row([2], '08:00', '10:00'), row([4], '12:30', '14:00'), row([2, 4], '17:00', '22:00')], false);
    const shown = (meeting, ...starts) => freeSpans(busy, meeting, ...starts).map(({ start, end }) => `${timeText(start)} to ${timeText(end)}`);

    // The hour before 8:00 AM is too short on Tuesday. Both days count for a class on two days.
    assert.deepEqual(shown(at(['Tuesday'], '09:00', '10:30')), ['10:00 AM to 5:00 PM']);
    assert.deepEqual(shown(at(['Tuesday', 'Thursday'], '09:00', '10:30')), ['10:00 AM to 12:30 PM', '2:00 PM to 5:00 PM']);
    assert.deepEqual(shown(at(['Friday'], '09:00', '10:00')), ['7:00 AM to 9:30 PM']);
    // With the time locked, only that time.
    assert.deepEqual(shown(at(['Thursday'], '10:00', '11:30'), [600]), ['10:00 AM to 11:30 AM']);
    assert.deepEqual(shown(at(['Tuesday'], '09:00', '10:30'), [540]), []);

    for (const days of [['Tuesday'], ['Thursday'], ['Tuesday', 'Thursday']]) {
        for (const length of [60, 90, 180, 300]) {
            const spans = freeSpans(busy, { days, start: 420, end: 420 + length });
            for (const start of START_TIMES) {
                const isGreen = spans.some((span) => span.start <= start && start + length <= span.end);
                const isFree = start + length <= 22 * 60 && !clashOf(busy, { days, start, end: start + length });
                assert.equal(isGreen, isFree, `${days} ${timeText(start)} for ${length}`);
            }
        }
    }
});

test('busy times at the same time sit side by side, and three or more become one block', () => {
    const drawn = (...times) => blocksOf(times.map(([start, end]) => ({ start: minutesOf(start), end: minutesOf(end) })))
        .map(({ rows, start, end, lane, lanes }) => [rows.length, timeText(start), timeText(end), `${lane + 1} of ${lanes}`]);

    assert.deepEqual(drawn(), []);
    assert.deepEqual(drawn(['10:00', '11:00'], ['08:00', '10:00']), [[1, '8:00 AM', '10:00 AM', '1 of 1'], [1, '10:00 AM', '11:00 AM', '1 of 1']]);
    // A chain of three needs only two places.
    assert.deepEqual(drawn(['08:00', '10:00'], ['09:00', '11:00'], ['10:00', '12:00']), [
        [1, '8:00 AM', '10:00 AM', '1 of 2'], [1, '9:00 AM', '11:00 AM', '2 of 2'], [1, '10:00 AM', '12:00 PM', '1 of 2'],
    ]);
    assert.deepEqual(drawn(['08:00', '10:00'], ['08:00', '09:00'], ['08:30', '11:00'], ['13:00', '14:00']), [
        [3, '8:00 AM', '11:00 AM', '1 of 1'], [1, '1:00 PM', '2:00 PM', '1 of 1'],
    ]);
    // Which ones are drawn together.
    assert.deepEqual(blocksOf([row(['Monday'], 480, 600), row(['Monday'], 540, 660), row(['Monday'], 660, 720)]).map(({ group }) => group), [0, 0, 1]);
});
