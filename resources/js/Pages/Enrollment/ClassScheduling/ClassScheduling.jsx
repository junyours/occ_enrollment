import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import axios from 'axios';
import React, { useEffect, useState, useRef } from 'react'
import { classEndTime, classLength, formatFullName, identifyDayType } from '@/Lib/Utils';
import { Head, useForm, usePage } from '@inertiajs/react';
import { detectTwoScheduleConflict } from '../../../Lib/ConflictUtilities';
import ClassList from './Partials/ClassList';
import Scheduling from './Partials/Scheduling';
import DeletionDialog from './Partials/DeletionDialog';
import ScheduleToolbar from './Partials/ScheduleToolbar';
import Room from './Assigned/Room';
import Instructor from './Assigned/Instructor';
import AddSubjectDialog from './Partials/AddSubjectDialog';
import { toast } from 'sonner';
import ScheduleViewSkeleton from '../Skeleton/ScheduleViewSkeleton';
import { useQuery } from '@tanstack/react-query';
import BackButton from '@/Components/ui/BackButton';
import HistoryButtons from '@/Components/ui/HistoryButtons';

export default function ClassScheduling({ yearSectionId }) {
    const userRole = usePage().props.auth.user.user_role;

    const bottomRef = useRef(null);

    const [editing, setEditing] = useState(false);
    const [editingSecondSchedule, setEditingSecondSchedule] = useState(false);
    const [isDownloading, setIsDownloading] = useState(false);

    const [colorful, setColorful] = useState(true);
    const [scheduleType, setScheduleType] = useState('tabular');

    const [dayType, setDayType] = useState('Single');
    const [classHour, setClassHour] = useState('3');

    const [rooms, setRooms] = useState([])
    const [instructors, setInstructors] = useState([])
    const [mainScheduleConflictList, setMainScheduleConflictList] = useState([])
    const [secondScheduleConflictList, setSecondScheduleConflictList] = useState([])
    const [roomConflict, setRoomConflict] = useState(false);
    const [instructorConflict, setInstructorConflict] = useState(false);

    const { data, setData, post, processing, errors, reset, setError, clearErrors } = useForm({
        id: 0,
        year_section_id: yearSectionId,
        faculty_id: 0,
        room_id: 0,

        subject_id: 0,
        class_code: "",
        descriptive_title: "",

        day: "Monday",
        start_time: "7:30",
        end_time: "10:30",
    });

    const meridiem = parseInt(data.start_time) >= 12 ? 'PM' : 'AM';

    const getCLasses = async () => {
        try {
            const response = await axios.post('/api/enrollment/get-classes', { yearSectionId: yearSectionId })
            return response.data
        } catch (error) {
            console.log(error)
        }
    }

    const { data: schedule, isLoading, refetch } = useQuery({
        queryKey: ['/api/enrollment/get-classes', yearSectionId],
        queryFn: getCLasses,
    })

    const classes = schedule?.classes ?? [];
    // The registrar's locks only hold for program heads.
    const locked = userRole === 'program_head' ? schedule?.locked_parts ?? [] : [];

    useEffect(() => {
        getCLasses()
    }, [])

    const editMainSchedule = (classData) => {
        collectConflictSchedules({
            start_time: classData.start_time,
            end_time: classData.end_time,
            day: classData.day,
            id: classData.id,
        })

        identifyAndChangeDayType(classData.day)

        setData(prevData => ({
            ...prevData,
            class_code: classData.class_code || "",
            subject_code: classData.subject?.subject_code || "",
            subject_id: classData.subject_id || 0,
            descriptive_title: classData.subject?.descriptive_title || "",
            day: classData.day || "",
            start_time: classData.start_time || "",
            end_time: classData.end_time || "",
            id: classData.id || "",
            room_id: classData.room_id,
            faculty_id: classData.faculty_id,
        }));

        setClassHour(classLength(classData.start_time, classData.end_time, classData.subject.laboratory_hours ? '2' : '3'))
    };

    const editSecondSchedule = (classData) => {
        collectConflictSchedules({
            start_time: classData.secondary_schedule.start_time,
            end_time: classData.secondary_schedule.end_time,
            day: classData.secondary_schedule.day,
            id: classData.secondary_schedule.id,
        })

        identifyAndChangeDayType(classData.secondary_schedule.day)
        setEditingSecondSchedule(true)

        setData(prevData => ({
            ...prevData,
            class_code: classData.class_code || "",
            subject_code: classData.subject?.subject_code || "",
            subject_id: classData.subject_id || 0,
            descriptive_title: classData.subject?.descriptive_title || "",
            day: classData.secondary_schedule.day || "",
            start_time: classData.secondary_schedule.start_time || "",
            end_time: classData.secondary_schedule.end_time || "",
            id: classData.secondary_schedule.id || "",
            room_id: classData.secondary_schedule.room_id,
            faculty_id: classData.faculty_id,
        }));

        setClassHour(classLength(classData.secondary_schedule.start_time, classData.secondary_schedule.end_time))
    }

    const editSchedule = (classData, type) => {
        getDepartmentRooms()
        getInstructors()
        setEditing(true);
        switch (type) {
            case 'main':
                editMainSchedule(classData)
                break;
            case 'second':
                editSecondSchedule(classData)
                break;
        }

        setTimeout(() => {
            bottomRef.current?.scrollIntoView({ behavior: "smooth" });
        }, 100);
    }

    const identifyAndChangeDayType = (day) => {
        const dayType = identifyDayType(day)

        switch (dayType) {
            case 'Alternating':
                setDayType('Alternating')
                break;
            case 'Consecutive':
                setDayType('Consecutive')
                break;
            default:
                setDayType('Single')
        }
    }

    const [classIdToDelete, setClassIdToDelete] = useState(0);
    const [openDeleteDialog, setOpenDeleteDialog] = useState(false);
    const [classType, setClassType] = useState('main');


    const dayOnchange = (day) => {
        collectConflictSchedules({ day: day, start_time: data.start_time, end_time: data.end_time, id: data.id })
        setData('day', day)
    }

    const changeDayType = (type) => {
        let day
        switch (type) {
            case 'Single':
                day = "Monday"
                break;
            case 'Consecutive':
                day = "Mon-Fri"
                break;
            case 'Alternating':
                day = "Mon,Tue,Wed,Thu,Fri"
                break;
        }
        dayOnchange(day)
        setDayType(type)
    }

    const cancelEditing = () => {
        setEditing(false)
        setEditingSecondSchedule(false)
        reset()
    }

    const collectConflictSchedules = (editingSchedule) => {
        const mainSchedConflicts = [];
        const secondSchedConflicts = [];

        classes.forEach((cls) => {
            if (detectTwoScheduleConflict(editingSchedule, cls) && cls.id != editingSchedule.id) {
                mainSchedConflicts.push(cls.id);
            }

            if (cls.secondary_schedule && cls.secondary_schedule.id !== editingSchedule.id) {
                const hasConflict = detectTwoScheduleConflict(editingSchedule, cls.secondary_schedule);
                if (hasConflict) {
                    secondSchedConflicts.push(cls.secondary_schedule.id);
                }
            }
        });

        setMainScheduleConflictList(mainSchedConflicts)
        setSecondScheduleConflictList(secondSchedConflicts)
    };

    const startTimeChange = (value, type) => {
        if (!value) return;

        const [sHour, sMin] = data.start_time.split(':');
        // AM starts at 7 and PM at 12.
        const hour = { hour: value, min: sHour, meridiem: value === 'AM' ? 7 : 12 }[type];
        const startTime = `${String(hour).padStart(2, '0')}:${type === 'min' ? value : sMin}`;
        const endTime = classEndTime(startTime, classHour);

        setData('start_time', startTime);
        setData('end_time', endTime);
        collectConflictSchedules({ day: data.day, start_time: startTime, end_time: endTime, id: data.id });
    };

    const classHourChange = (value) => {
        const endTime = classEndTime(data.start_time, value);

        setClassHour(value);
        setData('end_time', endTime);
        collectConflictSchedules({ day: data.day, start_time: data.start_time, end_time: endTime, id: data.id });
    };

    const [loadingRooms, setLoadingRooms] = useState(false);
    const [loadingInstructors, setLoadingInstructors] = useState(false);

    const getDepartmentRooms = async () => {
        if (rooms.length > 0) return;

        setLoadingRooms(true);
        try {
            const response = await axios.post('/api/get-own-department-rooms');
            setRooms(response.data);
        } finally {
            setLoadingRooms(false);
        }
    };

    const getInstructors = async () => {
        if (instructors.length > 0) return;

        setLoadingInstructors(true);
        try {
            const response = await axios.post('/api/get-instructors');
            setInstructors(response.data);
        } finally {
            setLoadingInstructors(false);
        }
    };

    const handleSubmit = async () => {
        clearErrors();

        let errors = {};

        if (data.faculty_id == '') errors.faculty_id = "Required";
        if (data.room_id == '') errors.room_id = "Required";

        if (Object.keys(errors).length > 0) {
            setError(errors);
            return;
        }

        let url

        if (editing && !editingSecondSchedule) {
            url = "enrollment.update.main.class"
        } else if (editSecondSchedule) {
            url = "enrollment.update.second.class"
        }

        if (mainScheduleConflictList.length > 0 || secondScheduleConflictList.length > 0 || roomConflict || instructorConflict) return toast.error("There's a conflict, please resolve!");

        await post(route(url, data), {
            onSuccess: async () => {
                reset()
                setEditing(false)
                setEditingSecondSchedule(false)
                toast.success("Class updated successfully.")
                await refetch()
                setMainScheduleConflictList([])
                setSecondScheduleConflictList([])
            },
            onError: async (errors) => {
                if (errors.schedule_conflict) {
                    // Someone else took the time while the form was open: keep it open to pick another.
                    toast.error(errors.schedule_conflict)
                    await refetch()
                }
                if (!errors.schedule_lock) return;
                // Locked while the form was open: close it and show what is locked now.
                toast.error(errors.schedule_lock)
                cancelEditing()
                setMainScheduleConflictList([])
                setSecondScheduleConflictList([])
                await refetch()
            },
            preserveScroll: true,
        });
    };

    if (isLoading) return <ScheduleViewSkeleton />

    return (
        <div className='space-y-4'>
            <Head title="Class" />
            <div className='flex gap-2 w-full'>
                <HistoryButtons button='back'/>
                <ScheduleToolbar scheduleType={scheduleType} isDownloading={isDownloading} colorful={colorful} setColorful={setColorful} setScheduleType={setScheduleType} setIsDownloading={setIsDownloading} />
            </div>
            <ClassList
                locked={locked}
                secondScheduleConflictList={secondScheduleConflictList}
                scheduleType={scheduleType}
                isDownloading={isDownloading}
                classes={classes}
                editing={editing}
                mainScheduleConflictList={mainScheduleConflictList}
                editSchedule={editSchedule}
                data={data}
                editingSecondSchedule={editingSecondSchedule}
                setClassIdToDelete={setClassIdToDelete}
                colorful={colorful}
                setClassType={setClassType}
                setOpenDeleteDialog={setOpenDeleteDialog}
                getCLasses={refetch}
            />

            {(editing) &&
                <Scheduling
                    locked={locked}
                    dayType={dayType}
                    meridiem={meridiem}
                    bottomRef={bottomRef}
                    mainScheduleConflictList={mainScheduleConflictList}
                    secondScheduleConflictList={secondScheduleConflictList}
                    data={data}
                    editingSecondSchedule={editingSecondSchedule}
                    errors={errors}
                    classHour={classHour}
                    rooms={rooms}
                    instructors={instructors}
                    handleSubmit={handleSubmit}
                    processing={processing}
                    dayOnchange={dayOnchange}
                    changeDayType={changeDayType}
                    startTimeChange={startTimeChange}
                    classHourChange={classHourChange}
                    setData={setData}
                    clearErrors={clearErrors}
                    setMainScheduleConflictList={setMainScheduleConflictList}
                    setSecondScheduleConflictList={setSecondScheduleConflictList}
                    cancelEditing={cancelEditing}
                    setDayType={setDayType}
                    collectConflictSchedules={collectConflictSchedules}
                    roomConflict={roomConflict}
                    instructorConflict={instructorConflict}
                    loadingRooms={loadingRooms}
                    loadingInstructors={loadingInstructors}
                />
            }

            {(!editing && !locked.includes('classes')) && (
                <AddSubjectDialog yearSectionId={yearSectionId} getCLasses={refetch} />
            )}

            < DeletionDialog
                openDeleteDialog={openDeleteDialog}
                setOpenDeleteDialog={setOpenDeleteDialog}
                classType={classType}
                classIdToDelete={classIdToDelete}
                getCLasses={refetch}
                setClassIdToDelete={setClassIdToDelete}
            />

            <div className='flex gap-4'>
                {(data.room_id && rooms.length > 0) ? (
                    <Room
                        data={data}
                        roomId={data.room_id}
                        yearSectionId={yearSectionId}
                        roomName={rooms.find(room => room.id == data.room_id)?.room_name}
                        editingSecondSchedule={editingSecondSchedule}
                        setRoomConflict={setRoomConflict}
                        setLoadingRooms={setLoadingRooms}
                    />
                ) : (
                    <></>
                )}

                {(data.faculty_id && instructors.length > 0) ? (
                    <>
                        {(() => {
                            const instructor = instructors.find(instructor => instructor.id == data.faculty_id)

                            return (
                                <Instructor
                                    data={data}
                                    instructorId={data.faculty_id}
                                    yearSectionId={yearSectionId}
                                    instructorName={formatFullName(instructor)}
                                    setInstructorConflict={setInstructorConflict}
                                    setLoadingInstructors={setLoadingInstructors}
                                />
                            )
                        })()}
                    </>
                ) : (
                    <></>
                )}
            </div>
        </div >
    )
}

ClassScheduling.layout = (page) => <AuthenticatedLayout>{page}</AuthenticatedLayout>;
