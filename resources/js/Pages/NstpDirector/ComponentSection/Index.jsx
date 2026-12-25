import { useSchoolYearStore } from '@/Components/useSchoolYearStore';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useQuery } from '@tanstack/react-query';
import { AlertCircle, ArrowRightToLineIcon, BookOpen, CircleCheck, CirclePlus, CircleX, FileDown, Pencil, Trash, UserPlus } from 'lucide-react';
import SectionSkeleton from './SectionSkeleton';
import { Card, CardContent, CardFooter, CardHeader, CardTitle } from '@/Components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { Button } from '@/Components/ui/button';
import { useSection } from './useSection';
import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { classLength, convertToAMPM, formatFullName } from '@/Lib/Utils';
import Scheduling from './Scheduling';
import RoomSchedules from './RoomSchedules';
import InstructorSchedules from './InstructorSchedules';
import { Input } from '@/Components/ui/input';
import { toast } from 'sonner';
import axios from 'axios';

import {
    ContextMenu,
    ContextMenuContent,
    ContextMenuItem,
    ContextMenuShortcut,
    ContextMenuTrigger,
} from "@/Components/ui/context-menu";
import NstpEnrollment from './NstpEnrollment';
import DownloadTerms from '../DownloadTerms';

const TableHeadTemplate = ({ children }) => {
    return (
        <Table>
            <TableHeader>
                <TableRow>
                    <TableHead>Section</TableHead>
                    <TableHead className='border-r pr-4'>Students</TableHead>
                    <TableHead>Day</TableHead>
                    <TableHead>Time</TableHead>
                    <TableHead>Room</TableHead>
                    <TableHead>Instructor</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {children}
            </TableBody>
        </Table>
    );
};

