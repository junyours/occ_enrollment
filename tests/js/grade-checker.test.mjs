import assert from 'node:assert/strict';
import test from 'node:test';
import { gradeChecker } from '../../resources/js/Lib/gradeChecker.js';

test('the group a teacher belongs to decides who checks their grades', () => {
    assert.equal(gradeChecker('gened_faculty'), 'GenEd coordinator');
    assert.equal(gradeChecker('nstp_faculty'), 'NSTP director');
    // Everyone else who teaches belongs to a department.
    for (const role of ['faculty', 'evaluator', 'program_head', 'registrar']) assert.equal(gradeChecker(role), 'program head');
});
