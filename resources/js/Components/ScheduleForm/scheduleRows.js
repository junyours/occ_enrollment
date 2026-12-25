import { cn, convertToAMPM } from '@/Lib/Utils';

// How the schedule tables mark the row in the form and the rows in its way.
export const rowTone = (isEditing, isInTheWay) => cn(
    isEditing && 'bg-primary/10 hover:bg-primary/10',
    isInTheWay && 'bg-red-100 text-red-900 hover:bg-red-100 dark:bg-red-950 dark:text-red-100 dark:hover:bg-red-950',
);

const isSet = (value) => !!value && value !== 'TBA';

// One schedule in the list next to the full screen form. `open` puts it in the form.
export function listItem({ key, name, note, schedule, instructor = schedule.instructor, isLocked = false, isNstp = false, open }) {
    const hasTime = isSet(schedule.start_time);

    return {
        key,
        name,
        note,
        isLocked,
        isNstp,
        open,
        when: [
            isSet(schedule.day) && schedule.day,
            hasTime && `${convertToAMPM(schedule.start_time)} - ${convertToAMPM(schedule.end_time)}`,
        ].filter(Boolean).join(' '),
        missing: [
            !isSet(schedule.day) && 'day',
            !hasTime && 'time',
            !schedule.room && 'room',
            !instructor && 'instructor',
        ].filter(Boolean),
    };
}
