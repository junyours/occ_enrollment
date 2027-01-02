import { useId } from 'react';
import DatePicker from '@/Components/DatePicker';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { cn } from '@/Lib/Utils';
import { daysBetween, formatDay } from '@/Pages/InstructorDashboard/dashboardUtils';
import { Check, CircleAlert, Pause, Play } from 'lucide-react';
import { datesNote, getEnrollmentStatus } from './schoolYearUtils';

const day = (date) => formatDay(date, { weekday: undefined, month: 'long' });

const BAR = { Scheduled: 'bg-blue-500', Open: 'bg-emerald-500', Paused: 'bg-amber-500', Closed: 'bg-muted-foreground/40' };

const TEXT = {
    Scheduled: 'Opens and closes by itself on these dates.',
    Open: 'Opens and closes by itself on these dates.',
    Paused: 'Nobody can be enrolled until you continue it.',
    Closed: 'It has ended. To open it again, give it a later last day.',
};

/** Where today is on the bar: before (0), in (1) or after (2) the enrollment dates, and how far into that part. */
function position({ start_date: starts, end_date: ends, status_date: today }) {
    if (today < starts) return [0, Math.max(15, 90 - daysBetween(today, starts) * 3)];
    if (today > ends) return [2, Math.min(85, 10 + daysBetween(ends, today) * 3)];

    return [1, ((daysBetween(starts, today) + 0.5) / (daysBetween(starts, ends) + 1)) * 100];
}

/** The enrollment dates as a bar with today on it. */
function DatesBar({ schoolYear }) {
    const [part, left] = position(schoolYear);

    return (
        <div className="mt-8 flex gap-1 text-[13px] leading-5">
            {['min-w-[5.25rem] flex-1', 'min-w-0 flex-[2.4]', 'min-w-0 flex-1'].map((width, index) => (
                <div key={index} className={width}>
                    <div className={cn('relative h-2 rounded-full', index === 1 ? BAR[getEnrollmentStatus(schoolYear)] : 'bg-muted-foreground/25')}>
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
    );
}

/**
 * Enrollment goes by its dates. Here the registrar can change them, and pause it. `newDates` are
 * the ones that are not saved yet, or null; the bar already shows them.
 */
export function EnrollmentSettings({ schoolYear, newDates, onChange, onSave, onCancel, onPause }) {
    const id = useId();
    const status = getEnrollmentStatus(schoolYear);
    const shown = newDates ? { ...schoolYear, ...newDates, enrollment_status: undefined } : schoolYear;
    const isReversed = shown.end_date < shown.start_date;
    const note = newDates && !isReversed && datesNote(schoolYear, newDates);

    return (
        <>
            <p className="text-[13px] leading-5 text-muted-foreground">{TEXT[status]}</p>
            {!isReversed && <DatesBar schoolYear={shown} />}
            <div className="mt-5 grid grid-cols-2 gap-3">
                {[['start_date', 'First day'], ['end_date', 'Last day']].map(([field, label]) => (
                    <div key={field} className="min-w-0 space-y-1.5">
                        <Label id={`${id}-${field}-label`} htmlFor={`${id}-${field}`}>{label}</Label>
                        <DatePicker
                            id={`${id}-${field}`}
                            labelledBy={`${id}-${field}-label`}
                            value={shown[field]}
                            onChange={(value) => onChange({ [field]: value })}
                            invalid={isReversed && field === 'end_date'}
                            aria-describedby={isReversed ? `${id}-reversed` : undefined}
                            required
                        />
                    </div>
                ))}
            </div>
            {isReversed && <p id={`${id}-reversed`} role="alert" className="mt-2 text-[13px] text-destructive">The last day must be on or after the first day.</p>}
            {note && (
                <p className="mt-3 flex items-start gap-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-[13px] leading-5 text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
                    <CircleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    {note}
                </p>
            )}
            <div className="mt-4 flex flex-wrap gap-2">
                {newDates ? (
                    <>
                        <Button type="button" size="sm" disabled={isReversed} onClick={onSave}><Check aria-hidden="true" />Save the dates</Button>
                        <Button type="button" size="sm" variant="outline" onClick={onCancel}>Cancel</Button>
                    </>
                ) : status !== 'Closed' && (
                    <Button type="button" size="sm" variant={status === 'Paused' ? 'default' : 'outline'} onClick={() => onPause(status !== 'Paused')}>
                        {status === 'Paused' ? <Play aria-hidden="true" /> : <Pause aria-hidden="true" />}
                        {status === 'Paused' ? 'Continue enrollment' : 'Pause enrollment'}
                    </Button>
                )}
            </div>
        </>
    );
}
