// The grade sheets' preview rule must give the same answers as the server's
// (app/Services/FinalRating.php). Both are checked against one fixture.
// Run: npm run test:js
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { computeFinalGrade, officialRating, ratingStatus } from '../../resources/js/Pages/Grades/GradeUtility.js';

const { cases } = JSON.parse(readFileSync(new URL('../fixtures/final-ratings.json', import.meta.url), 'utf8'));

// The preview shows 'DROPPED' for the server's "0.0" and '-' for no rating.
const shown = (rating) => (rating === null ? '-' : rating === '0.0' ? 'DROPPED' : rating);

test('the preview matches the server for every grade pair', () => {
    assert.ok(cases.length > 1700);
    for (const [midterm, final, expected] of cases) {
        assert.equal(computeFinalGrade(midterm, final), shown(expected), `midterm ${midterm}, final ${final}`);
    }
});

test('grades given as numbers get the same answers', () => {
    for (const [midterm, final, expected] of cases) {
        if (midterm === null || final === null || midterm === '' || final === '') continue;
        assert.equal(computeFinalGrade(Number(midterm), Number(final)), shown(expected), `midterm ${midterm}, final ${final}`);
    }
});

test('records show the saved rating first', () => {
    assert.equal(officialRating({ final_rating: '2.0', midterm_grade: '1.0', final_grade: '1.0' }), '2.0');
    assert.equal(officialRating({ final_rating: 0, midterm_grade: '0.0', final_grade: '2.0' }), 'DROPPED');
    assert.equal(officialRating({ final_rating: null, midterm_grade: '2.9', final_grade: '3.3' }), '5.0');
    assert.equal(officialRating({ grade: 'INC', final_rating: '1.0' }), 'INC');
    assert.equal(officialRating({ midterm_grade: null, final_grade: null }), '-');
});

test('a record says passed, failed or dropped for every grade pair, as the server does', () => {
    const remark = (rating) => (rating === null ? null : Number(rating) === 0 ? 'DROPPED' : Number(rating) >= 3.1 ? 'FAILED' : 'PASSED');
    for (const [midterm, final, expected] of cases) {
        assert.equal(ratingStatus({ midterm_grade: midterm, final_grade: final }), remark(expected), `midterm ${midterm}, final ${final}`);
    }
});

test('old records have one grade, with no midterm or final', () => {
    const old = (grade) => ratingStatus({ grade, midterm_grade: null, final_grade: null });
    assert.equal(old('5.0'), 'FAILED');
    assert.equal(old(5), 'FAILED');
    assert.equal(old('3.0'), 'PASSED');
    assert.equal(old('1.5'), 'PASSED');
    assert.equal(old('0.0'), 'DROPPED');
    assert.equal(old(0), 'DROPPED');
    assert.equal(old(null), null);
    assert.equal(ratingStatus({ midterm_grade: 1.5, final_grade: null }), null);
    assert.equal(ratingStatus({ final_rating: '5.0', midterm_grade: 3.4, final_grade: 3.6 }), 'FAILED');
});
