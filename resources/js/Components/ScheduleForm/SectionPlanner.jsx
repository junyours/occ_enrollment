import { useEffect, useRef, useState } from 'react';
import axios from 'axios';
import { ArrowRight, Undo2 } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/Components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import {
    DAYS, LATEST_END, START_TIMES,
    clashOf, clashText, dayShort, daysText, freeMessages, secondClashText, timeText,
} from '@/Lib/scheduleForm';
import {
    MEETINGS, canPlace, changesOf, clashesOf, freePlaces, freeTimes, isChanged, isTimed, meetingOf, meetingText, metAs,
    offTheWeek, planOf, rowsAround, schedulesOf, tradeOf,
} from '@/Lib/sectionPlan';
import { sectionName } from '@/Lib/scheduleProgress';
import { NOT_CHECKED, clashMessage } from '@/Lib/studentClashes';
import { capitalizeFirstLetter, cn, formatFullName } from '@/Lib/Utils';
import { hoursWith } from '@/Lib/assignInstructors';
import { bySubject } from '@/Lib/instructorOrder';
import FullScreen from './FullScreen';
import InstructorPicker from './InstructorPicker';
import PlannerList from './PlannerList';
import PlannerWeek from './PlannerWeek';
import SectionPicker from './SectionPicker';
import StudentClashList from './StudentClashList';
import { Availability, DayButton, FIELD, Line, RoomSelect, TbaButton, roomText, withCurrent } from './fields';
import { BLOCKS, MESSAGES } from './tones';
import { useClassDrag } from './useClassDrag';
import { useScheduleData, useStudentClashes } from './useScheduleData';

// The buttons are where messages normally show.
const WHERE = { position: 'bottom-right' };

// The program's own class to start with: one without a time, or else without a room or an instructor.
const firstToPlan = (schedules) => {
    const own = schedules.filter(({ isNstp, isGened }) => !isNstp && !isGened);

    return (own.find(({ saved }) => !isTimed(saved)) ?? own.find(({ saved }) => !saved.room || !saved.instructor))?.key;
};

const merged = (edits, changes) => Object.entries(changes).reduce((all, [key, parts]) => ({ ...all, [key]: { ...all[key], ...parts } }), edits);

/**
 * All classes of a section on one week, to plan them together: put each on a time where the
 * section, its room and its instructor are free, let two trade their times, choose rooms and
 * instructors, and save it all at once. Until then nothing is saved, and all can be undone.
 * From here the other sections can be opened too (see ProgramPlanner).
 */
