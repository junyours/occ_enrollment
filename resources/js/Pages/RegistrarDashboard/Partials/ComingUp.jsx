import { cn } from "@/Lib/Utils";
import { termName } from "@/Lib/semester";
import { daysBetween, formatClock, formatShortDay, plural } from "@/Pages/InstructorDashboard/dashboardUtils";
import { Panel } from "./Panel";

const WHAT = {
    midterm_upload_opens: "Midterm grade upload opens",
    midterm_upload_closes: "Midterm grade upload closes",
    final_upload_opens: "Final grade upload opens",
    final_upload_closes: "Final grade upload closes",
    enrollment_opens: "Enrollment opens",
    enrollment_closes: "Enrollment closes",
    evaluation_opens: "Faculty evaluation opens",
    evaluation_closes: "Faculty evaluation closes",
    midterms_deploy: "Midterm grades deploy by themselves",
};

/** The dates that are near, the first one on top. */
export function ComingUp({ dates, semester, today, className }) {
    if (dates.length === 0) return null;

    return (
        <Panel title="Coming up" className={className}>
            <ol>
                {dates.map(({ what, date, time, semester: its, classes }) => {
                    const days = daysBetween(today, date);
                    const isUrgent = days === 0 && what.endsWith("closes");
                    // A time is only on the uploads, and those are nearly always of this semester.
                    const detail = [
                        classes && plural(classes, "class", "classes"),
                        (!time || its.id !== semester.id) && termName(its),
                        time && `at ${formatClock(time)}`,
                    ].filter(Boolean).join(", ");

                    return (
                        <li key={`${what} ${its.id}`} className="group relative grid grid-cols-[3rem_0.6875rem_1fr] gap-3 pb-3 leading-5 last:pb-0">
                            <span className={cn("whitespace-nowrap text-[13px] font-semibold", isUrgent && "text-rose-700 dark:text-rose-300")}>
                                {days === 0 ? "Today" : formatShortDay(date)}
                            </span>
                            <span aria-hidden="true" className={cn(
                                "z-10 mt-1.5 size-[9px] rounded-full border-2",
                                isUrgent ? "border-rose-600 bg-rose-600" : "border-current bg-card text-primary",
                            )} />
                            <span aria-hidden="true" className="absolute -bottom-1.5 left-16 top-3.5 w-px bg-border group-last:hidden" />
                            <div className="flex justify-between gap-2.5">
                                <p className="font-medium">
                                    {WHAT[what]}
                                    <span className={cn("block text-[12.5px] font-normal text-muted-foreground", isUrgent && "text-rose-700 dark:text-rose-300")}>{detail}</span>
                                </p>
                                {days > 0 && <span className="whitespace-nowrap text-[12.5px] text-muted-foreground">{days === 1 ? "tomorrow" : `${days} days`}</span>}
                            </div>
                        </li>
                    );
                })}
            </ol>
        </Panel>
    );
}
