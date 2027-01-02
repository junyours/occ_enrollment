import { useState } from "react";
import axios from "axios";
import { Link } from "@inertiajs/react";
import { useQuery } from "@tanstack/react-query";
import { ChevronRight } from "lucide-react";
import { cn } from "@/Lib/Utils";
import { formatName } from "@/Lib/InfoUtils";
import { semesterTitle } from "@/Lib/semester";
import { Sheet, SheetContent, SheetDescription, SheetTitle, SheetTrigger } from "@/Components/ui/sheet";
import { Skeleton } from "@/Components/ui/skeleton";
import { refreshDashboard } from "@/hooks/use-fresh-dashboard";
import { LoadError } from "@/Pages/Enrollment/StatisticsPartials/LoadError";
import DeployAllButton from "@/Pages/Grades/DeployAll";
import { plural } from "@/Pages/InstructorDashboard/dashboardUtils";

/** "BSIT-1A", and "CWTS-B" for an NSTP section. */
const sectionName = ({ program, year, section }) => `${program.toUpperCase()}-${year ?? ""}${section}`;

const Loading = () => (
    <div aria-label="Loading the classes" className="overflow-hidden border-t">
        <div className="h-9 bg-muted" />
        <div className="divide-y">
            {Array.from({ length: 12 }, (_, index) => (
                <div key={index} className="flex items-center justify-between gap-3 px-5 py-2.5 sm:px-6">
                    <div className="space-y-1.5"><Skeleton className="h-4 w-48" /><Skeleton className="h-3 w-28" /></div>
                    <Skeleton className="h-4 w-20" />
                </div>
            ))}
        </div>
    </div>
);

/** A list of classes in a side panel. It is loaded when the panel opens. */
function ClassesPanel({ trigger, title, description, address, children }) {
    const [open, setOpen] = useState(false);
    const { data, isError, isFetching, refetch } = useQuery({
        queryKey: [address],
        queryFn: async () => (await axios.get(route(address))).data,
        enabled: open,
        // Some of them may be done since the panel was last open.
        staleTime: 0,
    });

    return (
        <Sheet open={open} onOpenChange={setOpen}>
            <SheetTrigger asChild>{trigger}</SheetTrigger>
            <SheetContent
                className="flex w-full flex-col gap-0 p-0 focus:outline-none sm:max-w-[470px]"
                // Starts on the panel itself, or its Close button would be ringed right away.
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    event.currentTarget.focus();
                }}
            >
                <div className="px-5 pb-4 pt-5 pr-12 sm:px-6">
                    <SheetTitle className="font-bold">{title}</SheetTitle>
                    <SheetDescription>{description}</SheetDescription>
                </div>
                {data ? <div className="min-h-0 flex-1 overflow-y-auto border-t text-sm">{children(data, refetch)}</div>
                    : isError && !isFetching ? <div className="px-5 sm:px-6"><LoadError what="classes" onRetry={() => refetch()} /></div>
                        : <Loading />}
            </SheetContent>
        </Sheet>
    );
}

const Group = ({ title, aside, children }) => (
    <section className="border-b last:border-b-0">
        <h3 className="sticky top-0 z-10 flex items-baseline justify-between gap-3 bg-muted px-5 py-2 text-[13px] font-bold sm:px-6">
            {title}
            <span className="font-medium text-muted-foreground">{aside}</span>
        </h3>
        {children}
    </section>
);

const Nothing = () => <p className="px-6 py-14 text-center text-muted-foreground">These are all done now.</p>;

