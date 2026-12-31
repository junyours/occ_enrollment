// What the week of the schedule form and the week of the section planner are drawn with.
import { Fragment, useLayoutEffect, useState } from 'react';
import { DoorClosed, GraduationCap, User } from 'lucide-react';
import { Skeleton } from '@/Components/ui/skeleton';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/Components/ui/tooltip';
import { DAYS, DAY_END, DAY_START, busyText, timeText } from '@/Lib/scheduleForm';
import { cn } from '@/Lib/Utils';
import { BLOCKS, PARTS } from './tones';

export const ICONS = { section: GraduationCap, room: DoorClosed, instructor: User };
// Whether a busy time is the section's, the room's or the instructor's, always in this order.
const partsOf = (row) => Object.keys(ICONS).filter((part) => row.parts.includes(part));

const HOURS = Array.from({ length: (DAY_END - DAY_START) / 60 }, (_, i) => DAY_START + i * 60);
const percent = (minutes) => `${(minutes / (DAY_END - DAY_START)) * 100}%`;

// Where something is drawn. `left` and `width` are parts of its day's column.
export const place = (day, { start, end }, left = 0, width = 1) => {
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

// "Networking (BSIT-2B)" on two lines.
const nameAndClass = (what) => what.match(/^(.*) \(([^()]*)\)$/)?.slice(1) ?? [what];

// The height of a line in a block. Where the week is tall, the text is larger.
export const textOf = (height) => (height >= 600 ? { line: 16, className: 'text-xs leading-4' } : { line: 14, className: 'text-[11px] leading-[14px]' });

export const timesText = ({ start, end }) => [start, end].map((minutes) => timeText(minutes).slice(0, -3)).join(' - ');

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
export const OneClass = ({ parts, name, code, span, height }) => {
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

export const Busy = ({ day, block, height, className }) => {
    const { rows, met, lane, width } = block;
    const tone = met.some((row) => !row.warnsOnly) ? 'stop' : met.length ? 'warn' : 'busy';
    const [name, code] = nameAndClass(rows[0].what);

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <div
                    style={place(day, block, lane * width, width)}
                    className={cn('absolute cursor-default overflow-hidden rounded px-1', BLOCKS[tone], className)}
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

// The hours next to the week.
export const Hours = () => (
    <div aria-hidden="true" className="relative text-[11px] text-muted-foreground">
        {HOURS.slice(1).map((hour) => (
            <span key={hour} style={{ top: percent(hour - DAY_START) }} className="absolute right-2 -translate-y-1/2 whitespace-nowrap">
                {timeText(hour).replace(':00', '')}
            </span>
        ))}
    </div>
);

// The lines of the hours and the days, behind the blocks. `labelOf` says what is on a day.
export const Grid = ({ labelOf }) => (
    <>
        <div aria-hidden="true" className="pointer-events-none absolute inset-0 flex flex-col">
            {HOURS.map((hour) => <div key={hour} className="flex-1 border-t" />)}
        </div>
        <div className="pointer-events-none absolute inset-0 grid grid-cols-7">
            {DAYS.map((day) => <div key={day} role="img" aria-label={`${day}: ${labelOf(day)}`} className="border-l" />)}
        </div>
    </>
);

// While the schedules load.
export const WeekSkeleton = ({ className }) => (
    <div role="status" aria-label="Loading the schedules" className={cn('relative rounded border', className)}>
        {LOADING.map(([day, from, to]) => <Skeleton key={day} className="absolute" style={place(day, { start: from * 60, end: to * 60 })} />)}
    </div>
);

// How tall the week is drawn, which decides how much fits in a block.
export function useHeight(area, isShown) {
    const [height, setHeight] = useState(330);

    useLayoutEffect(() => {
        if (!area.current) return;

        const observer = new ResizeObserver(() => area.current && setHeight(area.current.clientHeight));
        observer.observe(area.current);
        return () => observer.disconnect();
    }, [isShown]);

    return height;
}
