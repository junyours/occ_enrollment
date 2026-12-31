// The planner of a section: how its classes meet, where they fit and what is saved.
// Run: npm run test:js
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { DAY_END, DAY_START, daysText, lengthText, minutesOf, overlap, readBusyTimes, sideBySide, timeText } from '../../resources/js/Lib/scheduleForm.js';
import {
    MEETINGS, besides, canPlace, changesOf, clashesOf, daysAt, freePlaces, freeTimes, isChanged, isTimed, meetingOf, meetingText, metAs,
    offTheWeek, planOf, rowsAround, schedulesOf, tradeOf, traded,
} from '../../resources/js/Lib/sectionPlan.js';

const TBA = { day: 'TBA', start_time: 'TBA', end_time: 'TBA', room_id: null };
const cls = (id, values = {}, subject = {}) => ({
    id, faculty_id: null, ...TBA, ...values,
    subject: { subject_code: `IT ${id}`, descriptive_title: `Subject ${id}`, type: null, lecture_hours: 3, laboratory_hours: 0, ...subject },
});
const plan = (classes, edits = {}) => planOf(schedulesOf(classes), edits);
const text = ({ days, start, length }) => `${daysText(days)} ${timeText(start)}, ${lengthText(length)}`;
const morning = { day: 'Mon,Wed', start_time: '07:30', end_time: '09:00' };
const elsewhere = (...rows) => readBusyTimes(rows.map((row) => ({ section: 9, room: null, instructor: null, what: 'Ethics (BSED-1A)', nstp: false, ...row })), false);

test('a class without a time meets as its subject usually does', () => {
    const likely = (values, subject) => plan([cls(1, values, subject)]).map(({ plan: { count, length } }) => meetingText({ count, length }));

    assert.deepEqual(likely({}), ['Twice a week, 1h 30m']);
    assert.deepEqual(likely({}, { lecture_hours: 2 }), ['Once a week, 2h']);
    assert.deepEqual(likely({}, { lecture_hours: 2, laboratory_hours: 3 }), ['Once a week, 5h']);
    assert.deepEqual(likely({}, { lecture_hours: null, laboratory_hours: null }), ['Twice a week, 1h 30m']);

    // With a second schedule, the two share the hours, whichever is set first.
    const lab = { lecture_hours: 2, laboratory_hours: 3 };
    assert.deepEqual(likely({ secondary_schedule: { id: 5, ...TBA } }, lab), ['Twice a week, 1h 30m', 'Twice a week, 1h']);
    assert.deepEqual(likely({ day: 'Friday', start_time: '08:00', end_time: '10:00', secondary_schedule: { id: 5, ...TBA } }, lab), ['Once a week, 2h', 'Twice a week, 1h 30m']);
    assert.deepEqual(likely({ ...morning, day: 'Mon,Wed,Fri' }), ['3 times a week, 1h 30m']);
});

test('the usual times fit in the day and never overlap each other', () => {
    for (const how of MEETINGS) {
        const [item] = plan([cls(1)], { 'class-1': how });
        const times = freeTimes(item, [item], []);
        assert.ok(times.length >= 8, meetingText(how));

        times.forEach((time, i) => {
            assert.ok(time.start >= DAY_START && time.start + time.length <= DAY_END, text(time));
            assert.equal(time.days.length, how.count);
            for (const other of times.slice(i + 1)) assert.ok(!overlap(meetingOf(time), meetingOf(other)), `${text(time)} and ${text(other)}`);
        });
    }
});

test('only times are offered when the section, the room and the instructor are free', () => {
    const items = plan([cls(1, { room_id: 3, faculty_id: 50 }), cls(2, morning)]);
    const free = (busy) => freeTimes(items[0], items, busy).map(text);
    const all = free([]);

    // The section has its other class then.
    assert.ok(!all.includes('Mon,Wed 7:30 AM, 1h 30m') && all.includes('Tue,Thu 7:30 AM, 1h 30m'));
    assert.equal(all.length, 15);

    const without = (row) => { const now = free(elsewhere(row)); return all.filter((time) => !now.includes(time)); };
    const thursday = { days: [4], start: '09:30', end: '11:00' };
    assert.deepEqual(without({ ...thursday, room: 3 }), ['Tue,Thu 9:00 AM, 1h 30m', 'Tue,Thu 10:30 AM, 1h 30m']);
    assert.deepEqual(without({ ...thursday, instructor: 50 }), ['Tue,Thu 9:00 AM, 1h 30m', 'Tue,Thu 10:30 AM, 1h 30m']);
    assert.deepEqual(without({ ...thursday, room: 4, instructor: 51 }), []);
    // NSTP doesn't stop a save, but it is not free either.
    assert.deepEqual(without({ ...thursday, room: 3, nstp: true }).length, 2);
    // Not where the class is already.
    const [here] = plan([cls(1, morning)]);
    assert.equal(freeTimes(here, [here], []).length, 15);
});

