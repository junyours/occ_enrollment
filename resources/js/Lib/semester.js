/** A semester in words: "2026–2027, First Semester", and "2025–2026, Summer". */
export const semesterName = ({ start_year, end_year, semester_name }) =>
    `${start_year}–${end_year}, ${semester_name}${semester_name === "Summer" ? "" : " Semester"}`;

/**
 * A closed semester can only be changed on the School Year page. The changes made there carry
 * this, so the server lets them through (app/Services/EnrollmentSemester.php).
 */
export const correction = (forSchoolYear) => (forSchoolYear ? { correction: 1 } : {});
