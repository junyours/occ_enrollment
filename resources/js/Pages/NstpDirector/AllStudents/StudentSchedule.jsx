import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { Skeleton } from '@/Components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { convertToAMPM, formatFullName } from '@/Lib/Utils';
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';
import React from 'react';

const formatDay = (day) => (!day || day === 'TBA' ? 'TBA' : day);

const formatTime = ({ start_time, end_time }) => {
    const start = convertToAMPM(start_time);
    return start ? `${start} – ${convertToAMPM(end_time)}` : 'TBA';
};

/** A student's class schedule for the term they're enrolled in. */
export default function StudentSchedule({ open, setOpen, student }) {
    const { data: classes = [], isLoading, isError, refetch } = useQuery({
        queryKey: ['nstp-director.all-students.schedule', student?.id],
        queryFn: async () => {
            const response = await axios.get(
                route('nstp-director.all-students.schedule', { enrolledStudentId: student.id })
            );
            return response.data;
        },
        enabled: open && !!student?.id,
        // Each load is logged as the director viewing this schedule.
        refetchOnWindowFocus: false,
    });

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogContent className="max-h-[90dvh] max-w-4xl overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>{student ? formatFullName(student) : 'Schedule'}</DialogTitle>
                    <DialogDescription>
                        {student && `${student.user_id_no} · ${student.course}-${student.year_level_id}${student.course_section}`}
                    </DialogDescription>
                </DialogHeader>

                {isError ? (
                    <div className="space-y-3 py-6 text-center">
                        <p className="text-sm text-destructive">Couldn’t load the schedule.</p>
                        <Button variant="outline" size="sm" onClick={() => refetch()}>Try again</Button>
                    </div>
                ) : (
                    <div className="min-w-0 rounded-md border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Subject</TableHead>
                                    <TableHead>Day</TableHead>
                                    <TableHead>Time</TableHead>
                                    <TableHead>Room</TableHead>
                                    <TableHead>Instructor</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {isLoading ? (
                                    [...Array(5)].map((_, index) => (
                                        <TableRow key={index}>
                                            <TableCell colSpan={5}><Skeleton className="h-5 w-full" /></TableCell>
                                        </TableRow>
                                    ))
                                ) : classes.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={5} className="py-6 text-center text-muted-foreground">
                                            This student has no classes.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    classes.map((classInfo) => <ClassRows key={classInfo.student_subject_id} classInfo={classInfo} />)
                                )}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}

function ClassRows({ classInfo }) {
    const second = classInfo.secondary_schedule;
    const instructor = classInfo.first_name ? formatFullName(classInfo) : '-';

    return (
        <>
            <TableRow>
                <TableCell className="font-medium">
                    {classInfo.descriptive_title}
                    {classInfo.component_name && ` | ${classInfo.component_name.toUpperCase()}`}
                    {Number(classInfo.dropped) === 1 && (
                        <Badge variant="outline" className="ml-2 font-normal text-muted-foreground">Dropped</Badge>
                    )}
                </TableCell>
                {classInfo.type === 'nstp' && !classInfo.nstp_student_schedule_id ? (
                    <TableCell colSpan={4} className="text-muted-foreground">No NSTP section yet</TableCell>
                ) : (
                    <ScheduleCells schedule={classInfo} instructor={instructor} />
                )}
            </TableRow>
            {second && (
                <TableRow>
                    <TableCell className="font-medium">
                        {classInfo.descriptive_title}{' '}
                        <span className="text-xs italic text-muted-foreground">(2nd schedule)</span>
                    </TableCell>
                    <ScheduleCells schedule={second} instructor={instructor} />
                </TableRow>
            )}
        </>
    );
}

function ScheduleCells({ schedule, instructor }) {
    return (
        <>
            <TableCell>{formatDay(schedule.day)}</TableCell>
            <TableCell className="whitespace-nowrap tabular-nums">{formatTime(schedule)}</TableCell>
            <TableCell>{schedule.room_name || 'TBA'}</TableCell>
            <TableCell>{instructor}</TableCell>
        </>
    );
}
