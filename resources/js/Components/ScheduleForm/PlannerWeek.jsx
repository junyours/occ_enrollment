import { useState } from 'react';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/Components/ui/tooltip';
import { DAYS, blocksOf, busyText, overlap, sideBySide } from '@/Lib/scheduleForm';
import { besides, isTimed, meetingOf } from '@/Lib/sectionPlan';
import { clashShort, studentsText } from '@/Lib/studentClashes';
import { cn } from '@/Lib/Utils';
import { BLOCKS, PARTS } from './tones';
import { Busy, Grid, Hours, ICONS, OneClass, WeekSkeleton, place, textOf, timesText, useHeight } from './weekParts';

const LEGEND = { own: 'Saved', changed: 'Not saved yet', free: 'Free' };

/**
 * The week of a section with all of its classes. For the one that is `picked` it also shows
 * the `times` where it can go, as buttons with how many students would have two classes, and when its room and instructor are `busy` in
 * other sections. While a class is dragged, `free` is every place where it fits. The dragging
 * is done around the week, by useClassDrag.
 */
export default function PlannerWeek({
    area,
    items,
    picked,             // the item, or nothing
    busy,               // or nothing while that loads
    times,
    free,
    dragging,           // the key of the class that is dragged
    canMove,            // whether an item can be dragged
    canStretch,         // whether the length of the picked one can change
    dayButtons,
    onPick,
    onPlace,
}) {
    const height = useHeight(area, !!busy);
    // Both days of a time light up together.
    const [pointed, setPointed] = useState(null);

    const onDay = (day) => {
        const own = items.filter(({ plan }) => isTimed(plan) && plan.days.includes(day)).map((item) => ({ item, ...meetingOf(item.plan), days: [day] }));
        const mine = own.find(({ item }) => item.key === picked?.key);
        const here = busy.filter((row) => row.days.includes(day));
        const met = here.filter((row) => mine && overlap(row, mine));

        return {
            // What is in the way of the picked class goes next to it, the rest where no class is.
            blocks: sideBySide([...own, ...met]),
            rest: blocksOf(here.filter((row) => !met.includes(row))).flatMap((block) => besides([block], own)),
        };
    };

    const block = (day, { row: { item, start, end }, lane, lanes }) => {
        const isPicked = item.key === picked?.key;
        const isMovable = canMove(item);
        // NSTP sets the time of its own classes. The list has the others for the Tab key.
        const [Box, uses] = item.isNstp ? ['div', {}]
            : ['button', { type: 'button', tabIndex: -1, 'data-schedule': item.key, 'data-day': day, onClick: () => onPick(item.key) }];

        return (
            // By its place in the week, so that it slides to its new time.
            <Tooltip key={`${item.key}-${item.plan.days.indexOf(day)}`}>
                <TooltipTrigger asChild>
                    <Box
                        {...uses}
                        style={place(day, { start, end }, lane / lanes, 1 / lanes)}
                        className={cn(
                            'absolute select-none rounded text-left font-medium outline-none transition-[top,left,width,height] duration-150 motion-reduce:transition-none',
                            BLOCKS[isPicked ? 'mine' : item.stop ? 'stop' : item.isChanged ? 'changed' : 'own'],
                            isPicked ? 'z-20' : 'z-10', !item.isNstp && 'hover:border-primary',
                            isMovable && 'touch-none',
                            isMovable && !dragging && 'cursor-grab',
                            dragging === item.key && 'opacity-90 shadow-lg',
                        )}
                    >
                        <span className="pointer-events-none block h-full overflow-hidden px-1">
                            <OneClass name={item.name} code={item.where} span={{ start, end }} height={height} />
                        </span>
                        {isPicked && canStretch && (
                            <span data-edge className={cn('absolute inset-x-0 -bottom-2 h-3 touch-none', !dragging && 'cursor-ns-resize')}>
                                <span className="pointer-events-none absolute bottom-1 left-1/2 h-1.5 w-6 -translate-x-1/2 rounded-full bg-primary" />
                            </span>
                        )}
                    </Box>
                </TooltipTrigger>
                <TooltipContent className="max-w-sm">
                    <p>{busyText({ what: item.name, ...meetingOf(item.plan) })}</p>
                    <p>{item.where}</p>
                </TooltipContent>
            </Tooltip>
        );
    };

    return (
        <TooltipProvider delayDuration={150}>
            <div className="flex flex-1 select-none flex-col">
                <div className="mb-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground">
                    {Object.entries(LEGEND).map(([tone, label]) => (
                        <span key={tone} className="inline-flex items-center gap-1.5">
                            <span className={cn('h-[18px] w-6 rounded', BLOCKS[tone])} aria-hidden="true" /> {label}
                        </span>
                    ))}
                    <span className="ml-2">Busy in another section:</span>
                    {[['room', 'Room'], ['instructor', 'Instructor']].map(([part, label]) => {
                        const Icon = ICONS[part];
                        return (
                            <span key={part} className="inline-flex items-center gap-1.5">
                                <Icon className={cn('size-[18px] rounded p-[2.5px]', PARTS[part])} aria-hidden="true" /> {label}
                            </span>
                        );
                    })}
                </div>

                <div className="grid flex-1 grid-cols-[4.5rem_minmax(0,1fr)] grid-rows-[auto_minmax(0,1fr)] gap-y-2">
                    <span />
                    <div role="group" aria-label="Day" className="grid h-9 grid-cols-7 items-center text-center text-[13px] font-medium [&>*]:mx-0.5">{dayButtons}</div>

                    <Hours />

                    {!busy ? <WeekSkeleton className="min-h-[280px]" /> : (
                        <div ref={area} className="relative min-h-[280px] border-b border-r">
                            <Grid
                                labelOf={(day) => items
                                    .filter(({ plan }) => isTimed(plan) && plan.days.includes(day))
                                    .map(({ name, plan }) => busyText({ what: name, ...meetingOf(plan) }))
                                    .join('; ') || 'no classes'}
                            />

                            {free.map((span) => (
                                <div key={`${span.day}-${span.start}`} style={place(span.day, span)} className={cn('absolute rounded', BLOCKS.free)} />
                            ))}

                            {times.flatMap((time) => time.days.map((day, i) => {
                                const id = `${time.days.join()}-${time.start}`;

                                return (
                                    <button
                                        key={`${id}-${day}`}
                                        type="button"
                                        // Its other day is the same button.
                                        tabIndex={i ? -1 : undefined}
                                        aria-hidden={i > 0 || undefined}
                                        aria-label={`${busyText({ what: `Put ${picked.name} on`, ...meetingOf(time) }).replace(' on,', ' on')}${time.students ? `. ${clashShort(time.students)}` : ''}`}
                                        onClick={() => onPlace(time)}
                                        onPointerEnter={() => setPointed(id)}
                                        onPointerLeave={() => setPointed(null)}
                                        onFocus={() => setPointed(id)}
                                        onBlur={() => setPointed(null)}
                                        style={place(day, meetingOf(time))}
                                        className={cn(
                                            'absolute overflow-hidden rounded px-1 text-green-800 outline-none dark:text-green-300', textOf(height).className,
                                            BLOCKS.free, pointed === id && 'border-solid bg-green-200 dark:bg-green-900',
                                        )}
                                    >
                                        {timesText(meetingOf(time))}
                                        {time.students > 0 && <span className="block truncate font-medium text-amber-700 dark:text-amber-400">{studentsText(time.students)}</span>}
                                    </button>
                                );
                            }))}

                            {DAYS.flatMap((day) => {
                                const { blocks, rest } = onDay(day);

                                return [
                                    ...rest.map((piece) => (
                                        <Busy
                                            key={`${day}-${piece.rows[0].id}-${piece.start}`}
                                            day={day}
                                            block={{ ...piece, met: [], width: 1 / piece.lanes }}
                                            height={height}
                                            // It goes on behind the class.
                                            className={cn(piece.isCutAbove && 'rounded-t-none border-t-0', piece.isCutBelow && 'rounded-b-none border-b-0')}
                                        />
                                    )),
                                    ...blocks.map((one) => (one.row.item ? block(day, one) : (
                                        <Busy
                                            key={`${day}-${one.row.id}`}
                                            day={day}
                                            block={{ rows: [one.row], met: [one.row], start: one.row.start, end: one.row.end, lane: one.lane, width: 1 / one.lanes }}
                                            height={height}
                                        />
                                    ))),
                                ];
                            })}
                        </div>
                    )}
                </div>
            </div>
        </TooltipProvider>
    );
}
