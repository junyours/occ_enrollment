import { useState } from 'react';
import axios from 'axios';
import { Link, router } from '@inertiajs/react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { ArrowRight, BookOpen, CircleCheck, CircleSlash, FileText, MoreHorizontal, Pencil, Plus, Search, Undo2, UserRoundPlus, Users } from 'lucide-react';
import { toast } from 'sonner';
import { useSchoolYearStore } from '@/Components/useSchoolYearStore';
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/Components/ui/alert-dialog';
import { Button } from '@/Components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { Input } from '@/Components/ui/input';
import { Skeleton } from '@/Components/ui/skeleton';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { findTeachers, loadText, teachersText } from '@/Lib/genedFaculty';
import { formatName } from '@/Lib/InfoUtils';
import { semesterName } from '@/Lib/semester';
import { cn } from '@/Lib/Utils';
import { LoadError } from '@/Pages/Enrollment/StatisticsPartials/LoadError';
import { errorText } from '@/Pages/Grades/gradeUpload';
import AddFaculty from '@/Pages/UserManagement/AddFaculty';
import { TransferDialog } from './TransferDialog';

const ROW = 'grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-3 border-t px-4 py-3 sm:px-5 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_minmax(0,1.3fr)_auto]';

function Fact({ icon: Icon, tint, value, name, about, children }) {
    return (
        <div className="flex items-start gap-3 rounded-xl border bg-card p-4 shadow-sm">
            <span className={cn('flex size-10 shrink-0 items-center justify-center rounded-lg', tint)}><Icon aria-hidden="true" className="size-5" /></span>
            <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-baseline gap-x-2">
                    <span className="text-2xl font-bold leading-none tabular-nums">{value.toLocaleString()}</span>
                    <span className="font-semibold">{name}</span>
                </p>
                <p className="mt-1 text-[13px] leading-snug text-muted-foreground">{about}</p>
            </div>
            {children}
        </div>
    );
}

/** How many of their classes have checked grades, for one period. */
const Checked = ({ name, count, of }) => (
    <div className="flex items-center gap-2 text-[13px]">
        <span className="w-14 shrink-0 text-muted-foreground">{name}</span>
        <span aria-hidden="true" className="h-1.5 min-w-10 max-w-32 flex-1 overflow-hidden rounded-full bg-muted">
            <span className="block h-full rounded-full bg-emerald-500" style={{ width: `${(count / of) * 100}%` }} />
        </span>
        <span className="tabular-nums">{count} of {of}<span className="sr-only"> checked</span></span>
    </div>
);

function Teacher({ teacher, semester, onEdit, onActive, onMoveBack }) {
    const classes = teacher.gened + teacher.other;
    const name = formatName(teacher, { format: 'LFM' });

    return (
        <li className={cn(ROW, 'first:border-t-0 lg:first:border-t')}>
            <div className="flex min-w-0 items-center gap-3">
                <span aria-hidden="true" className={cn('flex size-10 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-bold uppercase text-primary', !teacher.active && 'bg-muted text-muted-foreground')}>
                    {teacher.first_name?.trim().charAt(0)}{teacher.last_name?.trim().charAt(0)}
                </span>
                <div className="min-w-0">
                    <p className="break-words font-semibold leading-snug">
                        {name}
                        {!teacher.active && <span className="ml-2 rounded bg-muted px-1.5 py-px align-middle text-xs font-medium text-muted-foreground">Inactive</span>}
                    </p>
                    <p className="text-[13px] tabular-nums text-muted-foreground">{teacher.user_id_no}{teacher.department && ` · from ${teacher.department}`}</p>
                </div>
            </div>

            <p className={cn('order-3 text-sm lg:order-none', classes === 0 && 'text-muted-foreground')}>{loadText(teacher)}</p>

            <div className="order-4 col-span-2 space-y-1 lg:order-none lg:col-span-1">
                {classes > 0 && (
                    <>
                        <Checked name="Midterm" count={teacher.midterm} of={classes} />
                        <Checked name="Final" count={teacher.final} of={classes} />
                    </>
                )}
            </div>

            <div className="flex items-center justify-end gap-1">
                {classes > 0 && (
                    <Button asChild variant={teacher.waiting > 0 ? 'default' : 'outline'} size="sm" className="h-11 sm:h-9 lg:w-28">
                        <Link href={route('grades.faculty.subjects', {
                            schoolYear: `${semester.start_year}-${semester.end_year}`,
                            semester: semester.semester_name,
                            facultyId: teacher.user_id_no,
                        })}>
                            {teacher.waiting > 0 ? `Check ${teacher.waiting}` : 'Grades'}
                            <span className="sr-only"> of {name}</span>
                        </Link>
                    </Button>
                )}
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button variant="ghost" size="icon" className="size-11 sm:size-9" aria-label={`More for ${name}`}><MoreHorizontal aria-hidden="true" /></Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" className="w-56">
                        <DropdownMenuItem onSelect={onEdit}><Pencil aria-hidden="true" />Edit details</DropdownMenuItem>
                        <DropdownMenuItem onSelect={onActive}>
                            {teacher.active ? <><CircleSlash aria-hidden="true" />Set as inactive</> : <><CircleCheck aria-hidden="true" />Set as active</>}
                        </DropdownMenuItem>
                        {teacher.department && (
                            <>
                                <DropdownMenuSeparator />
                                <DropdownMenuItem onSelect={onMoveBack}><Undo2 aria-hidden="true" />Move back to {teacher.department}</DropdownMenuItem>
                            </>
                        )}
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </li>
    );
}

