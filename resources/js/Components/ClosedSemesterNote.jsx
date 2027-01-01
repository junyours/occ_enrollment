import { Link, usePage } from "@inertiajs/react";
import { Lock } from "lucide-react";
import { SemesterNote } from "@/Components/SemesterNote";
import { semesterName } from "@/Lib/semester";

// The pages whose old records can still be corrected on the School Year page, and who can do it there.
const CORRECTED_BY = {
    "Enrollment/EnrollmentCourseSection": ["program_head"],
    "Enrollment/ClassScheduling/ClassScheduling": ["program_head"],
    "Enrollment/EnrolledStudentList": ["program_head", "registrar"],
};

/** Above the enrollment pages of a closed semester: why nothing can be changed there. */
export function ClosedSemesterNote() {
    const { component, props } = usePage();
    const { user, semester } = props.auth;
    const canCorrect = CORRECTED_BY[component]?.includes(user.user_role);

    return (
        <SemesterNote icon={Lock} title="Closed, view only">
            {semester && (
                <>
                    {semesterName(semester)}
                    {canCorrect && (
                        <>
                            . Corrections are made on its{" "}
                            <Link
                                href={route("school-year.view", {
                                    schoolyear: `${semester.start_year}-${semester.end_year}`,
                                    semester: semester.semester_name,
                                })}
                                className="font-medium underline underline-offset-4"
                            >
                                School Year page
                            </Link>
                            .
                        </>
                    )}
                </>
            )}
        </SemesterNote>
    );
}
