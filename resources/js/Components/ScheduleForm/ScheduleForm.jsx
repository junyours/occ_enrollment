import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';
import { Check, CircleHelp, Lock, Maximize2, Minimize2, Plus } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import { useMediaQuery } from '@/hooks/use-media-query';
import { cn, formatFullName } from '@/Lib/Utils';
import {
    DAYS, LATEST_END, LENGTHS, START_TIMES,
    busyText, clashOf, dayShort, daysOf, daysText, freeStarts, lengthText, minutesOf, readBusyTimes, timeOf, timeText,
} from '@/Lib/scheduleForm';
import BusyStrip from './BusyStrip';
import ClassRail from './ClassRail';
import FullScreen from './FullScreen';
import InstructorPicker from './InstructorPicker';
import ScheduleGuide from './ScheduleGuide';
import WeekTimetable from './WeekTimetable';
import { guideSteps } from './guideSteps';
import { listItem } from './scheduleRows';
import { MESSAGES } from './tones';

// The time, room and instructor in one row where they fit, else the time above the others.
const FIELDS = 'grid-cols-2 2xl:grid-cols-[auto_minmax(0,1fr)_minmax(0,1fr)]';
const FIELDS_FULL = 'grid-cols-2 xl:grid-cols-[auto_minmax(0,1fr)_minmax(0,1fr)]';

// Room for the messages and the buttons, side by side where they fit, so the
// timetable stays in place while the class is dragged.
const STATUS = 'min-h-24 2xl:flex 2xl:min-h-[4.75rem] 2xl:items-start 2xl:justify-between 2xl:gap-6';
const STATUS_FULL = 'min-h-[7.25rem] xl:flex xl:min-h-[4.75rem] xl:items-start xl:justify-between xl:gap-6';

// What this computer remembers: whether the form was in full screen the last time, and
// whether the guide was opened or turned down before.
const FULL_SCREEN = 'schedule-form-full-screen';
const GUIDE = 'schedule-form-guide';

const load = (url) => axios.post(url).then((response) => response.data);

// The list with the one already chosen, which may not be offered here (another department's room).
const withCurrent = (list = [], current) =>
    !current || list.some((item) => item.id == current.id) ? list : [current, ...list];

