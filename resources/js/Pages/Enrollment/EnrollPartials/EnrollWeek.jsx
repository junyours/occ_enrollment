import { useRef } from 'react';
import { DAYS, dayShort, sideBySide } from '@/Lib/scheduleForm';
import { toneOf, weekOf } from '@/Lib/enrollList';
import { scheduleText } from '@/Lib/studentNeeds';
import { cn } from '@/Lib/Utils';
import { BLOCKS } from '@/Components/ScheduleForm/tones';
import { Grid, Hours, OneClass, place, useHeight } from '@/Components/ScheduleForm/weekParts';

// The colors of the lists beside it. Without a student they are only the section's classes, in white.
const KINDS = [['changed', 'Will be enrolled in'], ['warn', 'Has a warning'], ['stop', "Can't be added"]];

/** The week of the student with the classes of the list, so that staff see what is still free. */
export function EnrollWeek({ classes, enrolling, issuesOf, className }) {
    const area = useRef(null);
    const height = useHeight(area, true);
    const kindOf = (item) => toneOf(item, issuesOf(item.id)) || (enrolling ? 'changed' : 'own');
    const meets = weekOf(classes);
    const on = (day) => meets.filter((meeting) => meeting.day === day);
    const without = classes.filter((item) => !meets.some((meeting) => meeting.item === item)).length;
    const kinds = KINDS.filter(([kind]) => classes.some((item) => kindOf(item) === kind));

    return (
        <div>
            <div className="grid grid-cols-[2.75rem_minmax(0,1fr)] pr-3">
                <span />
                <div aria-hidden="true" className="grid grid-cols-7 pb-1 text-center text-xs text-muted-foreground">
                    {DAYS.map((day) => <span key={day}>{dayShort(day)}</span>)}
                </div>
                <Hours />
                <div ref={area} className={cn('relative border-b border-r', className)}>
                    <Grid labelOf={(day) => on(day).map(({ item }) => item.descriptive_title).join(', ') || 'nothing'} />
                    {DAYS.flatMap((day) => sideBySide(on(day)).map(({ row, lane, lanes }) => (
                        <div
                            key={`${day}-${row.item.id}-${row.start}`}
                            title={`${row.item.descriptive_title}, ${scheduleText(row.item)}`}
                            style={place(day, row, lane / lanes, 1 / lanes)}
                            className={cn('absolute cursor-default overflow-hidden rounded px-0.5', BLOCKS[kindOf(row.item)])}
                        >
                            {/* The code first: the columns are too narrow for most names. */}
                            <OneClass name={row.item.subject_code} code={row.item.descriptive_title} span={row} height={height} />
                        </div>
                    )))}
                </div>
            </div>
            <div className="flex flex-wrap gap-x-4 gap-y-1 px-4 pt-2 text-xs text-muted-foreground">
                {kinds.length > 1 && kinds.map(([kind, name]) => (
                    <span key={kind} className="flex items-center gap-1.5"><span aria-hidden="true" className={cn('size-3 rounded-sm', BLOCKS[kind])} />{name}</span>
                ))}
                {without > 0 && <span>{without} without a schedule yet</span>}
            </div>
        </div>
    );
}
