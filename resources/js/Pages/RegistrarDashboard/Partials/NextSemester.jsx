import { Link } from "@inertiajs/react";
import { semesterTitle } from "@/Lib/semester";
import { EnrollmentStatus, Panel } from "./Panel";

function teachers({ classes, with_teacher: taught }) {
    if (classes === 0) return "It has no classes yet.";
    if (taught === 0) return classes === 1 ? "Its class has no teacher yet." : `None of its ${classes.toLocaleString()} classes has a teacher yet.`;
    if (taught === classes) return `All of its ${classes.toLocaleString()} classes have a teacher.`;

    return `${taught.toLocaleString()} of its ${classes.toLocaleString()} classes ${taught === 1 ? "has" : "have"} a teacher.`;
}

/** How far the coming semester is: its sections beside those of the semester it is most like. */
export function NextSemester({ next, semester, enrollment }) {
    if (!next) {
        return (
            <Panel title="Next semester">
                <p className="text-[13px] text-muted-foreground">
                    It is not on the <Link href={route("school-year")} className="font-semibold text-primary underline underline-offset-4 hover:no-underline">School Year</Link> page yet.
                </p>
            </Panel>
        );
    }

    const { like, departments, students } = next;

    return (
        <Panel title="Next semester" aside={<EnrollmentStatus status={next.enrollment_status} about="Enrollment" />}>
            <p className="-mt-2.5 text-[13px] text-muted-foreground">{semesterTitle(next)}</p>
            {departments.length > 0 && (
                <>
                    <p className="mt-3 text-[13px] font-medium">
                        Sections{like && `, compared with ${like.id === semester.id ? "this semester" : semesterTitle(like)}`}
                    </p>
                    <ul className="mt-2 space-y-2">
                        {departments.map(({ name, sections, before }) => (
                            <li key={name} className="grid grid-cols-[2.75rem_1fr_4rem] items-center gap-2.5">
                                <b className="font-semibold">{name}</b>
                                <span aria-hidden="true" className="block h-2 overflow-hidden rounded-full bg-primary/15">
                                    <span className="block h-full rounded-full bg-current text-primary" style={{ width: `${sections && Math.max((sections / Math.max(before, sections)) * 100, 3)}%` }} />
                                </span>
                                <span className="text-right text-[13px] tabular-nums text-muted-foreground">
                                    <b className="text-foreground">{sections}</b>
                                    {before >= sections && ` of ${before}`}
                                </span>
                            </li>
                        ))}
                    </ul>
                </>
            )}
            <p className="mt-3 text-[13px] text-muted-foreground">
                {teachers(next)}
                {/* The Enrollment card has the number once it is about this semester. */}
                {students > 0 && enrollment.id !== next.id && ` ${students.toLocaleString()} ${students === 1 ? "student is" : "students are"} enrolled already.`}
            </p>
        </Panel>
    );
}