test('what is in the way is found in the plan and elsewhere, also for a second schedule', () => {
    const classes = [
        cls(1, { ...morning, room_id: 3, faculty_id: 50, secondary_schedule: { id: 1, ...TBA, day: 'Friday', start_time: '13:00', end_time: '15:00' } }),
        cls(2, { day: 'Tuesday', start_time: '07:30', end_time: '10:30' }),
    ];
    const busy = elsewhere({ days: [5], start: '14:00', end: '16:00', instructor: 51 }, { days: [1], start: '08:00', end: '09:00', room: 3 });
    const clashes = (edits) => plan(classes, edits).map((item, _, items) => clashesOf(item, items, busy).map(({ part, row }) => `${part}: ${row.what}`));

    assert.deepEqual(clashes(), [['room: Ethics (BSED-1A)'], [], []]);
    // The new instructor of a class is busy when its second schedule meets.
    assert.deepEqual(clashes({ 'class-1': { instructor: 51, room: null } }), [[], ['instructor: Ethics (BSED-1A)'], []]);
    // Moved onto another class of the section: both are in the way of each other.
    assert.deepEqual(clashes({ 'class-1': { days: ['Tuesday'], start: 540, length: 180, room: null } }), [['section: Subject 2'], [], ['section: Subject 1']]);
});

test('only the parts that changed are saved', () => {
    const classes = [cls(1, { ...morning, start_time: '7:30', room_id: 3, faculty_id: 50 }), cls(2, { secondary_schedule: { id: 7, ...TBA } })];
    const saved = (edits) => changesOf(plan(classes, edits));

    assert.deepEqual(saved({}), []);
    // How it will meet is only for the plan, as long as it has no time.
    assert.deepEqual(saved({ 'class-2': { count: 1, length: 180 } }), []);
    assert.deepEqual(saved({ 'class-1': { days: ['Monday', 'Wednesday'], start: 450, length: 90, count: 2, room: 3 } }), []);

    assert.deepEqual(saved({ 'class-1': { days: ['Tuesday', 'Thursday'], start: 450, length: 90 } }), [{ type: 'main', id: 1, day: 'Tue,Thu' }]);
    assert.deepEqual(saved({ 'class-1': { length: 120, instructor: null } }), [{ type: 'main', id: 1, start_time: '07:30', end_time: '09:30', faculty_id: null }]);
    assert.deepEqual(saved({ 'class-1': { days: [], start: null, room: null } }), [{ type: 'main', id: 1, day: 'TBA', start_time: 'TBA', end_time: 'TBA', room_id: null }]);
    // Off the week it is still as long as it was, for the times to offer.
    const [off] = plan(classes, { 'class-1': offTheWeek({ count: 2, length: 90 }) });
    assert.deepEqual([off.plan.count, off.plan.length, changesOf([off])], [2, 90, [{ type: 'main', id: 1, day: 'TBA', start_time: 'TBA', end_time: 'TBA' }]]);
    // The instructor of a second schedule is saved with its class, so both are changed.
    assert.deepEqual(plan(classes, { 'class-2': { instructor: 51 } }).map(isChanged), [false, true, true]);
    assert.deepEqual(saved({ 'class-2': { instructor: 51 }, 'second-7': { days: ['Friday'], start: 780, length: 120, room: 4 } }), [
        { type: 'main', id: 2, faculty_id: 51 },
        { type: 'second', id: 7, day: 'Friday', start_time: '13:00', end_time: '15:00', room_id: 4 },
    ]);
});

