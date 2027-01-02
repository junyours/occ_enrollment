// As OwnDepartment::checkerName on the server: the teacher decides who checks their grades, not the class.
const OFFICES = { gened_faculty: 'GenEd coordinator', nstp_faculty: 'NSTP director' };

/** Who checks the grades a teacher with this role submits. */
export const gradeChecker = (teacherRole) => OFFICES[teacherRole] ?? 'program head';
