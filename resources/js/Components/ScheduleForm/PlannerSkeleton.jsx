import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import FullScreen from './FullScreen';
import { MESSAGES } from './tones';

const times = (count, render) => Array.from({ length: count }, (_, i) => render(i));

/** The planner while the classes of its section are loading, or when they could not be. */
export default function PlannerSkeleton({ heading, failed, onRetry, onClose }) {
    return (
        <FullScreen on label={`Week of ${heading}`} onEscape={onClose} onLeave={() => {}}>
            <div className="flex h-full">
                <div className="flex w-72 shrink-0 flex-col border-r bg-muted/40">
                    <div className="space-y-2 border-b px-4 py-3.5">
                        <p className="truncate py-1 text-lg font-semibold leading-tight">{heading}</p>
                        {!failed && <Skeleton className="h-1.5 rounded-full" />}
                        {!failed && <Skeleton className="h-3 w-44" />}
                    </div>
                    {!failed && <div className="space-y-1.5 p-3">{times(6, (i) => <Skeleton key={i} className="h-16" />)}</div>}
                </div>

                <div className="flex min-w-0 flex-1 flex-col gap-4 bg-card px-6 py-4">
                    <div className="flex items-center gap-3">
                        {!failed && <Skeleton className="h-6 w-56" />}
                        <Button type="button" variant="outline" className="ml-auto" onClick={onClose}>Close</Button>
                    </div>
                    {failed ? (
                        <div className="flex items-center gap-3 border-t pt-4 text-sm">
                            <p role="alert" className={MESSAGES.stop}>The classes of this section could not be loaded.</p>
                            <Button type="button" size="sm" variant="outline" onClick={() => onRetry()}>Try again</Button>
                        </div>
                    ) : (
                        <>
                            <div className="grid grid-cols-2 gap-5 xl:grid-cols-4">{times(4, (i) => <Skeleton key={i} className="h-14" />)}</div>
                            <div className="mt-14 grid flex-1 grid-cols-7 gap-1.5 pl-16">{times(7, (i) => <Skeleton key={i} className="h-full" />)}</div>
                        </>
                    )}
                </div>
            </div>
        </FullScreen>
    );
}
