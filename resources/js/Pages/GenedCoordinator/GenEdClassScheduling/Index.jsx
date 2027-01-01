import { PageTitle } from '@/Components/ui/PageTitle';
import { useSchoolYearStore } from '@/Components/useSchoolYearStore';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout'
import { useQuery } from '@tanstack/react-query';
import React, { useEffect, useState } from 'react'
import ClassList from './ClassList';
import ScheduleToolbar from './ScheduleToolbar';
import { AlertCircle, BookOpen } from 'lucide-react';
import ScheduleForm from '@/Components/ScheduleForm/ScheduleForm';
import { listItem } from '@/Components/ScheduleForm/scheduleRows';

export default function Index({ course, yearlevel, section }) {
    const { selectedSchoolYearEntry } = useSchoolYearStore();
    
    // The class in the form, and the schedules of this section that are in its way ("class-1", "second-1").
    const [editingId, setEditingId] = useState(null);
    const [clashKeys, setClashKeys] = useState([]);

    useEffect(() => setEditingId(null), [course?.id, yearlevel, section]);

    if (!course) return <CourseSectionsSkeleton />

    const getSubjects = async () => {
        const response = await axios.post('', {
            schoolYearId: selectedSchoolYearEntry.id,
        })
        return response.data;
    };

    const { data = [], isLoading, isError, refetch } = useQuery({
        queryKey: ['gened-coordinator.subjects', course.id, selectedSchoolYearEntry?.id, yearlevel, section],
        queryFn: getSubjects,
        enabled: !!selectedSchoolYearEntry?.id && !!course.id,
    });

    const [scheduleType, setScheduleType] = useState('tabular');

    const edited = data.find((classInfo) => classInfo.id === editingId);
    const closeForm = () => setEditingId(null);

    return (
        <div className='space-y-4'>
            <PageTitle align='center'>{course.course_name_abbreviation} - {yearlevel}{section}</PageTitle>

            <ScheduleToolbar className='border' scheduleType={scheduleType} setScheduleType={setScheduleType} />

            {isLoading ? (
                <div className="flex flex-col items-center justify-center text-muted-foreground">
                    Loading...
                </div>
            ) : isError ? (
                <div className="flex flex-col items-center justify-center py-12 text-destructive">
                    <AlertCircle className="w-8 h-8 mb-3" />
                    <p className="text-sm font-medium">Failed to load subjects</p>
                    <p className="text-xs text-muted-foreground mt-1">Please try again later</p>
                </div>
            ) : data.length === 0 ? (
                <div className="flex flex-col items-center justify-center py-12 text-muted-foreground">
                    <BookOpen className="w-12 h-12 mb-3 opacity-30" />
                    <p className="text-sm font-medium">No subjects</p>
                    <p className="text-xs mt-1">Check back later or contact administration</p>
                </div>
            ) : (
                <ClassList classes={data} scheduleType={scheduleType} editingId={edited?.id} setEditingId={setEditingId} clashKeys={clashKeys} />
            )}

            {edited && (
                <ScheduleForm
                    key={edited.id}
                    title={edited.subject.descriptive_title}
                    subtitle={`${edited.subject.subject_code}, ${edited.class_code}`}
                    schedule={{
                        id: edited.id,
                        key: `class-${edited.id}`,
                        classId: edited.id,
                        section: edited.year_section_id,
                        day: edited.day,
                        start_time: edited.start_time,
                        end_time: edited.end_time,
                        room_id: edited.room_id,
                        room: edited.room,
                        faculty_id: edited.faculty_id,
                        instructor: edited.instructor && { ...edited.instructor.instructor_info, id: edited.faculty_id },
                    }}
                    schoolYearId={selectedSchoolYearEntry.id}
                    roomsUrl={route('gened-coordinator.all-rooms')}
                    instructorsUrl={route('gened-coordinator.all-instructors')}
                    saveUrl={route('gened-coordinator.update.class')}
                    subject={edited.subject}
                    onClash={setClashKeys}
                    listName={`${course.course_name_abbreviation} - ${yearlevel}${section}`}
                    list={data.filter((classInfo) => classInfo.subject.type == 'gened').map((classInfo) => listItem({
                        key: `class-${classInfo.id}`,
                        name: classInfo.subject.descriptive_title,
                        schedule: classInfo,
                        open: () => setEditingId(classInfo.id),
                    }))}
                    onSaved={refetch}
                    onClose={closeForm}
                    onRefused={() => refetch()}
                />
            )}
        </div>
    )
}

Index.layout = (page) => <AuthenticatedLayout>{page}</AuthenticatedLayout>;
