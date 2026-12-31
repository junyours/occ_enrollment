import { useRef, useState } from 'react';
import { TooltipProvider } from '@/Components/ui/tooltip';
import {
    DAYS, DAY_END, DAY_START, STEP,
    blocksOf, busyText, dayMoved, dragged, freeSpans, movedTo, overlap,
} from '@/Lib/scheduleForm';
import { cn } from '@/Lib/Utils';
import { BLOCKS, PARTS } from './tones';
import { Busy, Grid, Hours, ICONS, OneClass, WeekSkeleton, place, useHeight } from './weekParts';

// How the busy times of a day are drawn beside this class. Where they are in its way, they
// take the left `share` of the column and this class the rest, each about as wide.
const layoutOf = (rows, meeting) => {
    const blocks = blocksOf(rows).map((block) => ({ ...block, met: meeting ? block.rows.filter((row) => overlap(row, meeting)) : [] }));
    const hit = blocks.filter((block) => block.met.length);
    const lanes = Math.max(0, ...hit.map((block) => block.lanes));
    const share = lanes / (lanes + 1);

    return {
        share,
        // Those side by side stay side by side, also when only one of them is in the way.
        blocks: blocks.map((block) => ({ ...block, width: (hit.some(({ group }) => group === block.group) ? share : 1) / block.lanes })),
    };
};

/**
 * The week with the times that are taken for this section, room and instructor, and
 * this class over it. The class can be dragged to another time or day, made longer
 * by its bottom edge, or placed by clicking a free spot. The fields and the day
 * buttons do the same from the keyboard.
 */
