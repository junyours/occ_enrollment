import assert from 'node:assert/strict'
import test from 'node:test'

import { newGradesRow } from '../../resources/js/Pages/StudentDashboard/newGrades.js'

const grade = (key, period, visible = true) => ({ class: { key }, period, visible })

test('nothing new, no row', () => assert.equal(newGradesRow([], true), null))

test('counts midterm and final grades', () => {
    const title = (...grades) => newGradesRow(grades, true).title

    assert.equal(title(grade('a', 'final')), '1 final grade released')
    assert.equal(title(grade('a', 'midterm'), grade('b', 'midterm')), '2 midterm grades released')
    assert.equal(title(grade('a', 'final'), grade('a', 'midterm'), grade('b', 'midterm')), '2 midterm and 1 final grades released')
})

test('opens the record, or the evaluation when every grade waits on it', () => {
    const row = (open, ...grades) => {
        const { detail, opens } = newGradesRow(grades, open)
        return [detail, opens]
    }

    assert.deepEqual(row(true, grade('a', 'midterm')), ['See it in your enrollment record.', 'record'])
    assert.deepEqual(row(true, grade('a', 'midterm', false)), ['Evaluate your instructor to see it.', 'evaluation'])
    // One class's midterm and final: one instructor.
    assert.deepEqual(row(true, grade('a', 'midterm', false), grade('a', 'final', false)), ['Evaluate your instructor to see them.', 'evaluation'])
    assert.deepEqual(row(true, grade('a', 'midterm'), grade('b', 'midterm', false), grade('c', 'midterm', false)), ['Evaluate 2 more instructors to see all of them.', 'record'])
})

test('no evaluation is open: nothing to evaluate yet', () => {
    assert.deepEqual(newGradesRow([grade('a', 'midterm', false)], false), {
        title: '1 midterm grade released',
        detail: "You'll see it after the faculty evaluation, which isn't open now.",
        opens: 'record',
    })
    assert.equal(newGradesRow([grade('a', 'midterm'), grade('b', 'midterm', false)], false).detail, "Some show only after the faculty evaluation, which isn't open now.")
})
