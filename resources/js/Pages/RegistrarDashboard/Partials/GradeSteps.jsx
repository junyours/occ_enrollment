import { useState } from "react";
import { Link } from "@inertiajs/react";
import { ArrowRight } from "lucide-react";
import { cn } from "@/Lib/Utils";
import { semesterTitle } from "@/Lib/semester";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/Components/ui/tabs";
import { useSchoolYearStore } from "@/Components/useSchoolYearStore";
import { plural } from "@/Pages/InstructorDashboard/dashboardUtils";
import { Panel } from "./Panel";

const STEPS = [
    { key: "not_submitted", name: "Not submitted", who: "with the teacher", color: "bg-slate-300 dark:bg-slate-600" },
    { key: "submitted", name: "Submitted", who: "with the dean", color: "bg-current text-primary opacity-40" },
    { key: "ready", name: "Ready to deploy", who: "with you", color: "bg-current text-primary" },
    { key: "deployed", name: "Deployed", who: "finished", color: "bg-emerald-500" },
];

/** The table has the numbers, so this is only for the eye. */
const Bar = ({ counts }) => (
    <div aria-hidden="true" className="flex h-3 gap-0.5 overflow-hidden rounded">
        {STEPS.map(({ key, color }) => counts[key] > 0 && (
            <span key={key} className={cn("min-w-1 basis-0", color)} style={{ flexGrow: counts[key] }} />
        ))}
    </div>
);

/** How far the grades of each department are: with the teacher, the dean, the registrar, or out. */
export function GradeSteps({ grades, semester }) {
    // Until one is picked, it shows the period that the server says people are working on.
    const [picked, setPicked] = useState(null);
    const openOn = useSchoolYearStore((store) => store.openOn);
    const { departments } = grades;
    const period = picked ?? grades.period;
    const ready = departments.reduce((sum, department) => sum + department[period].ready, 0);
    const byThemselves = period === "midterm" && ready > 0 && grades.dated === ready;

    return (
        <Tabs value={period} onValueChange={setPicked}>
            <Panel
                flush
                title={(
                    <>
                        Where the grades are
                        {/* A new semester starts without grades, and the one before it is still being finished. */}
                        {grades.semester.id !== semester.id && <span className="block text-[13px] font-normal text-muted-foreground">{semesterTitle(grades.semester)}</span>}
                    </>
                )}
                aside={(
                    <TabsList className="ml-auto">
                        <TabsTrigger value="midterm">Midterm</TabsTrigger>
                        <TabsTrigger value="final">Final</TabsTrigger>
                    </TabsList>
                )}
            >
                {/* The bars stand beside the numbers if the card (not the window) has room for it, or else under them. */}
                <TabsContent value={period} className="mt-0 [container-type:inline-size]">
                    {departments.length === 0 ? (
                        <p className="px-5 py-10 text-center text-muted-foreground">No class has a teacher yet.</p>
                    ) : (
                        <table className="w-full tabular-nums">
                            <thead>
                                <tr className="border-b bg-muted/40 text-right align-top text-[11px] leading-tight sm:text-[12.5px] sm:leading-snug">
                                    <th className="pl-4 sm:pl-5"><span className="sr-only">Department</span></th>
                                    <th className="hidden w-[34%] [@container(min-width:44rem)]:table-cell"><span className="sr-only">Share of its classes</span></th>
                                    {STEPS.map(({ key, name, who, color }) => (
                                        <th key={key} scope="col" className="px-1.5 py-2.5 font-medium last:pr-4 sm:px-2.5 sm:last:pr-5">
                                            <span className="flex flex-col items-end gap-1.5 [@container(min-width:44rem)]:flex-row [@container(min-width:44rem)]:items-center [@container(min-width:44rem)]:justify-end">
                                                <span aria-hidden="true" className={cn("size-2.5 shrink-0 rounded-[3px]", color)} />
                                                {name}
                                            </span>
                                            <span className="block font-normal text-muted-foreground">
                                                {key === "ready" && byThemselves ? "by themselves" : who}
                                            </span>
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            {departments.map((department) => (
                                <tbody key={department.id ?? department.name ?? "none"} className="border-b last:border-b-0">
                                    <tr>
                                        <th scope="row" className="whitespace-nowrap py-2.5 pl-4 text-left font-normal sm:pl-5 sm:pr-2.5">
                                            <span className="font-semibold">{department.name ?? "No department"}</span>
                                            <span className="block text-xs text-muted-foreground">
                                                {department.name === "NSTP" ? plural(department.classes, "section") : plural(department.classes, "class", "classes")}
                                            </span>
                                        </th>
                                        <td className="hidden px-2.5 [@container(min-width:44rem)]:table-cell"><Bar counts={department[period]} /></td>
                                        {STEPS.map(({ key }) => (
                                            <td
                                                key={key}
                                                className={cn(
                                                    "px-1.5 text-right font-medium last:pr-4 sm:px-2.5 sm:last:pr-5",
                                                    key === "ready" && "font-bold",
                                                    department[period][key] === 0 && "font-medium text-muted-foreground/60",
                                                )}
                                            >
                                                {department[period][key] || <><span aria-hidden="true">–</span><span className="sr-only">0</span></>}
                                            </td>
                                        ))}
                                    </tr>
                                    <tr className="[@container(min-width:44rem)]:hidden"><td colSpan={5} className="px-4 pb-3 sm:px-5"><Bar counts={department[period]} /></td></tr>
                                </tbody>
                            ))}
                        </table>
                    )}
                </TabsContent>
                {departments.length > 0 && (
                    <div className="border-t px-5 py-3">
                        <Link
                            href={route("verified-grades", { period })}
                            onClick={() => openOn(grades.semester)}
                            className="inline-flex items-center gap-1.5 rounded-sm text-[13px] font-semibold text-primary hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        >
                            See each teacher
                            <ArrowRight aria-hidden="true" className="size-[15px]" />
                        </Link>
                    </div>
                )}
            </Panel>
        </Tabs>
    );
}
