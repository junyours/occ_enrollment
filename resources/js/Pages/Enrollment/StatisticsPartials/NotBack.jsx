import { useState } from "react";
import axios from "axios";
import { useQuery } from "@tanstack/react-query";
import { Search } from "lucide-react";
import { Button } from "@/Components/ui/button";
import { Input } from "@/Components/ui/input";
import { Sheet, SheetContent, SheetDescription, SheetTitle, SheetTrigger } from "@/Components/ui/sheet";
import { Skeleton } from "@/Components/ui/skeleton";
import { Tabs, TabsList, TabsTrigger } from "@/Components/ui/tabs";
import { formatName } from "@/Lib/InfoUtils";
import { YEARS } from "./counts";
import { LoadError } from "./LoadError";

const ALL = "all";

// When a semester has just opened, nearly everyone is still on this list.
const STEP = 100;

const yearName = (id) => YEARS.find((year) => year.id === id)?.name;

/** Small letters without accents, so "pena" finds "Peña". */
const plain = (text) => text.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();

function Student({ student }) {
    const { first_name, last_name } = student;

    return (
        <li className="flex items-center gap-3 px-5 py-2 sm:px-6">
            <span aria-hidden="true" className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-bold uppercase text-primary">
                {first_name?.trim().charAt(0)}{last_name?.trim().charAt(0)}
            </span>
            <div className="min-w-0 flex-1">
                <p className="truncate font-semibold">{formatName(student, { format: "LFM" })}</p>
                <p className="text-xs tabular-nums text-muted-foreground">{student.user_id_no}</p>
            </div>
            <div className="shrink-0 text-right text-[13px]">
                <p>{yearName(student.year)}</p>
                <p className="text-xs text-muted-foreground">Section {student.section}</p>
            </div>
        </li>
    );
}

const Loading = () => (
    <div aria-label="Loading the students" className="overflow-hidden">
        <div className="space-y-2.5 px-5 pb-3.5 sm:px-6">
            <Skeleton className="h-9 w-full" />
            <Skeleton className="h-9 w-full" />
        </div>
        <div className="h-9 border-t bg-muted" />
        <div className="divide-y">
            {Array.from({ length: 12 }, (_, index) => (
                <div key={index} className="flex items-center gap-3 px-5 py-2 sm:px-6">
                    <Skeleton className="size-9 rounded-full" />
                    <div className="flex-1 space-y-1.5"><Skeleton className="h-4 w-40" /><Skeleton className="h-3 w-24" /></div>
                    <div className="space-y-1.5"><Skeleton className="ml-auto h-3.5 w-14" /><Skeleton className="h-3 w-16" /></div>
                </div>
            ))}
        </div>
    </div>
);

function Students({ programs, students }) {
    const [search, setSearch] = useState("");
    const [year, setYear] = useState(ALL);
    const [limit, setLimit] = useState(STEP);

    const words = plain(search).split(/\s+/).filter(Boolean);
    const found = students.filter((student) => {
        const text = plain(`${student.first_name} ${student.middle_name ?? ""} ${student.last_name} ${student.user_id_no}`);

        return (year === ALL || String(student.year) === year) && words.every((word) => text.includes(word));
    });
    const shown = found.slice(0, limit);
    const change = (set) => (value) => {
        set(value);
        setLimit(STEP);
    };

    return (
        <>
            <div className="space-y-2.5 px-5 pb-3.5 sm:px-6">
                <div className="relative">
                    <Search aria-hidden="true" className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        type="search"
                        value={search}
                        onChange={(event) => change(setSearch)(event.target.value)}
                        placeholder="Search a name or ID number"
                        aria-label="Search a name or ID number"
                        className="pl-9"
                    />
                </div>
                <Tabs value={year} onValueChange={change(setYear)}>
                    <TabsList className="flex w-full">
                        <TabsTrigger value={ALL} className="flex-1 px-1">All years</TabsTrigger>
                        {/* The 4th years graduate, so none of them are here. */}
                        {YEARS.slice(0, 3).map(({ id, name }) => <TabsTrigger key={id} value={String(id)} className="flex-1 px-1">{name}</TabsTrigger>)}
                    </TabsList>
                </Tabs>
            </div>

            {/* The key brings the list back to its top when something else is searched or picked. */}
            <div key={`${year} ${search}`} className="min-h-0 flex-1 overflow-y-auto border-t text-sm">
                {programs.map(({ id, abbreviation }) => {
                    const mine = shown.filter((student) => student.program === id);
                    const total = found.filter((student) => student.program === id).length;

                    return mine.length > 0 && (
                        <section key={id} className="border-b last:border-b-0">
                            <h3 className="sticky top-0 z-10 flex items-baseline justify-between bg-muted px-5 py-2 text-[13px] font-bold sm:px-6">
                                {abbreviation}
                                <span className="font-medium text-muted-foreground">{total.toLocaleString()} {total === 1 ? "student" : "students"}</span>
                            </h3>
                            <ul className="divide-y">{mine.map((student) => <Student key={student.id} student={student} />)}</ul>
                        </section>
                    );
                })}
                {found.length > limit && (
                    <div className="p-4 text-center">
                        <Button type="button" variant="outline" size="sm" onClick={() => setLimit(limit + STEP)}>
                            Show {Math.min(STEP, found.length - limit)} more
                        </Button>
                    </div>
                )}
                {found.length === 0 && (
                    <p className="px-6 py-14 text-center text-muted-foreground">
                        {words.length > 0 ? `No one matches “${search.trim()}”.` : `No one from ${yearName(Number(year))} is on this list.`}
                    </p>
                )}
            </div>
        </>
    );
}

/** "See who", which names the students of last semester who are not enrolled, in a side panel. */
export function NotBack({ programs, returning, closed, schoolYearId }) {
    const [open, setOpen] = useState(false);
    const { data, isError, isFetching, refetch } = useQuery({
        queryKey: ["enrollment.statistics.not-back", schoolYearId],
        queryFn: async () => (await axios.post(route("enrollment.statistics.not-back"), { schoolYearId })).data,
        enabled: open,
        // Someone on it may have enrolled since the panel was last open.
        staleTime: 0,
    });
    const students = data?.filter((student) => programs.some(({ id }) => id === student.program));

    return (
        <Sheet open={open} onOpenChange={setOpen}>
            <SheetTrigger className="whitespace-nowrap rounded-sm font-semibold text-primary underline underline-offset-4 hover:no-underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                See who
            </SheetTrigger>
            <SheetContent
                className="flex w-full flex-col gap-0 p-0 focus:outline-none sm:max-w-[470px]"
                // Starts on the panel itself, or its Close button would be ringed right away.
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    event.currentTarget.focus();
                }}
            >
                <div className="px-5 pb-4 pt-5 pr-12 sm:px-6">
                    <SheetTitle className="font-bold">{closed ? "Did not enroll" : "Not enrolled yet"}</SheetTitle>
                    <SheetDescription>
                        <b className="font-semibold text-foreground">{(students?.length ?? returning.missing).toLocaleString()}</b> of last semester's{" "}
                        {returning.expected.toLocaleString()} {programs.length === 1 && `${programs[0].abbreviation} `}students in 1st to 3rd year
                    </SheetDescription>
                </div>
                {students ? <Students programs={programs} students={students} />
                    : isError && !isFetching ? <div className="px-5 sm:px-6"><LoadError what="students" onRetry={() => refetch()} /></div>
                        : <Loading />}
            </SheetContent>
        </Sheet>
    );
}
