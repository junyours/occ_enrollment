const plainCode = (code) => String(code ?? '').replace(/[^a-z0-9]/gi, '').toUpperCase();

// Without what doesn't tell subjects apart, such as "24-25 cur" and the s of "Readings".
const wordsOf = (title) => (String(title ?? '').toLowerCase()
    .replace(/&/g, ' and ')
    .replace(/\b\d{2}\s*-\s*\d{2}\s*curr?\b/g, ' ')
    .match(/[a-z0-9]+/g) ?? [])
    .map((word) => (word.length > 3 ? word.replace(/([^s])s$/, '$1') : word));
const numbersOf = (words) => words.filter((word) => /\d/.test(word)).join();

/**
 * Whether two classes are of the same subject. The title decides, since curricula reuse codes:
 * Understanding the Self is USELF101 and GENED1, and MM108 is two subjects. With the same code,
 * most of the words are enough. The server has the last word (App\Services\SubjectMatcher).
 */
export function sameSubject(one, other) {
    const [code, otherCode] = [one, other].map(({ subject_code }) => plainCode(subject_code));
    const [words, others] = [one, other].map(({ descriptive_title }) => wordsOf(descriptive_title));

    // NSTP 1 and NSTP 2 can have the same title, so only the code tells them apart.
    if (code !== otherCode && code.startsWith('NSTP') && otherCode.startsWith('NSTP')) return false;
    if (words.join(' ') === others.join(' ')) return true;

    const shared = words.filter((word) => others.includes(word)).length;

    return code === otherCode && numbersOf(words) === numbersOf(others)
        && shared >= 0.6 * (words.length + others.length - shared);
}
