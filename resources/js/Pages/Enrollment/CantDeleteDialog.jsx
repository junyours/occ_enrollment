import { Fragment } from 'react';
import axios from 'axios';
import { useQuery } from '@tanstack/react-query';
import { Download, Lock } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/Components/ui/dialog';
import { Skeleton } from '@/Components/ui/skeleton';
import { formatName } from '@/Lib/InfoUtils';
import { saveExcel } from '@/Lib/saveExcel';
import { cn } from '@/Lib/Utils';
import { LoadError } from './StatisticsPartials/LoadError';
import { gradesOf } from './SubjectChanges';

const CELL = 'px-2 py-2 sm:px-3';

/** What a student has in the class: "Midterm 1.75, 3 scores, attendance records". */
function belongings(student) {
    const text = [
        ...gradesOf(student),
        student.scores > 0 && `${student.scores} ${student.scores === 1 ? 'score' : 'scores'}`,
        student.evaluated && 'an instructor evaluation',
        ...student.kept,
    ].filter(Boolean).join(', ');

    return text ? text[0].toUpperCase() + text.slice(1) : 'Nothing yet';
}

const people = (count) => `${count} ${count === 1 ? 'student' : 'students'}`;

/** Someone who takes two classes of a section is on its list twice. */
const countPeople = (students) => new Set(students.map((student) => student.user_id_no)).size;

/** Why it can't be deleted. How many are from other sections is only known once the students are here. */
function explain(subject, count, students = []) {
    const one = count === 1;
    const others = countPeople(students.filter((student) => student.from_other_section));
    const allOthers = !subject || others === count;

    const takers = `${people(count)}${allOthers ? ` from ${one ? 'another section' : 'other sections'}` : ''} ${one ? 'takes' : 'take'}`;

    return subject
        ? `${takers} this class${others > 0 && !allOthers ? `, ${others} from other sections` : ''}.`
        : `No one is enrolled in this section, but ${takers} its classes.`;
}

/** What to do about it, and who can do it. */
function advise(subject, students, closed) {
    const count = countPeople(students);
    const kept = students.filter((student) => student.kept.length > 0);
    const elsewhere = countPeople(students.filter((student) => !student.subjects_url));
    const what = subject ? 'class' : 'section';
    const it = subject ? 'the subject' : 'these subjects';

    if (closed) {
        return 'This semester is closed, so their subjects can’t be changed any more.';
    }
    if (kept.some((student) => student.is_nstp)) {
        return 'The NSTP director has to take them out of their NSTP section first.';
    }
    if (kept.length > 0) {
        const whose = countPeople(kept) === count ? 'Their records' : `The records of ${people(countPeople(kept))}`;

        return `${whose} can’t be removed, so the ${what} has to stay.`;
    }
    if (elsewhere === count) {
        return `${count === 1 ? 'This student is' : 'They are'} in another department, so ask their program head or the registrar to remove ${it} first.`;
    }

    const steps = `Click ${count === 1 ? 'the name' : 'each name'} and remove ${it} there, then you can delete the ${what}.`;

    return elsewhere === 0 ? steps : `${steps} For the ${elsewhere} in another department, ask their program head or the registrar.`;
}

function Student({ student, closed }) {
    const name = formatName(student, { format: 'LFM' });

    return (
        <tr className="border-t align-top">
            <td className={CELL}>
                {/* In a new tab, so this list stays for the next student. */}
                {student.subjects_url ? (
                    <a
                        href={student.subjects_url}
                        target="_blank"
                        rel="noopener"
                        title="Open their subjects in a new tab"
                        className="rounded-sm font-medium underline decoration-muted-foreground/50 underline-offset-4 hover:text-primary hover:decoration-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    >
                        {name}
                    </a>
                ) : <p className="font-medium">{name}</p>}
                <p className="text-xs tabular-nums text-muted-foreground">{student.user_id_no}</p>
            </td>
            <td className={cn(CELL, 'text-xs leading-5 sm:text-sm')}>
                {student.from_other_section
                    ? <span className="inline-block rounded bg-blue-100 px-1.5 font-medium text-blue-800 dark:bg-blue-950 dark:text-blue-300">{student.section}</span>
                    : student.section}
                {!student.subjects_url && <p className="text-xs text-muted-foreground">Another department</p>}
            </td>
            <td className={CELL}>
                <p className={cn(belongings(student) === 'Nothing yet' && 'text-muted-foreground')}>{belongings(student)}</p>
                {!closed && student.kept.length > 0 && (
                    <p className="flex items-center gap-1 text-xs text-amber-700 dark:text-amber-400">
                        <Lock className="size-3 shrink-0" aria-hidden="true" />Can’t be removed
                    </p>
                )}
            </td>
        </tr>
    );
}