test('a class that meets twice is dragged as a pair of days', () => {
    const at = (days, to, from, count = days.length) => daysText(daysAt({ days, count }, to, from));
    const [mon, tue, wed, thu, fri, sat] = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    assert.equal(at([mon, wed], tue, mon), 'Tue,Thu');
    assert.equal(at([mon, wed], thu, mon), 'Tue,Thu');
    assert.equal(at([mon, wed], wed, mon), 'Mon,Wed');
    assert.equal(at([mon, wed], fri, wed), 'Wed,Fri');
    assert.equal(at([fri], sat, fri), 'Saturday');
    // Other days move one by one.
    assert.equal(at([mon, thu], fri, thu), 'Mon,Fri');
    assert.equal(at([mon, tue, wed], fri, wed), 'Mon,Tue,Fri');
    // From the list, where it has no days yet.
    assert.equal(at([], thu, undefined, 2), 'Tue,Thu');
    assert.equal(at([], thu, undefined, 1), 'Thursday');
});

test('a class can meet another way, and stays where it was as far as it can', () => {
    const twice = { days: ['Tuesday', 'Thursday'], start: 450, length: 90, count: 2 };

    assert.equal(text(metAs(twice, { count: 1, length: 180 })), 'Tuesday 7:30 AM, 3h');
    assert.equal(text(metAs(twice, { count: 2, length: 60 })), 'Tue,Thu 7:30 AM, 1h');
    assert.equal(text(metAs({ days: ['Friday'], start: 1230, length: 60, count: 1 }, { count: 2, length: 90 })), 'Wed,Fri 8:30 PM, 1h 30m');
    assert.equal(text(metAs({ days: ['Friday'], start: 1200, length: 60, count: 1 }, { count: 1, length: 300 })), 'Friday 5:00 PM, 5h');
    assert.deepEqual(metAs({ days: [], start: null, length: 90, count: 2 }, { count: 1, length: 180 }), { count: 1, length: 180 });
});

test('two classes trade their times', () => {
    const at = (days, start, length) => ({ days, start: minutesOf(start), length });
    const trade = (one, other) => traded(one, other)?.map(text) ?? null;

    assert.deepEqual(trade(at(['Monday', 'Wednesday'], '07:30', 90), at(['Tuesday', 'Thursday'], '13:30', 60)), ['Tue,Thu 1:30 PM, 1h 30m', 'Mon,Wed 7:30 AM, 1h']);
    // As long a week, on another number of days.
    assert.deepEqual(trade(at(['Monday', 'Wednesday'], '07:30', 90), at(['Friday'], '13:30', 180)), ['Friday 1:30 PM, 3h', 'Mon,Wed 7:30 AM, 1h 30m']);
    assert.equal(trade(at(['Monday', 'Wednesday'], '07:30', 90), at(['Friday'], '13:30', 120)), null);
    // Never past the end of the day.
    assert.deepEqual(trade(at(['Monday'], '07:30', 180), at(['Tuesday'], '20:30', 90)), ['Tuesday 7:00 PM, 3h', 'Monday 7:30 AM, 1h 30m']);
});

test('a trade is offered only when both classes are free after it', () => {
    const classes = [
        cls(1, { ...morning, room_id: 3, faculty_id: 50 }),
        cls(2, { ...morning, day: 'Tue,Thu', room_id: 4, faculty_id: 51 }),
        cls(3, { day: 'Tuesday', start_time: '09:30', end_time: '11:00' }),
    ];
    // The first class is dropped on the second one.
    const offer = (edit, busy = []) => {
        const items = plan(classes, { 'class-1': edit });
        const places = tradeOf(items[0], plan(classes)[0].plan, items[1], items, elsewhere(...busy));
        return places && Object.entries(places).map(([key, place]) => `${key}: ${text(place)}`);
    };
    const onSecond = { days: ['Tuesday', 'Thursday'], start: 480, length: 90 };

    // To the time of the other class, also when it was dropped half an hour later.
    assert.deepEqual(offer(onSecond), ['class-1: Tue,Thu 7:30 AM, 1h 30m', 'class-2: Mon,Wed 7:30 AM, 1h 30m']);
    assert.equal(offer(onSecond, [{ days: [3], start: '08:00', end: '09:00', instructor: 51 }]), null);
    assert.equal(offer(onSecond, [{ days: [2], start: '08:00', end: '09:00', room: 3 }]), null);
    // An NSTP section elsewhere only warns.
    assert.ok(offer(onSecond, [{ days: [2], start: '08:00', end: '09:00', room: 3, nstp: true }]));
    // Longer now, it would reach the third class.
    classes[0].end_time = '10:00';
    assert.equal(offer(onSecond), null);
    // And a class that had no time has nothing to trade.
    classes[0].day = 'TBA';
    assert.equal(offer(onSecond), null);
});