export default function WeekTimetable({
    name,
    meeting,            // { days, start, end } of this class
    isTimed,            // whether its day and time are set
    busy,               // the busy times, each with the `parts` it shares with this class, or nothing yet
    isLoading,
    fills,              // whether it takes all the height that is left, in full screen
    labels,             // what the section, room and instructor are called
    dayLocked,
    timeLocked,
    corner,             // the button in front of the days
    dayButtons,
    dayNote,            // what the days were, once they are changed
    onPlace,
}) {
    const size = fills ? 'min-h-[280px]' : 'h-[330px]';
    const area = useRef(null);
    const height = useHeight(area, !!busy);
    const pressedFree = useRef(false);
    const [drag, setDrag] = useState(null); // { pointer, y, day, byEdge, from }

    const { days, start, end } = meeting;
    const layouts = Object.fromEntries(DAYS.map((day) => [day, layoutOf(
        (busy ?? []).filter((row) => row.days.includes(day)),
        isTimed && days.includes(day) && { ...meeting, days: [day] },
    )]));
    const canMove = !dayLocked || !timeLocked;
    // Without a time there is nothing to put on another day.
    const canPlace = !!busy && canMove && (isTimed || !timeLocked);

    // The days this class would have on this day, or nothing when it can't go there.
    const daysOn = (day) => {
        const now = drag?.from.days ?? days;

        if (now.includes(day)) return now;
        if (dayLocked) return null;
        if (drag) return dayMoved(now, drag.day, day);
        return now.length > 1 ? null : [day];
    };

    const showsFree = canPlace && (drag ? !drag.byEdge : !isTimed);
    const freeOn = (day) => {
        const there = showsFree && daysOn(day);
        return there ? freeSpans(busy, { ...meeting, days: there }, timeLocked ? [start] : undefined) : [];
    };

    const change = (next) => {
        const isSame = isTimed && next.start === start && next.length === end - start && next.days.join() === days.join();
        if (!isSame) onPlace(next);
    };

    const spotAt = (event) => {
        const box = event.currentTarget.getBoundingClientRect();
        const column = Math.floor(((event.clientX - box.left) / box.width) * DAYS.length);

        return {
            day: DAYS[Math.min(Math.max(column, 0), DAYS.length - 1)],
            minutes: DAY_START + ((event.clientY - box.top) / box.height) * (DAY_END - DAY_START),
        };
    };

    const press = (event) => {
        pressedFree.current = event.target === event.currentTarget;

        const block = event.target.closest('[data-day]');
        if (!block || !canMove || drag || event.button !== 0) return;

        event.currentTarget.setPointerCapture(event.pointerId);
        setDrag({ pointer: event.pointerId, y: event.clientY, day: block.dataset.day, byEdge: 'edge' in event.target.dataset, from: meeting });
    };

    const move = (event) => {
        // Another finger or the mouse does not move it.
        if (event.pointerId !== drag?.pointer) return;

        const { from, byEdge } = drag;
        const minutes = ((event.clientY - drag.y) / event.currentTarget.clientHeight) * (DAY_END - DAY_START);

        change({
            days: byEdge ? from.days : daysOn(spotAt(event).day) ?? from.days,
            ...dragged(from, timeLocked ? 0 : minutes, byEdge),
        });
    };

    const drop = (event) => {
        if (event.pointerId === drag?.pointer) setDrag(null);
    };

    const click = (event) => {
        // Only a click that starts and ends on a free spot.
        if (!canPlace || !pressedFree.current || event.target !== event.currentTarget) return;

        const { day, minutes } = spotAt(event);
        const there = daysOn(day);
        if (!there) return;

        change({ days: there, ...(timeLocked ? { start, length: end - start } : movedTo(Math.floor(minutes / STEP) * STEP, end - start)) });
    };

    const hint = !busy || !canMove ? null
        : isTimed ? 'Drag the blue block to see in green where it fits, or click a free spot.'
            : canPlace && 'Green is where it fits.';

    return (
        <TooltipProvider delayDuration={150}>
            <div data-guide="week" className={cn('select-none', fills && 'flex flex-1 flex-col')}>
                <div className="mb-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground">
                    <span>Busy:</span>
                    {Object.entries(ICONS).map(([part, Icon]) => (
                        <span key={part} className="inline-flex items-center gap-1.5">
                            <Icon className={cn('size-[18px] rounded p-[2.5px]', PARTS[part])} aria-hidden="true" /> {labels[part]}
                        </span>
                    ))}
                    {hint && <span>{hint}</span>}
                    {dayNote && <span className="ml-auto font-medium text-primary">{dayNote}</span>}
                </div>

                <div className={cn('grid grid-cols-[4.5rem_minmax(0,1fr)] gap-y-2', fills && 'flex-1 grid-rows-[auto_minmax(0,1fr)]')}>
                    <div data-guide="days" className="grid pr-1">{corner}</div>
                    <div data-guide="days" role="group" aria-label="Day" className="grid grid-cols-7 [&>*]:mx-0.5">{dayButtons}</div>

                    <Hours />

                    {busy ? (
                        <div
                            ref={area}
                            onPointerDown={press}
                            onPointerMove={move}
                            onPointerUp={drop}
                            onLostPointerCapture={drop}
                            onClick={click}
                            className={cn('relative border-b border-r', size, canPlace && 'cursor-pointer', drag && (drag.byEdge ? 'cursor-ns-resize' : 'cursor-grabbing'))}
                        >
                            <Grid
                                labelOf={(day) => {
                                    const taken = busy.filter((row) => row.days.includes(day));
                                    return taken.length ? `busy with ${taken.map(busyText).join('; ')}` : 'not busy';
                                }}
                            />

                            {DAYS.flatMap((day) => freeOn(day).map((span) => (
                                <div
                                    key={`${day}-${span.start}`}
                                    style={place(day, span)}
                                    className={cn('pointer-events-none absolute rounded', BLOCKS.free)}
                                />
                            )))}

                            {DAYS.flatMap((day) => layouts[day].blocks.map((block) => (
                                <Busy key={`${day}-${block.rows[0].id}`} day={day} block={block} height={height} />
                            )))}

                            {isTimed && days.map((day, i) => {
                                const { share } = layouts[day];

                                return (
                                    <div
                                        // By its place, so that it stays the same block while it is dragged to another day.
                                        key={i}
                                        data-day={day}
                                        style={place(day, meeting, share, 1 - share)}
                                        className={cn(
                                            'absolute z-10 rounded font-medium', BLOCKS.mine,
                                            canMove && 'touch-none',
                                            canMove && !drag && 'cursor-grab hover:bg-blue-200 dark:hover:bg-blue-900',
                                        )}
                                    >
                                        <div className="pointer-events-none h-full overflow-hidden px-1">
                                            <OneClass name={name} span={meeting} height={height} />
                                        </div>
                                        {!timeLocked && (
                                            <span data-edge className={cn('absolute inset-x-0 -bottom-2 h-3 touch-none', !drag && 'cursor-ns-resize')}>
                                                <span className="pointer-events-none absolute bottom-1 left-1/2 h-1.5 w-6 -translate-x-1/2 rounded-full bg-primary" />
                                            </span>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    ) : isLoading ? (
                        <WeekSkeleton className={size} />
                    ) : (
                        <div className={cn(size, 'rounded border bg-muted')} />
                    )}
                </div>
            </div>
        </TooltipProvider>
    );
}
