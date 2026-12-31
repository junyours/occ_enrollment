import { Link, usePage } from "@inertiajs/react";
import { Lock } from "lucide-react";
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
        <div role="note" className="mb-4 flex items-start gap-3 rounded-lg border border-amber-500/50 bg-amber-50 px-4 py-3 text-sm text-amber-950 print:hidden dark:bg-amber-500/10 dark:text-amber-100">
            <Lock className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <div>
                <p className="font-medium">Closed, view only</p>
                {semester && (
                    <p>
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
                    </p>
                )}
            </div>
        </div>
    );
}
