import { Card } from '@/Components/ui/card';
import { Skeleton } from '@/Components/ui/skeleton';

const BARS = ['55%', '70%', '45%', '20%', '10%', '40%', '75%', '55%', '35%', '60%', '90%', '45%', '30%', '20%', '25%', '15%', '10%', '12%'];

const rows = (count) => Array.from({ length: count }, (_, index) => index);

const Block = ({ children, className = '' }) => (
    <Card className={`min-w-0 rounded-xl px-5 py-4 ${className}`}>
        <Skeleton className="mb-4 h-5 w-32" />
        {children}
    </Card>
);

/** The shape of the page while its numbers load, so nothing jumps when they arrive. */
export default function EnrollmentStatisticsSkeleton() {
    return (
        <div className="space-y-4" aria-hidden="true">
            <div className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                {rows(4).map((tile) => (
                    <Card key={tile} className="relative rounded-xl px-4 py-3.5 sm:px-5 sm:py-4">
                        <Skeleton className="absolute right-4 top-4 hidden size-10 rounded-xl sm:block" />
                        <Skeleton className="h-5 w-24" />
                        <Skeleton className="my-1.5 h-8 w-20" />
                        <Skeleton className="h-4 w-full max-w-44" />
                    </Card>
                ))}
            </div>

            <div className="grid gap-4 min-[1400px]:grid-cols-[minmax(0,1fr)_380px]">
                <Block>
                    <div className="divide-y border-t">
                        {rows(8).map((row) => (
                            <div key={row} className="flex h-[50px] items-center gap-6">
                                <Skeleton className="h-4 w-24 shrink-0" />
                                {rows(4).map((year) => <Skeleton key={year} className="h-4 min-w-0 flex-1" />)}
                                <Skeleton className="hidden h-4 w-16 shrink-0 sm:block" />
                            </div>
                        ))}
                    </div>
                </Block>
                <div className="grid gap-4 lg:grid-cols-2 min-[1400px]:grid-cols-1 min-[1400px]:grid-rows-[auto_1fr]">
                    {[4, 6].map((count) => (
                        <Block key={count}>
                            <div className="space-y-3.5">
                                {rows(count).map((row) => (
                                    <div key={row} className="flex items-center gap-3">
                                        <Skeleton className="h-4 w-16" />
                                        <Skeleton className="h-2.5 flex-1" />
                                        <Skeleton className="h-4 w-12" />
                                    </div>
                                ))}
                            </div>
                        </Block>
                    ))}
                </div>
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                {rows(2).map((chart) => (
                    <Block key={chart}>
                        <div className="flex h-[230px] items-end gap-1.5 border-b">
                            {BARS.map((height, index) => <Skeleton key={index} className="flex-1 rounded-b-none" style={{ height }} />)}
                        </div>
                    </Block>
                ))}
            </div>
        </div>
    );
}
