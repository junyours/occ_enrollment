import { cn } from "@/Lib/Utils";
import { YEARS, byDepartment, countLastYear, countPlaces } from "./counts";
import { ALMOST_FULL, Key, PlacesMeter, TAKEN } from "./PlacesMeter";
import { Change } from "./Change";
import { StatCard } from "./StatCard";

/** The students of one year level, over how full its sections are. */
function YearLevel({ places }) {
    if (places.sections === 0) return <span className="text-muted-foreground">–</span>;

    return (
        <>
            <span className="mb-1 block">{places.students.toLocaleString()}</span>
            <PlacesMeter {...places} className="max-w-[72px]" />
        </>
    );
}

const lineUp = (programs) => programs.map((program) => ({
    ...program,
    all: countPlaces(program.sections),
    years: YEARS.map((year) => ({ ...year, places: countPlaces(program.sections.filter((section) => section.year === year.id)) })),
}));

/** Every program side by side, grouped by department. Picking one opens its sections. */
export function ProgramsTable({ programs, statistics, onPick }) {
    const rows = lineUp(programs);
    const all = lineUp([{ sections: programs.flatMap((program) => program.sections) }])[0];
    const departments = byDepartment(rows);
    const hasLastYear = statistics.last_year_first_day !== null;
    const lastYear = (list) => countLastYear(list, statistics);

    const change = (total, before) => (total || before ? <Change now={total} before={before} /> : <span className="text-muted-foreground">–</span>);
    const pick = (program) => (
        <button
            type="button"
            onClick={() => onPick(program.id)}
            title={`See the sections of ${program.abbreviation}`}
            className="whitespace-nowrap rounded-sm font-semibold underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
        >
            {program.abbreviation}
        </button>
    );

    return (
        <StatCard title="Programs" keys={<><Key className={TAKEN}>Places taken</Key><Key className={ALMOST_FULL}>Almost full</Key></>}>
            <table className={cn("hidden w-full text-sm tabular-nums lg:table [&_td]:px-2 [&_td]:py-[7px] [&_th]:px-2 [&_th]:py-[7px]", departments.length === 1 && "[&_th:first-child]:pl-0")}>
                <thead className="border-b text-left text-[13px] text-muted-foreground [&_th]:pt-0 [&_th]:font-medium">
                    <tr>
                        {departments.length > 1 && <th className="!pl-0"><span className="sr-only">Department</span></th>}
                        <th>Program</th>
                        {YEARS.map((year) => <th key={year.id}>{year.name}</th>)}
                        <th className="text-right">Enrolled</th>
                        {hasLastYear && <th className="text-right">vs last year</th>}
                        <th className="!pr-0 text-right">Places left</th>
                    </tr>
                </thead>
                {departments.map(([department, list]) => (
                    <tbody key={department} className="border-b">
                        {list.map((program, index) => (
                            <tr key={program.id}>
                                {departments.length > 1 && index === 0 && (
                                    <th rowSpan={list.length} scope="rowgroup" className="whitespace-nowrap !pl-0 text-left align-top font-bold">
                                        {department}
                                        <span className="block text-xs font-normal text-muted-foreground">
                                            {countPlaces(list.flatMap((row) => row.sections)).students.toLocaleString()} students
                                        </span>
                                    </th>
                                )}
                                <th scope="row" className="text-left">{pick(program)}</th>
                                {program.years.map((year) => <td key={year.id}><YearLevel places={year.places} /></td>)}
                                <td className="text-right font-bold">{program.all.students.toLocaleString()}</td>
                                {hasLastYear && <td className="text-right">{change(program.all.students, lastYear([program]))}</td>}
                                <td className={`!pr-0 text-right ${program.all.almostFull ? "font-bold" : ""}`}>{program.all.left.toLocaleString()}</td>
                            </tr>
                        ))}
                    </tbody>
                ))}
                <tfoot className="font-semibold">
                    <tr>
                        {departments.length > 1 && <td />}
                        <th scope="row" className="whitespace-nowrap text-left">All programs</th>
                        {all.years.map((year) => <td key={year.id}>{year.places.students.toLocaleString()}</td>)}
                        <td className="text-right">{all.all.students.toLocaleString()}</td>
                        {hasLastYear && <td className="text-right">{change(all.all.students, lastYear(programs))}</td>}
                        <td className="!pr-0 text-right">{all.all.left.toLocaleString()}</td>
                    </tr>
                </tfoot>
            </table>

            {/* On a phone or tablet: one block for each program. */}
            <ul className="divide-y text-sm tabular-nums lg:hidden">
                {rows.map((program) => (
                    <li key={program.id} className="space-y-2 py-3 first:pt-0 last:pb-0">
                        <div className="flex items-baseline justify-between gap-3">
                            {pick(program)}
                            <span className="flex items-baseline gap-3">
                                {hasLastYear && <span className="text-xs">{change(program.all.students, lastYear([program]))}</span>}
                                <span className="font-bold">{program.all.students.toLocaleString()}</span>
                            </span>
                        </div>
                        <div className="grid grid-cols-4 gap-3">
                            {program.years.map((year) => (
                                <div key={year.id}>
                                    <span className="block text-[11px] text-muted-foreground">{year.name}</span>
                                    <YearLevel places={year.places} />
                                </div>
                            ))}
                        </div>
                        <p className="text-xs text-muted-foreground">
                            {program.all.left.toLocaleString()} {program.all.left === 1 ? "place" : "places"} left
                        </p>
                    </li>
                ))}
            </ul>
        </StatCard>
    );
}
