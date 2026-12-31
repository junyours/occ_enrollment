import { Link } from "@inertiajs/react";
import { ArrowRight } from "lucide-react";
import { semesterTitle } from "@/Lib/semester";
import { EnrollmentStatus, Panel } from "./Panel";

const Count = ({ value, children }) => (
    <div>
        <b className="mr-1.5 text-[15px]">{value.toLocaleString()}</b>
        <span className="text-[13px] text-muted-foreground">{children}</span>
    </div>
);

/** The semester that is open for enrollment. The whole story is on the statistics page. */
export function Enrollment({ enrollment }) {
    const { students, places_left: left, not_back: missing, enrollment_status: status } = enrollment;

    return (
        <Panel title="Enrollment" aside={<EnrollmentStatus status={status} />}>
            <p className="-mt-2.5 text-[13px] text-muted-foreground">{semesterTitle(enrollment)}</p>
            <p className="mt-2 text-[2rem] font-bold leading-tight tracking-tight">
                {students.toLocaleString()}
                <span className="ml-2 text-sm font-medium tracking-normal text-muted-foreground">{students === 1 ? "student" : "students"} enrolled</span>
            </p>
            <div className="mt-2.5 flex flex-wrap gap-x-5 gap-y-1 border-t pt-2.5">
                <Count value={left}>{left === 1 ? "place" : "places"} left</Count>
                {missing > 0 && <Count value={missing}>from last semester {status === "closed" ? "did not enroll" : "not back yet"}</Count>}
            </div>
            <Link
                href={route("enrollment.statistics", { semester: enrollment.id })}
                className="mt-3 inline-flex items-center gap-1.5 rounded-sm text-[13px] font-semibold text-primary hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            >
                Open the statistics
                <ArrowRight aria-hidden="true" className="size-[15px]" />
            </Link>
        </Panel>
    );
}
