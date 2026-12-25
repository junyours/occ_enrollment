import { useEffect, useRef } from 'react';
import { Lock } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { cn } from '@/Lib/Utils';

/**
 * The schedules of the section next to the full screen form, to go from one to the
 * next. `items` come from `listItem`, and so does `draft`: the current one as it is in
 * the form, once that has changes. `asking` is the item that was clicked while the form
 * has changes; it asks about them right there.
 */
export default function ClassRail({ heading, items, current, currentName, draft, clashKeys, asking, disabled, onPick, onKeep, onDiscard }) {
    const here = useRef(null);
    // NSTP sections have schedules of their own, so those classes stay TBA here.
    const counted = items.filter((item) => !item.isNstp);
    const unfinished = counted.filter((item) => item.missing.length > 0).length;

    useEffect(() => {
        here.current?.scrollIntoView({ block: 'nearest' });
    }, [current]);

    return (
        <nav aria-label="Classes of this section" data-guide="list" className="flex w-64 shrink-0 flex-col border-r bg-muted/40 2xl:w-72">
            <div className="border-b px-4 py-4">
                <p className="truncate text-lg font-semibold">{heading}</p>
                <p className="text-xs text-muted-foreground">{unfinished ? `${unfinished} of ${counted.length} not complete yet` : 'All complete'}</p>
            </div>

            <ul className="flex-1 space-y-1 overflow-y-auto p-2">
                {items.map((item) => {
                    const isCurrent = item.key === current;
                    const { when, missing } = (isCurrent && draft) || item;

                    return (
                        <li key={item.key} ref={isCurrent ? here : undefined}>
                            <button
                                type="button"
                                aria-current={isCurrent || undefined}
                                disabled={disabled || item.isLocked}
                                title={item.isLocked ? 'Locked by the registrar' : undefined}
                                onClick={() => onPick(item)}
                                className={cn(
                                    'block w-full rounded-md border border-transparent px-2.5 py-2 text-left text-xs text-muted-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring',
                                    isCurrent
                                        ? 'border-primary bg-primary/10'
                                        : clashKeys.includes(item.key)
                                            ? 'border-red-400 bg-red-100 dark:border-red-700 dark:bg-red-950'
                                            : 'enabled:hover:bg-accent',
                                )}
                            >
                                <span className="flex items-start gap-1.5 text-sm font-medium text-foreground">
                                    <span className="line-clamp-2 min-w-0 flex-1">{item.name}</span>
                                    {item.isLocked && <Lock className="mt-0.5 size-3.5 shrink-0" aria-label="Locked by the registrar" />}
                                </span>
                                {item.note && <span className="block italic">{item.note}</span>}
                                {when && <span className="block">{when}</span>}
                                {item.isNstp ? (
                                    <span className="block italic">Set by NSTP</span>
                                ) : missing.length > 0 && (
                                    <span className="block font-medium text-amber-700 dark:text-amber-400">TBA: {missing.join(', ')}</span>
                                )}
                                {isCurrent && draft && <span className="block font-medium text-primary">Not saved yet</span>}
                            </button>

                            {asking === item.key && (
                                <div role="alert" className="mt-1 space-y-2 rounded-md border bg-background p-2.5 text-xs">
                                    <p>Discard your changes to {currentName}?</p>
                                    <div className="flex gap-2">
                                        <Button type="button" size="sm" variant="outline" autoFocus className="h-8 flex-1 px-2 text-xs" onClick={onKeep}>Keep editing</Button>
                                        <Button type="button" size="sm" variant="destructive" className="h-8 flex-1 px-2 text-xs" onClick={onDiscard}>Discard</Button>
                                    </div>
                                </div>
                            )}
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
