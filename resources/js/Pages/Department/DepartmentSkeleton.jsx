import { Card, CardContent, CardFooter, CardHeader } from '@/Components/ui/card'
import { Skeleton } from '@/Components/ui/skeleton'
import { Head } from '@inertiajs/react'
import React from 'react'

/** Shaped like the department cards, so nothing jumps when they arrive. */
function DepartmentSkeleton() {
    return (
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6" aria-busy="true" aria-label="Loading departments">
            <Head title="Department Overview" />
            {[2, 3, 2, 1].map((programs, i) => (
                <Card key={i} className="rounded-2xl border shadow-sm">
                    <CardHeader className="pb-2 border-b">
                        <div className="flex items-start justify-between gap-2">
                            <div className="space-y-2 py-1">
                                <Skeleton className="h-5 w-56 max-w-full" />
                                <Skeleton className="h-4 w-16" />
                            </div>
                            <Skeleton className="h-8 w-28" />
                        </div>
                    </CardHeader>
                    <CardContent className="space-y-4 pt-6">
                        <div className="flex h-8 items-center justify-between">
                            <Skeleton className="h-4 w-48" />
                            <Skeleton className="h-4 w-20" />
                        </div>
                        <div className="space-y-2">
                            <Skeleton className="h-4 w-32" />
                            {Array.from({ length: programs }, (_, row) => (
                                <Skeleton key={row} className="h-[34px] w-full" />
                            ))}
                        </div>
                    </CardContent>
                    <CardFooter className="flex justify-end pt-3 border-t">
                        <Skeleton className="h-8 w-28" />
                    </CardFooter>
                </Card>
            ))}
        </div>
    )
}

export default DepartmentSkeleton