export default function Index({ component }) {
    const { selectedSchoolYearEntry } = useSchoolYearStore();
    const setSections = useSection(state => state.setSections);
    const setEditingSection = useSection(state => state.setEditingSection);
    const selectedSection = useSection(state => state.selectedSection);
    const setSelectedSectionField = useSection(state => state.setSelectedSectionField);
    const setClassHour = useSection(state => state.setClassHour);
    const rooms = useSection(state => state.rooms);
    const setRooms = useSection(state => state.setRooms);
    const instructors = useSection(state => state.instructors);
    const setInstructors = useSection(state => state.setInstructors);
    const mainScheduleConflictList = useSection(state => state.mainScheduleConflictList);
    const clearSelectedSection = useSection(state => state.clearSelectedSection);
    const clearErrors = useSection(state => state.clearErrors);
    const setSecondScheduleConflictList = useSection(state => state.setSecondScheduleConflictList);
    const setMainScheduleConflictList = useSection(state => state.setMainScheduleConflictList);
    const [enrollingStudent, setErollingStudent] = useState(false);

    const [submittingSectionInfo, setSubmittingSectionInfo] = useState(false);
    const [editingSectionMaxStudnet, setEditingSectionMaxStudnet] = useState([]);
    const [editingSectionErrors, setEditingSectionErrors] = useState({
        section: false,
        max_students: false,
    });

    const userRole = usePage().props.auth.user.user_role;

    const [downloading, setDownloading] = useState(false);
    const [termsOpen, setTermsOpen] = useState(false);

    const submitSectionInfo = async () => {
        if (!editingSectionMaxStudnet.section) return toast.error('Fill in the section name.');
        if (editingSectionMaxStudnet.max_students <= 15) return toast.error('The maximum number of students must exceed 15.');
        setSubmittingSectionInfo(true)
        await router.post(route('nstp-director.change-section-info'),
            {
                nstpSectionId: editingSectionMaxStudnet.id,
                maxStudent: editingSectionMaxStudnet.max_students,
                section: editingSectionMaxStudnet.section
            },
            {
                preserveScroll: true,
                onFinish: async () => {
                    await refetch();
                    setEditingSectionMaxStudnet([]);
                    setSubmittingSectionInfo(false)
                }

            }
        )
    }

    useEffect(() => {
        useSection.getState().reset();
    }, [component]);

    const [addingSection, setAddingSection] = useState(false);

    const getSections = async () => {
        const response = await axios.post('', {
            schoolYearId: selectedSchoolYearEntry.id,
        })
        setSections(response.data)
        return response.data;
    };

    const { data, isLoading, isError, refetch } = useQuery({
        queryKey: ['nstp-director.component.sections', component, selectedSchoolYearEntry?.id],
        queryFn: getSections,
        enabled: !!selectedSchoolYearEntry?.id && !!component,
    });

    const selectedInstructor = selectedSection.faculty_id
        ? instructors.find(instructor => instructor.id == selectedSection.faculty_id)
        : undefined;

    if (!selectedSchoolYearEntry?.id) return <></>

    const addSection = async () => {
        setAddingSection(true);

        router.post(
            route('nstp-director.add-section', {
                schoolYearId: selectedSchoolYearEntry.id,
            }),
            { component },
            {
                preserveScroll: true,
                onFinish: async () => {
                    await refetch();
                    setAddingSection(false);
                },
                onError: (errors) => {
                    console.log(errors);
                    toast.error(Object.values(errors)[0] ?? 'Something went wrong')
                },
            }
        );
    };

    const editSchedule = (section) => {
        getRooms();
        getInstructors();

        const sectionName = section.section || '-';
        const day = section.schedule.day || 'TBA';
        const start_time = section.schedule.start_time || 'TBA';
        const end_time = section.schedule.end_time || 'TBA';
        const room = section.schedule.room_id || null;
        const instructorId = section.schedule.faculty_id || null;

        const sectionData = {
            id: section.id,
            faculty_id: instructorId,
            room_id: room,
            day: day,
            start_time: start_time,
            end_time: end_time,
            section: sectionName,
        }

        setEditingSection(true);
        setSelectedSectionField('id', sectionData.id);
        setSelectedSectionField('faculty_id', sectionData.faculty_id);
        setSelectedSectionField('room_id', sectionData.room_id);
        setSelectedSectionField('day', sectionData.day);
        setSelectedSectionField('start_time', sectionData.start_time);
        setSelectedSectionField('end_time', sectionData.end_time);
        setSelectedSectionField('section', sectionData.section);
        setClassHour(classLength(start_time, end_time));
    }

    const getRooms = async () => {
        if (rooms.length > 0) return;

        const response = await axios.post(route('nstp-director.all-rooms'));
        setRooms(response.data);

    };

    const getInstructors = async () => {
        if (instructors.length > 0) return;

        const response = await axios.post(route('nstp-director.nstp-instructors'));
        setInstructors(response.data);
    };

    const deleteSection = async (id) => {
        router.post(
            route('nstp-director.remove-section'),
            { id },
            {
                preserveScroll: true,
                onFinish: async () => {
                    await refetch();
                },
                onError: (errors) => {
                    console.log(errors);
                },
            }
        );
    }


    const handleDownloadExcel = async (agreedToTerms = false) => {
        setDownloading(true);

        try {
            const response = await axios.post(
                route('nstp-director.component.component.student-list.download-students', {
                    component,
                }), {
                schoolYearId: selectedSchoolYearEntry.id,
                agreedToTerms
            }, {
                responseType: 'blob',
            }
            );

            // Extract the filename from the Content-Disposition header
            const contentDisposition = response.headers['content-disposition'];
            let fileName = `Students.xlsx`; // Fallback name

            if (contentDisposition) {
                const fileNameMatch = contentDisposition.match(/filename="?([^"]+)"?/);
                if (fileNameMatch && fileNameMatch.length === 2) {
                    fileName = fileNameMatch[1];
                }
            }

            // Create a URL for the blob
            const url = window.URL.createObjectURL(new Blob([response.data]));

            // Create a temporary anchor element and trigger the download
            const link = document.createElement('a');
            link.href = url;

            // Set the dynamically extracted file name
            link.setAttribute('download', fileName);
            document.body.appendChild(link);
            link.click();

            // Clean up the DOM and URL object
            link.parentNode.removeChild(link);
            window.URL.revokeObjectURL(url);
            setTermsOpen(false);

        } catch (error) {
            console.error("Error downloading file:", error);
            alert("Failed to download the file.");
        } finally {
            setDownloading(false);
        }
    };

    if (enrollingStudent) return <NstpEnrollment data={data} setErollingStudent={setErollingStudent} component={component} />

    return (
        <div className='space-y-4'>
            <Card>
                <CardHeader className="mb-2 flex flex-col sm:flex-row sm:justify-between sm:items-center">
                    <CardTitle className="text-2xl">{component.toUpperCase()} Sections</CardTitle>

                    <Button
                        onClick={() => userRole === 'nstp_director' ? setTermsOpen(true) : handleDownloadExcel()}
                        disabled={downloading}
                        className="bg-green-600 hover:bg-green-500"
                        variant=""
                    >
                        <FileDown />
                        Excel
                    </Button>
                    <DownloadTerms
                        open={termsOpen}
                        onOpenChange={setTermsOpen}
                        list={`the ${component.toUpperCase()} students`}
                        includes="names, birthdates, addresses, phone numbers, emails and final grades"
                        downloading={downloading}
                        onAgree={() => handleDownloadExcel(true)}
                    />
                </CardHeader>
                <CardContent>
                    {!selectedSchoolYearEntry?.id ? (
                        <></>
                    ) : isLoading ? (
                        <div className="flex flex-col items-center justify-center text-muted-foreground">
                            <SectionSkeleton />
                        </div>
                    ) : isError ? (
                        <div className="flex flex-col items-center justify-center py-12 text-destructive">
                            <AlertCircle className="w-8 h-8 mb-3" />
                            <p className="text-sm font-medium">Failed to load sections</p>
                            <p className="text-xs text-muted-foreground mt-1">Please try again later</p>
                        </div>
                    ) : (!data || data.length == 0) ? ( // <-- check for undefined safely
                        <TableHeadTemplate>
                            <TableRow>
                                <TableCell colSpan={6}>
                                    <div className="flex flex-col items-center justify-center py-12 text-muted-foreground">
                                        <BookOpen className="w-12 h-12 mb-3 opacity-30" />
                                        <p className="text-sm font-medium">No sections</p>
                                        <p className="text-xs mt-1">
                                            Check back later or contact administration
                                        </p>
                                    </div>
                                </TableCell>
                            </TableRow>
                        </TableHeadTemplate>
                    ) : (
                        <TableHeadTemplate>
                            {data.map((section) => {
                                const sectionName = section.section || '-';
                                const day = section.schedule.day == 'TBA' ? '-' : section.schedule.day;
                                const start_time = section.schedule.start_time == 'TBA' ? '' : section.schedule.start_time;
                                const end_time = section.schedule.end_time == 'TBA' ? '' : section.schedule.end_time;
                                const time = start_time ? `${convertToAMPM(start_time)} – ${convertToAMPM(end_time)}` : '-';
                                const room = section.schedule.room?.room_name || '-';
                                const instructor = section.schedule.instructor?.instructor_info ? formatFullName(section.schedule.instructor?.instructor_info) : '-';

                                const isEditing = selectedSection.id === section.id;

                                const maxStudents = section.max_students || 0;
                                const students = section.students_count || 0;

                                const studentCountTextColor = students > maxStudents
                                    ? "text-red-600 font-bold" // Overload
                                    : students == maxStudents
                                        ? "text-green-600 font-bold" // Complete
                                        : students + 5 >= maxStudents
                                        && "text-orange-400 font-bold"


                                return (
                                    <ContextMenu key={section.id}>
                                        <ContextMenuTrigger asChild>
                                            <TableRow className={`${isEditing ? 'bg-green-500 hover:bg-green-500' : ''} ${mainScheduleConflictList.includes(section.id) ? 'bg-red-700 hover:bg-red-700 text-white' : ''}`}>

                                                {(editingSectionMaxStudnet.id > 0 && editingSectionMaxStudnet.id == section.id) ? (
                                                    <>
                                                        <TableCell>
                                                            <div className='flex justify-between'>
                                                                <Input
                                                                    value={editingSectionMaxStudnet.section}
                                                                    onChange={(e) => {
                                                                        const value = e.target.value
                                                                        if (value.includes(' ')) return
                                                                        if (!value) {
                                                                            setEditingSectionErrors(prev => ({ ...prev, section: true }))
                                                                        } else {
                                                                            setEditingSectionErrors(prev => ({ ...prev, section: false }))
                                                                        }
                                                                        setEditingSectionMaxStudnet(prev => ({ ...prev, section: value }))
                                                                    }}
                                                                    className={`h-min w-24 py-0 pl-2 rounded-none ring-0 ${editingSectionErrors.section ? 'border-red-500' : ''}`}
                                                                />
                                                            </div>
                                                        </TableCell>
                                                        <TableCell className='border-r '>
                                                            <div className='flex justify-between px-4'>
                                                                <Input
                                                                    value={editingSectionMaxStudnet.max_students}
                                                                    onChange={(e) => {
                                                                        const value = e.target.value
                                                                        if (isNaN(value) || value.includes(' ')) return
                                                                        if (!value || value <= 15) {
                                                                            setEditingSectionErrors(prev => ({ ...prev, max_students: true }))
                                                                        } else {
                                                                            setEditingSectionErrors(prev => ({ ...prev, max_students: false }))
                                                                        }
                                                                        setEditingSectionMaxStudnet(prev => ({ ...prev, max_students: value }))
                                                                    }}
                                                                    className={`h-min w-14 py-0 pl-2 rounded-none ring-0 ${editingSectionErrors.max_students ? 'border-red-500' : ''}`}
                                                                />
                                                                <div className='flex items-center gap-1'>
                                                                    <CircleX onClick={() => setEditingSectionMaxStudnet([])} className='text-red-500 cursor-pointer' />
                                                                    <CircleCheck onClick={submitSectionInfo} className='text-green-500 cursor-pointer' />
                                                                </div>
                                                            </div>
                                                        </TableCell>
                                                    </>
                                                ) : (
                                                    <>
                                                        <TableCell>{sectionName}</TableCell>
                                                        <TableCell className={`border-r ${studentCountTextColor}`}>
                                                            <div className='flex justify-between px-4'>
                                                                <p>{students}/{maxStudents}</p>
                                                                <Pencil
                                                                    onClick={() => setEditingSectionMaxStudnet(section)}
                                                                    size={15}
                                                                    className={` ${!!selectedSection.id ? 'text-transparent' : 'cursor-pointer text-green-500'}`}
                                                                />
                                                            </div>
                                                        </TableCell>
                                                    </>
                                                )}

                                                <TableCell>{day}</TableCell>
                                                <TableCell>{time}</TableCell>
                                                <TableCell>{room}</TableCell>
                                                <TableCell>{instructor}</TableCell>
                                            </TableRow>
                                        </ContextMenuTrigger>
                                        <ContextMenuContent className="w-36">
                                            <ContextMenuItem
                                                disabled={userRole != 'nstp_director'}
                                                onClick={() => {
                                                    if (isEditing) {
                                                        clearSelectedSection()
                                                        clearErrors()
                                                        setMainScheduleConflictList([])
                                                        setSecondScheduleConflictList([])
                                                    } else {
                                                        editSchedule(section)
                                                    }
                                                }}
                                                className={`cursor-pointer`}
                                            >
                                                {isEditing && section.id == selectedSection.id ? (
                                                    <>Cancel</>
                                                ) : (
                                                    <>Edit</>
                                                )}
                                                <ContextMenuShortcut>
                                                    <Pencil
                                                        size={18}
                                                    />
                                                </ContextMenuShortcut>
                                            </ContextMenuItem>
                                            <ContextMenuItem
                                                disabled={students > 0 || userRole != 'nstp_director'}
                                                onClick={() => deleteSection(section.id)}
                                                className={students > 0 ? 'cursor-not-allowed opacity-50' : 'cursor-pointer'}
                                            >
                                                Delete
                                                <ContextMenuShortcut>
                                                    <Trash size={18} />
                                                </ContextMenuShortcut>
                                            </ContextMenuItem>
                                            <Link href={route('nstp-director.component.sections.student-list', { component: component, section: section.section })} >
                                                <ContextMenuItem className='cursor-pointer'>
                                                    Students
                                                    <ContextMenuShortcut><ArrowRightToLineIcon size={18} /></ContextMenuShortcut>
                                                </ContextMenuItem>
                                            </Link>
                                        </ContextMenuContent>
                                    </ContextMenu>
                                )
                            })}
                        </TableHeadTemplate>
                    )}
                </CardContent>
                {userRole == 'nstp_director' && (
                    <CardFooter>
                        <Button disabled={isLoading || addingSection || isError} onClick={addSection}><CirclePlus /> Add section</Button>
                    </CardFooter>
                )}
            </Card>

            {
                !!selectedSection.id && (
                    <Scheduling refetch={refetch} />
                )
            }

            {!selectedSection.id ? (
                <></>
            ) : (
                <div className='flex gap-4'>
                    {(selectedSection.room_id && rooms.length > 0) ? (
                        <RoomSchedules
                            roomId={selectedSection.room_id}
                            roomName={rooms.find(room => room.id == selectedSection.room_id)?.room_name}
                        />
                    ) : (
                        <></>
                    )}

                    {(selectedSection.faculty_id && selectedInstructor) ? (
                        <InstructorSchedules
                            instructorId={selectedSection.faculty_id}
                            instructorName={formatFullName(selectedInstructor)}
                        />
                    ) : null}
                </div>
            )}

            {((selectedSection.room_id && rooms.length > 0) || (selectedSection.faculty_id && instructors.length > 0)) ? (
                <></>
            ) : (
                <Button
                    disabled={isLoading || addingSection || isError || !data || data.length == 0} className='w-full'
                    onClick={() => setErollingStudent(true)}>
                    <UserPlus />
                    Enroll Student
                </Button>
            )}
        </div >
    )
}

Index.layout = page => <AuthenticatedLayout>{page}</AuthenticatedLayout>
