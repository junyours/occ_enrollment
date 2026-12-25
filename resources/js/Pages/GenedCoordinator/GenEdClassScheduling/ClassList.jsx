import { Card, CardContent } from '@/Components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { Button } from '@/Components/ui/button';
import { rowTone } from '@/Components/ScheduleForm/scheduleRows';
import { cn, convertToAMPM, formatFullName } from '@/Lib/Utils';
import TimeTable from '@/Pages/ScheduleFormats/TimeTable';
import React from 'react'

function ClassList({ classes, scheduleType, editingId, setEditingId, clashKeys }) {
    return (
        <Card className='pt-6' id={`section-schedule`}>
            <CardContent>
                {scheduleType == "tabular" ? (
                    <Table className="schedule-rows">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Subject</TableHead>
                                <TableHead className="w-36">Day</TableHead>
                                <TableHead className="w-44">Time</TableHead>
                                <TableHead className="w-16">Room</TableHead>
                                <TableHead className="w-36">Instructor</TableHead>
                                <TableHead className="w-20"></TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {classes.map((classInfo) => {
                                const isEditing = editingId === classInfo.id;

                                return (
                                    <React.Fragment key={classInfo.id}>
                                        <TableRow className={cn(classInfo.secondary_schedule && 'border-b-0', rowTone(isEditing, clashKeys.includes(`class-${classInfo.id}`)))}>
                                            <TableCell className="row-name truncate max-w-48 overflow-hidden whitespace-nowrap">{classInfo.subject.descriptive_title}</TableCell>
                                            <TableCell>{classInfo.day}</TableCell>
                                            <TableCell>
                                                {classInfo.start_time !== "TBA"
                                                    ? convertToAMPM(classInfo.start_time) + ' - ' + convertToAMPM(classInfo.end_time)
                                                    : "TBA"}
                                            </TableCell>
                                            <TableCell>
                                                {classInfo.room ? classInfo.room.room_name : "TBA"}
                                            </TableCell>
                                            <TableCell className="truncate max-w-40 overflow-hidden whitespace-nowrap">
                                                {classInfo.instructor ? formatFullName(classInfo.instructor.instructor_info) : "TBA"}
                                            </TableCell>
                                            <TableCell className="row-actions text-end">
                                                {isEditing ? (
                                                    <span className="px-3 text-xs font-medium text-primary">Editing</span>
                                                ) : classInfo.subject.type == 'gened' && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        className="max-sm:h-10 max-sm:px-4"
                                                        disabled={!!editingId}
                                                        onClick={() => setEditingId(classInfo.id)}
                                                        aria-label={`Edit the schedule of ${classInfo.subject.descriptive_title}`}
                                                    >
                                                        Edit
                                                    </Button>
                                                )}
                                            </TableCell>
                                        </TableRow>

                                        {
                                            classInfo.secondary_schedule && (
                                                <TableRow className={cn('border-t-0', rowTone(false, clashKeys.includes(`second-${classInfo.secondary_schedule.id}`)))}>
                                                    <TableCell className="row-name truncate max-w-32 overflow-hidden whitespace-nowrap">{classInfo.subject.descriptive_title} <span className='text-xs italic'>(2nd schedule)</span></TableCell>
                                                    <TableCell>{classInfo.secondary_schedule.day}</TableCell>
                                                    <TableCell>
                                                        {classInfo.secondary_schedule.start_time !== "TBA"
                                                            ? convertToAMPM(classInfo.secondary_schedule.start_time) + ' - ' + convertToAMPM(classInfo.secondary_schedule.end_time)
                                                            : "TBA"}
                                                    </TableCell>
                                                    <TableCell>
                                                        {classInfo.secondary_schedule.room ? classInfo.secondary_schedule.room.room_name : "TBA"}
                                                    </TableCell>
                                                    <TableCell className="truncate max-w-40 overflow-hidden whitespace-nowrap">
                                                        {classInfo.instructor ? formatFullName(classInfo.instructor.instructor_info) : "TBA"}
                                                    </TableCell>
                                                </TableRow>
                                            )
                                        }
                                    </React.Fragment>
                                );
                            })}
                        </TableBody>
                    </Table>
                ) : (
                    <>
                        {(() => {
                            const transformedClasses = classes.map(cls => ({
                                id: cls.id,
                                class_code: cls.class_code,
                                day: cls.day,
                                start_time: cls.start_time,
                                end_time: cls.end_time,
                                descriptive_title: cls.subject?.descriptive_title || '',
                                first_name: cls.instructor?.instructor_info?.first_name || '',
                                last_name: cls.instructor?.instructor_info?.last_name || '',
                                room_name: cls.room?.room_name || '',
                                secondary_schedule: cls.secondary_schedule
                                    ? {
                                        id: cls.secondary_schedule.id,
                                        day: cls.secondary_schedule.day,
                                        start_time: cls.secondary_schedule.start_time,
                                        end_time: cls.secondary_schedule.end_time,
                                        room_name: cls.secondary_schedule.room?.room_name || ''
                                    }
                                    : null
                            }));

                            return (
                                <TimeTable data={transformedClasses} />
                            )
                        })()}
                    </>
                )}
            </CardContent>
        </Card >
    )
}

export default ClassList
