import { Card, CardContent } from '@/Components/ui/card';
import { Separator } from '@/Components/ui/separator';
import { Skeleton } from '@/Components/ui/skeleton';

const times = (count, render) => Array.from({ length: count }, (_, i) => render(i));

/** The sections page while it loads. A semester that is closed has nothing about the schedules. */
export default function SectionsDashboardSkeleton({ viewOnly = false }) {
    return (
        <>
            {!viewOnly && (
                <Card className="flex items-center gap-4 px-5 py-4">
                    <Skeleton className="size-10 shrink-0 rounded-lg" />
                    <div className="flex-1 space-y-2">
                        <Skeleton className="h-4 w-64 max-w-full" />
                        <Skeleton className="h-1.5 max-w-md rounded-full" />
                        <Skeleton className="h-3 w-72 max-w-full" />
                    </div>
                </Card>
            )}

            <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
                {times(4, (card) => (
                    <Card key={card}>
                        <div className="mb-2 flex h-[3.25rem] items-end px-6"><Skeleton className="h-7 w-36" /></div>
                        <Separator />
                        <CardContent className="pt-6">
                            <div className="divide-y rounded-md border">
                                {times(5, (row) => (
                                    <div key={row} className="flex h-14 items-center gap-6 px-3">
                                        <Skeleton className="h-5 w-6 shrink-0" />
                                        {!viewOnly && <Skeleton className="h-4 w-24 shrink-0" />}
                                        <Skeleton className="h-2 flex-1 rounded-full" />
                                        <Skeleton className="h-6 w-28 shrink-0" />
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    </Card>
                ))}
            </div>
        </>
    );
}
