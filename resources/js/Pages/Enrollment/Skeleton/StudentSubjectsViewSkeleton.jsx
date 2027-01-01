import { Skeleton } from '@/Components/ui/skeleton';

/** The subjects page of an enrolled student while the subjects load. */
export default function StudentSubjectsViewSkeleton() {
    return (
        <div role="status" aria-label="Loading the subjects" className="space-y-4">
            <div className="flex gap-2"><Skeleton className="h-14 w-14 shrink-0" /><Skeleton className="h-14 w-full" /><Skeleton className="h-14 w-14 shrink-0 sm:w-28" /></div>
            <div className="flex min-h-7 items-center justify-center"><Skeleton className="h-4 w-80 max-w-full" /></div>
            <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_22rem] xl:grid-cols-[minmax(0,1fr)_27rem]">
                <div className="divide-y rounded-xl border bg-card">
                    <div className="px-5 py-3.5"><Skeleton className="h-5 w-32" /></div>
                    {Array.from({ length: 7 }, (_, row) => (
                        <div key={row} className="flex items-center justify-between gap-4 px-5 py-3">
                            <div className="grow space-y-2"><Skeleton className="h-4 w-56 max-w-full" /><Skeleton className="h-3 w-72 max-w-full" /></div>
                            <Skeleton className="h-8 w-24 shrink-0" />
                        </div>
                    ))}
                </div>
                <div className="space-y-3 rounded-xl border bg-card p-4"><Skeleton className="h-5 w-32" /><Skeleton className="h-80 w-full" /><Skeleton className="h-10 w-full" /></div>
            </div>
        </div>
    );
}
