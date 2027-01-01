// The fields that the schedule form and the section planner share.
import { Check, Plus } from 'lucide-react';
import NeverFull from '@/Components/NeverFull';
import { Button } from '@/Components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { dayShort } from '@/Lib/scheduleForm';
import { cn } from '@/Lib/Utils';
import { MESSAGES } from './tones';

export const FIELD = 'h-11 sm:h-9';
const CHOSEN = 'border-primary bg-primary/10 text-primary hover:bg-primary/15 hover:text-primary';

// The list with the one already chosen, which may not be offered here (another department's room).
export const withCurrent = (list = [], current) =>
    !current || list.some((item) => item.id == current.id) ? list : [current, ...list];

// A field with its TBA button. `stacked` puts the label above it. `note` says what it was, once it is changed.
// `guide` is the step of the guide that explains it.
export const Line = ({ label, note, htmlFor, side, stacked, guide = 'fields', className, children }) => {
    const Name = htmlFor ? 'label' : 'span';

    if (stacked) {
        return (
            <div data-guide={guide} className={cn('min-w-0 space-y-1', className)}>
                <div className="flex gap-2 text-xs">
                    <Name htmlFor={htmlFor} className="shrink-0 text-muted-foreground">{label}</Name>
                    {note && <span title={note} className="w-0 flex-1 truncate font-medium text-primary">{note}</span>}
                </div>
                <div className="flex gap-2">
                    <div className="min-w-0 flex-1">{children}</div>
                    {side && <div className="grid w-16 shrink-0">{side}</div>}
                </div>
            </div>
        );
    }

    return (
        <div data-guide={guide} className="grid grid-cols-[minmax(0,1fr)_4.5rem] items-center gap-x-3 gap-y-1 sm:grid-cols-[5.5rem_minmax(0,1fr)_4.5rem]">
            <div className="flex min-w-0 max-sm:items-baseline max-sm:gap-2 sm:flex-col">
                <Name htmlFor={htmlFor} className="text-sm text-muted-foreground sm:leading-tight">{label}</Name>
                {note && <span title={note} className="truncate text-xs font-medium text-primary">{note}</span>}
            </div>
            <div className="max-sm:order-last max-sm:col-span-2">{children}</div>
            {side}
        </div>
    );
};

// Turns a day on or off, above the week with a mark that says which.
export const DayButton = ({ day, isOn, isAboveWeek, ...props }) => {
    const Mark = isOn ? Check : Plus;

    return (
        <Button
            type="button"
            variant="outline"
            aria-pressed={isOn}
            aria-label={day}
            className={cn(FIELD, 'min-w-0 px-0 text-[13px]', isAboveWeek ? 'gap-1' : 'flex-1 sm:max-w-14', isOn && CHOSEN)}
            {...props}
        >
            {isAboveWeek && <Mark className={cn('size-3.5', !isOn && 'opacity-50')} aria-hidden="true" />}
            {dayShort(day)}
        </Button>
    );
};

export const TbaButton = ({ isOn, name, children = 'TBA', ...props }) => (
    <Button
        type="button"
        variant="outline"
        aria-pressed={isOn}
        aria-label={`${name} to be announced`}
        title="To be announced"
        className={cn(FIELD, 'px-0 text-[13px]', isOn && CHOSEN)}
        {...props}
    >
        {children}
    </Button>
);

// Next to a room or an instructor in a list: `row` is what they have at the time of the class.
export const Availability = ({ part, row }) => {
    const [tone, text] = !row
        ? ['good', 'free']
        : row.warnsOnly ? ['warn', 'has NSTP'] : ['stop', part === 'room' ? 'taken' : 'has a class'];

    return <span data-tone={tone} className={cn('shrink-0 text-xs', MESSAGES[tone])}>{text}</span>;
};

export const RoomSelect = ({ rooms, value, onChange, disabled, invalid, placeholder, availability }) => (
    <Select value={value ? String(value) : ''} disabled={disabled} onValueChange={(room) => room && onChange(Number(room))}>
        <SelectTrigger id="schedule-room" className={cn(FIELD, invalid && 'border-destructive')}>
            <SelectValue placeholder={placeholder} />
        </SelectTrigger>
        {/* Never past the edge of a short window, where its last rooms could not be reached. */}
        <SelectContent className="max-h-[min(24rem,var(--radix-select-content-available-height))]">
            {rooms.map((room) => (
                <SelectItem key={room.id} value={String(room.id)} className={cn(room.is_online && 'bg-blue-50 dark:bg-blue-950/50')}>
                    <span className="inline-flex items-center gap-2">
                        {room.room_name} {room.is_online ? <NeverFull /> : availability('room', room.id)}
                    </span>
                </SelectItem>
            ))}
            {rooms.every((room) => room.is_online) && (
                <p className="px-2 py-1.5 text-sm text-muted-foreground">No rooms are assigned to your department.</p>
            )}
        </SelectContent>
    </Select>
);

export const roomText = ({ room_name }) => `${/^\d/.test(room_name) ? 'room ' : ''}${room_name}`;
