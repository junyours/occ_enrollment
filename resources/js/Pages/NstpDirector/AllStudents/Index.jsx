import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { useSchoolYearStore } from '@/Components/useSchoolYearStore';
import UseQueryTable from '@/Components/UseQueryTable/Index';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { formatFullName } from '@/Lib/Utils';
import { Head } from '@inertiajs/react';
import React, { useState } from 'react';
import { DownloadButton } from '../Students/DownloadButton';
import StudentSchedule from './StudentSchedule';

const formatDate = (date) => date
    ? new Date(date).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })
    : '-';

/** Every student enrolled in the selected school year, whether or not they take NSTP. */
export default function Index() {
    const { selectedSchoolYearEntry } = useSchoolYearStore();
    const schoolYearId = selectedSchoolYearEntry?.id;

    const [selectedStudent, setSelectedStudent] = useState(null);
    const [open, setOpen] = useState(false);

    const columns = [
        { header: 'Student ID', accessor: 'user_id_no', className: 'w-44' },
        { header: 'Name', className: 'w-96', render: (student) => formatFullName(student) },
        {
            header: 'Course',
            className: 'whitespace-nowrap',
            render: (student) => `${student.course}-${student.year_level_id}${student.course_section}`,
        },
        {
            header: 'Date Enrolled',
            className: 'w-36 whitespace-nowrap text-right',
            render: (student) => formatDate(student.date_enrolled),
        },
        {
            header: '',
            className: 'w-28 text-right',
            render: (student) => (
                <Button variant="outline" size="sm" onClick={() => { setSelectedStudent(student); setOpen(true); }}>Schedule</Button>
            ),
        },
    ];

    return (
        <div className="w-full mx-auto">
            <Head title="All Students" />
            <Card>
                <CardContent className="pt-4">
                    {schoolYearId ? (
                        // Keyed by school year, so changing it starts again from page 1.
                        <UseQueryTable
                            key={schoolYearId}
                            queryKeyPrefix="nstp-director.all-students"
                            routeName="nstp-director.all-students"
                            method="POST"
                            extraData={{ schoolYearId }}
                            columns={columns}
                            limit={10}
                            searchPlaceholder="Search by ID or name..."
                            tableName="All Students"
                            actions={<DownloadButton downloadRoute="nstp-director.all-students.download" />}
                        />
                    ) : (
                        <p className="py-6 text-center text-muted-foreground">
                            Select a school year and semester to see its students.
                        </p>
                    )}
                </CardContent>
            </Card>
            <StudentSchedule open={open} setOpen={setOpen} student={selectedStudent} />
        </div>
    );
}

Index.layout = (page) => <AuthenticatedLayout children={page} />;
