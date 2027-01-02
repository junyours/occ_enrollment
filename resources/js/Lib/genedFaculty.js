// The GenEd Faculty page (app/Services/GenedFaculty.php): its search, groups and words.
import { plain } from './search.js';
import { termName } from './semester.js';

const plural = (count, one, many) => `${count} ${count === 1 ? one : many}`;

export const teachersText = (count) => plural(count, 'teacher', 'teachers');
export const classesText = (count) => plural(count, 'class', 'classes');

/** "7 GenEd classes", "3 GenEd classes, 2 others" or "No classes this semester". */
export function loadText({ gened, other }) {
    if (gened + other === 0) return 'No classes this semester';
    if (other === 0) return plural(gened, 'GenEd class', 'GenEd classes');
    if (gened === 0) return `${classesText(other)}, no GenEd`;

    return `${plural(gened, 'GenEd class', 'GenEd classes')}, ${plural(other, 'other', 'others')}`;
}

/** What else they taught the last time, since someone who only teaches GenEd now may not stay that way. */
export function beforeText(before) {
    if (before.length === 0) return null;

    const [{ title, ...semester }, ...more] = before;
    const others = more.length > 0 ? ` and ${plural(more.length, 'other subject', 'other subjects')}` : '';

    return `Taught ${title} in ${termName(semester)} ${semester.start_year}–${semester.end_year}${others}`;
}

/** Those whose name or ID number has every word of the search. */
export function findTeachers(teachers, search) {
    const words = plain(search).split(/[\s,.]+/).filter(Boolean);

    return teachers.filter((teacher) => {
        const text = plain([teacher.first_name, teacher.middle_name, teacher.last_name, teacher.user_id_no].join(' '));
        return words.every((word) => text.includes(word));
    });
}

/** Who can be moved: first those who only teach GenEd, then those who teach more than that, then everyone else. */
export const groupTeachers = (teachers) => [
    { id: 'only', name: 'Only teach GenEd this semester', teachers: teachers.filter(({ suggested }) => suggested) },
    { id: 'both', name: 'Also teach other subjects', teachers: teachers.filter(({ gened, other }) => gened > 0 && other > 0) },
    { id: 'none', name: 'No GenEd class this semester', teachers: teachers.filter(({ gened }) => gened === 0) },
];

const JOBS = { evaluator: ['evaluator', 'evaluators'], program_head: ['program head', 'program heads'], registrar: ['registrar', 'registrars'] };

/** "5 evaluators and 1 registrar" */
export function jobsText(people) {
    const parts = Object.entries(JOBS)
        .map(([role, [one, many]]) => [people.filter(({ user_role }) => user_role === role).length, one, many])
        .filter(([count]) => count > 0)
        .map(([count, one, many]) => plural(count, one, many));

    return new Intl.ListFormat('en', { type: 'conjunction' }).format(parts);
}
