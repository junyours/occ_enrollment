// The parts of a class schedule the registrar can lock for program heads.
// Keys match App\Services\ScheduleLocks::PARTS.
export const SCHEDULE_PARTS = [
    { key: 'day', label: 'Day', name: 'day' },
    { key: 'time', label: 'Time', name: 'time' },
    { key: 'room', label: 'Room', name: 'room' },
    { key: 'instructor', label: 'Instructor', name: 'instructor' },
    { key: 'classes', label: 'Add & delete' },
];

export const ALL_PARTS = SCHEDULE_PARTS.map((part) => part.key);

// What the edit form can change; a second schedule keeps the class's instructor.
const MAIN_FIELDS = ['day', 'time', 'room', 'instructor'];
const SECOND_FIELDS = ['day', 'time', 'room'];

export const canEditSchedule = (locked, type = 'main') =>
    (type === 'second' ? SECOND_FIELDS : MAIN_FIELDS).some((field) => !locked.includes(field));

const joinNames = (names) => names.length < 2
    ? names.join('')
    : `${names.slice(0, -1).join(', ')} or ${names[names.length - 1]}`;

// { title, text } for the program head's notice, or null when nothing is locked.
export const describeLocks = (locked) => {
    if (!locked.length) return null;

    if (ALL_PARTS.every((part) => locked.includes(part))) {
        return {
            title: 'Schedules are locked',
            text: 'The registrar has locked the schedules for this semester. You can view them, but not change them.',
        };
    }

    const fields = SCHEDULE_PARTS.filter(({ key }) => key !== 'classes' && locked.includes(key)).map(({ name }) => name);
    const sentences = [];
    if (fields.length) sentences.push(`You can't change the ${joinNames(fields)}.`);
    if (locked.includes('classes')) sentences.push("You can't add or delete subjects, second schedules or sections.");

    return {
        title: 'The registrar has locked parts of the schedule',
        text: `${sentences.join(' ')} Everything else is still open.`,
    };
};
