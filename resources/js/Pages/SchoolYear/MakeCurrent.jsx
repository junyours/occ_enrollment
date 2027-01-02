import { useState } from 'react';
import {
    AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import { semesterTitle, termName } from '@/Lib/semester';
import { Flag } from 'lucide-react';
import { StateBadge } from './SettingsRow';
import { TryAgain } from './TryAgain';

/** What is ready in a semester, and the button that makes it the current one. It asks first, but never refuses. */
export function MakeCurrent({ schoolYear, current, checks, query, onConfirm }) {
    const [asking, setAsking] = useState(false);
    const missing = checks?.filter(({ ok, missing: what }) => !ok && what).map(({ missing: what }) => what) ?? [];

    return (
        <>
            {checks ? (
                <ul className="divide-y rounded-lg border bg-card">
                    {checks.map(({ title, text, ok, label }) => (
                        <li key={title} className="flex items-center gap-4 px-4 py-2.5">
                            <div className="min-w-0 flex-1">
                                <p className="text-sm font-medium">{title}</p>
                                <p className="text-[13px] leading-5 text-muted-foreground">{text}</p>
                            </div>
                            <StateBadge tone={ok ? 'Open' : 'Paused'}>{label}</StateBadge>
                        </li>
                    ))}
                </ul>
            ) : query.isError ? (
                <TryAgain onClick={() => query.refetch()}>What is ready could not be loaded.</TryAgain>
            ) : (
                <div role="status" aria-label="Checking what is ready"><Skeleton className="h-[15.5rem] w-full rounded-lg" /></div>
            )}
            <Button type="button" size="sm" className="mt-4" onClick={() => setAsking(true)}>
                <Flag aria-hidden="true" />
                Make it current
            </Button>

            <AlertDialog open={asking} onOpenChange={setAsking}>
                <AlertDialogContent className="w-[calc(100%-2rem)] max-w-md rounded-xl">
                    <AlertDialogHeader className="text-left">
                        <AlertDialogTitle>Make {semesterTitle(schoolYear)} current?</AlertDialogTitle>
                        <AlertDialogDescription>
                            {current ? `It replaces ${semesterTitle(current)} right away: ` : 'From now on, '}
                            the dashboards, the class lists and the app open on {termName(schoolYear)} for everyone.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    {missing.length > 0 && (
                        <div className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
                            <p className="font-medium">Not ready yet</p>
                            <ul className="mt-1 list-disc space-y-0.5 pl-5">
                                {missing.map((what) => <li key={what}>{what[0].toUpperCase() + what.slice(1)}</li>)}
                            </ul>
                        </div>
                    )}
                    <AlertDialogFooter className="gap-2 sm:space-x-0">
                        <AlertDialogCancel className="mt-0">Cancel</AlertDialogCancel>
                        <AlertDialogAction onClick={onConfirm}>{missing.length > 0 ? 'Make it current anyway' : 'Make it current'}</AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}
