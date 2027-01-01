import { useState } from 'react';
import axios from 'axios';
import { usePage } from '@inertiajs/react';
import { useQuery } from '@tanstack/react-query';
import { CircleCheck, CircleX, Download, Hourglass, ListMinus, Search, TriangleAlert, Users } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import { Tabs, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { formatName } from '@/Lib/InfoUtils';
import { LISTS, RESULT, bySection, findStudents, loadText, standingColumns, standingRows, whenText } from '@/Lib/regularStudents';
import { saveExcel } from '@/Lib/saveExcel';
import { semesterName } from '@/Lib/semester';
import { studentsText } from '@/Lib/studentClashes';
import { cn } from '@/Lib/Utils';
import { LoadError } from './StatisticsPartials/LoadError';

const ALL = 'all';

// A department can have over a thousand regular students.
const STEP = 100;

const LOOK = {
    regular: { icon: CircleCheck, color: 'text-green-700 dark:text-green-400', tint: 'bg-green-100 dark:bg-green-950' },
    failed: { icon: CircleX, color: 'text-red-700 dark:text-red-400', tint: 'bg-red-100 dark:bg-red-950' },
    other: { icon: ListMinus, color: 'text-blue-700 dark:text-blue-400', tint: 'bg-blue-100 dark:bg-blue-950' },
};

const PILL = {
    failed: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300',
    dropped: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
};

const ROW = 'grid gap-x-6 gap-y-2 border-t px-4 py-3 sm:px-5 md:grid-cols-[minmax(0,18rem)_minmax(0,1fr)]';

// Regular students only have a name to show, so they go side by side.
const SIDE_BY_SIDE = 'grid sm:grid-cols-2 xl:grid-cols-3';

/** One of the three lists: how many are in it, and what it means. Picking it shows its students. */
function ListCard({ list, count, picked, onPick }) {
    const { icon: Icon, color, tint } = LOOK[list.id];

    return (
        <button
            type="button"
            aria-pressed={picked}
            onClick={onPick}
            className={cn(
                'flex items-center gap-3 rounded-xl border bg-card p-3 text-left shadow-sm transition-colors hover:bg-muted/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring sm:items-start sm:p-4',
                picked && 'border-primary ring-1 ring-primary',
            )}
        >
            <span className={cn('flex size-10 shrink-0 items-center justify-center rounded-lg', tint, color)}><Icon aria-hidden="true" className="size-5" /></span>
            <span className="min-w-0">
                <span className="flex flex-wrap items-baseline gap-x-2">
                    <span className="text-2xl font-bold leading-none tabular-nums">{count.toLocaleString()}</span>
                    <span className="font-semibold">{list.name}</span>
                </span>
                <span className="mt-1 block text-[13px] leading-snug text-muted-foreground">{list.about}</span>
            </span>
        </button>
    );
}

const Midterm = ({ subjects }) => subjects.length > 0 && (
    <p className="flex items-start gap-1.5 text-[13px] text-amber-700 dark:text-amber-400">
        <TriangleAlert aria-hidden="true" className="mt-0.5 size-3.5 shrink-0" />
        <span>Failing at midterm: {subjects.join(', ')}</span>
    </p>
);

/** Why a student is on this list. */
function Details({ list, student }) {
    return (
        <div className="space-y-1.5 text-sm md:pt-0.5">
            {list === 'failed' ? student.open.map((subject) => (
                <p key={subject.title} className="flex items-start gap-2">
                    <span className={cn('mt-px w-[4.25rem] shrink-0 rounded px-1.5 py-px text-center text-xs font-semibold', PILL[subject.status])}>{RESULT[subject.status]}</span>
                    <span className="min-w-0">{subject.title} <span className="text-[13px] text-muted-foreground">· {whenText(subject)}</span></span>
                </p>
            )) : <p className="font-medium">{loadText(student)}</p>}
            {list === 'other' && student.missing.length > 0 && (
                <p className="text-[13px] text-muted-foreground"><span className="font-medium text-foreground">Does not take:</span> {student.missing.join(', ')}</p>
            )}
            {list === 'other' && student.outside.length > 0 && (
                <p className="text-[13px] text-muted-foreground"><span className="font-medium text-foreground">With other sections:</span> {student.outside.join(', ')}</p>
            )}
            <Midterm subjects={student.failing_midterm} />
        </div>
    );
}

const Student = ({ list, student }) => (
    <li className={list === 'regular' ? 'min-w-0 border-t px-4 py-3 sm:px-5' : ROW}>
        <div className="flex min-w-0 items-start gap-3">
            <span aria-hidden="true" className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-bold uppercase text-primary">
                {student.first_name?.trim().charAt(0)}{student.last_name?.trim().charAt(0)}
            </span>
            <div className="min-w-0">
                {/* In a new tab, so this list stays for the next student. */}
                <a
                    href={student.subjects_url}
                    target="_blank"
                    rel="noopener"
                    title="Open their subjects in a new tab"
                    className="break-words rounded-sm font-semibold leading-snug underline-offset-4 hover:text-primary hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    {formatName(student, { format: 'LFM' })}
                </a>
                <p className="text-[13px] tabular-nums text-muted-foreground">{student.user_id_no}</p>
                {list === 'regular' && <Midterm subjects={student.failing_midterm} />}
            </div>
        </div>
        {list !== 'regular' && <Details list={list} student={student} />}
    </li>
);

/** The students of one list by section. The key of it brings it back to its start. */
function StudentList({ list, students }) {
    const [limit, setLimit] = useState(STEP);
    const totals = new Map(bySection(students).map(([section, all]) => [section, all.length]));

    return (
        <div className="overflow-clip rounded-xl border bg-card shadow-sm">
            {bySection(students.slice(0, limit)).map(([section, mine]) => (
                <section key={section} className="border-b last:border-b-0">
                    <h3 className="flex items-baseline justify-between gap-3 bg-muted px-4 py-2 font-bold sm:px-5">
                        {section}
                        <span className="text-[13px] font-medium text-muted-foreground">{studentsText(totals.get(section))}{list === 'regular' && `, ${loadText(mine[0]).toLowerCase()}`}</span>
                    </h3>
                    <ul className={cn(list === 'regular' && SIDE_BY_SIDE)}>{mine.map((student) => <Student key={student.id} list={list} student={student} />)}</ul>
                </section>
            ))}
            {students.length > limit && (
                <div className="p-4 text-center">
                    <Button type="button" variant="outline" className="h-11 sm:h-9" onClick={() => setLimit(limit + STEP)}>
                        Show {Math.min(STEP, students.length - limit)} more
                    </Button>
                </div>
            )}
        </div>
    );
}

const Loading = () => (
    <div aria-label="Loading the students" className="space-y-4">
        <div className="space-y-2"><Skeleton className="h-6 w-64" /><Skeleton className="h-4 w-52" /></div>
        <div className="grid gap-3 sm:grid-cols-3">{LISTS.map(({ id }) => <Skeleton key={id} className="h-[86px] rounded-xl" />)}</div>
        <Skeleton className="h-9 w-full sm:w-96" />
        <div className="overflow-hidden rounded-xl border bg-card shadow-sm">
            <div className="h-10 bg-muted" />
            <div className={SIDE_BY_SIDE}>
                {Array.from({ length: 12 }, (_, index) => (
                    <div key={index} className="border-t px-4 py-3 sm:px-5">
                        <div className="flex items-center gap-3">
                            <Skeleton className="size-9 shrink-0 rounded-full" />
                            <div className="space-y-2"><Skeleton className="h-4 w-36" /><Skeleton className="h-3 w-24" /></div>
                        </div>
                    </div>
                ))}
            </div>
        </div>
    </div>
);

const Nobody = ({ viewOnly }) => (
    <div className="flex flex-col items-center rounded-xl border border-dashed px-6 py-16 text-center">
        <Users aria-hidden="true" className="size-10 text-muted-foreground/50" />
        <p className="mt-3 text-sm font-medium">No one is enrolled this semester{!viewOnly && ' yet'}.</p>
        {!viewOnly && <p className="mt-1 max-w-sm text-sm text-muted-foreground">To see who can take a whole section next, pick the semester before this one in the menu.</p>}
    </div>
);

/** Who can take a whole section, and who needs a closer look, for program heads and evaluators. */
export default function RegularStudents({ schoolYear, viewOnly = false }) {
    const { semester } = usePage().props.auth;
    const [list, setList] = useState('regular');
    const [program, setProgram] = useState(ALL);
    const [section, setSection] = useState(ALL);
    const [search, setSearch] = useState('');

    const { data, isError, isFetching, refetch } = useQuery({
        queryKey: ['enrollment.regular-students', schoolYear.id],
        queryFn: async () => (await axios.get(route('enrollment.regular-students.students', schoolYear.id))).data,
    });

    if (!data) {
        return isError && !isFetching ? <LoadError what="students" onRetry={() => refetch()} /> : <Loading />;
    }

    const { students, waiting } = data;
    const programs = [...new Set(students.map((student) => student.program))];
    const ofProgram = students.filter((student) => program === ALL || student.program === program);
    const sections = bySection(ofProgram).map(([name]) => name);
    const chosen = ofProgram.filter((student) => section === ALL || student.section === section);
    const shown = findStudents(chosen.filter((student) => student.list === list), search);
    const current = LISTS.find(({ id }) => id === list);

    const download = () => saveExcel(
        `${current.name}${list === 'other' ? '' : ' students'}${section !== ALL ? ` ${section}` : program !== ALL ? ` ${program}` : ''} ${semesterName(semester)}`,
        'Students',
        standingColumns[list],
        standingRows(list, shown),
    );

    return (
        <div className="space-y-4">
            <div>
                <h2 className="text-xl font-bold tracking-tight">Who is regular, and who is not</h2>
                <p className="text-sm text-muted-foreground">{semesterName(semester)}{students.length > 0 && ` · ${studentsText(students.length.toLocaleString())}`}</p>
            </div>

            {students.length === 0 ? <Nobody viewOnly={viewOnly} /> : (
                <>
                    {waiting > 0 && (
                        <p className="flex items-start gap-2 rounded-lg border bg-muted/50 px-3 py-2.5 text-sm">
                            <Hourglass aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                            <span>
                                <b className="font-semibold">These lists can still change.</b> {waiting.toLocaleString()} {waiting === 1 ? 'student has' : 'students have'} a subject without a final grade.
                                Until it is in, that subject only counts if it was dropped at midterm.
                            </span>
                        </p>
                    )}

                    <div className="grid gap-3 sm:grid-cols-3">
                        {LISTS.map((item) => (
                            <ListCard key={item.id} list={item} count={chosen.filter((student) => student.list === item.id).length} picked={item.id === list} onPick={() => setList(item.id)} />
                        ))}
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {programs.length > 1 && (
                            <Tabs value={program} onValueChange={(value) => { setProgram(value); setSection(ALL); }}>
                                <TabsList className="h-auto flex-wrap justify-start">
                                    <TabsTrigger value={ALL}>All</TabsTrigger>
                                    {programs.map((name) => <TabsTrigger key={name} value={name}>{name}</TabsTrigger>)}
                                </TabsList>
                            </Tabs>
                        )}
                        <Select value={section} onValueChange={setSection}>
                            <SelectTrigger aria-label="Section" className="h-11 w-full sm:h-9 sm:w-44"><SelectValue /></SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>All sections</SelectItem>
                                {sections.map((name) => <SelectItem key={name} value={name}>{name}</SelectItem>)}
                            </SelectContent>
                        </Select>
                        <div className="flex w-full gap-2 sm:ml-auto sm:w-auto">
                            <div className="relative min-w-0 flex-1 sm:w-72">
                                <Search aria-hidden="true" className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    type="search"
                                    value={search}
                                    onChange={(event) => setSearch(event.target.value)}
                                    placeholder="Search a student or a subject"
                                    aria-label="Search a student or a subject"
                                    className="h-11 pl-9 sm:h-9"
                                />
                            </div>
                            <Button type="button" variant="outline" className="h-11 sm:h-9" disabled={shown.length === 0} onClick={download}>
                                <Download aria-hidden="true" /><span className="sr-only sm:not-sr-only">Download Excel</span>
                            </Button>
                        </div>
                    </div>

                    {shown.length > 0 ? <StudentList key={`${list} ${program} ${section} ${search}`} list={list} students={shown} /> : (
                        <p className="rounded-xl border border-dashed px-6 py-14 text-center text-sm text-muted-foreground">
                            {search.trim() ? `No one on this list matches “${search.trim()}”.` : 'No one is on this list.'}
                        </p>
                    )}
                </>
            )}
        </div>
    );
}

RegularStudents.layout = (page) => <AuthenticatedLayout title="Regular Students">{page}</AuthenticatedLayout>;
