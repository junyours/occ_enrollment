import { cn } from "@/Lib/Utils";
import { Card } from "@/Components/ui/card";

/** A card of the dashboard. `aside` is what stands on the right of its title. */
export function Panel({ title, aside, flush = false, className, children }) {
    return (
        <Card className={cn("overflow-hidden rounded-xl text-sm", !flush && "px-5 pb-[18px]", className)}>
            <div className={cn("flex min-h-[3.25rem] items-center gap-2.5 pt-1", flush && "border-b px-5 pb-1")}>
                <h2 className="text-[15px] font-semibold">{title}</h2>
                {aside}
            </div>
            {children}
        </Card>
    );
}

const STATUS = {
    open: ["Open", "bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"],
    paused: ["Paused", "bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300"],
    scheduled: ["Not open yet", "bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-300"],
    closed: ["Closed", "bg-muted text-muted-foreground"],
};

/** Whether a semester takes enrollments now. `about` is for a card that has more to say than enrollment. */
export function EnrollmentStatus({ status, about = "" }) {
    const [label, tone] = STATUS[status];

    return (
        <span className={cn("ml-auto inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold", tone)}>
            <span aria-hidden="true" className="size-1.5 rounded-full bg-current" />
            {about ? `${about} ${label.toLowerCase()}` : label}
        </span>
    );
}
