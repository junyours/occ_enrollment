// What the guide of the schedule form says and where it shows it.

// Beside the part it explains where there is room, over the menu or the list on the left.
const SIDES = ['left', 'below', 'above'];

/**
 * The steps of the guide, from the top of the form down. `target` is the `data-guide` of
 * the part a step lights up, and with `isUsable` that part can be tried meanwhile. `rows`
 * explain colors as [color, name, text], drawn as the `look`: blocks, bars or words.
 */
export function guideSteps({ isWide, isFull, isTimed, days, nstp, groupName, keepsInstructor, locked, closeName }) {
    const isLocked = (part) => locked.includes(part);
    const one = nstp ? 'section' : 'class';
    const group = nstp ? groupName : 'the section';

    const fields = {
        target: 'fields',
        isUsable: true,
        title: keepsInstructor ? 'Time and room' : 'Time, room and instructor',
        text: [
            `Choose when it starts, how long it is${keepsInstructor ? ' and the room' : ', the room and the instructor'}. Once the day and time are set, the lists show what is free.`,
            'Not decided yet? Click TBA. Choosing something turns it off again.',
            ['time', 'room', 'instructor'].some(isLocked) && 'What says Locked can only be changed after the registrar unlocks it.',
        ],
    };

    const theDays = {
        target: 'days',
        isUsable: true,
        title: nstp ? 'The day' : 'The days',
        text: isLocked('day') ? ['The registrar has locked the day, so it stays as it is.'] : [
            nstp
                ? 'Click the day this section meets. It can have only one.'
                : 'Click a day to add it, and again to take it off. The class meets at the same time on all its days.',
            `No day yet? Click ${isWide ? 'Day TBA' : 'TBA'}.`,
        ],
    };

    const status = {
        target: 'status',
        isUsable: true,
        title: 'Is it free?',
        text: ['This line checks the schedule while you change it.'],
        look: 'words',
        rows: [
            ['good', 'Green', 'It is free.'],
            ['stop', 'Red', 'Something is in the way. It says what, and buttons offer a free time or room.'],
            !nstp && ['warn', 'Yellow', 'An NSTP class is at the same time. You can still save.'],
        ],
    };

    const busyRows = (free) => [
        ['busy', 'Busy', isWide && `The icon shows if it is ${group}, the room or the instructor.`],
        ['mine', `This ${one}`],
        free,
        ['stop', 'In the way', "You can't save."],
        !nstp && ['warn', 'NSTP class', 'You can still save.'],
    ];

    const week = {
        target: 'week',
        isUsable: true,
        title: 'What the colors mean',
        look: 'blocks',
        rows: busyRows(['free', 'Free', isTimed ? 'Shown while you drag.' : `The ${one} fits here.`]),
        text: ['Point at a block to see its details.'],
    };

    const strip = {
        target: 'week',
        isUsable: true,
        title: 'Who is busy when',
        look: 'bars',
        rows: busyRows(false),
        text: [
            `Each bar is the day from 7 AM to 10 PM: for ${group}, the room and the instructor.`,
            !isLocked('time') && 'Once the day and time are set, drag the blue box or click a free spot to change the time.',
        ],
    };

    // The same rules as in the timetable.
    const canMove = isTimed
        ? !isLocked('day') || !isLocked('time')
        : !isLocked('time') && !(isLocked('day') && days.length === 0);
    const canClick = !isLocked('time') || days.length === 1;
    const itsDays = days.length > 1 ? ' under one of its days' : isLocked('day') ? ' under its day' : '';

    const move = canMove && {
        target: 'week',
        isUsable: true,
        title: isTimed ? 'Move it in the week' : 'Put it in the week',
        text: isTimed ? [
            isLocked('day') ? 'Drag the blue block up or down to another time.'
                : isLocked('time') ? 'Drag the blue block to another day.'
                    : 'Drag the blue block to another time or day. Green shows where it fits.',
            !isLocked('time') && 'Pull its bottom edge to make it longer or shorter.',
            canClick && `You can also click a free spot${itsDays}.`,
        ] : [
            `This ${one} has no time yet. Click a green spot to put it there.`,
            'After that you can drag it.',
        ],
        note: 'Try it now. Nothing is saved.',
    };

    const save = {
        target: 'save',
        sides: ['below', 'left', 'above'],
        title: 'Save it',
        text: [
            "Nothing changes until you click Save. While something red is in the way, it can't be saved.",
            `${closeName} closes the form without saving.`,
        ],
    };

    const full = {
        target: 'full',
        sides: ['below'],
        title: 'Full screen',
        text: [`Makes the week bigger, with ${nstp ? `the ${groupName} sections` : 'the classes of this section'} on the left. Good for setting many in a row.`],
    };

    const list = {
        target: 'list',
        sides: ['right'],
        title: nstp ? `The ${groupName} sections` : 'The classes of this section',
        text: [
            'Click one to open it. The form stays open after you save, so you can go on with the next.',
            `TBA shows what is still missing. Red is in the way of this ${one}.`,
        ],
    };

    const steps = isWide
        ? [fields, status, theDays, week, move, save, isFull ? list : full]
        : [theDays, fields, strip, status, save];

    return steps.filter(Boolean).map((step, i, all) => ({
        sides: SIDES,
        ...step,
        rows: step.rows?.filter(Boolean),
        text: [...step.text, i === all.length - 1 && 'To see this guide again, click the question mark at the top.'].filter(Boolean),
        note: i === 0 ? `You can try things while you read. Nothing is saved, and the ${one} goes back to how it was when the guide ends.` : step.note,
    }));
}

const AROUND = 6; // the light is a little larger than the part
const GAP = 12;   // between the light and the card
const EDGE = 8;   // between the card and the window

const between = (value, least, most) => Math.max(least, Math.min(value, most));

// The part of the window to light up: around these boxes, as far as they are in sight.
export function spotOf(boxes, view) {
    const inside = (value, size) => between(value, 3, size - 3);
    const left = inside(Math.min(...boxes.map((box) => box.left)) - AROUND, view.width);
    const top = inside(Math.min(...boxes.map((box) => box.top)) - AROUND, view.height);

    return {
        left,
        top,
        width: inside(Math.max(...boxes.map((box) => box.right)) + AROUND, view.width) - left,
        height: inside(Math.max(...boxes.map((box) => box.bottom)) + AROUND, view.height) - top,
    };
}

// Where the card goes: on the first of these sides with room for it. Without room anywhere
// it covers some of the last one, as all of the card must stay in sight.
export function cardPlace(spot, card, view, sides) {
    const places = {
        left: { left: spot.left - GAP - card.width, top: spot.top },
        right: { left: spot.left + spot.width + GAP, top: spot.top },
        below: { left: spot.left, top: spot.top + spot.height + GAP },
        above: { left: spot.left, top: spot.top - GAP - card.height },
    };
    const last = { left: view.width - card.width - EDGE, top: view.height - card.height - EDGE };
    const hasRoom = (side) => {
        const edge = side === 'left' || side === 'right' ? 'left' : 'top';
        return places[side][edge] >= EDGE && places[side][edge] <= last[edge];
    };
    const { left, top } = places[sides.find(hasRoom) ?? sides.at(-1)];

    return { left: between(left, EDGE, last.left), top: between(top, EDGE, last.top) };
}