const LoadingRow = () => (
    <tr className="border-t">
        <td className={CELL}><Skeleton className="h-4 w-36 max-w-full" /><Skeleton className="mt-2 h-3 w-20" /></td>
        <td className={CELL}><Skeleton className="h-4 w-16" /></td>
        <td className={CELL}><Skeleton className="h-4 w-24 max-w-full" /></td>
    </tr>
);

function Content({ url, section, subject, count }) {
    // Asked again on coming back from a student's subjects, which open in another tab.
    const { data: { students, closed } = {}, isError, isFetching, refetch } = useQuery({
        queryKey: ['enrollment.cant-delete', url],
        queryFn: async () => (await axios.get(url)).data,
        staleTime: 0,
        gcTime: 0,
        retry: false,
    });
    const isFree = students?.length === 0;

    const download = () => saveExcel(
        subject ? `${section} ${subject} students` : `${section} students from other sections`,
        'Students',
        { 'ID Number': 16, 'Last Name': 22, 'First Name': 24, 'Middle Name': 20, 'Enrolled in': 18, Class: 44, 'Has in this class': 44, 'Can be removed': 16 },
        students.map((student) => ({
            'ID Number': student.user_id_no,
            'Last Name': student.last_name,
            'First Name': student.first_name,
            'Middle Name': student.middle_name,
            'Enrolled in': student.section,
            Class: `${student.class} (${section})`,
            'Has in this class': belongings(student),
            'Can be removed': closed || student.kept.length > 0 ? 'No' : 'Yes',
        })),
    );

    return (
        <>
            <DialogHeader className="pr-6 text-left">
                <DialogTitle className="text-xl font-bold leading-snug">{subject ?? section} {isFree ? 'can be deleted now' : 'can’t be deleted'}</DialogTitle>
                <DialogDescription>
                    {isFree
                        ? `No one takes ${subject ? 'this class' : 'its classes'} any more. Close this window, then delete it.`
                        : `${explain(subject, students ? countPeople(students) : count, students)} ${students ? advise(subject, students, closed) : ''}`}
                </DialogDescription>
            </DialogHeader>

            {isError && !isFetching && !students ? <LoadError what="students" onRetry={() => refetch()} /> : !isFree && (
                <div className="min-h-0 overflow-y-auto rounded-md border text-sm">
                    <table className="w-full table-fixed text-left">
                        <thead className="sticky top-0 z-10 bg-muted text-muted-foreground">
                            <tr>
                                <th className={cn(CELL, 'w-[36%] font-medium')}>Student</th>
                                <th className={cn(CELL, 'w-[30%] font-medium')}>Enrolled in</th>
                                <th className={cn(CELL, 'font-medium')}>Has in this class</th>
                            </tr>
                        </thead>
                        <tbody>
                            {students?.map((student, index) => (
                                <Fragment key={student.id}>
                                    {!subject && student.class_id !== students[index - 1]?.class_id && (
                                        <tr className="border-t"><th colSpan={3} className={cn(CELL, 'bg-muted/50 font-semibold')}>{student.class}</th></tr>
                                    )}
                                    <Student student={student} closed={closed} />
                                </Fragment>
                            )) ?? Array.from({ length: Math.min(count, 15) }, (_, index) => <LoadingRow key={index} />)}
                        </tbody>
                    </table>
                </div>
            )}

            <DialogFooter className={cn('flex-row justify-between sm:justify-between', isFree && 'justify-end sm:justify-end')}>
                {!isFree && <Button type="button" variant="outline" disabled={!students} onClick={download}><Download aria-hidden="true" />Download Excel</Button>}
                <DialogClose asChild><Button type="button" variant="outline">Close</Button></DialogClose>
            </DialogFooter>
        </>
    );
}

/**
 * Why a class or a section can't be deleted: who takes it, where they are enrolled and what they have
 * in it, with an Excel file. `url` has the students (ClassStudentsController) and `count` how many there
 * are. `section` is its name ("BSIT-2A"), and `subject` is only for a class.
 */
export default function CantDeleteDialog({ open, setOpen, trigger, refresh, ...details }) {
    // The page behind it asks again on closing, for when the students are out by then.
    const change = (isOpen) => {
        setOpen?.(isOpen);
        if (!isOpen) refresh();
    };

    return (
        <Dialog open={open} onOpenChange={change}>
            {trigger && <DialogTrigger asChild>{trigger}</DialogTrigger>}
            <DialogContent className="flex max-h-[85dvh] flex-col sm:max-w-2xl">
                <Content {...details} />
            </DialogContent>
        </Dialog>
    );
}
