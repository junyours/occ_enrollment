import BackButton from '@/Components/ui/BackButton';
import { Card, CardContent, CardDescription, CardHeader } from '@/Components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout'
import { formatName } from '@/Lib/InfoUtils';
import { Head } from '@inertiajs/react';
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';
import React, { useState } from 'react'
import { computeFinalGrade } from '../GradeUtility';
import GradeRemarkBadge from '@/Components/GradeRemarkBadge';
import { cn } from '@/Lib/Utils';
import ProgramHeadGradeVerificationButton from '../ProgramHeadGradeVerificationButton';
import { DeployDate, TakeBackButton, VerifyMidtermButton } from '../MidtermDeployDialogs';
import { GradePeriod, GradeStatusBar } from '../GradeStatusBar';
import { toast } from 'sonner';


/* ==========================================================================
   Helpers
   ========================================================================== */
const CardTableHead = ({ children }) => (
    <Card>
        <CardContent>
            <Table>
                <TableHeader>
                    <TableRow className='print:p-0 print:h-min'>
                        <TableHead className="w-8 text-center print:p-0 print:h-min">#</TableHead>
                        <TableHead className='print:p-0 print:h-min'>ID NUMBER</TableHead>
                        <TableHead className='print:p-0 print:h-min'>STUDENT NAME</TableHead>
                        <TableHead className="text-center print:p-0 print:h-min">MIDTERM</TableHead>
                        <TableHead className="text-center print:p-0 print:h-min">FINAL</TableHead>
                        <TableHead className="text-center print:p-0 print:h-min">FINAL RATING</TableHead>
                        <TableHead className="text-center print:p-0 print:h-min">REMARKS</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {children}
                </TableBody>
            </Table>
        </CardContent>
    </Card>
)

const Skeleton = () => (
    <CardTableHead>
        {Array.from({ length: 40 }).map((_, index) => (
            <TableRow key={index}>
                {Array.from({ length: 7 }).map((_, colIndex) => (
                    <TableCell key={cn('cell', colIndex)}>
                        <div className="h-4 bg-muted animate-pulse rounded"></div>
                    </TableCell>
                ))}
            </TableRow>
        ))}
    </CardTableHead>
)

const Header = ({ section, faculty }) => (
    <div>
        <Head title={section} />
        <div className='flex justify-between'>
            <div className='flex flex-wrap gap-2 h-min self-end'>
                <BackButton />
                <Card className='w-max max-w-full'>
                    <CardContent className='px-4 py-2'>
                        <h1>{formatName(faculty, { casing: 'upper' })}</h1>
                    </CardContent>
                </Card>
                <Card className='w-max'>
                    <CardContent className='px-4 py-2'>
                        <h1>{section}</h1>
                    </CardContent>
                </Card>
            </div>
        </div>
    </div>
)


