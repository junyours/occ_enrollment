import { useState } from 'react';
import axios from 'axios';
import { useQuery } from '@tanstack/react-query';
import { Check, ChevronDown, Plus, RotateCcw, Undo2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { RESULT } from '@/Lib/regularStudents';
import { needsState, needsToShow, scheduleText } from '@/Lib/studentNeeds';
import { usualText } from '@/Lib/subjectsToRetake';
import { cn } from '@/Lib/Utils';

// Yellow while there is something to decide, green once that is done.
const LOOKS = {
    todo: [RotateCcw, 'border-amber-300 dark:border-amber-800', 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200'],
    done: [Check, 'border-green-300 dark:border-green-800', 'bg-green-100 text-green-900 dark:bg-green-950 dark:text-green-200'],
    none: [RotateCcw, '', 'bg-muted/50'],
};

/** The places left and the Add button, or why it can't be added. */
function AddClass({ item, title, onAdd }) {
    return (
        <div className="flex shrink-0 items-center gap-3">
            <span className={cn('max-w-36 text-right text-[13px] leading-snug xl:max-w-56', item.fits ? 'text-muted-foreground' : 'text-red-700 dark:text-red-400')}>{item.note}</span>
            {item.fits && (
                <Button type="button" variant="outline" size="sm" aria-label={`Add ${title}, ${item.class_code}`} onClick={() => onAdd(item)}><Plus aria-hidden="true" />Add</Button>
            )}
        </div>
    );
}

function Need({ need, onAdd, onUndo }) {
    const [all, setAll] = useState(false);
    const { added, again, classes } = need;
    // The one that fits best. GenEd subjects can have over twenty.
    const [best, ...others] = added || again ? [] : classes;
    const usual = usualText(need.usual);

    return (
        <li className="border-t px-4 py-3 sm:px-5">
            <div className={cn('flex items-center justify-between gap-x-4 gap-y-2', added && 'flex-wrap')}>
                <div className="min-w-0">
                    <p className="font-semibold leading-snug">{need.title}</p>
                    <p className="text-[13px] text-muted-foreground">{RESULT[need.status]}, {need.term}</p>
                    {best && <p className="mt-1 text-[13px]"><span className="font-medium">{best.class_code}</span> <span className="text-muted-foreground">{scheduleText(best)}</span></p>}
                </div>
                {best && <AddClass item={best} title={need.title} onAdd={onAdd} />}
                {added && (
                    <div className="flex items-center gap-2 text-sm">
                        <span className="text-green-700 dark:text-green-400">{added.class_code} added, not saved yet</span>
                        <Button type="button" variant="outline" size="sm" aria-label={`Undo adding ${need.title}`} onClick={() => onUndo(added)}><Undo2 aria-hidden="true" />Undo</Button>
                    </div>
                )}
            </div>
            {!added && again && <p className="mt-1 text-sm">Already took it again, but that final grade is not out yet.</p>}
            {!added && !again && classes.length === 0 && <p className="mt-1 text-sm">No class this semester.{usual && ` ${usual}.`}</p>}
            {others.length > 0 && (
                <>
                    {all && (
                        <ul className="mt-2 divide-y rounded-lg border">
                            {others.map((item) => (
                                <li key={item.id} className="flex min-h-12 items-center justify-between gap-3 px-3 py-1.5 text-[13px]">
                                    <div className="min-w-0">
                                        <span className="font-medium">{item.class_code}</span>
                                        <span className="block text-muted-foreground">{scheduleText(item)}</span>
                                    </div>
                                    <AddClass item={item} title={need.title} onAdd={onAdd} />
                                </li>
                            ))}
                        </ul>
                    )}
                    <Button type="button" variant="ghost" size="sm" className="-ml-3 mt-1 text-muted-foreground" aria-expanded={all} onClick={() => setAll(!all)}>
                        <ChevronDown className={cn('transition-transform', all && 'rotate-180')} aria-hidden="true" />
                        {all ? 'Hide the other classes' : `${others.length} other ${others.length === 1 ? 'class' : 'classes'}`}
                    </Button>
                </>
            )}
        </li>
    );
}

function Box({ id, state, text, tag, action, children }) {
    const [Icon, border, colors] = LOOKS[state];

    return (
        <section aria-labelledby={id} className={cn('overflow-clip rounded-xl border bg-card shadow-sm', border)}>
            <div className={cn('flex min-h-12 flex-wrap items-center justify-between gap-x-3 gap-y-1 px-4 py-1.5 sm:px-5', colors)}>
                <h2 id={id} className="flex items-center gap-2 font-semibold"><Icon aria-hidden="true" className="size-4 shrink-0" />{text}{tag}</h2>
                {action}
            </div>
            {children}
        </section>
    );
}

/** The needs as `needsToShow` gives them. Nothing without any. */
export function NeedsBox({ id = 'needs-title', needs, tag, onAdd, onUndo }) {
    const [open, setOpen] = useState(false); // the list, once all is added

    if (needs.length === 0) return null;

    const { state, text } = needsState(needs);
    const isDone = state === 'done';

    return (
        <Box
            id={id}
            state={state}
            text={text}
            tag={tag}
            action={isDone && (
                <div className="flex shrink-0 items-center gap-3">
                    <span className="text-[13px]">Not saved yet</span>
                    {needs.length === 1
                        ? <Button type="button" variant="outline" size="sm" className="text-foreground" aria-label={`Undo adding ${needs[0].title}`} onClick={() => onUndo(needs[0].added)}><Undo2 aria-hidden="true" />Undo</Button>
                        : <Button type="button" variant="outline" size="sm" className="text-foreground" aria-expanded={open} onClick={() => setOpen(!open)}>{open ? 'Hide' : 'Show'}</Button>}
                </div>
            )}
        >
            {(!isDone || (open && needs.length > 1)) && <ul>{needs.map((need) => <Need key={need.title} need={need} onAdd={onAdd} onUndo={onUndo} />)}</ul>}
        </Box>
    );
}

/**
 * What the student failed or dropped before and hasn't passed yet, with the classes to take it
 * again in. Nothing for the many who don't need any, also while that is still being looked up.
 * For someone who is not enrolled yet, give the section they are about to be enrolled in.
 */
export function StudentNeeds({ studentIdNo, schoolYearId, yearSectionId = null, program, subjects, onAdd, onUndo }) {
    const { data, isError, isFetching, refetch } = useQuery({
        queryKey: ['student-retakes', schoolYearId, studentIdNo, yearSectionId],
        queryFn: async () => (await axios.post(route('enrollment.student-retakes'), {
            student_id_no: studentIdNo,
            year_section_id: yearSectionId,
            school_year_id: schoolYearId,
        })).data,
    });

    if (isError && !data) {
        return (
            <p role="alert" className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                Could not check what this student needs to take again.
                <Button type="button" variant="outline" size="sm" disabled={isFetching} onClick={() => refetch()}>Try again</Button>
            </p>
        );
    }

    return <NeedsBox needs={needsToShow(data ?? [], subjects, program)} onAdd={onAdd} onUndo={onUndo} />;
}
