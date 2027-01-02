import BackButton from '@/Components/ui/BackButton';
import { Card, CardContent } from '@/Components/ui/card';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout'
import { formatName } from '@/Lib/InfoUtils';
import { Head } from '@inertiajs/react';
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';
import React from 'react'
import SubjectListTable from './SubjectListTable';
import FacultySubjectListCard from '../FacultySubjectListCard';

export default function FacultySubjects({ schoolYear, faculty, hasOtherClasses }) {

    const fetchFacultySubjects = async () => {
        const response = await axios.get(route('nstp.faculty-submitted-subjects', { schoolYearId: schoolYear.id, facultyId: faculty.id }));
        return response.data;
    };

    const { data, isLoading, isError, refetch } = useQuery({
        queryKey: ['grades.faculty.subjects', schoolYear?.id, faculty?.id],
        queryFn: fetchFacultySubjects,
        enabled: !!faculty?.id && !!schoolYear?.id,
    });

    // The NSTP faculty can have classes outside NSTP. The director checks those too.
    const others = useQuery({
        queryKey: ['grades.faculty.subjects', schoolYear?.id, faculty?.id, 'other'],
        queryFn: async () => (await axios.post(route('grades.faculty.subjects', {
            schoolYear: `${schoolYear.start_year}-${schoolYear.end_year}`,
            semester: schoolYear.semester_name,
            facultyId: faculty.user_id_no,
        }), { facultyId: faculty.id, schoolYearId: schoolYear.id })).data,
        enabled: hasOtherClasses,
    });

    return (
        <div className='space-y-4'>
            <Head title='Instructor Subjects' />
            <div className='flex gap-2'>
                <BackButton />
                <Card className='w-max'>
                    <CardContent className='px-4 py-2'>
                        <h1>{formatName(faculty, { casing: 'upper' })}</h1>
                    </CardContent>
                </Card>
            </div>
            {!(hasOtherClasses && data?.length === 0) && (
                <SubjectListTable subjects={data} schoolYear={schoolYear} facultyId={faculty.user_id_no} isLoading={isLoading} isError={isError} />
            )}
            {hasOtherClasses && (
                <FacultySubjectListCard title='Other classes' query={{ other: 1 }} subjects={others.data} schoolYear={schoolYear} facultyId={faculty.user_id_no} isLoading={others.isLoading} isError={others.isError} />
            )}
        </div>
    )
}

FacultySubjects.layout = page => <AuthenticatedLayout children={page} />