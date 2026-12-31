import React, { useState } from 'react'
import TimeTable from '@/Pages/ScheduleFormats/TimeTable';
import { Card, CardContent, CardHeader, CardTitle, } from "@/Components/ui/card"
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow, } from "@/Components/ui/table"
import { AlarmClockPlus, CalendarRange, LoaderCircle, Trash } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { rowTone } from '@/Components/ScheduleForm/scheduleRows';
import { cn, convertToAMPM, formatFullName } from '@/Lib/Utils';
import { canEditSchedule } from '@/Lib/scheduleLocks';
import { correction } from '@/Lib/semester';
import { toast } from 'sonner';
import { usePage } from '@inertiajs/react';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/Components/ui/tooltip';

function ClassList({
    viewOnly,
    forSchoolYear,
    locked = [],
    scheduleType,
    isDownloading,
    classes,
    editing,
    setEditing,
    clashKeys = [],
    onPlan,
    onDelete,
    colorful,
    getCLasses
}) {
    const { courseName, yearlevel, section } = usePage().props;

    const user = usePage().props.auth.user;
    const userRole = user.user_role;

    const [adding, setAdding] = useState(false);
    const [subjectId, setSubjectId] = useState(0);

    const canAddOrDelete = !locked.includes('classes');
    const canEdit = !isDownloading && !viewOnly && userRole === 'program_head';

    const canPlan = canEdit && canEditSchedule(locked) && classes.some(({ subject }) => subject.type !== 'nstp');

    const isInForm = (classId, type) => editing?.classId === classId && editing.type === type;

    const editButton = (classInfo, type) => {
        if (isInForm(classInfo.id, type)) return <span className="px-3 text-xs font-medium text-primary">Editing</span>;

        return (
            <Button
                size="sm"
                variant="outline"
                className="max-sm:h-10 max-sm:px-4"
                disabled={!!editing || !canEditSchedule(locked, type)}
                onClick={() => setEditing({ classId: classInfo.id, type })}
                aria-label={`Edit the ${type === 'second' ? 'second ' : ''}schedule of ${classInfo.subject.descriptive_title}`}
            >
                Edit
            </Button>
        );
    };

    const deleteButton = (classInfo, type) => {
        const students = type === 'main' ? classInfo.students_count : 0;

        return (
            <Tooltip>
                <TooltipTrigger asChild>
                    <button
                        type="button"
                        onClick={() => onDelete(classInfo, type)}
                        className={cn('-m-1.5 rounded p-1.5', students ? 'text-muted-foreground/60' : 'text-red-500', editing && 'invisible')}
                        aria-label={`Delete ${type === 'second' ? 'the second schedule of ' : ''}${classInfo.subject.descriptive_title}`}
                    >
                        <Trash size={15} />
                    </button>
                </TooltipTrigger>
                <TooltipContent>{students ? `Can’t be deleted, it has ${students} ${students === 1 ? 'student' : 'students'}` : 'Delete'}</TooltipContent>
            </Tooltip>
        );
    };

    const addSecondSchedule = async (id) => {
        setAdding(true);
        setSubjectId(id);

        await axios.post(route('add-second-class', { id, ...correction(forSchoolYear) }))
            .then(async (response) => {
                if (response.data.message) {
                    await getCLasses();
                }
            })
            .catch(async (error) => {
                toast.error(error.response?.data?.message || "The second schedule could not be added. Please try again.")
                await getCLasses();
            })
            .finally(() => {
                setAdding(false)
                setSubjectId(0);
            })
    }


    return (
        <Card id={`section-schedule`}>
            <CardHeader className="mt-4 flex-row items-center justify-between gap-4 space-y-0 px-6">
                <CardTitle className="text-4xl font-bold" >{courseName} - {yearlevel}{section}</CardTitle>
                {canPlan && (
                    <Button className="max-lg:hidden" disabled={!!editing} onClick={onPlan}>
                        <CalendarRange aria-hidden="true" /> Plan the week
                    </Button>
                )}
            </CardHeader>
            <CardContent>
                {scheduleType == "tabular" ? (
                    <Table className={cn(canEdit && 'schedule-rows')}>
                        <TableHeader>
                            <TableRow>
                                {/* <TableHead>Class Code</TableHead> */}
                                {userRole === 'program_head' && (
                                    <TableHead className="w-28">Subject Code</TableHead>
                                )}
                                <TableHead>Descriptive Title</TableHead>
                                <TableHead className="w-36">Day</TableHead>
                                <TableHead className="w-40">Time</TableHead>
                                <TableHead className="w-14">Room</TableHead>
                                <TableHead className="w-32">Instructor</TableHead>
                                {userRole === 'registrar' && (
                                    <TableHead className="w-28 text-end">Last updated</TableHead>
                                )}
                                {canEdit && <TableHead className="w-36"></TableHead>}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {classes.map((classInfo) => {
                                return (
                                    <React.Fragment key={classInfo.id}>
                                        <TableRow className={cn(classInfo.secondary_schedule && 'border-b-0', rowTone(isInForm(classInfo.id, 'main'), clashKeys.includes(`class-${classInfo.id}`)))}>
                                            {userRole === 'program_head' && (
                                                <TableCell>{classInfo.subject.subject_code}</TableCell>
                                            )}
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
                                            <TableCell className="truncate max-w-32 overflow-hidden whitespace-nowrap">
                                                {classInfo.instructor ? formatFullName(classInfo.instructor.instructor_info) : "TBA"}
                                            </TableCell>
                                            {canEdit && (
                                                <TableCell className="row-actions">
                                                    <div className="flex items-center justify-end gap-2">
                                                        {(canAddOrDelete && classInfo.subject.laboratory_hours && !classInfo.secondary_schedule && !editing) ? (
                                                            <Tooltip>
                                                                <TooltipTrigger asChild>
                                                                    {(adding && subjectId == classInfo.id) ? (
                                                                        <LoaderCircle
                                                                            size={15}
                                                                            className='cursor-pointer animate-spin'
                                                                        />
                                                                    ) : (
                                                                        <AlarmClockPlus
                                                                            onClick={() => { if (!adding) addSecondSchedule(classInfo.id) }}
                                                                            size={15}
                                                                            className={`${adding ? '' : 'cursor-pointer'} text-green-500`}
                                                                        />
                                                                    )}
                                                                </TooltipTrigger>
                                                                <TooltipContent>Add secondary schedule</TooltipContent>
                                                            </Tooltip>
                                                        ) : null}
                                                        {editButton(classInfo, 'main')}
                                                        {canAddOrDelete && deleteButton(classInfo, 'main')}
                                                    </div>
                                                </TableCell>
                                            )}
                                            {userRole === 'registrar' && (
                                                <TableHead className="w-28">
                                                    {new Date(classInfo.updated_at).toLocaleString()}
                                                </TableHead>
                                            )}
                                        </TableRow>

                                        {classInfo.secondary_schedule && (
                                            <TableRow className={cn('border-t-0', rowTone(isInForm(classInfo.id, 'second'), clashKeys.includes(`second-${classInfo.secondary_schedule.id}`)))}>
                                                {userRole === 'program_head' && (
                                                    <TableCell>{classInfo.subject.subject_code}</TableCell>
                                                )}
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
                                                <TableCell className="truncate max-w-32 overflow-hidden whitespace-nowrap">
                                                    {classInfo.instructor ? formatFullName(classInfo.instructor.instructor_info) : "TBA"}
                                                </TableCell>
                                                {canEdit && (
                                                    <TableCell className="row-actions">
                                                        <div className="flex items-center justify-end gap-2">
                                                            {editButton(classInfo, 'second')}
                                                            {canAddOrDelete && deleteButton(classInfo, 'second')}
                                                        </div>
                                                    </TableCell>
                                                )}
                                            </TableRow>
                                        )}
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
                                <TimeTable data={transformedClasses} colorful={colorful} />
                            )
                        })()}
                    </>
                )}
            </CardContent>
        </Card>
    )
}

export default ClassList
