// The parts of a class schedule the registrar can lock for program heads.
// Keys match App\Services\ScheduleLocks::PARTS.
export const SCHEDULE_PARTS = [
    { key: 'day', label: 'Day' },
    { key: 'time', label: 'Time' },
    { key: 'room', label: 'Room' },
    { key: 'instructor', label: 'Instructor' },
    { key: 'classes', label: 'Add & delete' },
];

export const ALL_PARTS = SCHEDULE_PARTS.map((part) => part.key);

// What the edit form can change; a second schedule keeps the class's instructor.
const MAIN_FIELDS = ['day', 'time', 'room', 'instructor'];
const SECOND_FIELDS = ['day', 'time', 'room'];

export const canEditSchedule = (locked, type = 'main') =>
    (type === 'second' ? SECOND_FIELDS : MAIN_FIELDS).some((field) => !locked.includes(field));
