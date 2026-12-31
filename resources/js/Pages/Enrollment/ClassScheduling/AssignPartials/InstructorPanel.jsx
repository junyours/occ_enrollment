import InstructorPicker from '@/Components/ScheduleForm/InstructorPicker';
import { hoursWith, instructorsOf } from '@/Lib/assignInstructors';
import { cn, formatFullName } from '@/Lib/Utils';

/**
 * Where the instructor for a subject is chosen: from everyone, with the hours a week they
 * have, or with one click from those who teach it already or taught it in another semester.
 */
export default function InstructorPanel({ instructors, departmentId, subject, classes, hours, edits, chosen, onChoose }) {
    const isOwn = (instructor) => instructor.department_id === departmentId;
    const ownFirst = [...instructors.filter(isOwn), ...instructors.filter((instructor) => !isOwn(instructor))];

    // Who has left can't get a class any more.
    const listed = new Map(instructors.map((instructor) => [instructor.id, instructor]));
    const current = instructorsOf(subject.classes, edits, chosen).filter(({ id }) => listed.has(id));
    const before = subject.before.filter((id) => listed.has(id) && !current.some((one) => one.id === id)).slice(0, 5);

    const savedHours = hours[chosen] ?? 0;
    const newHours = hoursWith(hours, classes, edits, chosen);

    const names = (label, people) => people.length > 0 && (
        <div className="flex flex-wrap items-center gap-1.5">
            <span className="mr-0.5 text-xs text-muted-foreground max-sm:w-full">{label}</span>
            {people.map(({ id, count }) => (
                <button
                    key={id}
                    type="button"
                    aria-pressed={id === chosen}
                    onClick={() => onChoose(id)}
                    className={cn(
                        'inline-flex items-center gap-1.5 rounded-full border bg-card px-2.5 py-1 text-xs font-medium outline-none hover:border-primary/50 hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring max-sm:min-h-9 max-sm:px-3',
                        id === chosen && 'border-primary bg-primary/10 text-primary hover:bg-primary/15',
                    )}
                >
                    {formatFullName(listed.get(id))}
                    {count !== undefined && <span title="Sections" className="tabular-nums opacity-70">{count}</span>}
                </button>
            ))}
        </div>
    );

    return (
        <div className="mt-4 space-y-3 rounded-lg bg-muted/50 p-3 sm:p-4">
            <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                <div className="w-full sm:w-80">
                    <InstructorPicker
                        label="Instructor"
                        instructors={ownFirst}
                        groupOf={(instructor) => (isOwn(instructor) ? 'Your department' : 'Other departments')}
                        value={chosen}
                        onChange={onChoose}
                        placeholder="Choose an instructor"
                        availability={(_, id) => <span className="shrink-0 text-xs tabular-nums text-muted-foreground">{hoursWith(hours, classes, edits, id)} h</span>}
                    />
                </div>
                {chosen !== null && (
                    <p className="text-sm text-muted-foreground">
                        <b className="font-semibold text-foreground">{savedHours}</b> hours a week
                        {newHours !== savedHours && <> now, <b className="font-semibold text-primary">{newHours}</b> after saving</>}
                    </p>
                )}
            </div>

            {(current.length > 0 || before.length > 0) && (
                <div className="flex flex-wrap gap-x-5 gap-y-2">
                    {names('Teaches it', current)}
                    {names('Taught it before', before.map((id) => ({ id })))}
                </div>
            )}
        </div>
    );
}