test('what the registrar locked stays as it is saved', () => {
    const classes = [cls(1, { ...morning, room_id: 3, faculty_id: 50 }), cls(2)];
    const moved = { days: ['Tuesday', 'Thursday'], start: 780, length: 60, count: 2, room: 4, instructor: 51 };
    const saved = (locked) => changesOf(planOf(schedulesOf(classes), { 'class-1': moved, 'class-2': moved }, locked))
        .map(({ type, id, ...parts }) => `${id}: ${Object.entries(parts).map(([part, value]) => `${part} ${value}`).join(', ')}`);

    assert.deepEqual(saved(['time', 'instructor']), ['1: day Tue,Thu, room_id 4', '2: day Tue,Thu, room_id 4']);
    // A class without a day gets no time either.
    assert.deepEqual(saved(['day', 'room']), ['1: start_time 13:00, end_time 14:00, faculty_id 51', '2: faculty_id 51']);
    assert.deepEqual(saved(['day', 'time', 'room', 'instructor']), []);

    const free = (index, locked) => { const items = plan(classes); return freeTimes(items[index], items, [], locked).map(text); };
    assert.deepEqual(free(0, ['time']), ['Tue,Thu 7:30 AM, 1h 30m']);
    assert.ok(free(0, ['day']).length === 7 && free(0, ['day']).every((time) => time.startsWith('Mon,Wed')));
    for (const locked of [['day'], ['time'], ['day', 'time']]) {
        assert.equal(canPlace(plan(classes)[1].plan, locked), false);
        assert.deepEqual(free(1, locked), []);
        assert.equal(canPlace(plan(classes)[0].plan, locked), locked.length < 2);
    }
});

test('what is busy elsewhere is drawn beside the classes, not under them', () => {
    const left = (...classes) => besides([{ start: 450, end: 630 }], classes.map(([start, end]) => ({ start, end })))
        .map(({ start, end, isCutAbove, isCutBelow }) => `${isCutAbove ? '-' : ''}${start} to ${end}${isCutBelow ? '-' : ''}`);

    assert.deepEqual(left(), ['450 to 630']);
    assert.deepEqual(left([420, 450], [630, 700]), ['450 to 630']);
    assert.deepEqual(left([450, 540]), ['-540 to 630']);
    assert.deepEqual(left([480, 510], [600, 660]), ['450 to 480-', '-510 to 600-']);
    assert.deepEqual(left([420, 660]), []);
});

test('while a class is dragged, every place where it fits is green', () => {
    const items = plan([cls(1, morning), cls(2, { day: 'Thursday', start_time: '09:00', end_time: '12:00' })]);
    const places = (locked) => freePlaces(items[0].plan, 'Monday', rowsAround(items[0], items, elsewhere({ days: [3], start: '13:00', end: '15:00', room: 3 })), locked)
        .map(({ day, start, end }) => `${day.slice(0, 3)} ${timeText(start)}-${timeText(end)}`);

    // Tuesday goes with Thursday, where the section has a class. The other room doesn't matter.
    assert.deepEqual(places(), [
        'Mon 7:00 AM-10:00 PM', 'Tue 7:00 AM-9:00 AM', 'Tue 12:00 PM-10:00 PM', 'Wed 7:00 AM-10:00 PM',
        'Thu 7:00 AM-9:00 AM', 'Thu 12:00 PM-10:00 PM', 'Fri 7:00 AM-10:00 PM', 'Sat 7:00 AM-10:00 PM', 'Sun 7:00 AM-10:00 PM',
    ]);
    assert.deepEqual(places(['day']), ['Mon 7:00 AM-10:00 PM', 'Wed 7:00 AM-10:00 PM']);
    assert.deepEqual(places(['time']).slice(0, 3), ['Mon 7:30 AM-9:00 AM', 'Tue 7:30 AM-9:00 AM', 'Wed 7:30 AM-9:00 AM']);
});

test('classes at the same time each keep a block', () => {
    const drawn = (...times) => sideBySide(times.map(([start, end]) => ({ start, end }))).map(({ row, lane, lanes }) => [row.start, lane, lanes]);

    assert.deepEqual(drawn([600, 700], [420, 500]), [[420, 0, 1], [600, 0, 1]]);
    assert.deepEqual(drawn([420, 500], [420, 600], [450, 480]), [[420, 0, 3], [420, 1, 3], [450, 2, 3]]);
    assert.equal(isTimed({ days: ['Monday'], start: null }), false);
});
