import { useRef } from 'react';
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/Components/ui/alert-dialog';
import { Button } from '@/Components/ui/button';
import { isFull, othersWithPlaces, placesNote } from '@/Lib/classPlaces';
import { scheduleText } from '@/Lib/studentNeeds';
import { cn } from '@/Lib/Utils';

/** "38 of 40, 2 places left" in the class search. On a red row (a conflict) it keeps the color of the row. */
export function ClassPlaces({ item, onRed }) {
    if (!(item.max_students > 0)) return item.student_count;

    const color = item.student_count > item.max_students ? 'text-red-700 dark:text-red-400' : 'text-amber-700 dark:text-amber-400';

    return (
        <span className="block whitespace-nowrap leading-snug">
            {item.student_count} of {item.max_students}
            <span className={cn('block text-xs', !onRed && (isFull(item) ? color : 'text-muted-foreground'))}>{placesNote(item)}</span>
        </span>
    );
}

// GenEd subjects can have over twenty classes.
const OTHERS = 5;

/** Asks before a student is added to a full class, and offers the classes of the same search that have places. */
export function FullClassDialog({ item, found, subjects, onClose, onAdd }) {
    // Kept while the window closes, so it doesn't go blank first.
    const last = useRef(item);
    if (item) last.current = item;
    const shown = last.current;
    if (!shown) return null;

    const others = othersWithPlaces(shown, found, subjects);
    const add = (chosen) => { onAdd(chosen); onClose(); };

    return (
        <AlertDialog open={item !== null} onOpenChange={(open) => !open && onClose()}>
            <AlertDialogContent className="max-h-[85dvh] overflow-y-auto">
                <AlertDialogHeader>
                    <AlertDialogTitle>{shown.class_code} is {placesNote(shown).replace('the limit', 'its limit').toLowerCase()}</AlertDialogTitle>
                    <AlertDialogDescription>
                        {shown.descriptive_title} has {shown.student_count} students for {shown.max_students} places. This student would be number {shown.student_count + 1}.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                {others.length > 0 ? (
                    <section className="space-y-2">
                        <h3 className="text-sm font-semibold">{others.length === 1 ? 'This class still has places' : 'These classes still have places'}</h3>
                        <ul className="divide-y rounded-lg border">
                            {others.slice(0, OTHERS).map((other) => (
                                <li key={other.id} className="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                                    <div className="min-w-0">
                                        <span className="font-medium">{other.class_code}</span>
                                        <span className="block text-[13px] text-muted-foreground">{scheduleText(other)}, {placesNote(other)}</span>
                                    </div>
                                    <Button type="button" variant="outline" size="sm" aria-label={`Add ${other.class_code} instead`} onClick={() => add(other)}>Add instead</Button>
                                </li>
                            ))}
                        </ul>
                        {others.length > OTHERS && <p className="text-[13px] text-muted-foreground">{others.length - OTHERS} more in the search.</p>}
                    </section>
                ) : (
                    <p className="text-sm">No other class of this subject has places and fits the student's schedule.</p>
                )}
                <AlertDialogFooter>
                    <AlertDialogCancel>Go back</AlertDialogCancel>
                    <AlertDialogAction onClick={() => add({ ...shown, addedFull: true })}>Add anyway</AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
