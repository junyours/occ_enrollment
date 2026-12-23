import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import { ALL_PARTS, SCHEDULE_PARTS } from '@/Lib/scheduleLocks';
import { cn } from '@/Lib/Utils';
import axios from 'axios';
import { Lock, LockOpen } from 'lucide-react';
import React, { useEffect, useState } from 'react';

function LockCard({ title, isLocked, isMixed = () => false, disabled, onChange }) {
    const lockedCount = ALL_PARTS.filter(isLocked).length;
    const allLocked = lockedCount === ALL_PARTS.length;
    const anyLocked = lockedCount > 0 || ALL_PARTS.some(isMixed);

    return (
        <div role="group" aria-label={title} className="space-y-3 rounded-lg border bg-card p-3 shadow-sm">
            <div className="flex items-center justify-between gap-3">
                <div className="min-w-0">
                    <p className="text-sm font-semibold">{title}</p>
                    <Badge
                        variant="outline"
                        className={cn('mt-1', anyLocked
                            ? 'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200'
                            : 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200')}
                    >
                        {allLocked ? 'Everything locked' : anyLocked ? 'Partly locked' : 'Open'}
                    </Badge>
                </div>
                <Button type="button" variant="outline" size="sm" className="shrink-0" disabled={disabled} onClick={() => onChange(ALL_PARTS, !allLocked)}>
                    {allLocked ? <LockOpen aria-hidden="true" /> : <Lock aria-hidden="true" />}
                    {allLocked ? 'Unlock everything' : 'Lock everything'}
                </Button>
            </div>
            <div className="flex flex-wrap gap-2">
                {SCHEDULE_PARTS.map(({ key, label }) => {
                    const locked = isLocked(key);
                    const mixed = !locked && isMixed(key);
                    const Icon = locked || mixed ? Lock : LockOpen;

                    return (
                        <button
                            key={key}
                            type="button"
                            aria-pressed={mixed ? 'mixed' : locked}
                            title={mixed ? `${label}: locked in some departments` : `${label}: ${locked ? 'locked' : 'open'}`}
                            disabled={disabled}
                            onClick={() => onChange([key], !locked)}
                            className={cn(
                                'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed',
                                locked
                                    ? 'border-amber-500 bg-amber-500 text-amber-950 hover:bg-amber-400'
                                    : mixed
                                        ? 'border-dashed border-amber-500 text-amber-800 hover:bg-amber-50 dark:text-amber-200 dark:hover:bg-amber-950'
                                        : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                            )}
                        >
                            <Icon className="h-3.5 w-3.5" aria-hidden="true" />
                            {label}
                        </button>
                    );
                })}
            </div>
        </div>
    );
}

// What program heads can't change in a semester's schedules, by department.
// `save` runs a request and reports it in the dialog's footer; it gives back
// the response data, or null when the change was not saved.
function ScheduleLocks({ schoolYearId, saving, save }) {
    const [departments, setDepartments] = useState(null);
    const [loadError, setLoadError] = useState(false);
    const [retry, setRetry] = useState(0);

    useEffect(() => {
        const controller = new AbortController();
        setLoadError(false);

        axios.get(route('school-year.schedule-locks', { schoolYearId }), { signal: controller.signal })
            .then(({ data }) => setDepartments(data.departments))
            .catch(() => { if (!controller.signal.aborted) setLoadError(true); });

        return () => controller.abort();
    }, [schoolYearId, retry]);

    const change = async (departmentId, parts, locked) => {
        if (saving) return;
        const previous = departments;
        setDepartments(departments.map((department) => departmentId === null || department.id === departmentId
            ? {
                ...department,
                locked_parts: ALL_PARTS.filter((part) => parts.includes(part) ? locked : department.locked_parts.includes(part)),
            }
            : department));

        const data = await save(() => axios.patch(route('school-year.schedule-locks.update', { schoolYearId }), {
            department_id: departmentId, parts, locked,
        }));
        setDepartments(data?.departments ?? previous);
    };

    if (loadError) {
        return (
            <div className="space-y-3 rounded-lg border border-destructive/20 bg-destructive/5 p-4">
                <p className="text-sm text-destructive" role="alert">The schedule locks could not be loaded.</p>
                <Button type="button" variant="outline" size="sm" onClick={() => setRetry((value) => value + 1)}>Try Again</Button>
            </div>
        );
    }

    if (!departments) {
        return (
            <div className="space-y-3" role="status" aria-label="Loading schedule locks">
                {[0, 1].map((card) => (
                    <div key={card} className="space-y-3 rounded-lg border bg-card p-3 shadow-sm">
                        <div className="flex items-center justify-between gap-3">
                            <div className="space-y-2"><Skeleton className="h-4 w-40" /><Skeleton className="h-5 w-16 rounded-full" /></div>
                            <Skeleton className="h-8 w-32" />
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {SCHEDULE_PARTS.map(({ key }) => <Skeleton key={key} className="h-7 w-20 rounded-full" />)}
                        </div>
                    </div>
                ))}
            </div>
        );
    }

    if (!departments.length) {
        return <p className="text-sm text-muted-foreground">There are no departments yet.</p>;
    }

    return (
        <div className="space-y-3">
            {departments.length > 1 && (
                <LockCard
                    title="All departments"
                    isLocked={(part) => departments.every(({ locked_parts }) => locked_parts.includes(part))}
                    isMixed={(part) => departments.some(({ locked_parts }) => locked_parts.includes(part))}
                    disabled={saving}
                    onChange={(parts, locked) => change(null, parts, locked)}
                />
            )}
            {departments.map(({ id, name, locked_parts }) => (
                <LockCard
                    key={id}
                    title={name}
                    isLocked={(part) => locked_parts.includes(part)}
                    disabled={saving}
                    onChange={(parts, locked) => change(id, parts, locked)}
                />
            ))}
        </div>
    );
}

export default ScheduleLocks;
