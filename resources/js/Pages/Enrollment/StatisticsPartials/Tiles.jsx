import { useEffect, useRef, useState } from "react";
import { CalendarDays, Info, LayoutGrid, UserCheck, Users } from "lucide-react";
import { Card } from "@/Components/ui/card";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/Components/ui/tooltip";
import { busiestDay, countLastYear, countPlaces, countReturning, enrolledOn, lastYearGoesOn, showDate } from "./counts";
import { Change } from "./Change";
import { NotBack } from "./NotBack";

/** Rolls to the new number when another program is picked. */
function useRollingNumber(target) {
    const [shown, setShown] = useState(target);
    const last = useRef(target);

    useEffect(() => {
        const from = last.current;
        const start = performance.now();
        let frame;

        const step = (now) => {
            const done = Math.min((now - start) / 450, 1);
            last.current = Math.round(from + (target - from) * done);
            setShown(last.current);
            if (done < 1) frame = requestAnimationFrame(step);
        };

        if (from !== target) frame = requestAnimationFrame(step);

        return () => cancelAnimationFrame(frame);
    }, [target]);

    return shown;
}

function Tile({ icon: Icon, label, hint, value, unit, children }) {
    return (
        <Card className="relative rounded-xl px-4 py-3.5 sm:px-5 sm:py-4">
            <span aria-hidden="true" className="absolute right-4 top-4 hidden size-10 items-center justify-center rounded-xl bg-primary/10 text-primary sm:flex">
                <Icon className="size-5" />
            </span>
            <div className="flex items-center gap-1 text-sm font-medium text-muted-foreground sm:pr-11">
                {label}
                {hint && (
                    <TooltipProvider delayDuration={150}>
                        <Tooltip>
                            <TooltipTrigger type="button" aria-label={hint} className="rounded-full p-0.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                                <Info className="size-3.5" aria-hidden="true" />
                            </TooltipTrigger>
                            <TooltipContent className="max-w-60">{hint}</TooltipContent>
                        </Tooltip>
                    </TooltipProvider>
                )}
            </div>
            <div className="my-0.5 text-2xl font-bold leading-tight tracking-tight sm:text-[2rem]">
                {value}
                {unit && <span className="text-base font-medium tracking-normal text-muted-foreground"> {unit}</span>}
            </div>
            <p className="text-[13px] leading-snug text-muted-foreground">{children}</p>
        </Card>
    );
}

function Enrolled({ total, programs, statistics }) {
    const shown = useRollingNumber(total);
    const lastYear = countLastYear(programs, statistics);
    const when = lastYear !== null && lastYearGoesOn(programs, statistics) ? "last year by now" : "last year";

    return (
        <Tile icon={Users} label="Enrolled" value={shown.toLocaleString()}>
            {lastYear === null ? "students this semester"
                : lastYear === 0 ? `None ${when}`
                    : lastYear === total ? `The same as ${when}`
                        : <><Change now={total} before={lastYear} /> {total > lastYear ? "more" : "fewer"} than {when} ({lastYear.toLocaleString()})</>}
        </Tile>
    );
}

/** While enrollment is open, today's number matters more than the busiest day. */
function Days({ programs, statistics }) {
    const busiest = busiestDay(programs);

    if (statistics.closed) {
        return (
            <Tile icon={CalendarDays} label="Busiest day" value={busiest.students.toLocaleString()}>
                {showDate(busiest.date, { weekday: "long", month: "long", day: "numeric" })}
            </Tile>
        );
    }

    return (
        <Tile icon={CalendarDays} label="Enrolled today" value={enrolledOn(programs, statistics.today).toLocaleString()}>
            Busiest day: {busiest.students.toLocaleString()} on {showDate(busiest.date)}
        </Tile>
    );
}

function FullSections({ programs }) {
    const { sections, full, left, empty } = countPlaces(programs.flatMap((program) => program.sections));

    return (
        <Tile icon={LayoutGrid} label="Full sections" value={full.toLocaleString()} unit={`of ${sections.toLocaleString()}`}>
            {left.toLocaleString()} {left === 1 ? "place" : "places"} left
            {empty > 0 && `, ${empty.toLocaleString()} empty ${empty === 1 ? "section" : "sections"}`}
        </Tile>
    );
}

export function Tiles({ programs, statistics, total, schoolYearId }) {
    const returning = countReturning(programs);

    return (
        <div className={`grid grid-cols-2 gap-3 sm:gap-4 ${returning ? "lg:grid-cols-4" : "lg:grid-cols-3 [&>*:last-child]:col-span-2 lg:[&>*:last-child]:col-span-1"}`}>
            <Enrolled total={total} programs={programs} statistics={statistics} />
            <Days programs={programs} statistics={statistics} />
            <FullSections programs={programs} />
            {returning && (
                <Tile
                    icon={UserCheck}
                    label="Came back from last semester"
                    hint="Counts last semester's 1st to 3rd years who are enrolled again. The 4th years are left out because they graduate."
                    value={`${returning.share}%`}
                >
                    {returning.missing === 0 ? `All ${returning.expected.toLocaleString()} are enrolled` : (
                        <>
                            {returning.missing.toLocaleString()} of {returning.expected.toLocaleString()} {statistics.closed ? "did not enroll" : "have not enrolled yet"}.{" "}
                            <NotBack programs={programs} returning={returning} closed={statistics.closed} schoolYearId={schoolYearId} />
                        </>
                    )}
                </Tile>
            )}
        </div>
    );
}
