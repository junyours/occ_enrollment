import { useState } from 'react';
import axios from 'axios';
import { Link, usePage } from '@inertiajs/react';
import { useQuery } from '@tanstack/react-query';
import { ArrowRight, ChevronDown, CircleCheck, Download, Hourglass, Search } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Skeleton } from '@/Components/ui/skeleton';
import { Tabs, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { formatName } from '@/Lib/InfoUtils';
import { RESULT } from '@/Lib/regularStudents';
import { saveExcel } from '@/Lib/saveExcel';
import { semesterName } from '@/Lib/semester';
import { studentsText } from '@/Lib/studentClashes';
import { byGroup, classesText, findSubjects, placesText, retakeColumns, retakeRows, scheduleText, usualText } from '@/Lib/subjectsToRetake';
import { cn } from '@/Lib/Utils';
import { LoadError } from './StatisticsPartials/LoadError';

const ALL = 'all';

// GenEd subjects can have over twenty classes.
const CLASSES = 6;

const COLOR = {
    none: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300',
    few: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
    has: 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-300',
    later: 'bg-muted text-muted-foreground',
};

const RESULT_COLOR = { failed: 'text-red-700 dark:text-red-400', dropped: 'text-amber-700 dark:text-amber-400' };

const ROW = 'flex w-full items-center gap-4 px-4 py-3 text-left sm:px-5';

function Classes({ subject, viewOnly }) {
    const [all, setAll] = useState(false);
    const shown = all ? subject.classes : subject.classes.slice(0, CLASSES);

    return (
        <div>
            <h4 className="text-[13px] font-semibold text-muted-foreground">Classes this semester</h4>
            <ul className="mt-1.5 divide-y rounded-lg border bg-card">
                {shown.map((item) => (
                    <li key={item.id} className="flex items-baseline justify-between gap-3 px-3 py-2 text-sm">
                        <span className="min-w-0">
                            <span className="font-medium">{item.code}</span>
                            <span className="block text-[13px] text-muted-foreground">{scheduleText(item)}</span>
                        </span>
                        <span className={cn('shrink-0 text-[13px] tabular-nums', item.places === 0 && 'text-red-700 dark:text-red-400')}>{placesText(item.places)}</span>
                    </li>
                ))}
            </ul>
            {subject.classes.length > CLASSES && !all && (
                <Button type="button" variant="ghost" size="sm" className="mt-1" onClick={() => setAll(true)}>Show all {subject.classes.length} classes</Button>
            )}
            {!viewOnly && <p className="mt-2 text-[13px] text-muted-foreground">The students of each section still need their own places in these.</p>}
        </div>
    );
}

const Students = ({ subject }) => (
    <div>
        <h4 className="text-[13px] font-semibold text-muted-foreground">Who needs it</h4>
        <ul className={cn('mt-1.5 grid gap-x-6 gap-y-2.5', subject.classes.length > 0 ? 'xl:grid-cols-2' : 'sm:grid-cols-2 xl:grid-cols-3')}>
            {subject.students.map((student) => (
                <li key={student.id} className="min-w-0 text-sm">
                    {/* In a new tab, so this list stays for the next student. */}
                    <a
                        href={student.subjects_url}
                        target="_blank"
                        rel="noopener"
                        title="Open their subjects in a new tab"
                        className="break-words rounded-sm font-medium underline-offset-4 hover:text-primary hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    >
                        {formatName(student, { format: 'LFM' })}
                    </a>
                    <span className="block text-[13px] text-muted-foreground">{student.section} · <span className="tabular-nums">{student.user_id_no}</span></span>
                    <span className="block text-[13px] text-muted-foreground"><span className={RESULT_COLOR[student.status]}>{RESULT[student.status]}</span>, {student.term}</span>
                </li>
            ))}
        </ul>
    </div>
);

/** One subject: how many need it and whether it has a class. Opening it shows both. */
function Subject({ subject, viewOnly, onDownload }) {
    const [open, setOpen] = useState(false);
    const about = subject.classes.length > 0 ? classesText(subject) : usualText(subject.usual);

    return (
        <li className="border-t">
            <button type="button" aria-expanded={open} onClick={() => setOpen(!open)} className={cn(ROW, 'transition-colors hover:bg-muted/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring')}>
                <span className="w-16 shrink-0 text-center">
                    <span className="block text-xl font-bold leading-tight tabular-nums">{subject.students.length}</span>
                    <span className="block text-xs text-muted-foreground">{subject.students.length === 1 ? 'student' : 'students'}</span>
                </span>
                <span className="min-w-0 flex-1">
                    <span className="block font-semibold leading-snug">{subject.title}</span>
                    {about && <span className="block text-[13px] text-muted-foreground">{about}</span>}
                </span>
                <ChevronDown aria-hidden="true" className={cn('size-4 shrink-0 text-muted-foreground transition-transform', open && 'rotate-180')} />
            </button>
            {open && (
                <div className="space-y-4 border-t bg-muted/30 px-4 py-4 sm:px-5">
                    <div className={cn('grid gap-5', subject.classes.length > 0 && 'lg:grid-cols-[minmax(0,24rem)_minmax(0,1fr)]')}>
                        {subject.classes.length > 0 && <Classes subject={subject} viewOnly={viewOnly} />}
                        <Students subject={subject} />
                    </div>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="text-[13px] text-muted-foreground">
                            {subject.retaking > 0 && `${studentsText(subject.retaking)} more ${subject.retaking === 1 ? 'is' : 'are'} already taking it again, without a final grade yet.`}
                        </p>
                        <Button type="button" variant="outline" size="sm" onClick={() => onDownload([subject], subject.title)}>
                            <Download aria-hidden="true" />Excel of this subject
                        </Button>
                    </div>
                </div>
            )}
        </li>
    );
}

const Loading = () => (
    <div aria-label="Loading the subjects" className="space-y-4">
        <div className="space-y-2"><Skeleton className="h-6 w-72" /><Skeleton className="h-4 w-96 max-w-full" /></div>
        <Skeleton className="h-16 w-full rounded-lg" />
        <Skeleton className="h-9 w-full sm:w-[32rem]" />
        <div className="overflow-hidden rounded-xl border bg-card shadow-sm">
            <div className="h-10 bg-muted" />
            {Array.from({ length: 6 }, (_, index) => (
                <div key={index} className={cn(ROW, 'border-t')}>
                    <Skeleton className="h-10 w-16 shrink-0" />
                    <div className="flex-1 space-y-2"><Skeleton className="h-4 w-64 max-w-full" /><Skeleton className="h-3 w-40" /></div>
                </div>
            ))}
        </div>
    </div>
);

/** What can still change, in the order in which it matters to who makes the schedule. */
function Note({ sections, waiting, from, viewOnly }) {
    const lines = [
        !viewOnly && sections.all === 0 && 'Your programs have no sections this semester yet, so more subjects can still get a class.',
        !viewOnly && sections.without_classes > 0 && `${sections.without_classes} of your ${sections.all} sections have no classes yet, so more subjects can still get one.`,
        waiting > 0 && `${studentsText(waiting.toLocaleString())} still ${waiting === 1 ? 'waits' : 'wait'} for a final grade of ${semesterName(from)}, so more can be added.`,
    ].filter(Boolean);

    return lines.length > 0 && (
        <div className="flex items-start gap-2 rounded-lg border bg-muted/50 px-3 py-2.5 text-sm">
            <Hourglass aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
            <div className="space-y-0.5"><p className="font-semibold">This list can still change.</p>{lines.map((line) => <p key={line}>{line}</p>)}</div>
        </div>
    );
}

/** What students failed or dropped, and whether this semester has a class for them, for program heads and evaluators. */
export default function SubjectsToRetake({ schoolYear, viewOnly = false }) {
    const { semester, semesters } = usePage().props.auth;
    const [group, setGroup] = useState(ALL);
    const [search, setSearch] = useState('');
    // The pages start on the semester that is open, while the schedules being made are of the next one.
    const next = semesters[semesters.findIndex(({ id }) => id === semester.id) - 1];

    const { data, isError, isFetching, refetch } = useQuery({
        queryKey: ['enrollment.subjects-to-retake', schoolYear.id],
        queryFn: async () => (await axios.get(route('enrollment.subjects-to-retake.subjects', schoolYear.id))).data,
    });

    if (!data) {
        return isError && !isFetching ? <LoadError what="subjects" onRetry={() => refetch()} /> : <Loading />;
    }

    const { from, waiting, sections, subjects } = data;
    const groups = byGroup(subjects);
    const shown = byGroup(findSubjects(subjects, search)).filter(({ id }) => group === ALL || id === group);
    const students = new Set(subjects.flatMap((subject) => subject.students.map(({ id }) => id))).size;

    // Excel file names can't have these.
    const download = (chosen, name) => saveExcel(`${name.replace(/[\\/:*?"<>|]/g, ' ')} ${semesterName(semester)}`, 'Students', retakeColumns, retakeRows(chosen));

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="text-xl font-bold tracking-tight">What students need to take again</h2>
                    <p className="text-sm text-muted-foreground">
                        {from ? `Failed or dropped by your students of ${semesterName(from)}, with the classes of ${semesterName(semester)}` : semesterName(semester)}
                    </p>
                </div>
                {next && next.status !== 'closed' && (
                    <Button asChild variant="outline" className="h-auto min-h-11 whitespace-normal py-2 text-left sm:min-h-9">
                        <Link href={route('enrollment.subjects-to-retake', { semester: next.id })}>Show the classes of {semesterName(next)}<ArrowRight aria-hidden="true" /></Link>
                    </Button>
                )}
            </div>

            {from && <Note sections={sections} waiting={waiting} from={from} viewOnly={viewOnly} />}

            {subjects.length === 0 ? (
                <div className="flex flex-col items-center rounded-xl border border-dashed px-6 py-16 text-center">
                    <CircleCheck aria-hidden="true" className="size-10 text-muted-foreground/50" />
                    <p className="mt-3 text-sm font-medium">{from ? 'No one needs to take a subject again.' : 'There are no students from before this semester.'}</p>
                </div>
            ) : (
                <>
                    <div className="flex flex-wrap items-center gap-2">
                        <Tabs value={group} onValueChange={setGroup}>
                            <TabsList className="h-auto flex-wrap justify-start">
                                <TabsTrigger value={ALL}>All {subjects.length}</TabsTrigger>
                                {groups.map(({ id, name, subjects: mine }) => <TabsTrigger key={id} value={id}>{name} {mine.length}</TabsTrigger>)}
                            </TabsList>
                        </Tabs>
                        <div className="flex w-full gap-2 sm:ml-auto sm:w-auto">
                            <div className="relative min-w-0 flex-1 sm:w-72">
                                <Search aria-hidden="true" className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    type="search"
                                    value={search}
                                    onChange={(event) => setSearch(event.target.value)}
                                    placeholder="Search a subject or a student"
                                    aria-label="Search a subject or a student"
                                    className="h-11 pl-9 sm:h-9"
                                />
                            </div>
                            <Button type="button" variant="outline" className="h-11 sm:h-9" disabled={shown.length === 0} onClick={() => download(shown.flatMap((item) => item.subjects), 'Subjects to take again')}>
                                <Download aria-hidden="true" /><span className="sr-only sm:not-sr-only">Download Excel</span>
                            </Button>
                        </div>
                    </div>

                    <p className="text-sm text-muted-foreground">{studentsText(students.toLocaleString())} {students === 1 ? 'needs' : 'need'} a subject again. Those who already have a class of it this semester are left out.</p>

                    {shown.map(({ id, name, about, subjects: mine }) => (
                        <section key={id} className="overflow-clip rounded-xl border bg-card shadow-sm">
                            <h3 className="flex flex-wrap items-center gap-x-3 gap-y-1 bg-muted/60 px-4 py-2.5 sm:px-5">
                                <span className={cn('rounded-md px-2 py-0.5 text-sm font-bold', COLOR[id])}>{name}</span>
                                <span className="text-[13px] text-muted-foreground">{about}</span>
                            </h3>
                            <ul>{mine.map((subject) => <Subject key={subject.id} subject={subject} viewOnly={viewOnly} onDownload={download} />)}</ul>
                        </section>
                    ))}
                    {shown.length === 0 && (
                        <p className="rounded-xl border border-dashed px-6 py-14 text-center text-sm text-muted-foreground">
                            {search.trim() ? `Nothing here matches “${search.trim()}”.` : 'No subjects here.'}
                        </p>
                    )}
                </>
            )}
        </div>
    );
}

SubjectsToRetake.layout = (page) => <AuthenticatedLayout title="Subjects to Take Again">{page}</AuthenticatedLayout>;
