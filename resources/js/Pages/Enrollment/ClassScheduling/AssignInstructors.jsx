import { useLayoutEffect, useRef, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';
import { ArrowRight, ChevronLeft, Save, Undo2, Users } from 'lucide-react';
import { toast } from 'sonner';
import LeaveGuard from '@/Components/LeaveGuard';
import { useBusyTimes, useInstructors } from '@/Components/ScheduleForm/useScheduleData';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { useMediaQuery } from '@/hooks/use-media-query';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { busyWith, clashFor, instructorOf, stillChanged, withFreeOnes, withInstructor } from '@/Lib/assignInstructors';
import { cn, formatFullName, formatFullNameFML } from '@/Lib/Utils';
import { LoadError } from '../StatisticsPartials/LoadError';
import AssignInstructorsSkeleton from '../Skeleton/AssignInstructorsSkeleton';
import { ClassRow, ClassRows } from './AssignPartials/ClassRow';
import InstructorPanel from './AssignPartials/InstructorPanel';
import SubjectList from './AssignPartials/SubjectList';

const classCount = (count) => `${count} ${count === 1 ? 'class' : 'classes'}`;
const hourCount = (counts) => `${counts.join(' or ')} ${counts.join() === '1' ? 'hour' : 'hours'}`;

/** Loads what the page needs. A program head picks a subject, an instructor and the sections they will teach. */
export default function AssignInstructors({ schoolYearId, departmentId, viewOnly }) {
    const { data, isError, refetch } = useQuery({
        queryKey: ['assign-instructors', schoolYearId],
        queryFn: () => axios.get(route('enrollment.assign-instructors.subjects', schoolYearId)).then((response) => response.data),
    });
    const { data: instructors, isError: noInstructors, refetch: refetchInstructors } = useInstructors(route('get.instructors'));
    const { data: busy, isError: noBusy, refetch: refetchBusy } = useBusyTimes(schoolYearId);

    if (!data || !instructors || !busy) {
        return isError || noInstructors || noBusy
            ? <LoadError what="classes" onRetry={() => [refetch, refetchInstructors, refetchBusy].forEach((load) => load())} />
            : <AssignInstructorsSkeleton />;
    }

    if (data.subjects.length === 0) {
        return (
            <div className="flex flex-col items-center rounded-xl border border-dashed px-6 py-16 text-center">
                <Users aria-hidden="true" className="size-10 text-muted-foreground/50" />
                <p className="mt-3 text-sm font-medium">There are no classes in this semester{!viewOnly && ' yet'}.</p>
                {!viewOnly && <p className="mt-1 text-sm text-muted-foreground">Add sections to your programs first. Their classes will be here.</p>}
            </div>
        );
    }

    return (
        <Assign
            subjects={data.subjects}
            hours={data.hours}
            instructors={instructors}
            busy={busy}
            departmentId={departmentId}
            canEdit={!viewOnly && !data.locked}
            saveUrl={route('enrollment.assign-instructors.save', schoolYearId)}
            reload={() => Promise.all([refetch(), refetchBusy()])}
        />
    );
}

function Assign({ subjects, hours, instructors, busy, departmentId, canEdit, saveUrl, reload }) {
    const isMissing = (edits) => (subject) => subject.classes.some((cls) => instructorOf(cls, edits) === null);

    const [picked, setPicked] = useState(() => (subjects.find(isMissing({})) ?? subjects[0]).key);
    // The instructor who gets the sections that are selected, unless they left the list in the meantime.
    const [chosenId, setChosen] = useState(null);
    const chosen = instructors.some(({ id }) => id === chosenId) ? chosenId : null;
    // What is changed and not saved yet, of all subjects, and how it was before each change.
    const [{ made, past }, setWork] = useState({ made: {}, past: [] });
    const [saving, setSaving] = useState(false);
    // Without room for both, the page shows the list of subjects or one of them: a subject from its top, and the list where it was left.
    const isNarrow = useMediaQuery('(max-width: 1023px)');
    const [isListOpen, setIsListOpen] = useState(true);
    const isOnlyList = isNarrow && isListOpen;
    const listAt = useRef(0);
    useLayoutEffect(() => {
        window.scrollTo(0, isOnlyList ? listAt.current : 0);
    }, [isOnlyList, picked]);

    const classes = subjects.flatMap((subject) => subject.classes);
    const edits = canEdit ? stillChanged(made, classes) : {};
    const changed = Object.keys(edits).length;
    const planned = busyWith(busy, edits);
    const subject = subjects.find(({ key }) => key === picked) ?? subjects[0];

    const open = (key, instructor = null) => {
        if (isOnlyList) listAt.current = window.scrollY;
        setPicked(key);
        setChosen(instructor);
        setIsListOpen(false);
    };
    const edit = (next) => !saving && setWork({ made: next, past: [...past, { made: edits, picked: subject.key, chosen }] });
    const undo = () => {
        const last = past.at(-1);
        open(last.picked, last.chosen);
        setWork({ made: last.made, past: past.slice(0, -1) });
    };
    // Without them, a class goes back to who has it now, or to nobody.
    const toggle = (cls) => edit(withInstructor(edits, cls, instructorOf(cls, edits) !== chosen ? chosen : cls.instructor === chosen ? null : cls.instructor));

    // Someone who has a class may not be in the list of instructors any more.
    const people = new Map([...classes.filter((cls) => cls.instructor_name).map((cls) => cls.instructor_name), ...instructors].map((person) => [person.id, person]));
    const nameOf = (id) => (people.has(id) ? formatFullName(people.get(id)) : null);

    // What a new instructor already has when their class meets. Someone else may have saved that since.
    const problemOf = (cls) => {
        const clash = edits[cls.id] && clashFor(edits[cls.id], cls, planned);
        return clash && !clash.warnsOnly ? clash : null;
    };

    const row = (cls) => {
        const isTheirs = chosen !== null && instructorOf(cls, edits) === chosen;
        const isOffered = chosen !== null && !isTheirs;
        const clash = isOffered ? clashFor(chosen, cls, planned) : problemOf(cls);

        let status = null;
        if (clash) {
            // A class of the same subject is named by its section.
            const same = subject.classes.find(({ id }) => id === clash.class_id);
            status = { tone: clash.warnsOnly ? 'warn' : 'stop', text: same ? `Same time as ${same.section}` : `${clash.warnsOnly ? 'Also has' : 'Busy:'} ${clash.what}` };
        } else if (cls.id in edits) {
            status = { tone: 'changed', text: `was ${nameOf(cls.instructor) ?? 'TBA'}` };
        } else if (isOffered && busy.some(({ class_id }) => class_id === cls.id)) {
            status = { tone: 'good', text: 'Free' };
        }

        return (
            <ClassRow
                key={cls.id}
                cls={cls}
                instructor={nameOf(instructorOf(cls, edits))}
                status={status}
                isTheirs={isTheirs}
                isChanged={cls.id in edits}
                canEdit={canEdit}
                disabled={saving || chosen === null || (isOffered && status?.tone === 'stop')}
                onToggle={() => toggle(cls)}
            />
        );
    };

    const withAllFree = chosen !== null ? withFreeOnes(edits, subject.classes, chosen, busy) : edits;
    const freeOnes = subject.classes.filter((cls) => instructorOf(cls, withAllFree) !== instructorOf(cls, edits)).length;

    const at = subjects.indexOf(subject);
    const next = [...subjects.slice(at + 1), ...subjects.slice(0, at)].find(isMissing(edits));

    const save = async () => {
        const wrong = subjects.find((one) => one.classes.some(problemOf));
        if (wrong) {
            const cls = wrong.classes.find(problemOf);
            open(wrong.key, edits[cls.id]);
            return toast.error(`${wrong.title} (${cls.section}): ${nameOf(edits[cls.id])} already teaches ${problemOf(cls).what} then.`);
        }

        setSaving(true);
        try {
            await axios.post(saveUrl, { classes: Object.entries(edits).map(([id, instructor]) => ({ id: Number(id), instructor })) });
            await reload();
            setWork({ made: {}, past: [] });
            toast.success(`${classCount(changed)} saved.`);
        } catch (error) {
            const { schedule_conflict, schedule_lock } = error.response?.data?.errors ?? {};
            toast.error(schedule_conflict?.[0] ?? schedule_lock?.[0] ?? 'The instructors could not be saved. Please try again.');
            // Someone else changed a schedule, or it was locked: show how it is now.
            reload();
        }
        setSaving(false);
    };

    return (
        <div className="items-start gap-4 lg:grid lg:grid-cols-[20rem_minmax(0,1fr)]">
            <SubjectList subjects={subjects} edits={edits} picked={subject.key} onPick={open} className={cn(!isListOpen && 'max-lg:hidden')} />

            {/* In small windows its parts stand right in the page, so the bar at the bottom stays in view with the list too. */}
            <div className="min-w-0 space-y-4 max-lg:contents">
                <Card className={cn('rounded-xl p-4 sm:p-5', isListOpen && 'max-lg:hidden')}>
                    <Button type="button" variant="ghost" size="sm" className="-ml-2 mb-2 h-9 px-2 lg:hidden" onClick={() => setIsListOpen(true)}>
                        <ChevronLeft aria-hidden="true" /> All subjects
                    </Button>

                    <div className="flex items-start justify-between gap-4">
                        <div className="min-w-0">
                            <h2 className="text-xl font-semibold leading-tight tracking-tight">{subject.title}</h2>
                            <p className="mt-1 text-sm text-muted-foreground">{subject.code} · {hourCount([...new Set(subject.classes.map((cls) => cls.hours))])} a week · {classCount(subject.classes.length)}</p>
                        </div>
                        {canEdit && next && (
                            <Button type="button" variant="outline" size="sm" className="shrink-0 max-sm:h-10" title={`Next without an instructor: ${next.title}`} onClick={() => open(next.key)}>
                                <span>Next<span className="max-sm:sr-only"> subject</span></span> <ArrowRight aria-hidden="true" />
                            </Button>
                        )}
                    </div>

                    {canEdit && (
                        <InstructorPanel
                            instructors={instructors}
                            departmentId={departmentId}
                            subject={subject}
                            classes={classes}
                            hours={hours}
                            edits={edits}
                            chosen={chosen}
                            onChoose={setChosen}
                        />
                    )}

                    <div className="mb-2 mt-5 flex min-h-8 flex-wrap items-center justify-between gap-x-4 gap-y-2">
                        <h3 className="text-sm font-semibold">
                            {!canEdit ? 'Sections' : chosen === null ? 'Choose an instructor, then select their sections.' : `Which sections will ${formatFullNameFML(people.get(chosen))} teach?`}
                        </h3>
                        {canEdit && chosen !== null && (
                            <Button type="button" variant="outline" size="sm" className="tabular-nums max-sm:h-10" disabled={saving || freeOnes === 0} onClick={() => edit(withAllFree)}>
                                Select all free ({freeOnes})
                            </Button>
                        )}
                    </div>
                    <ClassRows>{subject.classes.map(row)}</ClassRows>
                </Card>

                {canEdit && changed > 0 && (
                    <Card className="sticky bottom-[calc(1rem+var(--bottom-bar,0px))] z-40 flex flex-wrap items-center gap-x-4 gap-y-2 rounded-xl p-3 shadow-lg sm:px-5">
                        <p className="mr-auto text-sm font-medium">{classCount(changed)} not saved yet</p>
                        <div className="flex gap-2 max-sm:w-full">
                            <Button type="button" variant="outline" className="max-sm:h-11 max-sm:flex-1" disabled={saving || past.length === 0} onClick={undo}>
                                <Undo2 aria-hidden="true" /> Undo
                            </Button>
                            <Button type="button" className="max-sm:h-11 max-sm:flex-1" disabled={saving} onClick={save}>
                                <Save aria-hidden="true" /> {saving ? 'Saving…' : `Save ${classCount(changed)}`}
                            </Button>
                        </div>
                    </Card>
                )}
            </div>

            <LeaveGuard when={canEdit && changed > 0}>The changes to {classCount(changed)} are not saved yet.</LeaveGuard>
        </div>
    );
}

AssignInstructors.layout = (page) => <AuthenticatedLayout title="Assign Instructors" stickyContent>{page}</AuthenticatedLayout>;
