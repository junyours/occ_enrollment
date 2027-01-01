import { useState } from 'react';
import axios from 'axios';
import { useQuery } from '@tanstack/react-query';
import { Plus, RotateCcw, Undo2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { RESULT } from '@/Lib/regularStudents';
import { needsToShow, scheduleText } from '@/Lib/studentNeeds';
import { usualText } from '@/Lib/subjectsToRetake';
import { cn } from '@/Lib/Utils';

// GenEd subjects can have over twenty classes.
const CLASSES = 3;

function Need({ need, onAdd, onUndo }) {
    const [all, setAll] = useState(false);
    const { added, again, classes } = need;
    const shown = all ? classes : classes.slice(0, CLASSES);
    const usual = usualText(need.usual);

    return (
        <li className="border-t px-4 py-3 sm:px-5">
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                <div className="min-w-0">
                    <p className="font-semibold leading-snug">{need.title}</p>
                    <p className="text-[13px] text-muted-foreground">{RESULT[need.status]}, {need.term}</p>
                </div>
                {added && (
                    <div className="flex items-center gap-2 text-sm">
                        <span className="text-green-700 dark:text-green-400">{added.class_code} added, not saved yet</span>
                        <Button type="button" variant="outline" size="sm" aria-label={`Undo adding ${need.title}`} onClick={() => onUndo(added)}><Undo2 aria-hidden="true" />Undo</Button>
                    </div>
                )}
            </div>
            {!added && again && <p className="mt-1 text-sm">Already took it again, but that final grade is not out yet.</p>}
            {!added && !again && classes.length === 0 && <p className="mt-1 text-sm">No class this semester.{usual && ` ${usual}.`}</p>}
            {!added && !again && classes.length > 0 && (
                <>
                    <ul className="mt-2 divide-y rounded-lg border">
                        {shown.map((item) => (
                            <li key={item.id} className="flex min-h-12 items-center justify-between gap-3 px-3 py-1.5 text-sm">
                                <div className="min-w-0">
                                    <span className="font-medium">{item.class_code}</span>
                                    <span className="block text-[13px] text-muted-foreground">{scheduleText(item)}</span>
                                </div>
                                <div className="flex shrink-0 items-center gap-3">
                                    <span className={cn('max-w-36 text-right text-[13px] leading-snug sm:max-w-none', item.fits ? 'text-muted-foreground' : 'text-red-700 dark:text-red-400')}>{item.note}</span>
                                    {item.fits && (
                                        <Button type="button" variant="outline" size="sm" aria-label={`Add ${need.title}, ${item.class_code}`} onClick={() => onAdd(item)}><Plus aria-hidden="true" />Add</Button>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                    {classes.length > CLASSES && (
                        <Button type="button" variant="ghost" size="sm" className="mt-1" onClick={() => setAll(!all)}>{all ? 'Show fewer' : `Show all ${classes.length} classes`}</Button>
                    )}
                </>
            )}
        </li>
    );
}

/**
 * What the student failed or dropped before and hasn't passed yet, with the classes to take it
 * again in. Nothing for the many who don't need any, also while that is still being looked up.
 * For someone who is not enrolled yet, give the section they are about to be enrolled in.
 */
export function StudentNeeds({ studentIdNo, schoolYearId, yearSectionId = null, subjects, onAdd, onUndo }) {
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

    const needs = needsToShow(data ?? [], subjects);

    return needs.length > 0 && (
        <section aria-labelledby="needs-title" className="overflow-clip rounded-xl border border-amber-300 bg-card shadow-sm dark:border-amber-800">
            <h2 id="needs-title" className="flex items-center gap-2 bg-amber-100 px-4 py-2.5 font-semibold text-amber-900 dark:bg-amber-950 dark:text-amber-200 sm:px-5">
                <RotateCcw aria-hidden="true" className="size-4 shrink-0" />
                Needs to take again ({needs.length})
            </h2>
            <ul>{needs.map((need) => <Need key={need.title} need={need} onAdd={onAdd} onUndo={onUndo} />)}</ul>
        </section>
    );
}
