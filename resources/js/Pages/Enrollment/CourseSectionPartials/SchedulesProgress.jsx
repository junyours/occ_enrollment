import { CalendarRange, CircleCheck } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { nextSection, sectionName, sectionsOf, statusOf } from '@/Lib/scheduleProgress';
import { cn } from '@/Lib/Utils';

/** How many sections of the program have a complete schedule, and for its program head the one to plan next. */
export default function SchedulesProgress({ yearLevels, canPlan, onPlan }) {
    const sections = sectionsOf(yearLevels);
    const count = (...states) => sections.filter(({ schedule }) => states.includes(statusOf(schedule).state)).length;
    const complete = count('complete');
    const total = count('complete', 'started', 'untouched');
    if (!total) return null;

    const isDone = complete === total;
    const Icon = isDone ? CircleCheck : CalendarRange;
    const gened = (key) => sections.reduce((sum, { schedule }) => sum + schedule.gened[key], 0);
    const next = canPlan && nextSection(sections);
    const { state, needs } = next ? statusOf(next.schedule) : {};

    return (
        <Card className="flex flex-wrap items-center gap-x-4 gap-y-3 px-5 py-4">
            <span
                className={cn(
                    'grid size-10 shrink-0 place-items-center rounded-lg',
                    isDone ? 'bg-green-100 text-green-700 dark:bg-green-950 dark:text-green-400' : 'bg-primary/10 text-primary',
                )}
            >
                <Icon className="size-5" aria-hidden="true" />
            </span>

            <div className="min-w-0 flex-1 basis-64">
                <p className="text-sm font-medium">
                    {isDone && total > 1 ? 'All' : `${complete} of`} {total} {total === 1 ? 'section has' : 'sections have'} a complete schedule
                </p>
                <div aria-hidden="true" className="mt-2 h-1.5 max-w-md overflow-hidden rounded-full bg-border">
                    <div
                        style={{ width: `${(complete / total) * 100}%` }}
                        className={cn('h-full rounded-full transition-[width] motion-reduce:transition-none', isDone ? 'bg-green-600 dark:bg-green-500' : 'bg-primary')}
                    />
                </div>
                {gened('done') < gened('total') && (
                    <p className="mt-2 text-xs text-muted-foreground">
                        GenEd subjects are not counted here: {gened('done')} of {gened('total')} are done.
                    </p>
                )}
            </div>

            {next && (
                <div className="flex items-center gap-4">
                    <p className="text-sm text-muted-foreground lg:text-right">
                        Next: <span className="font-semibold text-foreground">{sectionName(next)}</span>
                        <span className="block text-xs">{state === 'started' ? `needs ${needs}` : 'not started'}</span>
                    </p>
                    <Button className="max-lg:hidden" onClick={() => onPlan(next)}>
                        {count('complete', 'started') ? 'Continue planning' : 'Start planning'}
                    </Button>
                </div>
            )}
        </Card>
    );
}
