import assert from 'node:assert/strict';
import test from 'node:test';
import { sameSubject } from '../../resources/js/Lib/sameSubject.js';

const subject = (subject_code, descriptive_title) => ({ subject_code, descriptive_title });

test('the same title is the same subject, whatever its code', () => {
    const same = (one, other) => sameSubject(subject(...one), subject(...other));

    assert.equal(same(['USELF101', 'Understanding the Self'], ['GENED1', 'Understanding The Self']), true);
    assert.equal(same(['ETHICS101', 'Ethics'], ['GENED08', 'Ethics 25-26 curr']), true);
    assert.equal(same(['STS100', 'Science, Technology, and Society'], ['GENED7', 'Science, Technology & Society']), true);
    assert.equal(same(['NSTP1', 'CWTS/ROTC/LTS'], ['NSTP2', 'CWTS/ROTC/LTS']), false);
    assert.equal(same(['IT104', 'Programming 1'], ['IT105', 'Programming 2']), false);
});

test('two subjects can share a code', () => {
    const pricing = subject('MM108', 'Pricing Strategy');
    const same = (other) => sameSubject(pricing, other);

    assert.equal(same(subject('MM 108', 'PRICING STRATEGY ')), true);
    assert.equal(same(subject('MM108', 'Seminar - Special Topics in Marketing Management')), false);
    assert.equal(same(subject('MM108', 'Pricing Strategies')), false); // Left to the server.
    assert.equal(sameSubject(subject('FM106', 'Global Finance and Electronic Banking'), subject('FM106', 'Credit and Collection')), false);
    assert.equal(sameSubject(subject('IT103', 'Computer Programming Basics 1'), subject('IT103', 'Computer Programming Basics 2')), false);
});
