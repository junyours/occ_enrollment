import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/Components/ui/collapsible';
import { Switch } from '@/Components/ui/switch';
import { SCHEDULE_PARTS } from '@/Lib/scheduleLocks';
import { cn } from '@/Lib/Utils';
import axios from 'axios';
import { ChevronRight, Lock, LockOpen } from 'lucide-react';
import { useId, useRef } from 'react';

function Department({ department, onTurn, onLock }) {
    const { name, open, locked_parts: locked } = department;
    const id = useId();
    const isLocked = ({ key }) => locked.includes(key);

    return (
        <li className="px-4 py-3">
            <div className="flex items-center justify-between gap-4">
                <div className="min-w-0">
                    <p id={id} className="text-sm font-medium">{name}</p>
                    <p id={`${id}-state`} className="text-[13px] leading-5 text-muted-foreground">
                        {!open ? 'Off. They can only look at the schedules.'
                            : locked.length > 0 ? `On, but these are locked: ${SCHEDULE_PARTS.filter(isLocked).map(({ label }) => label).join(', ')}`
                                : 'On. They can change everything.'}
                    </p>
                </div>
                <Switch aria-labelledby={id} aria-describedby={`${id}-state`} checked={open} onCheckedChange={onTurn} />
            </div>
            {open && (
                <Collapsible defaultOpen={locked.length > 0}>
                    <CollapsibleTrigger className="group -mx-1 mt-1 flex items-center gap-1 rounded px-1 py-1 text-[13px] font-medium text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                        <ChevronRight aria-hidden="true" className="size-3.5 transition-transform group-data-[state=open]:rotate-90" />
                        Lock only some parts
                    </CollapsibleTrigger>
                    <CollapsibleContent>
                        <div className="flex flex-wrap gap-2 pb-1 pt-1.5">
                            {SCHEDULE_PARTS.map((part) => {
                                const Icon = isLocked(part) ? Lock : LockOpen;

                                return (
                                    <button
                                        key={part.key}
                                        type="button"
                                        aria-pressed={isLocked(part)}
                                        aria-label={`Lock ${part.label}`}
                                        onClick={() => onLock(part.key, !isLocked(part))}
                                        className={cn(
                                            'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                                            isLocked(part)
                                                ? 'border-amber-500 bg-amber-500 text-amber-950 hover:bg-amber-400'
                                                : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                        )}
                                    >
                                        <Icon aria-hidden="true" className="size-3.5" />
                                        {part.label}
                                    </button>
                                );
                            })}
                        </div>
                        <p className="pt-1 text-xs text-muted-foreground">“Add and delete” is for sections, subjects and second schedules.</p>
                    </CollapsibleContent>
                </Collapsible>
            )}
        </li>
    );
}

/** The line about it: how many departments can change their schedules. */
export function schedulingSummary(departments) {
    const on = departments.filter(({ open }) => open).length;

    if (departments.length === 0) return { text: 'There are no departments yet' };
    if (on === 0) return { text: 'Program heads can only look at the schedules', tone: 'Closed', label: 'All off' };
    if (on === departments.length) return { text: 'Program heads can change the schedules', tone: 'Open', label: 'All on' };

    return { text: `${on} of ${departments.length} departments can change their schedules`, tone: 'Scheduled', label: `${on} of ${departments.length} on` };
}

/** Whether program heads can change the semester's schedules: a switch for each department, and one for all of them. */
export function SchedulingSettings({ schoolYearId, departments, setDepartments, save, reload }) {
    const changes = useRef(0);
    const on = departments.filter(({ open }) => open).length;
    const isMixed = on > 0 && on < departments.length;

    // A switch moves at once. The answer of the last save has the ones before it too, so only that one is shown.
    const change = async (departmentId, to, request) => {
        const number = ++changes.current;
        setDepartments((current) => current.map((department) => (departmentId === null || department.id === departmentId ? to(department) : department)));

        const saved = await save(request);
        if (number !== changes.current) return;
        if (saved) setDepartments(saved.departments);
        else reload();
    };

    const turn = (departmentId, open) => change(
        departmentId,
        (department) => ({ ...department, open }),
        () => axios.patch(route('school-year.scheduling', { schoolYearId }), { department_id: departmentId, on: open }),
    );

    const lock = (departmentId, part, locked) => change(
        departmentId,
        (department) => ({
            ...department,
            locked_parts: locked ? [...department.locked_parts, part] : department.locked_parts.filter((other) => other !== part),
        }),
        () => axios.patch(route('school-year.schedule-locks.update', { schoolYearId }), { department_id: departmentId, parts: [part], locked }),
    );

    return (
        <ul className="divide-y rounded-lg border bg-card">
            {departments.length > 1 && (
                <li className="flex items-center justify-between gap-4 rounded-t-lg bg-muted/50 px-4 py-2.5">
                    <p className="text-sm font-medium">All departments</p>
                    <Switch
                        aria-label={`Scheduling for all departments. ${schedulingSummary(departments).label}`}
                        checked={on === departments.length}
                        onCheckedChange={(open) => turn(null, open)}
                        // Some are on and some are off: in the middle. The next press turns all of them on.
                        className={cn(isMixed && 'data-[state=unchecked]:bg-primary/50 [&>span]:!translate-x-2')}
                    />
                </li>
            )}
            {departments.map((department) => (
                <Department
                    key={department.id}
                    department={department}
                    onTurn={(open) => turn(department.id, open)}
                    onLock={(part, locked) => lock(department.id, part, locked)}
                />
            ))}
        </ul>
    );
}
