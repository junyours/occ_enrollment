import { Link, usePage } from "@inertiajs/react";
import { Lock } from "lucide-react";
import { SemesterNote } from "@/Components/SemesterNote";
import { semesterName } from "@/Lib/semester";

/** Above the enrollment pages of a closed semester: why nothing can be changed there. */
export function ClosedSemesterNote() {
    const { component, props } = usePage();
    const { user, semester } = props.auth;
    // Its students can still be moved to another section, but only there.
    const canMoveStudents = component === "Enrollment/EnrolledStudentList" && ["program_head", "registrar"].includes(user.user_role);

    return (
        <SemesterNote icon={Lock} title="Closed, view only">
            {semester && (
                <>
                    {semesterName(semester)}
                    {canMoveStudents && (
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