export default function SectionPlanner({
    heading,
    classes,
    section,            // the id of the section
    schoolYearId,
    roomsUrl,
    instructorsUrl,
    saveUrl,
    locked = [],        // the parts that the registrar has locked
    yearLevels,         // all sections of the program
    next,               // the one to plan after this
    onOpen,             // opens another section
    onSaved,            // loads the classes again
    onClose,
}) {
    const box = useRef(null);
    const week = useRef(null);
    const schedules = schedulesOf(classes);
    const [picked, setPicked] = useState(() => firstToPlan(schedules));
    // What is changed of each schedule by its key, and how that was before each change.
    const [{ edits, past }, setWork] = useState({ edits: {}, past: [] });
    const [saving, setSaving] = useState(false);
    // While it asks whether to discard the changes: what to do then, { go }.
    const [asking, setAsking] = useState(null);

    const {
        rooms, loadingRooms, instructors, loadingInstructors, teaching, busy, isError, refetch,
    } = useScheduleData({ schoolYearId, roomsUrl, instructorsUrl });
    const { clashesAt, notChecked } = useStudentClashes(section, busy);

    const pick = (key) => {
        setAsking(null);
        setPicked(key);
    };
    const edit = (changes) => {
        if (saving) return;
        setAsking(null);
        setWork({ edits: merged(edits, changes), past: [...past, { edits, picked }] });
    };
    const undo = () => {
        const last = past.at(-1);
        pick(last.picked);
        setWork({ edits: last.edits, past: past.slice(0, -1) });
    };

    const planned = planOf(schedules, edits, locked);
    const { drag, ghost, cancel, handlers } = useClassDrag({
        week,
        items: planned,
        locked,
        disabled: saving || !busy,
        onStart: pick,
        onDrop: (key, place) => edit({ [key]: place }),
    });
    const items = drag?.place ? planOf(schedules, merged(edits, { [drag.key]: drag.place }), locked) : planned;

    // ---- What is in the way ----

    const isLocked = (part) => locked.includes(part);
    const elsewhere = (busy ?? []).filter((row) => row.section != section);
    const clashes = Object.fromEntries(items.map((one) => [one.key, clashesOf(one, items, elsewhere)]));
    const stopOf = ({ key }) => clashes[key].find(({ row }) => !row.warnsOnly);
    const changed = items.filter(isChanged);
    // Who of the students of a class has another one at its time, or at another place for it.
    const studentsOf = ({ classId, plan }, place = plan) => (clashesAt && isTimed(place) ? clashesAt(classId, meetingOf(place)) : null);

    const item = items.find(({ key }) => key === picked);
    const isOn = !!item && isTimed(item.plan);
    // A new instructor also gets the class's second schedule.
    const second = item?.type === 'main' && items.find(({ type, classId }) => type === 'second' && classId === item.classId);
    const secondClash = second && isChanged(second) && second.plan.instructor != second.saved.instructor
        && clashes[second.key].find(({ part }) => part === 'instructor')?.row;

    const inTheWay = (part, id, { plan }) => (isTimed(plan) ? clashOf(elsewhere.filter((row) => row[part] == id), meetingOf(plan)) : undefined);
    const availability = (part, id) => isOn && busy && (
        <Availability part={part} row={inTheWay(part, id, item) ?? (part === 'instructor' && second ? inTheWay(part, id, second) : undefined)} />
    );
    // The hours a week of an instructor, with what is planned here.
    const hoursOf = (id) => {
        const own = items.filter(({ type }) => type === 'main');

        return hoursWith(
            teaching.hours,
            own.map(({ classId, saved, hours }) => ({ id: classId, instructor: saved.instructor, hours })),
            Object.fromEntries(own.map(({ classId, plan }) => [classId, plan.instructor])),
            id,
        );
    };
    const freeRoom = item && !isLocked('room') && clashes[item.key].length === 1 && clashes[item.key][0].part === 'room'
        && rooms?.find(({ id, is_online }) => !is_online && !inTheWay('room', id, item));

    // The usual times to click, and while it is dragged every place where it fits.
    const times = (item && busy && !drag ? freeTimes(item, items, elsewhere, locked) : [])
        .map((time) => ({ ...time, students: studentsOf(item, time)?.count }));
    const free = drag && !drag.byEdge ? freePlaces(drag.plan, drag.day, rowsAround(item, items, elsewhere), locked) : [];
    // Right after the class was put on the time of another one, the two can trade.
    const other = item && !drag && !isLocked('day') && !isLocked('time')
        && items.find(({ key, isNstp }) => !isNstp && clashes[item.key].some(({ part, row }) => part === 'section' && row.id === key));
    const before = other && past.length > 0 && planOf(schedules, past.at(-1).edits, locked).find(({ key }) => key === item.key)?.plan;
    const trade = before && tradeOf(item, before, other, items, elsewhere);

    const messages = [];
    const students = isOn && !stopOf(item) && !secondClash ? studentsOf(item) : null;
    const meetsStudents = students?.count > 0;
    if (isOn) {
        messages.push(...clashes[item.key].map(({ part, row }) => clashText(part, row)));
        if (secondClash) messages.push(secondClashText(secondClash));
        if (messages.length === 0) messages.push(...freeMessages(item.plan, !meetsStudents));
        if (meetsStudents) messages.unshift(clashMessage(students));
        if (notChecked) messages.push(NOT_CHECKED);
    } else if (item) {
        const isUsual = MEETINGS.some(({ count, length }) => count === item.plan.count && length === item.plan.length);

        messages.push({
            tone: 'plain',
            text: !canPlace(item.plan, locked) ? 'The registrar has locked the day or time, so this class can’t be placed now.'
                : times.length ? 'Click a green time, or drag the class to the week.'
                    : `${isUsual ? 'None of the usual times is free. ' : ''}Drag the class to the week to see in green where it fits.`,
        });
    }

    // ---- What is saved ----

    const hasChanges = changed.length > 0;

    useEffect(() => {
        if (!hasChanges) return;

        const warn = (event) => event.preventDefault();
        // The Back button to another page of the site gives no such warning. Older browsers can't stop it.
        const stay = (event) => {
            if (event.navigationType !== 'traverse' || !event.cancelable) return;
            event.preventDefault();
            setAsking({ go: onClose });
        };
        window.addEventListener('beforeunload', warn);
        window.navigation?.addEventListener('navigate', stay);

        return () => {
            window.removeEventListener('beforeunload', warn);
            window.navigation?.removeEventListener('navigate', stay);
        };
    }, [hasChanges]);

    useEffect(() => box.current.focus({ preventScroll: true }), []);

    const leave = (go) => (hasChanges ? setAsking({ go }) : go());
    const open = (other) => leave(() => onOpen(other));

    const save = async () => {
        const problem = changed.find(stopOf);
        if (problem) {
            pick(problem.key);
            const { part, row } = stopOf(problem);
            return toast.error(`${problem.name}: ${clashText(part, row).text}`, WHERE);
        }

        setSaving(true);
        try {
            await axios.post(saveUrl, { schedules: changesOf(items) });
            toast.success(`${changed.length} ${changed.length === 1 ? 'schedule' : 'schedules'} saved.`, WHERE);
            await Promise.all([onSaved(), refetch()]);
            setWork({ edits: {}, past: [] });
        } catch (error) {
            const { schedule_conflict, schedule_lock } = error.response?.data?.errors ?? {};
            toast.error(schedule_conflict?.[0] ?? schedule_lock?.[0] ?? 'The schedules could not be saved. Please try again.', WHERE);
            // Someone else took a time, or a part was locked: show how it is now.
            onSaved();
            refetch();
        }
        setSaving(false);
    };

    // ---- What the list and the week show of each class ----

    const nameIn = (list, id, nameOf) => id && list.filter((one) => one.id == id).map(nameOf)[0];
    const shown = items.map((one) => {
        const { room, instructor } = one.plan;

        return {
            ...one,
            isChanged: isChanged(one),
            stop: stopOf(one),
            students: studentsOf(one)?.count,
            missing: [!room && 'room', !instructor && 'instructor'].filter(Boolean),
            where: [
                nameIn(withCurrent(rooms, one.room), room, ({ room_name }) => room_name) ?? 'no room',
                nameIn(withCurrent(instructors, one.instructor), instructor, ({ last_name }) => capitalizeFirstLetter(last_name)) ?? 'no instructor',
            ].join(' · '),
        };
    });

    // ---- The fields of the class that is picked ----

    const set = (changes) => edit({ [item.key]: changes });

    const pickDay = (day) => {
        const { days } = item.plan;
        const next = DAYS.filter((other) => (other === day ? !days.includes(day) : days.includes(other)));
        set(next.length ? { days: next } : offTheWeek(item.plan));
    };

    const fields = () => {
        const { plan, saved } = item;
        const { days, start, length, count } = plan;
        const isIt = (way) => way.count === count && way.length === length;
        const fits = (way) => way.count * way.length === item.needs;
        const ways = [...(MEETINGS.some(isIt) ? [] : [{ count, length }]), ...MEETINGS]
            .filter((way) => (!isLocked('day') || way.count === count) && (!isLocked('time') || way.length === length))
            .sort((one, other) => fits(other) - fits(one));
        const starts = isOn && !START_TIMES.includes(start) ? [...START_TIMES, start].sort((a, b) => a - b) : START_TIMES;
        const was = (part, name) => plan[part] != saved[part] && `Changed, was ${name ?? 'TBA'}`;
        const wasOn = isTimed(saved) ? `${daysText(saved.days)} ${timeText(saved.start)}` : 'TBA';
        const isMoved = isOn !== isTimed(saved) || (isOn && changesOf([item]).some((changes) => 'day' in changes || 'start_time' in changes));

        return (
            <div className="grid grid-cols-2 gap-x-5 gap-y-3 xl:grid-cols-[13rem_auto_minmax(0,1fr)_minmax(0,1fr)]">
                <Line label="Meets" htmlFor="planner-meets" stacked>
                    <Select value={`${count}-${length}`} disabled={ways.length < 2} onValueChange={(value) => set(metAs(plan, ways.find((way) => `${way.count}-${way.length}` === value)))}>
                        <SelectTrigger id="planner-meets" className={FIELD}><SelectValue /></SelectTrigger>
                        <SelectContent>
                            {ways.map((way) => <SelectItem key={`${way.count}-${way.length}`} value={`${way.count}-${way.length}`}>{meetingText(way)}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </Line>

                <Line
                    label="Starts"
                    note={isMoved && `Changed, was ${wasOn}`}
                    htmlFor="planner-start"
                    stacked
                    side={(
                        <TbaButton
                            isOn={!isOn}
                            name="Day and time"
                            title="Take off the week"
                            disabled={!isOn || isLocked('day') || isLocked('time')}
                            onClick={() => set(offTheWeek(plan))}
                        />
                    )}
                >
                    <div className="flex items-center gap-2 text-sm">
                        <Select
                            value={isOn ? String(start) : ''}
                            disabled={!isOn || isLocked('time')}
                            onValueChange={(value) => value && set({ start: Number(value), length: Math.min(length, LATEST_END - value) })}
                        >
                            <SelectTrigger id="planner-start" className={cn(FIELD, 'w-28')}><SelectValue placeholder="TBA" /></SelectTrigger>
                            <SelectContent>
                                {starts.map((minutes) => <SelectItem key={minutes} value={String(minutes)}>{timeText(minutes)}</SelectItem>)}
                            </SelectContent>
                        </Select>
                        {/* As wide as the longest time, so the fields next to it stay in place. */}
                        <span className="w-28 whitespace-nowrap text-muted-foreground">{isOn ? `until ${timeText(start + length)}` : 'no time yet'}</span>
                    </div>
                </Line>

                <Line
                    label="Room"
                    note={was('room', item.room?.room_name)}
                    htmlFor="schedule-room"
                    stacked
                    side={<TbaButton isOn={!plan.room} name="Room" disabled={!plan.room || isLocked('room')} onClick={() => set({ room: null })} />}
                >
                    <RoomSelect
                        rooms={withCurrent(rooms, item.room)}
                        value={plan.room}
                        onChange={(room) => set({ room })}
                        disabled={isLocked('room') || loadingRooms}
                        invalid={clashes[item.key].some(({ part, row }) => part === 'room' && !row.warnsOnly)}
                        placeholder={loadingRooms ? 'Loading rooms' : 'Choose a room'}
                        availability={availability}
                    />
                </Line>

                <Line
                    label={item.type === 'second' ? 'Instructor, the same as the first schedule' : 'Instructor'}
                    note={was('instructor', item.instructor && formatFullName(item.instructor))}
                    stacked
                    side={item.type === 'second' ? null : (
                        <TbaButton isOn={!plan.instructor} name="Instructor" disabled={!plan.instructor || isLocked('instructor')} onClick={() => set({ instructor: null })} />
                    )}
                >
                    <InstructorPicker
                        label="Instructor"
                        groups={bySubject(withCurrent(instructors, item.instructor), teaching, item.subject)}
                        value={plan.instructor}
                        onChange={(instructor) => set({ instructor })}
                        disabled={item.type === 'second' || isLocked('instructor') || loadingInstructors}
                        invalid={!!secondClash || clashes[item.key].some(({ part, row }) => part === 'instructor' && !row.warnsOnly)}
                        placeholder={loadingInstructors ? 'Loading instructors' : item.type === 'second' ? 'To be announced' : 'Choose an instructor'}
                        wide
                        hoursOf={teaching && hoursOf}
                        availability={isOn && busy ? availability : undefined}
                    />
                </Line>
            </div>
        );
    };

    return (
        <FullScreen
            on
            label={`Week of ${heading}`}
            onEscape={() => (drag ? cancel() : asking ? setAsking(null) : picked ? setPicked(undefined) : !saving && leave(onClose))}
            // It stays over the page, also when the browser ends the full screen by itself.
            onLeave={() => {}}
        >
            <div
                ref={box}
                tabIndex={-1}
                className={cn('flex h-full outline-none', drag && (drag.byEdge ? 'cursor-ns-resize' : 'cursor-grabbing'))}
                {...handlers}
            >
                <PlannerList
                    heading={<SectionPicker heading={heading} yearLevels={yearLevels} current={section} disabled={saving} onPick={open} />}
                    items={shown}
                    picked={picked}
                    locked={locked}
                    onPick={pick}
                />

                <div className="flex min-w-0 flex-1 flex-col gap-3 overflow-y-auto bg-card px-6 py-4">
                    <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <h2 className="text-lg font-semibold">{item ? item.name : `Week of ${heading}`}</h2>
                        {item && <span className="text-sm text-muted-foreground">{item.code}{item.type === 'second' && ', second schedule'}</span>}

                        <div className="ml-auto flex items-center gap-2">
                            {asking ? (
                                <>
                                    <span className="text-sm">Discard {changed.length === 1 ? 'your change' : `your ${changed.length} changes`}?</span>
                                    {/* With a key it is a new button, and not "Close" with another text, so it takes the focus. */}
                                    <Button key="keep" type="button" variant="outline" autoFocus onClick={() => setAsking(null)}>Keep planning</Button>
                                    <Button type="button" variant="destructive" onClick={asking.go}>Discard</Button>
                                </>
                            ) : (
                                <>
                                    <Button type="button" variant="outline" disabled={!past.length || saving} onClick={undo}><Undo2 aria-hidden="true" /> Undo</Button>
                                    <Button type="button" variant="outline" disabled={saving} onClick={() => leave(onClose)}>Close</Button>
                                    {next && !hasChanges ? (
                                        // The next section opens at once, so a double click would jump over it.
                                        <Button type="button" onClick={(event) => event.detail < 2 && open(next)}>
                                            Next: {sectionName(next)} <ArrowRight aria-hidden="true" />
                                        </Button>
                                    ) : (
                                        <Button type="button" disabled={!hasChanges || saving || !busy} onClick={save}>
                                            {saving ? 'Saving…' : hasChanges ? `Save all (${changed.length})` : 'Save all'}
                                        </Button>
                                    )}
                                </>
                            )}
                        </div>
                    </div>

                    {item ? fields() : (
                        <p className="flex h-[7.75rem] items-center rounded-md bg-muted/50 px-4 text-sm text-muted-foreground xl:h-14">
                            Click a class to move it, or to choose its room and instructor.
                        </p>
                    )}

                    {/* Room for two lines, so the week stays in place while a class is dragged. */}
                    <div className="flex min-h-[3.75rem] items-start justify-between gap-6 border-t pt-3 text-sm">
                        {isError && !busy ? (
                            <div className="flex items-center gap-3">
                                <p className={MESSAGES.stop}>The schedules to compare with could not be loaded.</p>
                                <Button type="button" size="sm" variant="outline" onClick={() => refetch()}>Try again</Button>
                            </div>
                        ) : (
                            <>
                                <div aria-live="polite" aria-atomic="true" className="flex flex-wrap gap-x-4 gap-y-0.5">
                                    {busy && messages.map(({ tone, text }) => <p key={text} className={MESSAGES[tone]}>{text}</p>)}
                                </div>
                                <div className="flex shrink-0 flex-wrap justify-end gap-2">
                                    {meetsStudents && <StudentClashList groups={students.groups} subject={item.name} section={heading} meeting={meetingOf(item.plan)} className="h-8 text-xs" />}
                                    {other && (
                                        <Button type="button" size="sm" variant="outline" onClick={() => edit(trade || { [other.key]: offTheWeek(other.plan) })}>
                                            {trade ? 'Trade times with' : 'Take off the week:'} {other.name}
                                        </Button>
                                    )}
                                    {freeRoom && <Button type="button" size="sm" variant="outline" onClick={() => set({ room: freeRoom.id })}>Use {roomText(freeRoom)}</Button>}
                                </div>
                            </>
                        )}
                    </div>

                    <PlannerWeek
                        area={week}
                        items={shown}
                        picked={item}
                        busy={busy && (item ? rowsAround(item, [], elsewhere) : [])}
                        times={times}
                        free={free}
                        dragging={drag?.key}
                        canMove={({ isNstp, plan }) => !isNstp && canPlace(plan, locked)}
                        canStretch={!isLocked('time')}
                        dayButtons={DAYS.map((day) => (isOn
                            ? <DayButton key={day} day={day} isOn={item.plan.days.includes(day)} isAboveWeek disabled={isLocked('day')} onClick={() => pickDay(day)} />
                            : <span key={day}>{dayShort(day)}</span>))}
                        onPick={pick}
                        onPlace={set}
                    />
                </div>

                {drag && (
                    <div
                        ref={ghost}
                        aria-hidden="true"
                        style={{ translate: `${drag.x}px ${drag.y}px` }}
                        className={cn('pointer-events-none fixed -left-6 -top-3 z-50 w-44 rounded-md px-2.5 py-2 text-sm font-medium shadow-lg', BLOCKS.mine, isOn && 'invisible')}
                    >
                        {item?.name}
                    </div>
                )}
            </div>
        </FullScreen>
    );
}