// A field with its TBA button. `stacked` puts the label above it. `note` says what it was, once it is changed.
// `guide` is the step of the guide that explains it.
const Line = ({ label, note, htmlFor, side, stacked, guide = 'fields', className, children }) => {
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

/**
 * The form that sets the day, time, room and instructor of one schedule, for
 * the program head, GenEd and NSTP pages. It compares against the busy times
 * of the whole semester and saves by itself. On a computer the class can be
 * dragged on a timetable of the week, also in full screen with the other
 * schedules of the section in `list`; a phone has a strip of the chosen days.
 *
 * Give it a `key` per schedule, so that another one starts fresh.
 */
export default function ScheduleForm({
    title,
    subtitle,
    schedule,               // { id, key, classId, section, day, start_time, end_time, room, room_id, instructor, faculty_id }
    schoolYearId,
    roomsUrl,
    instructorsUrl,
    saveUrl,
    locked = [],            // the parts that the registrar has locked
    keepsInstructor = false, // a second schedule has the instructor of its class
    usualLength = 180,
    nstp = false,
    sectionLabel = 'Section',
    list = [],              // the schedules of the section, from `listItem`
    listName,
    onClash,
    onSaved,
    onClose,
    onRefused,
}) {
    const card = useRef(null);
    const guideButton = useRef(null);
    const isWide = useMediaQuery('(min-width: 1024px)');
    const [wantsFull, setWantsFull] = useState(() => localStorage.getItem(FULL_SCREEN) === 'yes');
    const isFull = isWide && wantsFull;
    const [form, setForm] = useState(() => {
        const start = minutesOf(schedule.start_time);
        const days = daysOf(schedule.day);

        return {
            days,
            start: start ?? 450,
            length: start === null ? usualLength : minutesOf(schedule.end_time) - start,
            room: schedule.room_id || null,
            instructor: schedule.faculty_id || null,
            // To be announced. What was chosen before is kept, to go back to.
            tba: {
                day: days.length === 0,
                time: start === null,
                room: !schedule.room_id,
                instructor: !schedule.faculty_id,
            },
        };
    });
    const [saving, setSaving] = useState(false);
    // What to do once the changes may go: open another schedule (its item) or close (true).
    const [discarding, setDiscarding] = useState(null);
    // What was saved last, while the form stays open in full screen.
    const [saved, setSaved] = useState(null);
    const [isNew, setIsNew] = useState(() => localStorage.getItem(GUIDE) !== 'seen');
    // The form as it was before the guide, for as long as the guide is open.
    const [guided, setGuided] = useState(null);

    const { days, start, length, tba } = form;
    const set = (changes) => {
        setDiscarding(null);
        setForm((current) => ({ ...current, ...changes, tba: { ...current.tba, ...changes.tba } }));
    };

    const { data: rooms, isLoading: loadingRooms } = useQuery({ queryKey: [roomsUrl], queryFn: () => load(roomsUrl) });
    const { data: instructors, isLoading: loadingInstructors } = useQuery({ queryKey: [instructorsUrl], queryFn: () => load(instructorsUrl) });
    const { data: busy, isError, refetch } = useQuery({
        queryKey: ['schedule-busy-times', schoolYearId],
        queryFn: () => axios.get(route('schedules.busy-times', schoolYearId)).then((response) => readBusyTimes(response.data, nstp)),
        // Always asked again: someone else may have saved since.
        gcTime: 0,
    });

    useEffect(() => {
        card.current?.focus({ preventScroll: true });
    }, []);

    useEffect(() => {
        if (isFull) return;

        const show = () => card.current?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        show();
        // And once the browser is back from full screen, when the window is smaller again.
        document.addEventListener('fullscreenchange', show);
        return () => document.removeEventListener('fullscreenchange', show);
    }, [isFull]);

    const setFull = (full) => {
        localStorage.setItem(FULL_SCREEN, full ? 'yes' : 'no');
        setWantsFull(full);
        setDiscarding(null);
    };

    // ---- The guide ----

    const greet = () => {
        localStorage.setItem(GUIDE, 'seen');
        setIsNew(false);
    };
    const startGuide = () => {
        greet();
        setDiscarding(null);
        setGuided(form);
    };
    // What was tried during the guide is undone.
    const endGuide = () => {
        setForm(guided);
        setGuided(null);
    };

    // ---- What is in the way ----

    const isLocked = (part) => locked.includes(part);
    const isTimed = !tba.day && !tba.time && days.length > 0;
    const meeting = { days, start, end: start + length };
    const others = (busy ?? []).filter((row) => row.id !== schedule.key);
    const busyWith = (part, id) => (id ? others.filter((row) => row[part] == id) : []);
    const inTheWay = (part, id) => (isTimed ? clashOf(busyWith(part, id), meeting) : undefined);

    // A new instructor also gets the class's second schedule.
    const second = others.find((row) => row.class_id == schedule.classId && row.id.startsWith('second-'));
    const inTheWayOfSecond = (id) =>
        second && id != schedule.faculty_id && clashOf(busyWith('instructor', id).filter((row) => row.class_id != schedule.classId), second);

    const chosen = {
        section: schedule.section,
        room: tba.room ? null : form.room,
        instructor: tba.instructor ? null : form.instructor,
    };
    // Up to two start times that are free on the chosen days.
    const freeTimes = isLocked('time') ? [] : freeStarts(Object.entries(chosen).flatMap(([part, id]) => busyWith(part, id)), meeting);
    const clashes = Object.entries(chosen)
        .map(([part, id]) => ({ part, row: inTheWay(part, id) }))
        .filter(({ row }) => row);
    const secondClash = chosen.instructor && !clashes.some(({ part }) => part === 'instructor')
        ? inTheWayOfSecond(chosen.instructor)
        : undefined;

    const isStopped = (part) => clashes.some((clash) => clash.part === part && !clash.row.warnsOnly);

    const sentence = ({ part, row }) => {
        const [stop, warn] = {
            section: [nstp ? 'Same time as' : 'This section already has'],
            room: ['This room is taken by', 'This room is also used by'],
            instructor: ['This instructor already teaches', 'This instructor also teaches'],
        }[part];

        return row.warnsOnly
            ? { tone: 'warn', text: `${warn} ${busyText(row)}. You can still save.` }
            : { tone: 'stop', text: `${stop} ${busyText(row)}.` };
    };

    const missing = [
        !tba.day && days.length === 0 && 'Pick a day, or choose TBA.',
        !tba.room && !form.room && 'Choose a room, or choose TBA.',
        !tba.instructor && !form.instructor && 'Choose an instructor, or choose TBA.',
    ].filter(Boolean).map((text) => ({ tone: 'stop', text }));

    const messages = [
        ...missing,
        ...clashes.map(sentence),
        ...(secondClash ? [{
            tone: secondClash.warnsOnly ? 'warn' : 'stop',
            text: `This instructor already teaches ${busyText(secondClash)}, when the second schedule of this class meets.`,
        }] : []),
    ];

    if (messages.length === 0 && isTimed) {
        const unknown = ['room', 'instructor'].filter((part) => !chosen[part]);

        messages.push({ tone: 'good', text: {
            0: 'Free: nothing else is on at this time.',
            1: `The section and ${chosen.room ? 'room' : 'instructor'} are free at this time.`,
            2: 'The section is free at this time.',
        }[unknown.length] });
        if (unknown.length) messages.push({ tone: 'plain', text: `No ${unknown.join(' or ')} yet.` });
    } else if (messages.length === 0) {
        const canPlace = isWide && !(isLocked('time') || (isLocked('day') && days.length === 0));
        // With one day chosen, the green spots on the other days can be clicked too.
        const staysOnDays = days.length > 1 || (days.length === 1 && isLocked('day'));

        messages.push({
            tone: 'plain',
            text: !canPlace ? 'Conflicts are checked once the day and time are set.'
                : staysOnDays && freeTimes.length === 0 ? `No time is free on ${days.length > 1 ? 'all these days' : 'this day'}.`
                    : 'Click a green spot in the week to place this class.',
        });
    }

    const problem = messages.find(({ tone }) => tone === 'stop')?.text;

    const freeRoom = clashes.length === 1 && clashes[0].part === 'room' && !isLocked('room')
        && rooms?.find((room) => !inTheWay('room', room.id));

    // The other schedules of this section that are in the way, for the table above.
    const clashKeys = busy && isTimed
        ? busyWith('section', schedule.section).filter((row) => clashOf([row], meeting)).map((row) => row.id).join()
        : '';

    useEffect(() => {
        onClash?.(clashKeys ? clashKeys.split(',') : []);
        return () => onClash?.([]);
    }, [clashKeys]);

    const availability = (part, id) => {
        if (!busy || !isTimed) return null;

        const row = inTheWay(part, id) ?? (part === 'instructor' ? inTheWayOfSecond(id) : undefined);
        const [tone, text] = !row
            ? ['good', 'free']
            : row.warnsOnly ? ['warn', 'has NSTP'] : ['stop', part === 'room' ? 'taken' : 'has a class'];

        return <span className={cn('shrink-0 text-xs', MESSAGES[tone])}>{text}</span>;
    };

    // ---- What is saved ----

    // Parts that were not touched go back exactly as they came.
    const values = {
        day: tba.day ? 'TBA' : daysText(days) === daysText(daysOf(schedule.day)) ? schedule.day : daysText(days),
        ...(tba.time
            ? { start_time: 'TBA', end_time: 'TBA' }
            : start === minutesOf(schedule.start_time) && start + length === minutesOf(schedule.end_time)
                ? { start_time: schedule.start_time, end_time: schedule.end_time }
                : { start_time: timeOf(start), end_time: timeOf(start + length) }),
        room_id: chosen.room,
        faculty_id: chosen.instructor,
    };
    const wasTimed = minutesOf(schedule.start_time) !== null;
    // What each changed part was before.
    const before = JSON.stringify(values) === saved ? {} : {
        day: values.day !== (schedule.day || 'TBA') && (schedule.day || 'TBA'),
        time: (values.start_time !== (schedule.start_time || 'TBA') || values.end_time !== (schedule.end_time || 'TBA'))
            && (wasTimed ? `${timeText(minutesOf(schedule.start_time))} - ${timeText(minutesOf(schedule.end_time))}` : 'TBA'),
        room: values.room_id != (schedule.room_id || null) && (schedule.room?.room_name ?? 'TBA'),
        instructor: values.faculty_id != (schedule.faculty_id || null) && (schedule.instructor ? formatFullName(schedule.instructor) : 'TBA'),
    };
    const isChanged = Object.values(before).some(Boolean);
    const note = (part) => before[part] && `Changed, was ${before[part]}`;
    const closeName = isFull && !isChanged ? 'Close' : 'Cancel';

    const save = () => {
        // In full screen the buttons are where messages normally show.
        const where = isFull ? { position: 'bottom-right' } : undefined;

        if (problem) return toast.error(problem, where);

        router.post(saveUrl, { id: schedule.id, ...values }, {
            preserveScroll: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
            onSuccess: () => {
                toast.success('Schedule saved.', where);
                onSaved();
                if (!isFull) return onClose();

                // It stays open, to go on with the next one.
                setSaved(JSON.stringify(values));
                refetch();
            },
            onError: (errors) => {
                toast.error(errors.schedule_conflict ?? errors.schedule_lock ?? 'The schedule could not be saved. Please try again.', where);
                // Someone else took the time while the form was open: keep it open to pick another.
                if (errors.schedule_conflict) refetch();
                onRefused?.(errors);
            },
        });
    };

    const close = () => (isChanged ? setDiscarding(true) : onClose());
    const openOther = (item) => {
        if (item.key === schedule.key) return setDiscarding(null);
        return isChanged ? setDiscarding(item) : item.open();
    };

    // ---- The form ----

    const pickDay = (day) => {
        const current = tba.day ? [] : days;
        const next = nstp ? [day] : DAYS.filter((other) => (other === day ? !current.includes(day) : current.includes(other)));
        set({ days: next, tba: { day: false } });
    };

    const tbaButton = (part, name, text = 'TBA') => (isLocked(part) ? (
        <span className="flex h-11 items-center justify-center gap-1 text-xs text-muted-foreground sm:h-9" title="Locked by the registrar">
            <Lock className="size-3.5" aria-hidden="true" /> Locked
        </span>
    ) : (
        <Button
            type="button"
            variant="outline"
            aria-pressed={tba[part]}
            aria-label={`${name} to be announced`}
            title="To be announced"
            onClick={() => set({ tba: { [part]: !tba[part] } })}
            className={cn('h-11 px-0 text-[13px] sm:h-9', tba[part] && 'border-primary bg-primary/10 text-primary hover:bg-primary/15 hover:text-primary')}
        >
            {text}
        </Button>
    ));

    const starts = START_TIMES.includes(start) ? START_TIMES : [...START_TIMES, start].sort((a, b) => a - b);
    const lengths = (LENGTHS.includes(length) ? LENGTHS : [...LENGTHS, length].sort((a, b) => a - b))
        .filter((minutes) => minutes === length || start + minutes <= LATEST_END);
    const field = 'h-11 sm:h-9';

    const roomOptions = withCurrent(rooms, schedule.room);
    const instructorOptions = withCurrent(instructors, schedule.instructor);

    const dayButtons = DAYS.map((day) => {
        const isOn = !tba.day && days.includes(day);
        const Mark = isOn ? Check : Plus;

        return (
            <Button
                key={day}
                type="button"
                variant="outline"
                aria-pressed={isOn}
                aria-label={day}
                disabled={isLocked('day')}
                onClick={() => pickDay(day)}
                className={cn(
                    field, 'min-w-0 px-0 text-[13px]', isWide ? 'gap-1' : 'flex-1 sm:max-w-14',
                    isOn && 'border-primary bg-primary/10 text-primary hover:bg-primary/15 hover:text-primary',
                )}
            >
                {isWide && <Mark className={cn('size-3.5', !isOn && 'opacity-50')} aria-hidden="true" />}
                {dayShort(day)}
            </Button>
        );
    });

    const startsLine = (
        <Line label="Starts" note={note('time')} htmlFor="schedule-start" side={tbaButton('time', 'Time')} stacked={isWide} className={isFull ? 'max-xl:col-span-2 max-xl:w-fit' : 'max-2xl:col-span-2 max-2xl:w-fit'}>
            <div className={cn('flex items-center gap-2 text-sm', !isWide && 'flex-wrap')}>
                <Select
                    value={tba.time ? '' : String(start)}
                    disabled={isLocked('time')}
                    onValueChange={(value) => value && set({ start: Number(value), length: Math.min(length, LATEST_END - value), tba: { time: false } })}
                >
                    <SelectTrigger id="schedule-start" className={cn(field, 'w-28')}><SelectValue placeholder="TBA" /></SelectTrigger>
                    <SelectContent>
                        {starts.map((minutes) => <SelectItem key={minutes} value={String(minutes)}>{timeText(minutes)}</SelectItem>)}
                    </SelectContent>
                </Select>
                <span className="text-muted-foreground">for</span>
                <Select
                    // Also without a time yet: the green spots are where a class this long fits.
                    value={String(length)}
                    disabled={isLocked('time')}
                    onValueChange={(value) => set({ length: Number(value) })}
                >
                    <SelectTrigger aria-label="Length" className={cn(field, 'w-28')}><SelectValue /></SelectTrigger>
                    <SelectContent>
                        {lengths.map((minutes) => <SelectItem key={minutes} value={String(minutes)}>{lengthText(minutes)}</SelectItem>)}
                    </SelectContent>
                </Select>
                {(isWide || !tba.time) && (
                    // As wide as the longest time, so the fields next to it stay in place.
                    <span className={cn('text-muted-foreground', isWide && 'w-28 whitespace-nowrap')}>{!tba.time && `until ${timeText(start + length)}`}</span>
                )}
            </div>
        </Line>
    );

    const roomLine = (
        <Line label="Room" note={note('room')} htmlFor="schedule-room" side={tbaButton('room', 'Room')} stacked={isWide}>
            <Select
                value={chosen.room ? String(chosen.room) : ''}
                disabled={isLocked('room') || loadingRooms}
                onValueChange={(value) => value && set({ room: Number(value), tba: { room: false } })}
            >
                <SelectTrigger id="schedule-room" className={cn(field, isStopped('room') && 'border-destructive')}>
                    <SelectValue placeholder={tba.room ? 'To be announced' : loadingRooms ? 'Loading rooms' : 'Choose a room'} />
                </SelectTrigger>
                <SelectContent>
                    {roomOptions.map((room) => (
                        <SelectItem key={room.id} value={String(room.id)}>
                            <span className="inline-flex items-center gap-2">{room.room_name} {availability('room', room.id)}</span>
                        </SelectItem>
                    ))}
                    {roomOptions.length === 0 && (
                        <p className="px-2 py-1.5 text-sm text-muted-foreground">No rooms are assigned to your department.</p>
                    )}
                </SelectContent>
            </Select>
        </Line>
    );

    const instructorLine = (
        <Line label="Instructor" note={note('instructor')} side={keepsInstructor ? null : tbaButton('instructor', 'Instructor')} stacked={isWide}>
            <InstructorPicker
                label="Instructor"
                instructors={instructorOptions}
                value={chosen.instructor}
                onChange={(instructor) => set({ instructor, tba: { instructor: false } })}
                disabled={keepsInstructor || isLocked('instructor') || loadingInstructors}
                invalid={isStopped('instructor') || !!secondClash}
                placeholder={tba.instructor ? 'To be announced' : loadingInstructors ? 'Loading instructors' : 'Choose an instructor'}
                availability={availability}
            />
            {keepsInstructor && <p className="mt-1 text-xs text-muted-foreground">Same as the first schedule of this class.</p>}
        </Line>
    );

    const status = isError && !busy ? (
        <div className="space-y-2">
            <p className={MESSAGES.stop}>The schedules to compare with could not be loaded.</p>
            <Button type="button" size="sm" variant="outline" onClick={() => refetch()}>Try again</Button>
        </div>
    ) : (
        <>
            <div aria-live="polite" aria-atomic="true" className="space-y-0.5">
                {busy && messages.map(({ tone, text }) => <p key={text} className={MESSAGES[tone]}>{text}</p>)}
            </div>
            {busy && clashes.length > 0 && (
                <div className={cn('mt-2 flex flex-wrap gap-2', isFull ? 'xl:mt-0 xl:shrink-0' : '2xl:mt-0 2xl:shrink-0')}>
                    {freeTimes.map((time) => (
                        <Button key={time} type="button" variant="outline" className="h-11 sm:h-8 sm:text-xs" onClick={() => set({ start: time })}>
                            Move to {timeText(time)}
                        </Button>
                    ))}
                    {freeRoom && (
                        <Button type="button" variant="outline" className="h-11 sm:h-8 sm:text-xs" onClick={() => set({ room: freeRoom.id })}>
                            Use {/^\d/.test(freeRoom.room_name) ? 'room ' : ''}{freeRoom.room_name}
                        </Button>
                    )}
                    {!isLocked('time') && freeTimes.length === 0 && (
                        <p className="text-muted-foreground">No free time on {days.length > 1 ? 'these days' : 'this day'}. Try another day.</p>
                    )}
                </div>
            )}
        </>
    );

    const saveButton = <Button type="button" data-guide="save" onClick={save} disabled={saving || !busy}>{saving ? 'Saving…' : 'Save'}</Button>;

    const helpButton = (
        <Button
            ref={guideButton}
            type="button"
            variant={isWide ? 'outline' : 'ghost'}
            title="How to use"
            disabled={!busy}
            onClick={startGuide}
            className={isWide ? 'max-xl:px-2.5' : 'size-11 shrink-0 p-0 text-muted-foreground sm:size-9'}
        >
            <CircleHelp aria-hidden="true" />
            <span className="max-xl:sr-only">How to use</span>
        </Button>
    );

    const actions = discarding === true ? (
        <>
            <span className="text-sm max-sm:basis-full">Discard your changes?</span>
            <Button type="button" variant="outline" autoFocus onClick={() => setDiscarding(null)}>Keep editing</Button>
            <Button type="button" variant="destructive" onClick={onClose}>Discard</Button>
        </>
    ) : (
        <>
            {isWide ? helpButton : saveButton}
            {isWide && (
                <Button type="button" variant="outline" data-guide={isFull ? undefined : 'full'} onClick={() => setFull(!isFull)}>
                    {isFull ? <Minimize2 className="size-4" aria-hidden="true" /> : <Maximize2 className="size-4" aria-hidden="true" />}
                    {isFull ? 'Exit full screen' : 'Full screen'}
                </Button>
            )}
            <Button type="button" variant="outline" data-guide="save" onClick={close} disabled={saving}>{closeName}</Button>
            {isWide && saveButton}
        </>
    );

    const loading = !busy && !isError;

    return (
        <FullScreen
            on={isFull}
            label={`Schedule of ${title}`}
            onEscape={() => (discarding ? setDiscarding(null) : setFull(false))}
            onLeave={() => setFull(false)}
            side={(
                <ClassRail
                    heading={listName}
                    items={list}
                    current={schedule.key}
                    currentName={title}
                    draft={isChanged ? listItem({ schedule: { ...values, room: values.room_id }, instructor: values.faculty_id }) : null}
                    clashKeys={clashKeys ? clashKeys.split(',') : []}
                    asking={discarding?.key}
                    disabled={saving}
                    onPick={openOther}
                    onKeep={() => setDiscarding(null)}
                    onDiscard={() => discarding.open()}
                />
            )}
        >
            <Card ref={card} tabIndex={-1} aria-label={`Schedule of ${title}`} className={cn('outline-none', '[&_[data-guide]]:scroll-mb-4 [&_[data-guide]]:scroll-mt-20', isFull ? 'flex min-h-full flex-col rounded-none border-0 shadow-none' : 'scroll-mb-4 scroll-mt-16')}>
                <CardContent className={cn('space-y-5 p-4 sm:p-6 lg:space-y-4', isFull && 'flex flex-1 flex-col sm:py-4')}>
                    <div className={cn('flex gap-x-3 gap-y-2', isWide ? 'flex-wrap items-center' : 'items-start justify-between')}>
                        <div className="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1 max-lg:min-h-9 max-sm:min-h-11">
                            <h2 className="text-lg font-semibold">{title}</h2>
                            <span className="text-sm text-muted-foreground">{subtitle}</span>
                        </div>
                        {isWide ? <div className="ml-auto flex items-center gap-2">{actions}</div> : helpButton}
                    </div>

                    {isNew && busy && (
                        <div className="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-md bg-primary/10 px-3 py-2 text-sm">
                            <p className="min-w-0 flex-1 basis-56">First time here? A short guide shows how this form works.</p>
                            <div className="flex gap-2">
                                <Button type="button" size="sm" className="max-sm:h-11" onClick={startGuide}>Show me</Button>
                                <Button type="button" size="sm" variant="ghost" className="max-sm:h-11" onClick={greet}>No, thanks</Button>
                            </div>
                        </div>
                    )}

                    {isWide ? (
                        <>
                            <div className={cn('grid gap-x-6 gap-y-3', isFull ? FIELDS_FULL : FIELDS)}>
                                {startsLine}
                                {roomLine}
                                {instructorLine}
                            </div>

                            <div data-guide="status" className={cn('border-t pt-3 text-sm', isFull ? STATUS_FULL : STATUS)}>{status}</div>

                            <WeekTimetable
                                name={title}
                                meeting={{ ...meeting, days: tba.day ? [] : days }}
                                isTimed={isTimed}
                                isLoading={loading}
                                fills={isFull}
                                busy={busy && others
                                    .map((row) => ({ ...row, parts: Object.keys(chosen).filter((part) => chosen[part] && row[part] == chosen[part]) }))
                                    .filter((row) => row.parts.length > 0)}
                                labels={{ section: sectionLabel, room: 'Room', instructor: 'Instructor' }}
                                dayLocked={isLocked('day')}
                                timeLocked={isLocked('time')}
                                corner={tbaButton('day', 'Day', 'Day TBA')}
                                dayButtons={dayButtons}
                                dayNote={before.day && `Day changed, was ${before.day}`}
                                onPlace={({ days, start, length }) => set({ days, start, length, tba: { day: false, time: false } })}
                            />
                        </>
                    ) : (
                        <>
                            <div className="space-y-4">
                                <Line label="Day" guide="days" note={note('day')} side={tbaButton('day', 'Day')}>
                                    <div role="group" aria-label="Day" className="flex gap-1 sm:gap-1.5">{dayButtons}</div>
                                </Line>
                                {startsLine}
                                {roomLine}
                                {instructorLine}
                            </div>

                            <div className="space-y-3 border-t pt-4">
                                {busy && (
                                    <BusyStrip
                                        heading={[
                                            tba.day || days.length === 0 ? 'No day yet' : days.length === 1 ? days[0] : days.map(dayShort).join(', '),
                                            isTimed && `${timeText(start)} to ${timeText(start + length)}`,
                                        ].filter(Boolean).join(', ')}
                                        meeting={isTimed && meeting}
                                        onTime={isLocked('time') ? undefined : set}
                                        lanes={[
                                            { label: sectionLabel, part: 'section' },
                                            { label: 'Room', part: 'room' },
                                            { label: 'Instructor', part: 'instructor' },
                                        ].map(({ label, part }) => ({
                                            label,
                                            isTba: !chosen[part],
                                            rows: tba.day ? [] : busyWith(part, chosen[part]).filter((row) => row.days.some((day) => days.includes(day))),
                                        }))}
                                    />
                                )}
                                {loading && (
                                    <div className="space-y-1.5" role="status" aria-label="Loading the schedules">
                                        <Skeleton className="h-12 w-2/3 sm:h-8" />
                                        {[0, 1, 2].map((lane) => <Skeleton key={lane} className="h-8 w-full sm:h-5" />)}
                                        <div className="h-4" />
                                    </div>
                                )}

                                {/* Room for two messages and the buttons, so Save stays where it is. */}
                                <div data-guide="status" className="min-h-[10.5rem] text-sm sm:min-h-24">{status}</div>
                            </div>

                            <div className="flex flex-wrap items-center gap-2 border-t pt-4 max-sm:[&_button]:h-11 max-sm:[&_button]:flex-1">
                                {actions}
                            </div>
                        </>
                    )}
                </CardContent>
            </Card>

            {guided && (
                <ScheduleGuide
                    steps={guideSteps({
                        isWide, isFull, isTimed, nstp, keepsInstructor, locked, closeName,
                        days: tba.day ? [] : days,
                        groupName: sectionLabel,
                    })}
                    // On a phone the card goes under the part, so that starts at the top.
                    scrollTo={isWide ? 'nearest' : 'start'}
                    onEnd={endGuide}
                    onClosed={() => guideButton.current?.focus({ preventScroll: true })}
                />
            )}
        </FullScreen>
    );
}
