import { useMemo, useState } from 'react';
import axios from 'axios';
import { usePage } from '@inertiajs/react';
import { useQuery } from '@tanstack/react-query';
import { CalendarCheck2, Download, ExternalLink, Search, TriangleAlert } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Skeleton } from '@/Components/ui/skeleton';
import { Tabs, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { formatName } from '@/Lib/InfoUtils';
import { findStudents, overlapColumns, overlapRows, placeOnLine, readOverlaps } from '@/Lib/overlappingClasses';
import { saveExcel } from '@/Lib/saveExcel';
import { meetsText } from '@/Lib/scheduleForm';
import { semesterName } from '@/Lib/semester';
import { studentsText } from '@/Lib/studentClashes';
import { LoadError } from './StatisticsPartials/LoadError';

const ALL = 'all';

const ROW = 'grid items-start gap-x-6 gap-y-3 px-4 py-4 sm:px-5 lg:grid-cols-[minmax(0,15rem)_minmax(0,1fr)_auto]';

/** Two classes over each other on a line of time, with the part where both meet in amber. */
function Pair({ classes, both }) {
    const shared = placeOnLine(both, classes);
    const [when, otherTime] = classes.map(meetsText);

    return (
        <div className="space-y-1.5">
            {classes.map((item) => (
                <div key={item.id} className="grid items-center gap-x-4 gap-y-1 sm:grid-cols-[minmax(0,1fr)_9rem] xl:grid-cols-[minmax(0,1fr)_14rem]">
                    <p className="min-w-0 leading-snug">
                        <span className="font-medium">{item.what}</span>
                        <span className="block text-[13px] text-muted-foreground">
                            {meetsText(item)}{item.nstp && '. Only the NSTP director can change this one.'}
                        </span>
                    </p>
                    <div aria-hidden="true" className="relative h-2.5 overflow-hidden rounded-full bg-muted">
                        <div className="absolute inset-y-0 rounded-full bg-slate-400 dark:bg-slate-500" style={placeOnLine(item, classes)} />
                        <div className="absolute inset-y-0 bg-amber-500" style={shared} />
                    </div>
                </div>
            ))}
            <p className="flex items-start gap-1.5 text-[13px] font-medium text-amber-700 dark:text-amber-400">
                <TriangleAlert aria-hidden="true" className="mt-0.5 size-3.5 shrink-0" />
                {when === otherTime ? 'Exactly the same time' : `Both on ${meetsText(both)}`}
            </p>
        </div>
    );
}

function Student({ student, viewOnly }) {
    const name = formatName(student, { format: 'LFM' });

    return (
        <li className={ROW}>
            <div className="flex min-w-0 items-center gap-3">
                <span aria-hidden="true" className="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-bold uppercase text-primary">
                    {student.first_name?.trim().charAt(0)}{student.last_name?.trim().charAt(0)}
                </span>
                <div className="min-w-0">
                    <p className="break-words font-semibold leading-snug">{name}</p>
                    <p className="text-[13px] tabular-nums text-muted-foreground">{student.section} · {student.user_id_no}</p>
                </div>
            </div>
            <div className="space-y-4 text-sm">
                {student.pairs.map((pair) => <Pair key={pair.classes.map(({ id }) => id).join()} {...pair} />)}
            </div>
            {/* In a new tab, so this list stays for the next student. */}
            <Button asChild variant="outline" className="h-11 sm:h-9 lg:justify-self-end">
                <a href={student.subjects_url} target="_blank" rel="noopener" aria-label={`${viewOnly ? 'See' : 'Change'} the subjects of ${name}, in a new tab`}>
                    {viewOnly ? 'See subjects' : 'Change subjects'}<ExternalLink aria-hidden="true" />
                </a>
            </Button>
        </li>
    );
}

function Program({ name, students, viewOnly }) {
    return (
        <section className="overflow-hidden rounded-xl border bg-card shadow-sm">
            <h3 className="flex items-baseline justify-between border-b bg-muted/60 px-4 py-2.5 font-bold sm:px-5">
                {name}
                <span className="text-[13px] font-medium text-muted-foreground">{studentsText(students.length)}</span>
            </h3>
            <ul className="divide-y">{students.map((student) => <Student key={student.id} student={student} viewOnly={viewOnly} />)}</ul>
        </section>
    );
}

const Loading = () => (
    <div aria-label="Loading the students" className="space-y-4">
        <div className="flex flex-wrap justify-between gap-3">
            <div className="space-y-2"><Skeleton className="h-6 w-64" /><Skeleton className="h-4 w-52" /></div>
            <Skeleton className="h-9 w-full sm:w-80" />
        </div>
        <div className="overflow-hidden rounded-xl border bg-card shadow-sm">
            <div className="h-11 border-b bg-muted/60" />
            <div className="divide-y">
                {Array.from({ length: 4 }, (_, index) => (
                    <div key={index} className={ROW}>
                        <div className="flex items-center gap-3">
                            <Skeleton className="size-10 shrink-0 rounded-full" />
                            <div className="space-y-2"><Skeleton className="h-4 w-36" /><Skeleton className="h-3 w-28" /></div>
                        </div>
                        <div className="space-y-3"><Skeleton className="h-8 w-full" /><Skeleton className="h-8 w-full" /><Skeleton className="h-3.5 w-52" /></div>
                        <Skeleton className="h-9 w-36" />
                    </div>
                ))}
            </div>
        </div>
    </div>
);

const Nothing = ({ checked, viewOnly }) => (
    <div className="flex flex-col items-center rounded-xl border border-dashed px-6 py-16 text-center">
        <CalendarCheck2 aria-hidden="true" className={checked ? 'size-10 text-green-600 dark:text-green-500' : 'size-10 text-muted-foreground/50'} />
        <p className="mt-3 text-sm font-medium">{checked ? 'No one has two classes at the same time.' : `No one has classes this semester${viewOnly ? '' : ' yet'}.`}</p>
        <p className="mt-1 max-w-sm text-sm text-muted-foreground">
            {checked
                ? `The classes of ${studentsText(checked.toLocaleString())} were checked.`
                : !viewOnly && 'Once students are enrolled, those with two classes at the same time are listed here.'}
        </p>
    </div>
);

/** The students with two classes at the same time, for those who can change their subjects. */
export default function OverlappingClasses({ schoolYear, viewOnly = false }) {
    const { semester } = usePage().props.auth;
    const [program, setProgram] = useState(ALL);
    const [search, setSearch] = useState('');

    // Asked again on coming back from a student's subjects, which open in another tab.
    const { data, isError, isFetching, refetch } = useQuery({
        queryKey: ['enrollment.overlapping-classes', schoolYear.id],
        queryFn: async () => (await axios.get(route('enrollment.overlapping-classes.students', schoolYear.id))).data,
        staleTime: 0,
    });
    const students = useMemo(() => readOverlaps(data?.students ?? []), [data]);

    if (!data) {
        return isError && !isFetching ? <LoadError what="students" onRetry={() => refetch()} /> : <Loading />;
    }

    const programs = [...new Set(students.map((student) => student.program))];
    // The last one of a program may just have been fixed.
    const picked = programs.includes(program) ? program : ALL;
    const shown = findStudents(students.filter((student) => picked === ALL || student.program === picked), search);

    const download = () => saveExcel(
        `Students with two classes at once${picked === ALL ? '' : ` ${picked}`} ${semesterName(semester)}`,
        'Students',
        overlapColumns,
        overlapRows(shown),
    );

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
                <div>
                    <h2 className="text-xl font-bold tracking-tight">Students with two classes at once</h2>
                    <p className="text-sm text-muted-foreground">
                        {semesterName(semester)}{students.length > 0 && ` · ${students.length.toLocaleString()} of ${studentsText(data.checked.toLocaleString())}`}
                    </p>
                </div>
                {students.length > 0 && (
                    <div className="flex w-full gap-2 sm:w-auto">
                        <div className="relative min-w-0 flex-1 sm:w-72">
                            <Search aria-hidden="true" className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                type="search"
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                placeholder="Search a student or a class"
                                aria-label="Search a student or a class"
                                className="h-11 pl-9 sm:h-9"
                            />
                        </div>
                        <Button type="button" variant="outline" className="h-11 sm:h-9" disabled={shown.length === 0} onClick={download}>
                            <Download aria-hidden="true" /><span className="sr-only sm:not-sr-only">Download Excel</span>
                        </Button>
                    </div>
                )}
            </div>

            {programs.length > 1 && (
                <Tabs value={picked} onValueChange={setProgram}>
                    <TabsList className="h-auto flex-wrap justify-start">
                        <TabsTrigger value={ALL}>All</TabsTrigger>
                        {programs.map((name) => <TabsTrigger key={name} value={name}>{name}</TabsTrigger>)}
                    </TabsList>
                </Tabs>
            )}

            {students.length === 0 ? <Nothing checked={data.checked} viewOnly={viewOnly} />
                : shown.length === 0 ? <p className="rounded-xl border border-dashed px-6 py-14 text-center text-sm text-muted-foreground">No one here matches “{search.trim()}”.</p>
                    : programs.map((name) => {
                        const mine = shown.filter((student) => student.program === name);

                        return mine.length > 0 && <Program key={name} name={name} students={mine} viewOnly={viewOnly} />;
                    })}
        </div>
    );
}

OverlappingClasses.layout = (page) => <AuthenticatedLayout title="Overlapping Classes">{page}</AuthenticatedLayout>;
