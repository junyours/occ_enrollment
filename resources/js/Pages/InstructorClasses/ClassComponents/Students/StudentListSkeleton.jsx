import React from 'react'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { Card } from '@/Components/ui/card';

const bar = 'animate-pulse rounded bg-muted';

// The student list's shape while it loads (StudentList): the one-row
// toolbar, then the table on wide screens or cards on phones, so nothing
// jumps when the students arrive.
export default function StudentListSkeleton() {
    const rows = Array.from({ length: 10 });

    return (
        <Card className="w-full min-w-0 gap-0 overflow-hidden rounded-2xl py-0 shadow-sm">
            <div className="flex flex-wrap items-center gap-x-4 gap-y-3 border-b p-3 sm:px-4">
                <div className="mr-auto flex items-center gap-2">
                    <div className={`h-5 w-20 ${bar}`} />
                    <div className={`h-5 w-8 rounded-full ${bar}`} />
                    <div className={`h-4 w-32 ${bar}`} />
                </div>
                <div className="flex w-full items-center gap-2 sm:w-auto">
                    <div className={`h-11 flex-1 rounded-lg sm:h-10 sm:w-72 sm:flex-none lg:w-80 ${bar}`} />
                    <div className={`h-11 w-24 rounded-md sm:h-10 ${bar}`} />
                </div>
            </div>

            <div className="hidden md:block">
                <Table className="w-full min-w-[760px] table-fixed">
                    <TableHeader>
                        <TableRow className="bg-muted/40 hover:bg-muted/40">
                            <TableHead className="h-11 w-12 px-3 text-right text-xs">No.</TableHead>
                            <TableHead className="h-11 px-3 text-xs">Student</TableHead>
                            <TableHead className="h-11 w-32 px-3 text-xs">ID no.</TableHead>
                            <TableHead className="h-11 px-3 text-xs">Email</TableHead>
                            <TableHead className="h-11 w-32 px-3 text-xs">Phone</TableHead>
                            <TableHead className="h-11 w-20 px-3 text-xs">Gender</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((_, index) => (
                            <TableRow key={index} className="hover:bg-transparent">
                                <TableCell className="px-3 py-3"><div className={`ml-auto h-4 w-4 ${bar}`} /></TableCell>
                                <TableCell className="px-3 py-3"><div className={`h-4 w-40 ${bar}`} /></TableCell>
                                <TableCell className="px-3 py-3"><div className={`h-3.5 w-24 ${bar}`} /></TableCell>
                                <TableCell className="px-3 py-3"><div className={`h-4 w-48 ${bar}`} /></TableCell>
                                <TableCell className="px-3 py-3"><div className={`h-4 w-24 ${bar}`} /></TableCell>
                                <TableCell className="px-3 py-3"><div className={`h-4 w-12 ${bar}`} /></TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>

            <div className="grid gap-3 bg-muted/10 p-3 md:hidden">
                {rows.slice(0, 4).map((_, index) => (
                    <div key={index} className="flex items-start gap-3 rounded-xl border bg-card p-4">
                        <div className={`h-10 w-10 shrink-0 rounded-lg ${bar}`} />
                        <div className="flex-1 space-y-2">
                            <div className={`h-4 w-40 ${bar}`} />
                            <div className={`h-3 w-28 ${bar}`} />
                        </div>
                    </div>
                ))}
            </div>
        </Card>
    );
}
