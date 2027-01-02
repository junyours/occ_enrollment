import { Link } from "@inertiajs/react";
import { Check, ChevronsUpDown } from "lucide-react";
import { cn } from "@/Lib/Utils";
import { semesterName } from "@/Lib/semester";
import { useSidebar } from "@/Components/ui/sidebar";
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from "@/Components/ui/dropdown-menu";

const GREEN = { dot: "bg-emerald-500", badge: "bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300" };
const AMBER = { dot: "bg-amber-500", badge: "bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300" };
const GREY = { dot: "bg-sidebar-foreground/40", badge: "bg-muted text-muted-foreground" };

const STATUS = {
    // Of the enrollment (app/Services/EnrollmentSemester.php)
    ongoing: { label: "Ongoing", ...GREEN },
    paused: { label: "Paused", ...AMBER },
    preparing: { label: "Preparing", ...AMBER },
    closed: { label: "Closed", ...GREY },
    // Of the semester itself (Lib/schoolYears.js)
    current: { label: "Current", ...GREEN },
    upcoming: { label: "Upcoming", ...AMBER },
    past: { label: "Past", ...GREY },
};

/**
 * The box at the top of the menu: the semester its pages show, and a list to switch to another
 * one. hrefFor gives the page that a semester opens; without it, onChoose gets the semester.
 */
export function SemesterSwitch({ title = "Enrollment", semester, semesters, hrefFor, onChoose }) {
    const { setOpenMobile, setPopupOpen } = useSidebar();
    const status = STATUS[semester.status];

    return (
        <DropdownMenu onOpenChange={setPopupOpen}>
            <DropdownMenuTrigger className="mx-1 rounded-lg bg-sidebar-foreground/5 px-3 py-2.5 text-left outline-none transition-colors hover:bg-sidebar-foreground/10 focus-visible:ring-2 focus-visible:ring-sidebar-ring data-[state=open]:bg-sidebar-foreground/10">
                <span className="flex items-center gap-2">
                    <span className="flex-1 text-sm font-semibold">{title}</span>
                    {status && (
                        <span className="inline-flex items-center gap-1.5 rounded-full bg-sidebar-foreground/5 px-2 py-0.5 text-[10px] font-semibold text-sidebar-foreground/80">
                            <span aria-hidden="true" className={cn("size-1.5 rounded-full", status.dot)} />
                            {status.label}
                        </span>
                    )}
                    <ChevronsUpDown aria-hidden="true" className="-mr-1 size-4 shrink-0 text-sidebar-foreground/60" />
                </span>
                <span className="mt-1 block text-xs text-sidebar-foreground/65">
                    {semesterName(semester)}
                    <span className="sr-only">. Change semester</span>
                </span>
            </DropdownMenuTrigger>

            <DropdownMenuContent
                align="start"
                className="z-[70] max-h-[min(24rem,var(--radix-dropdown-menu-content-available-height))] w-72 max-w-[calc(100vw-1rem)] overflow-y-auto rounded-xl p-1.5"
            >
                <DropdownMenuLabel className="px-2.5 text-xs font-medium text-muted-foreground">Semester</DropdownMenuLabel>
                {semesters.map((item) => {
                    const chosen = item.id === semester.id;
                    const itemStatus = STATUS[item.status];
                    const row = {
                        className: cn("h-11 cursor-pointer px-2.5 md:h-9", chosen && "bg-primary/10 font-medium"),
                        "aria-current": chosen ? "true" : undefined,
                    };
                    const content = (
                        <>
                            <Check aria-hidden="true" className={cn("text-primary", !chosen && "invisible")} />
                            <span className="flex-1 truncate">{item.start_year}–{item.end_year} {item.semester_name}</span>
                            {itemStatus && (
                                <span className={cn("rounded-full px-2 py-0.5 text-xs font-medium", itemStatus.badge)}>
                                    {itemStatus.label}
                                </span>
                            )}
                        </>
                    );

                    return hrefFor ? (
                        <DropdownMenuItem key={item.id} asChild {...row}>
                            <Link href={hrefFor(item.id)} onClick={() => setOpenMobile(false)}>{content}</Link>
                        </DropdownMenuItem>
                    ) : (
                        <DropdownMenuItem key={item.id} {...row} onSelect={() => onChoose(item)}>{content}</DropdownMenuItem>
                    );
                })}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
