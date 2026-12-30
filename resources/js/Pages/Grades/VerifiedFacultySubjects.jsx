import { Card, CardContent } from '@/Components/ui/card'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout'
import { Head } from '@inertiajs/react'
import React from 'react'
import FacultyVerifiedSubjectListCard from './FacultyVerifiedSubjectListCard'
import { useQuery } from '@tanstack/react-query'
import { ArrowLeft } from 'lucide-react'
import BackButton from '@/Components/ui/BackButton'
import DeployAllButton from './DeployAll'

function VerifiedFacultySubjects({ faculty, schoolYear }) {
    const fetchFacultySubjects = async () => {
        const response = await axios.post(route('verified.faculty.subjects', { schoolYear: `${schoolYear.start_year}-${schoolYear.end_year}`, semester: schoolYear.semester_name, facultyId: faculty.user_id_no }), {
            facultyId: faculty.id,
            schoolYearId: schoolYear.id,
        });
        return response.data;
    };

    const { data, isLoading, isError, refetch } = useQuery({
        queryKey: ['verified.faculty.subjects', schoolYear?.id, faculty?.id],
        queryFn: fetchFacultySubjects,
        enabled: !!faculty?.id && !!schoolYear?.id,
    });

    return (
        <div className='space-y-4'>
            <Head title='Instructor Subjects' />
            <div className='flex flex-wrap items-center gap-2'>
                <BackButton />
                <Card className='w-max'>
                    <CardContent className='px-4 py-2'>
                        <h1>{faculty.name.toUpperCase()}</h1>
                    </CardContent>
                </Card>
                <div className='flex flex-wrap gap-2 sm:ml-auto'>
                    {['midterm', 'final'].map((period) => (
                        <DeployAllButton key={period} schoolYear={schoolYear} period={period} teacher={faculty} label={`Deploy all ${period}s`} />
                    ))}
                </div>
            </div>
            <FacultyVerifiedSubjectListCard subjects={data} schoolYear={schoolYear} facultyId={faculty.user_id_no} isLoading={isLoading} isError={isError} />
        </div>
    )
}

export default VerifiedFacultySubjects
VerifiedFacultySubjects.layout = (page) => <AuthenticatedLayout >{page}</AuthenticatedLayout>;
