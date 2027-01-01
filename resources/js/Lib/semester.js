/** "First Semester", and "Summer". */
export const termName = ({ semester_name }) => (semester_name === "Summer" ? semester_name : `${semester_name} Semester`);

/** A semester in words: "2026–2027, First Semester", and "2025–2026, Summer". */
export const semesterName = (semester) => `${semester.start_year}–${semester.end_year}, ${termName(semester)}`;

/** The same as the dashboards write it: "First Semester 2026–2027". */
export const semesterTitle = (semester) => `${termName(semester)} ${semester.start_year}–${semester.end_year}`;

/**
 * The students of a closed semester can only be moved to another section on the School Year page.
 * The request from there carries this, so the server lets it through (app/Services/EnrollmentSemester.php).
 */
export const correction = (forSchoolYear) => (forSchoolYear ? { correction: 1 } : {});
