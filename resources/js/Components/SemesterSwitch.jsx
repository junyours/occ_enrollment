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

const STATUS = {
    ongoing: {
        label: "Ongoing",
        dot: "bg-emerald-500",
        badge: "bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300",
    },
    paused: {
        label: "Paused",
        dot: "bg-amber-500",
        badge: "bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300",
    },
    preparing: {
        label: "Preparing",
        dot: "bg-amber-500",
        badge: "bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300",
    },
    closed: {
        label: "Closed",
        dot: "bg-sidebar-foreground/40",
        badge: "bg-muted text-muted-foreground",
    },
};

/**
 * The box at the top of the enrollment menu: the semester its pages show, and a list to switch
 * to another one. hrefFor gives the page that a semester opens.
 */
export function SemesterSwitch({ semester, semesters, hrefFor }) {
    const { setOpenMobile, setPopupOpen } = useSidebar();
    const status = STATUS[semester.status];

    return (
        <DropdownMenu onOpenChange={setPopupOpen}>
            <DropdownMenuTrigger className="mx-1 rounded-lg bg-sidebar-foreground/5 px-3 py-2.5 text-left outline-none transition-colors hover:bg-sidebar-foreground/10 focus-visible:ring-2 focus-visible:ring-sidebar-ring data-[state=open]:bg-sidebar-foreground/10">
                <span className="flex items-center gap-2">
                    <span className="flex-1 text-sm font-semibold">Enrollment</span>
                    <span className="inline-flex items-center gap-1.5 rounded-full bg-sidebar-foreground/5 px-2 py-0.5 text-[10px] font-semibold text-sidebar-foreground/80">
                        <span aria-hidden="true" className={cn("size-1.5 rounded-full", status.dot)} />
                        {status.label}
                    </span>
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

                    return (
                        <DropdownMenuItem
                            key={item.id}
                            asChild
                            className={cn("h-11 cursor-pointer px-2.5 md:h-9", chosen && "bg-primary/10 font-medium")}
                        >
                            <Link
                                href={hrefFor(item.id)}
                                aria-current={chosen ? "true" : undefined}
                                onClick={() => setOpenMobile(false)}
                            >
                                <Check aria-hidden="true" className={cn("text-primary", !chosen && "invisible")} />
                                <span className="flex-1 truncate">{item.start_year}–{item.end_year} {item.semester_name}</span>
                                <span className={cn("rounded-full px-2 py-0.5 text-xs font-medium", STATUS[item.status].badge)}>
                                    {STATUS[item.status].label}
                                </span>
                            </Link>
                        </DropdownMenuItem>
                    );
                })}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
