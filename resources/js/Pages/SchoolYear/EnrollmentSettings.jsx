import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { cn } from '@/Lib/Utils';
import { daysBetween, formatDay } from '@/Pages/InstructorDashboard/dashboardUtils';
import { CalendarDays, Pause, Play } from 'lucide-react';
import { getEnrollmentStatus, getEnrollmentStatusClass } from './schoolYearUtils';
import { SettingsSection } from './SettingsSection';

const day = (date, options) => formatDay(date, { weekday: undefined, month: 'long', ...options });

const LOOK = {
    Scheduled: { bar: 'bg-blue-500', badge: ({ start_date: starts }) => `Opens ${day(starts)}` },
    Open: { bar: 'bg-emerald-500', badge: ({ end_date: ends }) => `Open until ${day(ends)}` },
    Paused: { bar: 'bg-amber-500', badge: () => 'Paused' },
    Closed: { bar: 'bg-muted-foreground/40', badge: () => 'Closed' },
};

/** Where today is on the bar: before (0), in (1) or after (2) the enrollment dates, and how far into that part. */
function position({ start_date: starts, end_date: ends, status_date: today }) {
    if (today < starts) return [0, Math.max(15, 90 - daysBetween(today, starts) * 3)];
    if (today > ends) return [2, Math.min(85, 10 + daysBetween(ends, today) * 3)];

    return [1, ((daysBetween(starts, today) + 0.5) / (daysBetween(starts, ends) + 1)) * 100];
}

/** Enrollment goes by its dates. Here the registrar can pause it, and see where it is now. */
export function EnrollmentSettings({ schoolYear, onPause, onEditDates }) {
    const status = getEnrollmentStatus(schoolYear);
    const look = LOOK[status];
    const isPaused = status === 'Paused';
    const isClosed = status === 'Closed';
    const [part, left] = position(schoolYear);

    return (
        <SettingsSection
            title="Enrollment"
            text={isPaused ? 'Nobody can be enrolled until you continue it.'
                : isClosed ? `It ended on ${day(schoolYear.end_date, { year: 'numeric' })}. To open it again, give it a later last day.`
                    : 'Opens and closes by itself on these dates.'}
            aside={<Badge variant="outline" className={cn('shrink-0 whitespace-nowrap', getEnrollmentStatusClass(status))}>{look.badge(schoolYear)}</Badge>}
        >
            <div className="mt-8 flex gap-1 text-[13px] leading-5">
                {['min-w-[5.25rem] flex-1', 'min-w-0 flex-[2.4]', 'min-w-0 flex-1'].map((width, index) => (
                    <div key={index} className={width}>
                        <div className={cn('relative h-2 rounded-full', index === 1 ? look.bar : 'bg-muted-foreground/25')}>
                            {index === part && (
                                <span className="absolute top-1/2 size-4 -translate-x-1/2 -translate-y-1/2 rounded-full border-[3px] border-foreground bg-background" style={{ left: `${left}%` }}>
                                    <span className="absolute bottom-full left-1/2 mb-0.5 -translate-x-1/2 text-xs font-medium">Today</span>
                                </span>
                            )}
                        </div>
                        <div className="mt-2 flex flex-wrap justify-between gap-x-2">
                            {index === 0 && <span className="text-muted-foreground">Not open yet</span>}
                            {index === 1 && <><span>{day(schoolYear.start_date)}</span><span>{day(schoolYear.end_date)}</span></>}
                            {index === 2 && <span className="ml-auto text-muted-foreground">Closed</span>}
                        </div>
                    </div>
                ))}
            </div>
            <div className="mt-4 flex flex-wrap gap-2">
                {!isClosed && (
                    <Button type="button" size="sm" variant={isPaused ? 'default' : 'outline'} onClick={() => onPause(!isPaused)}>
                        {isPaused ? <Play aria-hidden="true" /> : <Pause aria-hidden="true" />}
                        {isPaused ? 'Continue enrollment' : 'Pause enrollment'}
                    </Button>
                )}
                <Button type="button" size="sm" variant="outline" onClick={onEditDates}>
                    <CalendarDays aria-hidden="true" />
                    Change the dates
                </Button>
            </div>
        </SettingsSection>
    );
}
