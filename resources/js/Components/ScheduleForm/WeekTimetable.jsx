import { Fragment, useLayoutEffect, useRef, useState } from 'react';
import { DoorClosed, GraduationCap, User } from 'lucide-react';
import { Skeleton } from '@/Components/ui/skeleton';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/Components/ui/tooltip';
import {
    DAYS, DAY_END, DAY_START, STEP,
    blocksOf, busyText, dayMoved, dragged, freeSpans, movedTo, overlap, timeText,
} from '@/Lib/scheduleForm';
import { cn } from '@/Lib/Utils';
import { BLOCKS, PARTS } from './tones';

const ICONS = { section: GraduationCap, room: DoorClosed, instructor: User };
// Whether a busy time is the section's, the room's or the instructor's, always in this order.
const partsOf = (row) => Object.keys(ICONS).filter((part) => row.parts.includes(part));

const HOURS = Array.from({ length: (DAY_END - DAY_START) / 60 }, (_, i) => DAY_START + i * 60);
const percent = (minutes) => `${(minutes / (DAY_END - DAY_START)) * 100}%`;

// Where something is drawn. `left` and `width` are parts of its day's column.
const place = (day, { start, end }, left = 0, width = 1) => {
    const [from, to] = [start, end].map((minutes) => Math.min(Math.max(minutes, DAY_START), DAY_END));

    return {
        top: `calc(${percent(from - DAY_START)} + 1px)`,
        height: `calc(${percent(to - from)} - 1px)`,
        left: `calc(${((DAYS.indexOf(day) + left) / DAYS.length) * 100}% + 2px)`,
        width: `calc(${(width / DAYS.length) * 100}% - 4px)`,
    };
};

// What stands in for the busy times while they load: a day, from and to these hours.
const LOADING = [['Monday', 8, 11], ['Tuesday', 13, 14.5], ['Wednesday', 9, 10.5], ['Thursday', 13, 14.5], ['Friday', 10, 13]];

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

// "Networking (BSIT-2B)" on two lines.
const nameAndClass = (what) => what.match(/^(.*) \(([^()]*)\)$/)?.slice(1) ?? [what];

// The height of a line in a block. Where the week is tall, the text is larger.
const textOf = (height) => (height >= 600 ? { line: 16, className: 'text-xs leading-4' } : { line: 14, className: 'text-[11px] leading-[14px]' });

const timesText = ({ start, end }) => [start, end].map((minutes) => timeText(minutes).slice(0, -3)).join(' - ');

// How many lines fit in a block, less the space between two blocks and their borders.
// None in one that is lower than a line.
const linesIn = ({ start, end }, height) => {
    const pixels = ((Math.min(end, DAY_END) - Math.max(start, DAY_START)) / (DAY_END - DAY_START)) * height;
    const { line } = textOf(height);

    return pixels < line ? 0 : Math.max(1, Math.floor((pixels - 5) / line));
};

// Whole lines only, so that none is cut through the middle.
const Lines = ({ span, height, children }) => (
    <div style={{ height: linesIn(span, height) * textOf(height).line }} className={cn('overflow-hidden', textOf(height).className)}>
        {children}
    </div>
);

const Icons = ({ parts = [] }) => parts.map((part) => {
    const Icon = ICONS[part];
    return <Icon key={part} strokeWidth={2.5} className={cn('mr-0.5 inline size-3 rounded-[3px] p-px align-[-2px]', PARTS[part])} aria-hidden="true" />;
});

// A name over more lines. A word that is too long for a line ends in dots.
const Words = ({ text }) => text.split(' ').map((word, i) => (
    <Fragment key={i}>{i > 0 && ' '}<span className="inline-block max-w-full truncate align-bottom">{word}</span></Fragment>
));

// One class: its name on as many lines as fit, then the section, and the time if there is room left.
const OneClass = ({ parts, name, code, span, height }) => {
    const lines = linesIn(span, height);

    return (
        <Lines span={span} height={height}>
            {lines > 2
                ? <p className="line-clamp-2" style={{ WebkitLineClamp: lines - 1 }}><Words text={name} /></p>
                : <p className="truncate">{lines === 1 && <Icons parts={parts} />}{name}</p>}
            <p className="truncate font-normal"><Icons parts={parts} />{code ?? timesText(span)}</p>
            {code && <p className="truncate">{timesText(span)}</p>}
        </Lines>
    );
};

