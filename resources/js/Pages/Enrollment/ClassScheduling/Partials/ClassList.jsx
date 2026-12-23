import React, { useState } from 'react'
import TimeTable from '@/Pages/ScheduleFormats/TimeTable';
import { Card, CardContent, CardHeader, CardTitle, } from "@/Components/ui/card"
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow, } from "@/Components/ui/table"
import { AlarmClockPlus, LoaderCircle, Lock, Pencil, Trash } from 'lucide-react';
import { convertToAMPM, formatFullName } from '@/Lib/Utils';
import { canEditSchedule } from '@/Lib/scheduleLocks';
import { toast } from 'sonner';
import { usePage } from '@inertiajs/react';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/Components/ui/tooltip';
import { router } from '@inertiajs/react'

function ClassList({
    locked = [],
    scheduleType,
    isDownloading,
    classes,
    editing,
    mainScheduleConflictList,
    editSchedule,
    data,
    editingSecondSchedule,
    setClassIdToDelete,
    colorful,
    setClassType,
    setOpenDeleteDialog,
    secondScheduleConflictList,
    getCLasses
}) {
    const { courseName, yearlevel, section } = usePage().props;

    const user = usePage().props.auth.user;
    const userRole = user.user_role;

    const [adding, setAdding] = useState(false);
    const [subjectId, setSubjectId] = useState(0);

    const canAddOrDelete = !locked.includes('classes');

    const addSecondSchedule = async (id) => {
        setAdding(true);
        setSubjectId(id);

        await axios.post(`/api/add-second-schedule/${id}`)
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
            <CardHeader className="px-6 mt-4">
                <CardTitle className="text-4xl font-bold" >{courseName} - {yearlevel}{section}</CardTitle>
            </CardHeader>
            <CardContent>
                {scheduleType == "tabular" ? (
                    <Table>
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
                                {(!isDownloading && userRole !== 'program_head') && <TableHead className="w-12"></TableHead>}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {classes.map((classInfo) => {
                                const isEditing = editing && data.id === classInfo.id && !editingSecondSchedule;
                                const isEditingSecondary = editing && data.id === classInfo.secondary_schedule?.id && editingSecondSchedule;

                                return (
                                    <React.Fragment key={classInfo.id}>
                                        <TableRow className={`${classInfo.secondary_schedule ? 'border-b-0' : ''} ${isEditing ? 'bg-green-500 hover:bg-green-500' : ''} ${mainScheduleConflictList.includes(classInfo.id) ? 'bg-red-700 hover:bg-red-700 text-white' : ''}`}>
                                            {userRole === 'program_head' && (
                                                <TableCell>{classInfo.subject.subject_code}</TableCell>
                                            )}
                                            <TableCell className="truncate max-w-48 overflow-hidden whitespace-nowrap">{classInfo.subject.descriptive_title}</TableCell>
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
                                            {(!isDownloading && userRole === 'program_head') && (
                                                <TableCell>
                                                    <div className="w-full flex justify-end space-x-1 h-full">
                                                        {userRole === 'program_head' && (
                                                            <>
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
                                                                ) : (
                                                                    <AlarmClockPlus
                                                                        size={15}
                                                                        className={`text-transparent`}
                                                                    />
                                                                )}
                                                                {canEditSchedule(locked) ? (
                                                                    <Tooltip>
                                                                        <TooltipTrigger asChild>
                                                                            <Pencil
                                                                                onClick={() => { if (!editing) editSchedule(classInfo, 'main') }}
                                                                                size={15}
                                                                                className={` ${editing ? 'text-transparent' : 'cursor-pointer text-green-500'}`}
                                                                            />
                                                                        </TooltipTrigger>
                                                                        {editing ? (
                                                                            <></>
                                                                        ) : (
                                                                            <TooltipContent>Edit</TooltipContent>
                                                                        )}
                                                                    </Tooltip>
                                                                ) : (
                                                                    <Tooltip>
                                                                        <TooltipTrigger asChild>
                                                                            <Lock size={15} className="text-muted-foreground" aria-label="Locked by the registrar" />
                                                                        </TooltipTrigger>
                                                                        <TooltipContent>Locked by the registrar</TooltipContent>
                                                                    </Tooltip>
                                                                )}
                                                                {canAddOrDelete && (
                                                                    <Tooltip>
                                                                        <TooltipTrigger asChild>
                                                                            <Trash
                                                                                onClick={() => {
                                                                                    if (!editing) {
                                                                                        setClassIdToDelete(classInfo.id);
                                                                                        setClassType('main');
                                                                                        setOpenDeleteDialog(true);
                                                                                    }
                                                                                }}
                                                                                size={15}
                                                                                className={` ${editing ? 'text-transparent' : 'cursor-pointer text-red-500'}`}
                                                                            />
                                                                        </TooltipTrigger>
                                                                        {editing ? (
                                                                            <></>
                                                                        ) : (
                                                                            <TooltipContent>Delete</TooltipContent>
                                                                        )}
                                                                    </Tooltip>
                                                                )}
                                                            </>
                                                        )}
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
                                            <TableRow className={`border-t-0 ${isEditingSecondary ? 'bg-green-500 hover:bg-green-500' : ''} ${secondScheduleConflictList.includes(classInfo.secondary_schedule.id) ? 'bg-red-700 hover:bg-red-700 text-white' : ''}`}>
                                                {userRole === 'program_head' && (
                                                    <TableCell>{classInfo.subject.subject_code}</TableCell>
                                                )}
                                                <TableCell className="truncate max-w-32 overflow-hidden whitespace-nowrap">{classInfo.subject.descriptive_title} <span className='text-xs italic'>(2nd schedule)</span></TableCell>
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
                                                {(!isDownloading && userRole === 'program_head') && (
                                                    <TableCell>
                                                        <div className="w-full flex justify-end space-x-1 h-full">
                                                            <AlarmClockPlus
                                                                size={15}
                                                                className={`text-transparent`}
                                                            />
                                                            {canEditSchedule(locked, 'second') ? (
                                                                <Pencil
                                                                    onClick={() => { if (!editing) editSchedule(classInfo, 'second') }}
                                                                    size={15}
                                                                    className={` ${editing ? 'text-transparent' : 'cursor-pointer text-green-500'}`}
                                                                />
                                                            ) : (
                                                                <Tooltip>
                                                                    <TooltipTrigger asChild>
                                                                        <Lock size={15} className="text-muted-foreground" aria-label="Locked by the registrar" />
                                                                    </TooltipTrigger>
                                                                    <TooltipContent>Locked by the registrar</TooltipContent>
                                                                </Tooltip>
                                                            )}
                                                            {canAddOrDelete && (
                                                                <Trash
                                                                    onClick={() => {
                                                                        if (!editing) {
                                                                            setClassIdToDelete(classInfo.secondary_schedule.id);
                                                                            setClassType('second');
                                                                            setOpenDeleteDialog(true);
                                                                        }
                                                                    }}
                                                                    size={15}
                                                                    className={` ${editing ? 'text-transparent' : 'cursor-pointer text-red-500'}`}
                                                                />
                                                            )}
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
