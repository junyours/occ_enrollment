import { Card } from '@/Components/ui/card';
import { Skeleton } from '@/Components/ui/skeleton';

/** The list of subjects, and next to it one subject with its sections. Phones start with the list. */
export default function AssignInstructorsSkeleton() {
    return (
        <div className="items-start gap-4 lg:grid lg:grid-cols-[20rem_minmax(0,1fr)]">
            <Card className="overflow-hidden rounded-xl">
                <div className="space-y-3 border-b p-4">
                    <Skeleton className="h-7 w-60" />
                    <Skeleton className="h-1.5 w-full rounded-full" />
                    <Skeleton className="h-11 w-full rounded-md lg:h-9" />
                </div>
                <div className="space-y-3 p-2">
                    <Skeleton className="ml-3 mt-1 h-3 w-20" />
                    {['w-40', 'w-52', 'w-32', 'w-44', 'w-48', 'w-36', 'w-52', 'w-40'].map((width, i) => (
                        <div key={i} className="space-y-2 px-3 py-1.5">
                            <div className="flex justify-between"><Skeleton className={`h-4 ${width}`} /><Skeleton className="h-4 w-8" /></div>
                            <Skeleton className="h-1 w-full rounded-full" />
                        </div>
                    ))}
                </div>
            </Card>

            <Card className="rounded-xl p-5 max-lg:hidden">
                <Skeleton className="h-6 w-72" />
                <Skeleton className="mt-2 h-4 w-56" />
                <div className="mt-4 space-y-3 rounded-lg bg-muted/50 p-4">
                    <Skeleton className="h-9 w-80 rounded-md" />
                    <div className="flex gap-1.5"><Skeleton className="h-6 w-28 rounded-full" /><Skeleton className="h-6 w-32 rounded-full" /><Skeleton className="h-6 w-28 rounded-full" /></div>
                </div>
                <Skeleton className="mb-4 mt-6 h-4 w-80" />
                <div className="space-y-1.5">
                    {Array.from({ length: 6 }, (_, i) => (
                        <div key={i} className="flex items-center gap-4 rounded-lg border px-3 py-3">
                            <Skeleton className="size-[1.125rem]" />
                            <Skeleton className="h-4 w-24" />
                            <Skeleton className="ml-6 h-4 w-52" />
                            <Skeleton className="ml-6 h-4 w-36" />
                        </div>
                    ))}
                </div>
            </Card>
        </div>
    );
}
