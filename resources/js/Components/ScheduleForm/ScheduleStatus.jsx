import { CircleCheck } from 'lucide-react';
import { statusOf } from '@/Lib/scheduleProgress';
import { cn } from '@/Lib/Utils';
import { MESSAGES } from './tones';

const LOOKS = { complete: cn('font-medium', MESSAGES.good), started: 'font-medium' };

/** Where the schedule of a section stands and what it still needs, with a button for it next to that. */
export default function ScheduleStatus({ schedule, button, className }) {
    const { state, text, needs, gened } = statusOf(schedule);
    const lines = [
        state === 'started' && { line: `Needs ${needs}`, look: cn('font-medium', MESSAGES.warn) },
        gened && { line: gened, look: cn('text-muted-foreground', state === 'complete' && 'pl-[1.375rem]') },
    ].filter(Boolean);

    return (
        <div className={cn('text-sm leading-snug', button && 'grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-2', className)}>
            <p className={cn('flex items-center gap-1.5', LOOKS[state] ?? 'text-muted-foreground')}>
                {state === 'complete' && <CircleCheck className="size-4 shrink-0" aria-hidden="true" />} {text}
            </p>
            {/* Next to all lines or, where there is little room, only to the first one. */}
            {button && <div className={cn(lines.length && '[@container(min-width:34rem)]:row-span-3')}>{button}</div>}
            {lines.map(({ line, look }) => (
                <p key={line} className={cn('col-span-2 text-xs [@container(min-width:34rem)]:col-span-1', look)}>{line}</p>
            ))}
        </div>
    );
}