const Loading = () => (
    <div aria-label="Loading the GenEd faculty" className="space-y-4">
        <div className="space-y-2"><Skeleton className="h-6 w-40" /><Skeleton className="h-4 w-60" /></div>
        <div className="grid gap-3 sm:grid-cols-3">{[0, 1, 2].map((index) => <Skeleton key={index} className="h-[86px] rounded-xl" />)}</div>
        <div className="overflow-hidden rounded-xl border bg-card shadow-sm">
            {[0, 1, 2, 3, 4, 5].map((index) => (
                <div key={index} className={cn(ROW, 'first:border-t-0')}>
                    <div className="flex items-center gap-3">
                        <Skeleton className="size-10 shrink-0 rounded-full" />
                        <div className="space-y-2"><Skeleton className="h-4 w-40" /><Skeleton className="h-3 w-28" /></div>
                    </div>
                    <Skeleton className="hidden h-4 w-28 lg:block" />
                    <div className="hidden space-y-2 lg:block"><Skeleton className="h-3 w-48" /><Skeleton className="h-3 w-48" /></div>
                    <Skeleton className="h-9 w-28" />
                </div>
            ))}
        </div>
    </div>
);

function Nobody({ suggested, onTransfer, onAdd }) {
    return (
        <div className="flex flex-col items-center rounded-xl border bg-card px-6 py-14 text-center shadow-sm">
            <span className="flex size-16 items-center justify-center rounded-2xl bg-primary/10 text-primary"><Users aria-hidden="true" className="size-8" /></span>
            <h3 className="mt-4 text-lg font-bold">No one is in the GenEd faculty yet</h3>
            <p className="mt-1 max-w-md text-sm text-muted-foreground">
                {suggested > 0
                    ? <><b className="font-semibold text-foreground">{teachersText(suggested)}</b> only {suggested === 1 ? 'teaches' : 'teach'} GenEd this semester. Move them here and their grades come to you instead of their program head.</>
                    : 'Move teachers here from their department, and their grades come to you instead of their program head.'}
            </p>
            <div className="mt-5 flex flex-wrap justify-center gap-2">
                <Button type="button" className="h-11 sm:h-9" onClick={onTransfer}><UserRoundPlus aria-hidden="true" />Pick who to move</Button>
                <Button type="button" variant="outline" className="h-11 sm:h-9" onClick={onAdd}><Plus aria-hidden="true" />Add a new teacher</Button>
            </div>
        </div>
    );
}

