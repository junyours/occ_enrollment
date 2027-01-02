/** The newest first, as in the enrollment menu. */
const newestFirst = (a, b) => b.start_year - a.start_year || b.semester_id - a.semester_id;

/**
 * The semesters of the store as the switch in the menu lists them: each one is past, current or
 * upcoming. Without a current one, nothing says which are past.
 */
export function semesterList(schoolYears) {
    const current = schoolYears.find((schoolYear) => schoolYear.is_current);

    return [...schoolYears].sort(newestFirst).map((schoolYear) => {
        const order = current ? newestFirst(schoolYear, current) : null;

        return {
            id: schoolYear.id,
            start_year: schoolYear.start_year,
            end_year: schoolYear.end_year,
            semester_name: schoolYear.semester.semester_name,
            status: order === null ? null : order === 0 ? 'current' : order < 0 ? 'upcoming' : 'past',
        };
    });
}
