import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import React, { useEffect, useState } from 'react';
import {
    Select,
    SelectTrigger,
    SelectValue,
    SelectContent,
    SelectItem,
} from '@/Components/ui/select';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import axios from 'axios';
import { Head, Link, usePage } from '@inertiajs/react';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table'
import SchoolYearPicker from '@/Components/SchoolYearPicker';
import { followsSchoolYear } from '@/Components/SchoolYearSwitch';
import { Skeleton } from '@/Components/ui/skeleton';
import { useSchoolYearStore } from '@/Components/useSchoolYearStore';
import { useQuery } from '@tanstack/react-query';
import { AlertCircle, BookOpen } from 'lucide-react';
import { formatName } from '@/Lib/InfoUtils';
import { Input } from '@/Components/ui/input';

export default function SubmittedGrades() {
    const { user } = usePage().props.auth;
    const { selectedSchoolYearEntry } = useSchoolYearStore();
    const [search, setSearch] = useState('');

    const getFacultiesSubmittedGrades = async () => {
        const response = await axios.post(route('faculty-list.submitted-grades'), {
            schoolYearId: selectedSchoolYearEntry.id,
        });
        return response.data;
    };

    const { data: facultyList = [], isPending, isError } = useQuery({
        queryKey: ['faculty-subjects', selectedSchoolYearEntry?.id],
        queryFn: getFacultiesSubmittedGrades,
        enabled: !!selectedSchoolYearEntry?.id,
    });

    // Filter faculty list based on search
    const filteredFacultyList = facultyList.filter(faculty => {
        const term = search.toLowerCase();
        return (
            faculty.user_id_no.toLowerCase().includes(term) ||
            faculty.name?.toLowerCase().includes(term)
        );
    });

    return (
        <div className="space-y-4">
            <Head title='Submitted Grades' />
            <div className='flex flex-row gap-4'>
                {/* The GenEd coordinator picks the semester in the menu. */}
                {!followsSchoolYear(user) && <SchoolYearPicker layout='vertical' />}
                <Card className="w-full">
                    <CardHeader>
                        {/* <CardTitle className='text-xl'>Faculty List</CardTitle> */}
                    </CardHeader>
                    <CardContent className="space-y-2 mt-2">
                        {/* Search input */}
                        <div className="mb-2">
                            <Input
                                type="text"
                                placeholder="Search faculty..."
                                className="w-full"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                            />
                        </div>

                        {isPending ? (
                            <div aria-label="Loading the teachers" className="divide-y rounded-md border">
                                {[0, 1, 2, 3, 4, 5, 6].map((index) => (
                                    <div key={index} className="flex items-center justify-between gap-6 px-4 py-3">
                                        <Skeleton className="h-4 w-20" />
                                        <Skeleton className="h-4 w-48" />
                                        <Skeleton className="h-9 w-24" />
                                        <Skeleton className="h-7 w-20" />
                                    </div>
                                ))}
                            </div>
                        ) : isError ? (
                            <div className="flex flex-col items-center justify-center py-12 text-destructive">
                                <AlertCircle className="w-8 h-8 mb-3" />
                                <p className="text-sm font-medium">Failed to load faculties</p>
                                <p className="text-xs text-muted-foreground mt-1">Please try again later</p>
                            </div>
                        ) : filteredFacultyList.length === 0 ? (
                            <div className="flex flex-col items-center justify-center py-12 text-muted-foreground">
                                <BookOpen className="w-12 h-12 mb-3 opacity-30" />
                                <p className="text-sm font-medium">No faculties found</p>
                                {user.user_role === 'gened_coordinator' && facultyList.length === 0 && (
                                    <p className="mt-1 text-sm">
                                        Only teachers in the <Link href={route('gened-coordinator.faculty')} className="font-medium text-foreground underline underline-offset-4">GenEd faculty</Link> with classes this semester are listed here.
                                    </p>
                                )}
                            </div>
                        ) : (
                            <div className="rounded-md border">
                                <div className="border-1 rounded-md">
                                    <div className="overflow-x-auto">
                                        <Table>
                                            <TableHeader>
                                                <TableRow>
                                                    <TableHead className="w-10 text-center">#</TableHead>
                                                    <TableHead className="w-24">FACULTY ID</TableHead>
                                                    <TableHead className='w-48'>NAME</TableHead>
                                                    <TableHead className='w-28'>VERIFIED</TableHead>
                                                    <TableHead className='w-24 text-left'>SUBJECTS</TableHead>
                                                    <TableHead className="w-24 text-right">ACTION</TableHead>
                                                </TableRow>
                                            </TableHeader>
                                        </Table>
                                    </div>
                                    <div className="max-h-[calc(100vh-14rem)] min-h-[calc(100vh-14rem)] overflow-y-auto">
                                        <Table>
                                            <TableBody>
                                                {filteredFacultyList.map((faculty, index) => (
                                                    <TableRow key={faculty.user_id_no}>
                                                        <TableCell className="w-10 text-center">{index + 1}.</TableCell>
                                                        <TableCell className='w-24'>{faculty.user_id_no}</TableCell>
                                                        <TableCell className='w-48'>{formatName(faculty, { format: 'LFM' })}</TableCell>
                                                        <TableCell className='w-28'>
                                                            <div className='flex flex-col gap-1 text-sm'>
                                                                <div className='flex items-center justify-between'>
                                                                    <span className='text-muted-foreground'>Midterm:</span>
                                                                    <span className={`font-medium ${faculty.midterm_valid_count === faculty.subjects_count
                                                                        ? 'text-emerald-600'
                                                                        : 'text-amber-500'
                                                                        }`}>
                                                                        {faculty.midterm_valid_count}
                                                                    </span>
                                                                </div>
                                                                <div className='border-b'/>
                                                                <div className='flex items-center justify-between'>
                                                                    <span className='text-muted-foreground'>Final:</span>
                                                                    <span className={`font-medium ${faculty.final_valid_count === faculty.subjects_count
                                                                        ? 'text-emerald-600'
                                                                        : 'text-amber-500'
                                                                        }`}>
                                                                        {faculty.final_valid_count}
                                                                    </span>
                                                                </div>  
                                                            </div>
                                                        </TableCell>
                                                        <TableCell className='w-24 text-left text-2xl'>/{faculty.subjects_count}</TableCell>
                                                        <TableCell className="w-24 text-right">
                                                            {selectedSchoolYearEntry?.id && (
                                                                <div className="relative">
                                                                    <Link
                                                                        href={route('grades.faculty.subjects', {
                                                                            schoolYear: `${selectedSchoolYearEntry.start_year}-${selectedSchoolYearEntry.end_year}`,
                                                                            semester: selectedSchoolYearEntry.semester.semester_name,
                                                                            facultyId: faculty.user_id_no,
                                                                        })}
                                                                        className="relative inline-block"
                                                                    >
                                                                        <Button size="sm" className="h-7">Subjects</Button>
                                                                        {faculty.submitted_count > 0 && (
                                                                            <div className="absolute -top-1 -right-1 bg-red-500 text-white text-[10px] font-bold w-4 h-4 rounded-full flex items-center justify-center">
                                                                                {faculty.submitted_count}
                                                                            </div>
                                                                        )}
                                                                    </Link>
                                                                </div>
                                                            )}
                                                        </TableCell>
                                                    </TableRow>
                                                ))}
                                            </TableBody>
                                        </Table>
                                    </div>
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </div>
    );
}

SubmittedGrades.layout = (page) => <AuthenticatedLayout>{page}</AuthenticatedLayout>;
