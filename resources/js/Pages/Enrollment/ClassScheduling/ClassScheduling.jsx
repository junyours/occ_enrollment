import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import axios from 'axios';
import React, { useState } from 'react'
import { Head, usePage } from '@inertiajs/react';
import ClassList from './Partials/ClassList';
import DeletionDialog from './Partials/DeletionDialog';
import ScheduleToolbar from './Partials/ScheduleToolbar';
import AddSubjectDialog from './Partials/AddSubjectDialog';
import ScheduleViewSkeleton from '../Skeleton/ScheduleViewSkeleton';
import { useQuery } from '@tanstack/react-query';
import HistoryButtons from '@/Components/ui/HistoryButtons';
import ScheduleForm from '@/Components/ScheduleForm/ScheduleForm';
import SectionPlanner from '@/Components/ScheduleForm/SectionPlanner';
import { listItem } from '@/Components/ScheduleForm/scheduleRows';
import { canEditSchedule } from '@/Lib/scheduleLocks';
import { correction } from '@/Lib/semester';

export default function ClassScheduling({ yearSectionId, courseName, yearlevel, section, viewOnly = false, forSchoolYear = false }) {
    const userRole = usePage().props.auth.user.user_role;

    const [isDownloading, setIsDownloading] = useState(false);

    const [colorful, setColorful] = useState(true);
    const [scheduleType, setScheduleType] = useState('tabular');

    // The schedule in the form: { classId, type }, with type "main" or "second".
    const [editing, setEditing] = useState(null);
    // The schedules of this section that are in its way ("class-1", "second-1").
    const [clashKeys, setClashKeys] = useState([]);
    const [isPlanning, setIsPlanning] = useState(false);

    const [classIdToDelete, setClassIdToDelete] = useState(0);
    const [openDeleteDialog, setOpenDeleteDialog] = useState(false);
    const [classType, setClassType] = useState('main');

    const { data: schedule, isLoading, refetch } = useQuery({
        queryKey: ['/api/enrollment/get-classes', yearSectionId],
        queryFn: () => axios.post('/api/enrollment/get-classes', { yearSectionId }).then((response) => response.data),
    })

    const classes = schedule?.classes ?? [];
    // The registrar's locks only hold for program heads.
    const locked = userRole === 'program_head' ? schedule?.locked_parts ?? [] : [];

    const editedClass = editing && classes.find((cls) => cls.id === editing.classId);
    const isSecond = editing?.type === 'second';
    const edited = isSecond ? editedClass?.secondary_schedule : editedClass;

    const closeForm = () => setEditing(null);

    const sectionName = `${courseName} - ${yearlevel}${section}`;
    const lists = { roomsUrl: route('get.own.department.rooms'), instructorsUrl: route('get.instructors') };

    if (isLoading) return <ScheduleViewSkeleton />

    return (
        <div className='space-y-4'>
            <Head title="Class" />
            <div className='flex gap-2 w-full'>
                <HistoryButtons button='back'/>
                <ScheduleToolbar classes={classes} scheduleType={scheduleType} isDownloading={isDownloading} colorful={colorful} setColorful={setColorful} setScheduleType={setScheduleType} setIsDownloading={setIsDownloading} />
            </div>
            <ClassList
                viewOnly={viewOnly}
                forSchoolYear={forSchoolYear}
                locked={locked}
                scheduleType={scheduleType}
                isDownloading={isDownloading}
                classes={classes}
                editing={edited ? editing : null}
                setEditing={setEditing}
                clashKeys={clashKeys}
                onPlan={() => setIsPlanning(true)}
                setClassIdToDelete={setClassIdToDelete}
                colorful={colorful}
                setClassType={setClassType}
                setOpenDeleteDialog={setOpenDeleteDialog}
                getCLasses={refetch}
            />

            {edited && (
                <ScheduleForm
                    key={`${editing.type}-${edited.id}`}
                    title={editedClass.subject.descriptive_title}
                    subtitle={`${editedClass.subject.subject_code}, ${editedClass.class_code}${isSecond ? ', second schedule' : ''}`}
                    schedule={{
                        id: edited.id,
                        key: `${isSecond ? 'second' : 'class'}-${edited.id}`,
                        classId: editedClass.id,
                        section: yearSectionId,
                        day: edited.day,
                        start_time: edited.start_time,
                        end_time: edited.end_time,
                        room_id: edited.room_id,
                        room: edited.room,
                        faculty_id: editedClass.faculty_id,
                        instructor: editedClass.instructor && { ...editedClass.instructor.instructor_info, id: editedClass.faculty_id },
                    }}
                    schoolYearId={schedule.school_year_id}
                    {...lists}
                    saveUrl={route(isSecond ? 'enrollment.update.second.class' : 'enrollment.update.main.class', correction(forSchoolYear))}
                    locked={locked}
                    keepsInstructor={isSecond}
                    usualLength={!isSecond && editedClass.subject.laboratory_hours ? 120 : 180}
                    onClash={setClashKeys}
                    listName={sectionName}
                    list={classes.flatMap((cls) => [['main', cls], ['second', cls.secondary_schedule]]
                        .filter(([, itsSchedule]) => itsSchedule)
                        .map(([type, itsSchedule]) => listItem({
                            key: `${type === 'second' ? 'second' : 'class'}-${itsSchedule.id}`,
                            name: cls.subject.descriptive_title,
                            note: type === 'second' && '2nd schedule',
                            schedule: itsSchedule,
                            instructor: cls.instructor,
                            isLocked: !canEditSchedule(locked, type),
                            isNstp: cls.subject.type === 'nstp',
                            open: () => setEditing({ classId: cls.id, type }),
                        })))}
                    onSaved={refetch}
                    onClose={closeForm}
                    onRefused={(errors) => {
                        // Locked while the form was open: close it and show what is locked now.
                        if (errors.schedule_lock) closeForm();
                        refetch();
                    }}
                />
            )}

            {isPlanning && (
                <SectionPlanner
                    heading={sectionName}
                    classes={classes}
                    section={yearSectionId}
                    schoolYearId={schedule.school_year_id}
                    {...lists}
                    saveUrl={route('enrollment.update.section', { yearSectionId, ...correction(forSchoolYear) })}
                    locked={locked}
                    onSaved={refetch}
                    onClose={() => setIsPlanning(false)}
                />
            )}

            {(!edited && !viewOnly && !locked.includes('classes')) && (
                <AddSubjectDialog yearSectionId={yearSectionId} getCLasses={refetch} forSchoolYear={forSchoolYear} />
            )}

            < DeletionDialog
                openDeleteDialog={openDeleteDialog}
                setOpenDeleteDialog={setOpenDeleteDialog}
                classType={classType}
                classIdToDelete={classIdToDelete}
                getCLasses={refetch}
                setClassIdToDelete={setClassIdToDelete}
                forSchoolYear={forSchoolYear}
            />
        </div >
    )
}

ClassScheduling.layout = (page) => <AuthenticatedLayout>{page}</AuthenticatedLayout>;
