import assert from 'node:assert/strict';
import test from 'node:test';
import { emailNote, lastSeen, passwordNote, plainDate } from '../../resources/js/Pages/Mis/Users/accountNotes.js';

const person = (changes = {}) => ({ must_change_password: false, temporary_password_at: null, last_seen_at: null, first_login_at: null, ...changes });

test('a temporary password is waiting until the person chose their own', () => {
    // 11:30 in the evening in the Philippines, already the next day in some other places.
    const givenAt = '2027-01-02T15:30:00.000000Z';

    assert.deepEqual(passwordNote(person({ must_change_password: true, temporary_password_at: givenAt })), {
        text: 'Temporary since Jan 2, 2027. They have not chosen their own yet.', waiting: true,
    });
    assert.equal(passwordNote(person({ temporary_password_at: givenAt })).waiting, undefined);
});

test('a new account that nobody used still has its first password', () => {
    assert.match(passwordNote(person({ must_change_password: true })).text, /^Still their first one/);
    assert.match(passwordNote(person({ must_change_password: true, last_seen_at: '2026-12-18T06:05:00.000000Z' })).text, /^Reset it/);
    assert.match(passwordNote(person()).text, /^Reset it/);
});

test('when they were last seen, in Philippine time', () => {
    assert.match(lastSeen(person({ last_seen_at: '2026-12-18T06:05:00.000000Z', first_login_at: '2024-08-02T00:00:00.000000Z' })), /^Dec 18, 2026, 2:05\sPM$/);
    assert.equal(lastSeen(person({ first_login_at: '2024-08-01T17:00:00.000000Z' })), 'First signed in on Aug 2, 2024');
    assert.equal(lastSeen(person()), 'Never signed in');
});

test('an email that is missing, wrong or shared is pointed out', () => {
    const note = (email, works, isShared) => emailNote({ email, email_works: works, shares_email: isShared });

    assert.deepEqual(note('juan@example.test', true, false), { text: 'juan@example.test', warns: false });
    assert.match(note(null, false, false).text, /^None yet/);
    assert.match(note('null', false, false).text, /^“null” is not a working email/);
    assert.match(note('juan@example.test', true, true).text, /also the email of another account$/);
    assert.ok([note(null, false, false), note('null', false, false), note('juan@example.test', true, true)].every(({ warns }) => warns));
});

test('a birthday is the same day everywhere', () => {
    assert.equal(plainDate('1988-03-14'), 'Mar 14, 1988');
});
