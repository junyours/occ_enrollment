import { ListChecks, ListX, Minus, RotateCcw } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { passedIn, toneOf, whyNot } from '@/Lib/enrollList';
import { scheduleText } from '@/Lib/studentNeeds';
import { cn } from '@/Lib/Utils';
import { ClassIssues } from '../EnrollmentChecks';

export const units = (count) => `${count} ${count === 1 ? 'unit' : 'units'}`;

// Blue is what will be saved, like the Enroll button. What was taken out stays in the background.
const BOXES = {
    plain: ['border bg-card shadow-sm', 'bg-muted/50'],
    main: ['border-2 border-primary bg-card shadow-sm', 'bg-blue-100 text-blue-900 dark:bg-blue-950 dark:text-blue-100'],
    out: ['border border-dashed border-gray-300 dark:border-zinc-700', 'text-muted-foreground'],
};

// A class that someone has to decide about, so that it is found without reading them all. On the subjects
// page also what was added, as the rest is saved already.
const ROWS = { warn: 'bg-amber-50 dark:bg-amber-950/40', stop: 'bg-red-50 dark:bg-red-950/40', added: 'bg-blue-50 dark:bg-blue-950/40' };

const Box = ({ id, kind, title, tag, action, children }) => (
    <section aria-labelledby={id} className={cn('overflow-clip rounded-xl', BOXES[kind][0])}>
        <div className={cn('flex min-h-12 flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-2 sm:px-5', BOXES[kind][1])}>
            <h2 id={id} className="flex items-center gap-2 font-semibold">
                {kind === 'main' && <ListChecks className="size-4 shrink-0" aria-hidden="true" />}
                {title}
                {tag}
            </h2>
            {action}
        </div>
        {children}
    </section>
);

/** One class: what it is, when it meets, and what can be done with it. */
function Row({ item, muted, about, tone = '', issues = [], children }) {
    return (
        <li className={cn('border-t px-4 py-2.5 sm:px-5', ROWS[toneOf(item, issues) || tone])}>
            <div className="flex items-center justify-between gap-3">
                <div className={cn('min-w-0', muted && 'text-muted-foreground')}>
                    <p className="font-medium leading-snug">{item.descriptive_title}</p>
                    <p className="text-[13px] text-muted-foreground">{scheduleText(item)}</p>
                    <p className="text-[13px] text-muted-foreground">{about}</p>
                </div>
                {children}
            </div>
            <ClassIssues issues={issues} className="mt-1" />
        </li>
    );
}

/**
 * What the student will be enrolled in, with one button for all that they passed already.
 * Only the classes of the section while no student is being enrolled. With `editing` they are the
 * subjects of a student who is enrolled already. Without `onTakeOut` they can only be viewed.
 */
export function ClassList({ sectionName, enrolling, editing, classes, check, tag, onTakeOut }) {
    const passed = editing ? [] : passedIn(classes, check.issuesOf);
    const title = editing ? 'Subjects' : enrolling ? 'Will be enrolled in' : `Classes of ${sectionName}`;

    return (
        <Box
            id="list-title"
            kind={enrolling ? 'main' : 'plain'}
            title={`${title} (${classes.length})`}
            tag={tag}
            action={passed.length > 0 && (
                <Button type="button" variant="outline" size="sm" className="border-amber-400 text-foreground dark:border-amber-700" disabled={!check.ready} onClick={() => onTakeOut(passed)}>
                    <ListX aria-hidden="true" />Take out the {passed.length === 1 ? 'one' : passed.length} already passed
                </Button>
            )}
        >
            {classes.length === 0 && <p className="border-t px-5 py-6 text-center text-sm text-muted-foreground">{editing ? 'No subjects.' : 'No classes yet.'}</p>}
            <ul>
                {classes.map((item) => (
                    <Row
                        key={item.id}
                        item={item}
                        issues={check.issuesOf(item.id)}
                        tone={editing && item.isAdded ? 'added' : ''}
                        about={[
                            item.subject_code,
                            (item.isAdded || item.is_own_section === false) && `with ${item.class_code}`,
                            units(item.credit_units),
                            item.student_count !== undefined && `${item.student_count} ${item.student_count === 1 ? 'student' : 'students'}`,
                        ].filter(Boolean).join(' · ')}
                    >
                        {onTakeOut && (
                            <Button type="button" variant="outline" size="sm" className="shrink-0" aria-label={`Take out ${item.descriptive_title}`} onClick={() => onTakeOut([{ item }])}>
                                <Minus aria-hidden="true" />Take out
                            </Button>
                        )}
                    </Row>
                ))}
            </ul>
        </Box>
    );
}

/** The classes that this student won't take, of the section or of what they had. */
export function TakenOut({ items, classes, onPutBack }) {
    if (items.length === 0) return null;

    // The others were there together with it before, so only what was added can be in the way.
    const added = classes.filter(({ isAdded }) => isAdded);

    return (
        <Box id="out-title" kind="out" title={`Taken out (${items.length})`}>
            <ul>
                {items.map((item) => {
                    const why = whyNot(item, added);

                    return (
                        <Row key={item.id} item={item} muted about={item.why}>
                            {why ? <span className="max-w-36 shrink-0 text-right text-[13px] leading-snug text-red-700 dark:text-red-400">{why}</span> : (
                                <Button type="button" variant="outline" size="sm" className="shrink-0" aria-label={`Put back ${item.descriptive_title}`} onClick={() => onPutBack(item)}>
                                    <RotateCcw aria-hidden="true" />Put back
                                </Button>
                            )}
                        </Row>
                    );
                })}
            </ul>
        </Box>
    );
}
