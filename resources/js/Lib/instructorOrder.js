// The instructors to choose from, in groups: { heading, instructors }. Within a group they
// keep their order, and groups without anyone are left out.
const withSomeone = (groups) => groups.filter(({ instructors }) => instructors.length > 0);

export const byDepartment = (instructors, department, heading = 'Your department') => withSomeone([
    { heading, instructors: instructors.filter((one) => one.department_id === department) },
    { heading: 'Other departments', instructors: instructors.filter((one) => one.department_id !== department) },
]);

/**
 * For the classes of a subject: first who teaches it this semester, with their `sections`, then
 * who taught it before, and then the others. `teaching` is from App\Services\TeachingHistory,
 * with the department of who chooses, or none for the GenEd office. Without it, all are one group.
 */
export function bySubject(instructors, teaching, subject) {
    if (!teaching) return [{ instructors }];

    const { now = [], before = [] } = teaching.subjects[subject] ?? {};
    const listed = new Map(instructors.map((one) => [one.id, one]));
    const known = (people) => people.filter(({ id }) => listed.has(id)).map((one) => ({ ...listed.get(one.id), ...one }));

    const first = withSomeone([
        { heading: 'Teaching this subject now', instructors: known(now) },
        { heading: 'Taught this subject before', instructors: known(before.map((id) => ({ id }))) },
    ]);
    const isFirst = new Set(first.flatMap((group) => group.instructors).map(({ id }) => id));
    const others = instructors.filter(({ id }) => !isFirst.has(id));

    return [...first, ...(teaching.department
        ? byDepartment(others, teaching.department, first.length ? 'Others in your department' : undefined)
        : withSomeone([{ heading: first.length ? 'All others' : 'All instructors', instructors: others }]))];
}