// Three or more classes at the same time, on one or two lines each. Those in the way are
// bold, and come first when there is no room for all. The block is narrow then, so the
// name goes before the time.
const ManyClasses = ({ rows, met, span, height }) => {
    const lines = linesIn(span, height);
    const shown = lines >= rows.length ? rows : [...met, ...rows.filter((row) => !met.includes(row))].slice(0, Math.max(lines - 1, 0));
    const weight = (row) => met.includes(row) && 'font-semibold';

    return (
        <Lines span={span} height={height}>
            {shown.map((row) => {
                const [name, code] = nameAndClass(row.what);

                return lines >= rows.length * 2 ? (
                    <div key={row.id} className={cn(weight(row))}>
                        <p className="truncate">{name}</p>
                        <p className="truncate"><Icons parts={partsOf(row)} />{code} {timesText(row)}</p>
                    </div>
                ) : (
                    <p key={row.id} className={cn('truncate', weight(row))}><Icons parts={partsOf(row)} />{met.length === 0 && timesText(row)} {name}</p>
                );
            })}
            {shown.length < rows.length && <p className="truncate">{shown.length ? `and ${rows.length - shown.length} more` : `${rows.length} classes`}</p>}
        </Lines>
    );
};

const Busy = ({ day, block, height }) => {
    const { rows, met, lane, width } = block;
    const tone = met.some((row) => !row.warnsOnly) ? 'stop' : met.length ? 'warn' : 'busy';
    const [name, code] = nameAndClass(rows[0].what);

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <div
                    style={place(day, block, lane * width, width)}
                    className={cn('absolute cursor-default overflow-hidden rounded px-1', BLOCKS[tone])}
                >
                    {rows.length > 1
                        ? <ManyClasses rows={rows} met={met} span={block} height={height} />
                        : <OneClass parts={partsOf(rows[0])} name={name} code={code} span={block} height={height} />}
                </div>
            </TooltipTrigger>
            <TooltipContent className="max-w-sm">
                {rows.map((row) => <p key={row.id}>{busyText(row)}</p>)}
            </TooltipContent>
        </Tooltip>
    );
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
    const [height, setHeight] = useState(330);
    const pressedFree = useRef(false);
    const [drag, setDrag] = useState(null); // { pointer, y, day, byEdge, from }

    // How tall the week is drawn decides how much fits in a block.
    useLayoutEffect(() => {
        if (!area.current) return;

        const observer = new ResizeObserver(() => area.current && setHeight(area.current.clientHeight));
        observer.observe(area.current);
        return () => observer.disconnect();
    }, [!busy]);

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

                    <div aria-hidden="true" className="relative text-[11px] text-muted-foreground">
                        {HOURS.slice(1).map((hour) => (
                            <span key={hour} style={{ top: percent(hour - DAY_START) }} className="absolute right-2 -translate-y-1/2 whitespace-nowrap">
                                {timeText(hour).replace(':00', '')}
                            </span>
                        ))}
                    </div>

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
                            <div aria-hidden="true" className="pointer-events-none absolute inset-0 flex flex-col">
                                {HOURS.map((hour) => <div key={hour} className="flex-1 border-t" />)}
                            </div>
                            <div className="pointer-events-none absolute inset-0 grid grid-cols-7">
                                {DAYS.map((day) => {
                                    const taken = busy.filter((row) => row.days.includes(day));

                                    return (
                                        <div
                                            key={day}
                                            role="img"
                                            aria-label={`${day}: ${taken.length ? `busy with ${taken.map(busyText).join('; ')}` : 'not busy'}`}
                                            className="border-l"
                                        />
                                    );
                                })}
                            </div>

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
                        <div role="status" aria-label="Loading the schedules" className={cn('relative rounded border', size)}>
                            {LOADING.map(([day, from, to]) => <Skeleton key={day} className="absolute" style={place(day, { start: from * 60, end: to * 60 })} />)}
                        </div>
                    ) : (
                        <div className={cn(size, 'rounded border bg-muted')} />
                    )}
                </div>
            </div>
        </TooltipProvider>
    );
}
