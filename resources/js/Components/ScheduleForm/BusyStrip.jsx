import { useRef } from 'react';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/Components/ui/tooltip';
import { DAY_END, DAY_START, STEP, busyText, dragged, movedTo, overlap } from '@/Lib/scheduleForm';
import { cn } from '@/Lib/Utils';
import { BARS } from './tones';

const TICKS = ['7 AM', '10 AM', '1 PM', '4 PM', '7 PM', '10 PM'];

const place = ({ start, end }) => {
    const [from, to] = [start, end].map((minutes) => Math.min(Math.max(minutes, DAY_START), DAY_END));
    const percent = (minutes) => `${(minutes / (DAY_END - DAY_START)) * 100}%`;

    return { left: percent(from - DAY_START), width: percent(to - from) };
};

const minutesIn = (pixels, lane) => (pixels / lane.clientWidth) * (DAY_END - DAY_START);

// When the section, room and instructor are busy on the chosen days, with this class over it.
// With `onTime`, the class can be moved here with the mouse or a finger. The Starts and Length
// fields do the same from the keyboard.
export default function BusyStrip({ heading, lanes, meeting, onTime }) {
    const drag = useRef(null);
    const canMove = meeting && !!onTime;

    const change = ({ start, length }) => {
        if (start !== meeting.start || length !== meeting.end - meeting.start) onTime({ start, length });
    };

    const clickLane = (event) => {
        // A click on a busy time is not a free spot.
        if (event.target !== event.currentTarget) return;

        const minutes = minutesIn(event.clientX - event.currentTarget.getBoundingClientRect().left, event.currentTarget);
        change(movedTo(DAY_START + Math.floor(minutes / STEP) * STEP, meeting.end - meeting.start));
    };

    const startDrag = (event) => {
        if (event.button !== 0) return;

        event.currentTarget.setPointerCapture(event.pointerId);
        drag.current = { x: event.clientX, from: meeting, byEdge: 'edge' in event.target.dataset };
    };

    const moveDrag = (event) => {
        if (!drag.current) return;

        const { x, from, byEdge } = drag.current;
        change(dragged(from, minutesIn(event.clientX - x, event.currentTarget.parentElement), byEdge));
    };

    const endDrag = () => {
        drag.current = null;
    };

    return (
        <TooltipProvider delayDuration={150}>
            <div data-guide="week" className="select-none space-y-1.5 text-xs text-muted-foreground">
                <div>
                    <p className="font-medium text-foreground">{heading}</p>
                    <p>
                        Grey: busy. Red: conflict. Blue box: this class.
                        {canMove && ' Drag it, or click a free spot, to change the time.'}
                    </p>
                </div>

                {lanes.map(({ label, rows, isTba }) => (
                    <div key={label} className="grid grid-cols-[4.5rem_minmax(0,1fr)] items-center gap-3">
                        <span className="truncate">{label}</span>
                        <div
                            role="img"
                            aria-label={`${label}: ${rows.length ? `busy with ${rows.map(busyText).join('; ')}` : 'not busy'}`}
                            onClick={canMove ? clickLane : undefined}
                            className={cn('relative h-8 rounded bg-muted sm:h-5', canMove && 'cursor-pointer')}
                        >
                            {rows.map((row) => {
                                const clashes = meeting && overlap(row, meeting);

                                return (
                                    <Tooltip key={row.id}>
                                        <TooltipTrigger asChild>
                                            <span
                                                style={place(row)}
                                                className={cn(
                                                    'absolute inset-y-0 cursor-default rounded-sm',
                                                    BARS[!clashes ? 'busy' : row.warnsOnly ? 'warn' : 'stop'],
                                                )}
                                            />
                                        </TooltipTrigger>
                                        <TooltipContent>{busyText(row)}</TooltipContent>
                                    </Tooltip>
                                );
                            })}
                            {meeting && !isTba && (
                                <span
                                    style={place(meeting)}
                                    onPointerDown={startDrag}
                                    onPointerMove={moveDrag}
                                    onPointerUp={endDrag}
                                    onLostPointerCapture={endDrag}
                                    className={cn(
                                        'absolute inset-y-0 rounded-sm', BARS.mine,
                                        canMove ? 'cursor-grab touch-none hover:bg-primary/15 active:cursor-grabbing active:bg-primary/25' : 'pointer-events-none',
                                    )}
                                >
                                    {canMove && <span data-edge className="absolute -inset-y-0.5 -right-2 w-3 cursor-ew-resize touch-none" />}
                                </span>
                            )}
                        </div>
                    </div>
                ))}

                <div aria-hidden="true" className="flex justify-between pl-[5.25rem]">
                    {TICKS.map((tick) => <span key={tick}>{tick}</span>)}
                </div>
            </div>
        </TooltipProvider>
    );
}