/** The GenEd coordinator's own teachers. */
export default function Index() {
    const { selectedSchoolYearEntry: chosen } = useSchoolYearStore();
    const semester = chosen && { ...chosen, semester_name: chosen.semester.semester_name };
    const [search, setSearch] = useState('');
    const [transferring, setTransferring] = useState(false);
    // Who leaves stays known while the question fades out.
    const [leaving, setLeaving] = useState(null);
    const [asking, setAsking] = useState(false);
    // Null while the form is closed, {} for a new teacher.
    const [form, setForm] = useState(null);

    const { data, isError, isFetching, refetch } = useQuery({
        queryKey: ['gened-faculty', semester?.id],
        queryFn: async () => (await axios.get(route('gened-coordinator.faculty.list', semester.id))).data,
        enabled: !!semester,
    });

    const moveBack = useMutation({
        mutationFn: (teacher) => axios.delete(route('gened-coordinator.faculty.move-back', teacher.id)),
        onSuccess: (_, teacher) => toast.success(`${formatName(teacher)} is back in ${teacher.department}`),
        onError: (error) => toast.error(errorText(error)),
        onSettled: () => refetch(),
    });

    const setActive = (teacher) => router.patch('/set-faculty-active-status', { id: teacher.id, active: !teacher.active }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => refetch(),
        onError: (errors) => toast.error(errors.id ?? 'The change was not saved. Please try again.'),
    });

    const edit = async (teacher) => {
        try {
            setForm((await axios.post(route('faculty-info', teacher.user_id_no))).data);
        } catch (error) {
            toast.error(errorText(error));
        }
    };

    if (!data) {
        return isError && !isFetching ? <LoadError what="GenEd faculty" onRetry={() => refetch()} /> : <Loading />;
    }

    const { teachers, others, staying } = data;
    const suggested = others.filter((teacher) => teacher.suggested).length;
    const shown = findTeachers(teachers, search);
    const total = (key) => teachers.reduce((sum, teacher) => sum + teacher[key], 0);
    const other = total('other');
    const waiting = total('waiting');
    const teaching = teachers.filter((teacher) => teacher.gened + teacher.other > 0).length;

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 className="text-xl font-bold tracking-tight">Your teachers</h2>
                    <p className="text-sm text-muted-foreground">{semesterName(semester)}</p>
                </div>
                {teachers.length > 0 && (
                    <div className="flex w-full gap-2 sm:w-auto">
                        <Button type="button" variant="outline" className="h-11 flex-1 sm:h-9" onClick={() => setForm({})}><Plus aria-hidden="true" />Add new</Button>
                        <Button type="button" className="h-11 flex-1 sm:h-9" onClick={() => setTransferring(true)}><UserRoundPlus aria-hidden="true" />Move teachers here</Button>
                    </div>
                )}
            </div>

            {teachers.length === 0 ? <Nobody suggested={suggested} onTransfer={() => setTransferring(true)} onAdd={() => setForm({})} /> : (
                <>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <Fact icon={Users} tint="bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-400"
                            value={teachers.length} name={teachers.length === 1 ? 'teacher' : 'teachers'}
                            about={teaching === teachers.length ? 'With classes this semester' : `${teaching} with classes this semester`} />
                        <Fact icon={BookOpen} tint="bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-400"
                            value={total('gened') + other} name={total('gened') + other === 1 ? 'class' : 'classes'}
                            about={other > 0 ? `${other} ${other === 1 ? 'is' : 'are'} not GenEd` : 'All of them are GenEd'} />
                        <Fact icon={FileText} tint={waiting > 0 ? 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-400' : 'bg-green-100 text-green-700 dark:bg-green-950 dark:text-green-400'}
                            value={waiting} name="to check" about={waiting > 0 ? 'Submitted grades that wait for you' : 'No submitted grades wait for you'}>
                            {waiting > 0 && (
                                <Button asChild variant="ghost" size="icon" className="size-11 shrink-0 self-center sm:size-9">
                                    <Link href={route('submitted-grades')} aria-label="Open Submitted Grades"><ArrowRight aria-hidden="true" /></Link>
                                </Button>
                            )}
                        </Fact>
                    </div>

                    {suggested > 0 && (
                        <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 rounded-lg border bg-muted/50 py-1.5 pl-3 pr-1.5 text-sm">
                            <p className="py-1"><b className="font-semibold">{teachersText(suggested)} more</b> only {suggested === 1 ? 'teaches' : 'teach'} GenEd this semester.</p>
                            <Button type="button" variant="ghost" size="sm" className="h-11 sm:h-8" onClick={() => setTransferring(true)}>See who<ArrowRight aria-hidden="true" /></Button>
                        </div>
                    )}

                    <div className="relative sm:max-w-sm">
                        <Search aria-hidden="true" className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input type="search" value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search a teacher" aria-label="Search a teacher" className="h-11 pl-9 sm:h-9" />
                    </div>

                    {shown.length > 0 ? (
                        <div className="overflow-clip rounded-xl border bg-card shadow-sm">
                            <div aria-hidden="true" className={cn(ROW, 'hidden border-t-0 bg-muted py-2 text-[13px] font-semibold lg:grid')}>
                                <span>Teacher</span><span>Classes</span><span>Checked grades</span><span className="w-[9.5rem]" />
                            </div>
                            <ul>
                                {shown.map((teacher) => (
                                    <Teacher
                                        key={teacher.id}
                                        teacher={teacher}
                                        semester={semester}
                                        onEdit={() => edit(teacher)}
                                        onActive={() => setActive(teacher)}
                                        onMoveBack={() => { setLeaving(teacher); setAsking(true); }}
                                    />
                                ))}
                            </ul>
                        </div>
                    ) : (
                        <p className="rounded-xl border border-dashed px-6 py-14 text-center text-sm text-muted-foreground">No one matches “{search.trim()}”.</p>
                    )}
                </>
            )}

            <TransferDialog open={transferring} onOpenChange={setTransferring} others={others} staying={staying} onSaved={() => refetch()} />

            {form && (
                <AddFaculty
                    open
                    setOpen={(open) => !open && setForm(null)}
                    faculty={form}
                    editing={!!form.id}
                    setEditing={() => {}}
                    setFaculty={() => {}}
                    onSaved={() => refetch()}
                />
            )}

            <AlertDialog open={asking} onOpenChange={setAsking}>
                <AlertDialogContent className="w-[calc(100%-2rem)] rounded-xl">
                    <AlertDialogHeader className="text-left">
                        <AlertDialogTitle>Move {formatName(leaving)} back to {leaving?.department}?</AlertDialogTitle>
                        <AlertDialogDescription>
                            The program head of {leaving?.department} checks their grades again{leaving?.waiting > 0 && `, also the ${leaving.waiting} waiting for you now`}. Grades you checked stay checked.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel className="h-11 sm:h-9">Cancel</AlertDialogCancel>
                        <AlertDialogAction className="h-11 sm:h-9" onClick={() => moveBack.mutate(leaving)}>Move back</AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}

Index.layout = (page) => <AuthenticatedLayout title="GenEd Faculty">{page}</AuthenticatedLayout>;