/** The registrar can't give a class its teacher, so this names the section and its department. */
export function ClassesWithoutTeacher({ trigger }) {
    return (
        <ClassesPanel
            trigger={trigger}
            title="Classes without a teacher"
            description="The dean of the section gives a class its teacher. For GenEd subjects, the GenEd coordinator can too."
            address="dashboard.classes-without-teacher"
        >
            {(classes) => (classes.length === 0 ? <Nothing /> : [...new Set(classes.map(sectionName))].map((section) => {
                const its = classes.filter((item) => sectionName(item) === section);

                return (
                    <Group key={section} title={section} aside={its[0].department}>
                        <ul className="divide-y">
                            {its.map((item) => (
                                <li key={item.id} className="flex items-center justify-between gap-3 px-5 py-2.5 sm:px-6">
                                    <div className="min-w-0">
                                        <p className="font-semibold leading-snug">{item.title}</p>
                                        <p className="text-xs text-muted-foreground">{item.code}{item.type === "gened" && ", GenEd"}</p>
                                    </div>
                                    <span className="shrink-0 text-[13px] tabular-nums text-muted-foreground">{plural(item.students, "student")}</span>
                                </li>
                            ))}
                        </ul>
                    </Group>
                );
            }))}
        </ClassesPanel>
    );
}

const LEFT = {
    submitted: ["being checked", "bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300"],
    verified: ["ready to deploy", "bg-primary/10 text-primary dark:bg-primary/20"],
};

const NOT_SUBMITTED = ["not submitted", "bg-muted text-muted-foreground"];

/** What a class still needs: nothing is shown of a period that is deployed. */
function Left({ period, status }) {
    if (status === "deployed") return null;

    const [text, tone] = LEFT[status] ?? NOT_SUBMITTED;

    return <span className={cn("rounded-full px-2 py-0.5 text-[11px] font-medium", tone)}>{period} {text}</span>;
}

function UnfinishedClass({ item, semester }) {
    const about = (
        <div className="min-w-0 flex-1">
            <p className="font-semibold leading-snug">{item.title}</p>
            <p className="text-xs text-muted-foreground">{sectionName(item)}, {formatName(item, { format: "LFM" })}</p>
            <p className="mt-1.5 flex flex-wrap gap-1.5">
                <Left period="Midterm" status={item.midterm} />
                <Left period="Final" status={item.final} />
            </p>
        </div>
    );

    // An NSTP section has no page here: it goes out with "Deploy all".
    if (item.kind === "nstp") return <li className="px-5 py-2.5 sm:px-6">{about}</li>;

    return (
        <li>
            <Link
                href={route("verified.faculty.subjects", {
                    schoolYear: `${semester.start_year}-${semester.end_year}`,
                    semester: semester.semester_name,
                    facultyId: item.teacher_id,
                })}
                className="flex scroll-mt-9 items-center gap-3 px-5 py-2.5 hover:bg-muted/60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring sm:px-6"
            >
                {about}
                <ChevronRight aria-hidden="true" className="size-4 shrink-0 text-muted-foreground" />
            </Link>
        </li>
    );
}

/** By semester, with "Deploy all" for the ones that only wait for the registrar. */
export function UnfinishedClasses({ trigger, semesters }) {
    return (
        <ClassesPanel
            trigger={trigger}
            title="Not finished"
            description="Classes of past semesters with grades that were never submitted, checked or deployed. Open one to see its teacher's grades."
            address="dashboard.unfinished-classes"
        >
            {(classes, refetch) => (classes.length === 0 ? <Nothing /> : semesters.map((semester) => {
                const its = classes.filter((item) => item.school_year_id === semester.id);

                return its.length > 0 && (
                    <Group key={semester.id} title={semesterTitle(semester)} aside={plural(its.length, "class", "classes")}>
                        <div className="flex flex-wrap gap-2 border-b px-5 py-3 empty:hidden sm:px-6">
                            {["midterm", "final"].map((period) => (
                                <DeployAllButton
                                    key={period}
                                    schoolYear={semester}
                                    period={period}
                                    size="sm"
                                    label={`Deploy all ${period}s`}
                                    onDeployed={() => {
                                        refetch();
                                        refreshDashboard();
                                    }}
                                />
                            ))}
                        </div>
                        <ul className="divide-y">
                            {its.map((item) => <UnfinishedClass key={`${item.kind} ${item.id}`} item={item} semester={semester} />)}
                        </ul>
                    </Group>
                );
            }))}
        </ClassesPanel>
    );
}
