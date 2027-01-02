import assert from 'node:assert/strict';
import test from 'node:test';
import { compareSemesters, datesNote, evaluationSummary, gradeUploadSummary, readinessChecks } from '../../resources/js/Pages/SchoolYear/schoolYearUtils.js';

const semester = (starts, ends, allowed = 1) => ({ start_date: starts, end_date: ends, allow_enrollment: allowed, status_date: '2027-01-02' });
const upload = (status, opens = null, closes = null) => ({ status, opens_at: opens, closes_at: closes });

test('new enrollment dates say what happens when they are saved', () => {
    const open = semester('2026-12-01', '2027-01-15');
    const note = (from, starts, ends) => datesNote(from, { start_date: starts, end_date: ends });

    assert.equal(note(open, '2026-12-01', '2027-01-31'), '');
    assert.match(note(open, '2026-12-01', '2027-01-01'), /^Enrollment closes as soon as you save/);
    assert.equal(note(open, '2027-01-10', '2027-01-15'), 'Enrollment stops as soon as you save, until Jan 10, 2027.');

    const closed = semester('2026-12-01', '2026-12-31');
    assert.equal(note(closed, '2026-12-01', '2027-01-02'), 'Enrollment opens as soon as you save.');
    assert.equal(note(closed, '2027-01-10', '2027-01-15'), 'Enrollment opens on Jan 10, 2027.');
    assert.equal(note({ ...closed, allow_enrollment: 0 }, '2026-12-01', '2027-01-15'), 'Enrollment stays paused until you continue it.');
    // What the server said about the saved dates doesn't count for the new ones.
    assert.equal(note({ ...closed, enrollment_status: 'closed' }, '2026-12-01', '2027-01-15'), 'Enrollment opens as soon as you save.');
});

test('grade upload is one line for both periods', () => {
    const closes = '2026-12-31T23:59:00+08:00';
    assert.deepEqual(gradeUploadSummary({ midterm: upload('open'), final: upload('closed', null, closes) }), {
        text: 'Midterm is open. Final closed Dec 31.', tone: 'Open', label: 'Midterm open',
    });
    assert.deepEqual(gradeUploadSummary({ midterm: upload('open', null, closes), final: upload('open') }), {
        text: 'Midterm is open until Dec 31. Final is open.', tone: 'Open', label: 'Open',
    });
    assert.deepEqual(gradeUploadSummary({ midterm: upload('closed', null, closes), final: upload('scheduled', closes) }), {
        text: 'Midterm closed Dec 31. Final opens Dec 31.', tone: 'Scheduled', label: 'Scheduled',
    });
    assert.deepEqual(gradeUploadSummary({ midterm: upload('closed', null, closes), final: upload('not_set') }), {
        text: 'Midterm closed Dec 31. Final has no dates yet.', tone: 'Closed', label: 'Closed',
    });
    assert.deepEqual(gradeUploadSummary({ midterm: upload('not_set'), final: upload('not_set') }), { text: 'No dates yet', tone: 'Closed', label: 'Not set' });
});

test('the evaluation is open when the guidance office says so, not by its dates', () => {
    const label = (evaluation, semesterId = 1) => evaluationSummary({ evaluation, semester_id: semesterId, status_date: '2027-01-02' }).label;
    const dated = (status, ends = '2027-01-15') => ({ status, start_date: '2026-12-25', end_date: ends });

    assert.equal(label(dated('active')), 'Open');
    assert.equal(label(dated('active', '2027-01-01')), 'Still open');
    assert.equal(label(dated('pending')), 'Not open yet');
    assert.equal(label(dated('closed')), 'Closed');
    assert.equal(label(null), 'Not set');
    assert.equal(label(null, 3), 'None');
    assert.equal(evaluationSummary({ evaluation: dated('active'), status_date: '2027-01-02' }).text, 'Dec 25, 2026 – Jan 15, 2027. Set by the guidance office.');
});

test('the checklist names only what is not ready', () => {
    const unset = { midterm: upload('not_set'), final: upload('not_set') };
    const like = { like: { id: 6 }, likeName: 'First Semester 2026–2027' };
    const missing = (...args) => readinessChecks(...args).filter(({ ok, missing: what }) => !ok && what).map(({ missing: what }) => what);

    assert.deepEqual(missing({ ...like, sections: 51, sections_before: 122, classes: 367, timed: 9, with_teacher: 366 }, unset), [
        '71 sections fewer than First Semester 2026–2027', '358 classes without a day and time', '1 class without an instructor', 'no dates for grade upload',
    ]);
    assert.deepEqual(missing({ ...like, sections: 0, sections_before: 122, classes: 0, timed: 0, with_teacher: 0 }, { ...unset, midterm: upload('scheduled') }), [
        'no sections', 'no dates for final grade upload',
    ]);

    const ready = readinessChecks({ like: null, likeName: null, sections: 3, sections_before: null, classes: 1200, timed: 1200, with_teacher: 1200 }, { midterm: upload('open'), final: upload('closed') });
    assert.ok(ready.every(({ ok, label }) => ok && label === 'Ready'));
    assert.deepEqual(ready.slice(0, 2).map(({ text }) => text), ['3 made', '1,200 of 1,200']);
});

test('semesters are in order', () => {
    const of = (start_year, semester_id) => ({ start_year, semester_id });
    assert.ok(compareSemesters(of(2026, 2), of(2026, 1)) > 0);
    assert.ok(compareSemesters(of(2026, 1), of(2025, 3)) > 0);
    assert.ok(compareSemesters(of(2025, 3), of(2026, 1)) < 0);
    assert.equal(compareSemesters(of(2026, 1), of(2026, 1)), 0);
});
