import { useRef, useState } from 'react';
import { DAYS, DAY_END, DAY_START, dragged, movedTo } from '@/Lib/scheduleForm';
import { canPlace, daysAt, isSamePlace, meetingOf, offTheWeek } from '@/Lib/sectionPlan';

// How many pixels the pointer moves before it is a drag and not a click.
const SLACK = 5;
// A class from the list hangs this many minutes above the pointer.
const GRIP = 15;

/**
 * Drags a class from the list to the week, to another time in the week, longer or shorter by
 * its bottom edge, and from the week back to the list. The `handlers` go on the element around
 * the list and the week. While it is dragged, `drag` is { key, place, … }: the place is where it
 * would go, or null where it can't.
 */
export function useClassDrag({ week, items, locked, disabled, onStart, onDrop }) {
    const held = useRef(null);
    const ghost = useRef(null); // what follows the pointer outside the week
    const [drag, setDrag] = useState(null);

    const placeAt = ({ clientX, clientY }) => {
        const { plan, day, byEdge, y } = held.current;
        const box = week.current?.getBoundingClientRect();
        if (!box) return null;

        const minutes = (pixels) => (pixels / box.height) * (DAY_END - DAY_START);
        if (byEdge) return { days: plan.days, ...dragged(meetingOf(plan), minutes(clientY - y), true) };

        const column = Math.floor(((clientX - box.left) / box.width) * DAYS.length);
        const isOver = column >= 0 && column < DAYS.length && clientY > box.top - 30 && clientY < box.bottom + 30;

        if (!isOver) {
            // Only from the week, so that a shaky click in the list takes nothing off.
            const isBack = day && !locked.includes('day') && !locked.includes('time')
                && document.elementFromPoint(clientX, clientY)?.closest('[data-class-list]');
            return isBack ? offTheWeek(plan) : null;
        }

        return {
            days: locked.includes('day') ? plan.days : daysAt(plan, DAYS[column], day),
            ...(locked.includes('time') ? { start: plan.start, length: plan.length }
                : day ? dragged(meetingOf(plan), minutes(clientY - y))
                    : movedTo(DAY_START + minutes(clientY - box.top) - GRIP, plan.length)),
        };
    };

    const cancel = () => {
        held.current = null;
        setDrag(null);
    };

    const press = (event) => {
        const block = event.target.closest('[data-schedule]');
        const item = block && items.find(({ key }) => key === block.dataset.schedule);
        if (!item || disabled || held.current?.isMoving || event.button !== 0 || !canPlace(item.plan, locked)) return;

        held.current = {
            key: item.key,
            plan: item.plan,
            day: block.dataset.day,
            byEdge: 'edge' in event.target.dataset,
            pointer: event.pointerId,
            x: event.clientX,
            y: event.clientY,
        };
    };

    const move = (event) => {
        // Another finger or the mouse does not move it.
        if (event.pointerId !== held.current?.pointer) return;

        const { key, plan, day, byEdge, x, y, isMoving } = held.current;
        if (!isMoving) {
            if (Math.hypot(event.clientX - x, event.clientY - y) < SLACK) return;
            held.current.isMoving = true;
            event.currentTarget.setPointerCapture(event.pointerId);
            onStart(key);
        }

        if (ghost.current) ghost.current.style.translate = `${event.clientX}px ${event.clientY}px`;
        const place = placeAt(event);
        setDrag((now) => (now && isSamePlace(now.place, place) ? now : { key, plan, day, byEdge, place, x, y }));
    };

    const drop = (event) => {
        if (event.pointerId !== held.current?.pointer) return;

        const { key, plan, isMoving } = held.current;
        const place = isMoving && placeAt(event);
        cancel();
        if (place && !isSamePlace(place, plan)) onDrop(key, place);
    };

    const lose = (event) => event.pointerId === held.current?.pointer && cancel();

    return {
        drag,
        ghost,
        cancel,
        handlers: { onPointerDown: press, onPointerMove: move, onPointerUp: drop, onPointerCancel: lose, onLostPointerCapture: lose },
    };
}