export default function SectionStudents({ nstpSection, faculty, midtermDeploy, isCurrentSemester }) {

    /* ==========================================================================
       Initialize Data
       ========================================================================== */

    // Submission Status
    const getNstpSectionGradeSubmissionStatus = async () => {
        try {
            const url = route('nstp-section.grade-submission-status', { id: nstpSection.id });

            const response = await axios.get(url);

            return response.data;
        } catch (error) {
            toast.error('Something went wrong! Please try refreshing your browser');
            throw error;
        }
    }

    const { data: gradeSubmissionStatus, isLoading: statusLoading, isError: isStatusError, refetch: refetchError } = useQuery({
        queryKey: ['nstp-section.grade-submission-status', nstpSection.id],
        queryFn: getNstpSectionGradeSubmissionStatus,
        enabled: !!nstpSection.id,
        staleTime: 5 * 60 * 1000,
    });

    // Student List
    const getStudentNstpGrades = async () => {
        try {
            const response = await axios.post(route('nstp.students-grades', { id: nstpSection.id }));
            return response.data;
        } catch (error) {
            toast.error('Something went wrong! Please try refreshing your browser');
            throw error;
        }
    }

    const { data, isLoading, isError, refetch } = useQuery({
        queryKey: ['nstp.subject-students-grade', nstpSection?.id, faculty?.id],
        queryFn: getStudentNstpGrades,
        enabled: !!nstpSection?.id && !!faculty?.id,
    });


    /* ==========================================================================
       States
       ========================================================================== */
    const [rejectionMessage, setRejectionMessage] = useState('');
    const [submitting, setSubmitting] = useState(false);


    /* ==========================================================================
       NSTP Director actions
       ========================================================================== */
    const verify = async (type) => {
        setSubmitting(type)

        try {
            const url = route('nstp.verify-grades', {
                period: type,
                sectionId: nstpSection.id
            });

            await axios.post(url, type === 'midterm' ? { deploy_days: midtermDeploy.days } : {});

            toast.success(type === 'midterm' && midtermDeploy.days === 0 ? 'Midterm grades verified and deployed.' : 'Grades verified successfully.');

        } catch (error) {
            toast.error(error.response?.data?.message ?? 'Something went wrong.');
            refetch();
            setSubmitting(false)
            return;
        } finally {
            await refetchError();
            setSubmitting(false)
        }
    }

    const takeBack = async (period) => {
        setSubmitting(period)

        try {
            await axios.post(route('nstp.take-back', { period, sectionId: nstpSection.id }));

            toast.success(`${period === 'final' ? 'Final' : 'Midterm'} grades taken back.`);
        } catch (error) {
            toast.error(error.response?.data?.message ?? 'Something went wrong.');
            refetch();
        } finally {
            await refetchError();
            setSubmitting(false)
        }
    }

    const unVerify = async (type) => {
        setSubmitting(type)

        try {
            const url = route('nstp.unverify-grades', {
                period: type,
                sectionId: nstpSection.id
            });

            await axios.post(url);

            toast.success('Unverified');

        } catch (error) {
            toast.error(error.response?.data?.message ?? 'Something went wrong.');
            refetch();
            setSubmitting(false)
            return;
        } finally {
            await refetchError();
            setSubmitting(false)
        }
    }

    const handleReject = async (type) => {
        setSubmitting(type)

        try {
            const url = route('nstp.reject-grades', {
                period: type,
                sectionId: nstpSection.id
            });

            await axios.post(url, { message: rejectionMessage });

            toast.success('Rejected!');
            setRejectionMessage('');

        } catch (error) {
            toast.error(error.response?.data?.message ?? 'Something went wrong.');
            refetch();
            setSubmitting(false)
            return;
        } finally {
            await refetchError();
            setSubmitting(false)
        }
    }

    const unReject = async (type) => {
        setSubmitting(type)

        try {
            const url = route('nstp.unreject-grades', {
                period: type,
                sectionId: nstpSection.id
            });

            await axios.post(url, { message: rejectionMessage });

            toast.success('Unrejected!');
            setRejectionMessage('');

        } catch (error) {
            toast.error(error.response?.data?.message ?? 'Something went wrong.');
            refetch();
            setSubmitting(false)
            return;
        } finally {
            await refetchError();
            setSubmitting(false)
        }
    }

    /* ==========================================================================
       Render
       ========================================================================== */

    const section = `${nstpSection.component_name.toUpperCase()}-${nstpSection.section.toUpperCase()}`

    if (isError || isStatusError) return <>Error loading grades.</>;
    if (isLoading || !data || statusLoading || !gradeSubmissionStatus) return (
        <div className='space-y-4'>
            <Header section={section} faculty={faculty} />
            <Skeleton />
        </div>
    );

    return (
        <div className='space-y-4'>
            <Header section={section} faculty={faculty} />
            <CardTableHead>
                {data.map((student, index) => {
                    const finalGrade = computeFinalGrade(student.midterm_grade, student.final_grade);

                    return (
                        <TableRow
                            key={student.user_id_no}
                            className='p-0 print:p-0'
                        >
                            <TableCell className={cn('text-center')}>{index + 1}.</TableCell>
                            <TableCell>{student.user_id_no}</TableCell>
                            <TableCell>{formatName(student, { format: 'LFM' })}</TableCell>

                            <TableCell className={cn('text-center')}>
                                <div>
                                    {student.midterm_grade !== null && student.midterm_grade !== undefined
                                        ? Number(student.midterm_grade).toFixed(1)
                                        : ''}
                                </div>
                            </TableCell>

                            <TableCell className={cn('text-center')}>
                                <div>
                                    {student.final_grade !== null && student.final_grade !== undefined
                                        ? Number(student.final_grade).toFixed(1)
                                        : ''}
                                </div>
                            </TableCell>

                            <TableCell className={cn('text-center')}>
                                {finalGrade || '-'}
                            </TableCell>

                            <TableCell className={cn('text-center')}>
                                <GradeRemarkBadge midterm={student.midterm_grade} final={student.final_grade} />
                            </TableCell>
                        </TableRow>
                    );
                })}
            </CardTableHead>

            <BackButton />

            <GradeStatusBar>
                <GradePeriod
                    name='Midterm grade'
                    status={gradeSubmissionStatus.midterm_status}
                    note={<DeployDate status={gradeSubmissionStatus.midterm_status} at={gradeSubmissionStatus.midterm_deploy_at} />}
                >
                    <ProgramHeadGradeVerificationButton
                        disabledButton={submitting == 'midterm'}
                        handleCancel={unVerify}
                        type='midterm'
                        verifyButton={
                            <VerifyMidtermButton
                                title={`NSTP ${section}`}
                                students={data}
                                plan={midtermDeploy}
                                nstp
                                onConfirm={() => verify('midterm')}
                                disabled={submitting == 'midterm'}
                            />
                        }
                        takeBackButton={isCurrentSemester && (
                            <TakeBackButton period='midterm' title={`NSTP ${section}`} onConfirm={() => takeBack('midterm')} disabled={submitting == 'midterm'} />
                        )}
                        status={{
                            deployed_at: gradeSubmissionStatus.midterm_deployed_at,
                            rejection_message: gradeSubmissionStatus.midterm_rejection_message,
                            status: gradeSubmissionStatus.midterm_status,
                            submitted_at: gradeSubmissionStatus.midterm_submitted_at,
                            verified_at: gradeSubmissionStatus.midterm_verified_at,
                        }}
                        rejectionMessage={rejectionMessage}
                        setRejectionMessage={setRejectionMessage}
                        handleReject={handleReject}
                        verify={verify}
                        unReject={unReject}
                    />
                </GradePeriod>

                <GradePeriod name='Final grade' status={gradeSubmissionStatus.final_status}>
                    <ProgramHeadGradeVerificationButton
                        disabledButton={submitting == 'final'}
                        handleCancel={unVerify}
                        type='final'
                        takeBackButton={isCurrentSemester && (
                            <TakeBackButton period='final' title={`NSTP ${section}`} onConfirm={() => takeBack('final')} disabled={submitting == 'final'} />
                        )}
                        status={{
                            deployed_at: gradeSubmissionStatus.final_deployed_at,
                            rejection_message: gradeSubmissionStatus.final_rejection_message,
                            status: gradeSubmissionStatus.final_status,
                            submitted_at: gradeSubmissionStatus.final_submitted_at,
                            verified_at: gradeSubmissionStatus.final_verified_at,
                        }}
                        rejectionMessage={rejectionMessage}
                        setRejectionMessage={setRejectionMessage}
                        handleReject={handleReject}
                        verify={verify}
                        unReject={unReject}
                    />
                </GradePeriod>
            </GradeStatusBar>
        </div>
    )
}

SectionStudents.layout = (page) => <AuthenticatedLayout children={page} stickyContent />