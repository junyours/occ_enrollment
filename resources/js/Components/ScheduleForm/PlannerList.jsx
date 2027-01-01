import { useEffect, useRef } from 'react';
import { CircleCheck, GripVertical } from 'lucide-react';
import { canPlace, isTimed, meetingText } from '@/Lib/sectionPlan';
import { daysText, timeText } from '@/Lib/scheduleForm';
import { progressOf, statusOf } from '@/Lib/scheduleProgress';
import { clashShort } from '@/Lib/studentClashes';
import { cn } from '@/Lib/Utils';

// What is in the way of a class, in short. The page says it in full once the class is picked.
const IN_THE_WAY = { section: 'Same time as another class', room: 'The room is taken', instructor: 'The instructor has a class' };

const whenText = ({ days, start, length }) => `${daysText(days)} ${timeText(start)} - ${timeText(start + length)}`;

const Group = ({ title, items, children }) => (
    <section className="space-y-1.5">
        <h3 className="flex items-center justify-between px-0.5 text-xs font-semibold text-muted-foreground">
            {title} {items.length > 0 && <span className="font-normal">{items.length}</span>}
        </h3>
        {children}
        {items.length > 0 && <ul className="space-y-1.5">{items.map((item) => <li key={item.key}>{item.card}</li>)}</ul>}
    </section>
);

/** How much of the section is done, as it is planned now. */
function Progress({ items }) {
    const progress = progressOf(items);
    const { done, total } = progress.own;
    const { state, text, gened } = statusOf(progress);

    return (
        <>
            <div aria-hidden="true" className="h-1.5 overflow-hidden rounded-full bg-border">
                <div
                    style={{ width: `${total && (done / total) * 100}%` }}
                    className="h-full rounded-full bg-primary transition-[width] motion-reduce:transition-none"
                />
            </div>
            <div className="text-xs text-muted-foreground">
                <p>{total && state !== 'complete' ? `${done} of ${total} have a time, room and instructor` : text}</p>
                {gened && <p>{gened}</p>}
            </div>
        </>
    );
}

/**
 * The classes of the section, next to its week: those without a time first, to click or to
 * drag to the week.
 */
export default function PlannerList({ heading, items, picked, locked, onPick }) {
    const list = useRef(null);
    // NSTP sections have schedules of their own, so those classes stay TBA here. The program's
    // own subjects come first: most GenEd subjects are scheduled by the GenEd office.
    const classes = [...items.filter((item) => !item.isNstp && !item.isGened), ...items.filter((item) => item.isGened)];

    useEffect(() => {
        list.current.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest' });
    }, [picked]);

    const card = (item) => {
        const { key, name, plan, missing } = item;
        const isPicked = key === picked;
        const isOn = isTimed(plan);

        return {
            key,
            card: (
                <button
                    type="button"
                    data-schedule={key}
                    aria-current={isPicked || undefined}
                    onClick={() => onPick(key)}
                    className={cn(
                        'flex w-full touch-pan-y select-none gap-1 rounded-md border bg-card py-2 pl-2.5 pr-1.5 text-left text-xs text-muted-foreground shadow-sm outline-none focus-visible:ring-2 focus-visible:ring-ring',
                        !isOn && canPlace(plan, locked) && 'cursor-grab active:cursor-grabbing',
                        isPicked ? 'border-primary bg-primary/10' : item.stop ? 'border-red-400 dark:border-red-700' : 'hover:border-primary/50 hover:bg-accent',
                    )}
                >
                    <span className="min-w-0 flex-1">
                        <span className="line-clamp-2 text-sm font-medium leading-snug text-foreground">{name}</span>
                        {item.type === 'second' && <span className="block italic">2nd schedule</span>}
                        <span className="block">
                            {item.isGened && <span className="mr-1.5 rounded bg-foreground/10 px-1 py-px text-[11px] font-medium">GenEd</span>}
                            {isOn ? whenText(plan) : meetingText(plan)}
                        </span>
                        {missing.length > 0 && <span className="block font-medium text-amber-700 dark:text-amber-400">TBA: {missing.join(', ')}</span>}
                        {item.stop && <span className="block font-medium text-red-700 dark:text-red-400">{IN_THE_WAY[item.stop.part]}</span>}
                        {item.students > 0 && !item.stop && <span className="block font-medium text-amber-700 dark:text-amber-400">{clashShort(item.students)}</span>}
                        {item.isChanged && <span className="block font-medium text-primary">Not saved yet</span>}
                    </span>
                    {!isOn && canPlace(plan, locked) && <GripVertical className="mt-0.5 size-4 shrink-0 opacity-50" aria-hidden="true" />}
                </button>
            ),
        };
    };

    const waiting = classes.filter(({ plan }) => !isTimed(plan));
    const placed = classes.filter(({ plan }) => isTimed(plan));
    const nstp = items.filter((item) => item.isNstp);

    return (
        <nav aria-label="Classes of this section" data-class-list className="flex w-72 shrink-0 flex-col border-r bg-muted/40">
            <div className="space-y-2 border-b px-4 py-3.5">
                {heading}
                <Progress items={items} />
            </div>

            <div ref={list} className="flex-1 space-y-4 overflow-y-auto p-3">
                <Group title="Not scheduled yet" items={waiting.map(card)}>
                    {classes.length > 0 && waiting.length === 0 && (
                        <p className="flex items-center gap-1.5 px-0.5 text-xs text-green-700 dark:text-green-400">
                            <CircleCheck className="size-4" aria-hidden="true" /> Every class has a time.
                        </p>
                    )}
                </Group>
                {placed.length > 0 && <Group title="On the week" items={placed.map(card)} />}
                {nstp.length > 0 && (
                    <Group
                        title="Set by NSTP"
                        items={nstp.map(({ key, name, plan }) => ({
                            key,
                            card: (
                                <div className="rounded-md border border-dashed px-2.5 py-2 text-xs text-muted-foreground">
                                    <span className="line-clamp-2 text-sm">{name}</span>
                                    {isTimed(plan) && whenText(plan)}
                                </div>
                            ),
                        }))}
                    />
                )}
            </div>
        </nav>
    );
}
