import { Skeleton } from '@/Components/ui/skeleton';

/** The Enroll Student page while the classes of the section load. */
export default function StudentEnrollmentSkeleton() {
    return (
        <div role="status" aria-label="Loading the classes" className="space-y-4">
            <div className="flex gap-2"><Skeleton className="h-14 w-14 shrink-0" /><Skeleton className="h-14 w-full" /><Skeleton className="h-14 w-10 shrink-0 sm:w-24" /></div>
            <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_22rem] xl:grid-cols-[minmax(0,1fr)_27rem]">
                <div className="space-y-4">
                    <div className="space-y-4 rounded-xl border bg-card p-5">
                        <div className="flex gap-5"><Skeleton className="h-9 grow" /><Skeleton className="h-9 w-32" /></div>
                        <Skeleton className="h-4 w-72 max-w-full" />
                    </div>
                    <div className="divide-y rounded-xl border bg-card">
                        <div className="px-5 py-3.5"><Skeleton className="h-5 w-48" /></div>
                        {Array.from({ length: 6 }, (_, row) => (
                            <div key={row} className="flex items-center justify-between gap-4 px-5 py-3">
                                <div className="grow space-y-2"><Skeleton className="h-4 w-56 max-w-full" /><Skeleton className="h-3 w-72 max-w-full" /></div>
                                <Skeleton className="h-8 w-24 shrink-0" />
                            </div>
                        ))}
                    </div>
                </div>
                <div className="space-y-3 rounded-xl border bg-card p-4"><Skeleton className="h-5 w-32" /><Skeleton className="h-80 w-full" /><Skeleton className="h-10 w-full" /></div>
            </div>
        </div>
    );
}
