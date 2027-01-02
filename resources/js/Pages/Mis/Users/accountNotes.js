const format = (options) => {
    const formatter = new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', month: 'short', day: 'numeric', year: 'numeric', ...options });

    return (iso) => formatter.format(new Date(iso));
};
const day = format();
const dayAndTime = format({ hour: 'numeric', minute: '2-digit' });

/** What the MIS should know about the person's email: `{ text, warns }`. */
export function emailNote({ email, email_works: works, shares_email: isShared }) {
    if (!email) return { text: 'None yet, so they cannot use “Forgot password”', warns: true };
    if (!works) return { text: `“${email}” is not a working email, so they cannot use “Forgot password”`, warns: true };
    if (isShared) return { text: `${email} is also the email of another account`, warns: true };

    return { text: email, warns: false };
}

/** What the MIS should know about the person's password: `{ text, waiting }`. */
export function passwordNote({ must_change_password: mustChange, temporary_password_at: givenAt, last_seen_at: seenAt, first_login_at: firstAt }) {
    if (mustChange && givenAt) return { text: `Temporary since ${day(givenAt)}. They have not chosen their own yet.`, waiting: true };
    if (mustChange && !seenAt && !firstAt) return { text: 'Still their first one. They choose their own when they sign in.' };

    return { text: 'Reset it if they forgot it. You get a temporary one to give them.' };
}

export function lastSeen({ last_seen_at: seenAt, first_login_at: firstAt }) {
    if (seenAt) return dayAndTime(seenAt);

    return firstAt ? `First signed in on ${day(firstAt)}` : 'Never signed in';
}

/** A date without a time, such as a birthday. */
export const plainDate = (date) => new Intl.DateTimeFormat('en-US', { timeZone: 'UTC', month: 'short', day: 'numeric', year: 'numeric' })
    .format(new Date(`${date.slice(0, 10)}T12:00:00Z`));
