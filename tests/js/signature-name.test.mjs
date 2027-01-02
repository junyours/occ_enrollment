import assert from 'node:assert/strict';
import test from 'node:test';
import { signatureName } from '../../resources/js/Lib/InfoUtils.js';

test('a signature line has the letters after the name as they were typed', () => {
    const juan = { first_name: 'Juan', middle_name: 'Diaz', last_name: 'dela Cruz' };
    assert.equal(signatureName({ ...juan, post_nominals: 'LPT, PhD' }), 'JUAN D. DELA CRUZ, LPT, PhD');
    assert.equal(signatureName({ ...juan, post_nominals: null }), 'JUAN D. DELA CRUZ');
    assert.equal(signatureName(juan), 'JUAN D. DELA CRUZ');
});

test('nobody to name leaves the line empty to sign on', () => {
    assert.equal(signatureName({ title: 'Dean' }), '');
    assert.equal(signatureName(null), '');
});
