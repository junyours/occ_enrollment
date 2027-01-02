import assert from 'node:assert/strict';
import test from 'node:test';
import { semesterList } from '../../resources/js/Lib/schoolYears.js';

const semester = (id, start_year, semester_id, is_current = 0) => ({
    id, start_year, end_year: start_year + 1, semester_id, is_current,
    semester: { semester_name: ['First', 'Second', 'Summer'][semester_id - 1] },
});

test('lists the newest semester first and tells past, current and upcoming apart', () => {
    const list = semesterList([semester(2, 2024, 3), semester(7, 2026, 2), semester(6, 2026, 1, 1), semester(5, 2025, 3)]);

    assert.deepEqual(list.map(({ id, status }) => [id, status]), [[7, 'upcoming'], [6, 'current'], [5, 'past'], [2, 'past']]);
    assert.equal(list[1].semester_name, 'First');
});

test('says nothing about the semesters when none is the current one', () => {
    assert.deepEqual(semesterList([semester(6, 2026, 1), semester(7, 2026, 2)]).map(({ status }) => status), [null, null]);
});
