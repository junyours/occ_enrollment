// The class length and end time on the scheduling forms.
// Run: npm run test:js
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { classEndTime, classLength } from '../../resources/js/Lib/Utils.js';

test('a class keeps its minutes when its start time is moved', () => {
    for (const [start, end, length, newStart, newEnd] of [
        ['13:30', '15:00', '1.5', '14:30', '16:00'],
        ['07:30', '10:00', '2.5', '13:00', '15:30'],
        ['7:30', '10:30', '3', '08:00', '11:00'],
        ['08:00', '09:00', '1', '12:30', '13:30'],
        ['12:08', '12:58', String(50 / 60), '09:00', '09:50'],
    ]) {
        assert.equal(classLength(start, end), length);
        assert.equal(classEndTime(newStart, length), newEnd);
    }
});

test('a class without a time yet gets the usual length', () => {
    assert.equal(classLength('TBA', 'TBA'), '3');
    assert.equal(classLength('TBA', 'TBA', '2'), '2');
    assert.equal(classLength(null, undefined), '3');
    assert.equal(classEndTime('07:30', '1.5'), '09:00');
});
