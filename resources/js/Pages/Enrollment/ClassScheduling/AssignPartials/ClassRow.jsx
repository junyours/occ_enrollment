import { MESSAGES } from '@/Components/ScheduleForm/tones';
import { Checkbox } from '@/Components/ui/checkbox';
import { meetingText } from '@/Lib/assignInstructors';
import { cn } from '@/Lib/Utils';

/** The sections of a subject. How wide this list is decides how its rows look, not how wide the window is. */
export const ClassRows = ({ children }) => <ul className="space-y-1.5 [container-type:inline-size]">{children}</ul>;

/**
 * A class of the subject: its section, when it meets and who teaches it. With an instructor
 * chosen, its box gives them the class. `status` says whether they are free then, or who had
 * the class before a change.
 */
export function ClassRow({ cls, instructor, status, isTheirs, isChanged, canEdit, disabled, onToggle }) {
    return (
        <li>
            <label
                className={cn(
                    'flex items-start gap-3 rounded-lg border bg-card px-3 py-2.5 text-sm shadow-sm transition-colors',
                    isChanged && 'border-blue-300 bg-blue-50 dark:border-blue-800 dark:bg-blue-950/40',
                    canEdit && !disabled && 'cursor-pointer hover:border-primary/50',
                )}
            >
                {canEdit && <Checkbox checked={isTheirs} disabled={disabled} onCheckedChange={onToggle} className="mt-px size-[1.125rem]" />}

                <span
                    className={cn(
                        'grid min-w-0 flex-1 grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-0.5',
                        "[grid-template-areas:'section_status'_'time_time'_'instructor_instructor']",
                        "[@container(min-width:26rem)]:[grid-template-areas:'section_status'_'time_instructor']",
                        "[@container(min-width:52rem)]:[grid-template-areas:'section_time_instructor_status']",
                        '[@container(min-width:52rem)]:grid-cols-[minmax(0,1.1fr)_minmax(0,2fr)_minmax(0,1.2fr)_minmax(0,1.3fr)]',
                    )}
                >
                    <span className="font-medium [grid-area:section]">{cls.section}</span>
                    <span className="text-muted-foreground [grid-area:time]">
                        {cls.schedules.map((schedule, i) => (
                            <span key={i} className="block">{[meetingText(schedule), schedule.room].filter(Boolean).join(' · ')}</span>
                        ))}
                    </span>
                    <span className={cn('[grid-area:instructor] [@container(min-width:26rem)]:text-right [@container(min-width:52rem)]:text-left', !instructor && 'text-muted-foreground')}>{instructor ?? 'TBA'}</span>
                    {status && <span className={cn('text-right text-xs leading-5 [grid-area:status]', status.tone === 'changed' ? 'font-medium text-primary' : MESSAGES[status.tone])}>{status.text}</span>}
                </span>
            </label>
        </li>
    );
}
