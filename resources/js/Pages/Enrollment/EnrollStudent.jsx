import React, { useEffect, useRef, useState } from 'react'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import axios from 'axios';
import { Head, usePage } from '@inertiajs/react';
import { PageTitle } from '@/Components/ui/PageTitle';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Select, SelectContent, SelectTrigger, SelectValue, SelectItem } from '@/Components/ui/select';
import { Label } from '@/Components/ui/label';
import StudentSearch from '@/Components/StudentSearch';
import { cn, convertToAMPM, formatFullName } from '@/Lib/Utils';
import PreLoader from '@/Components/preloader/PreLoader';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import TimeTable from '../ScheduleFormats/TimeTable';
import { Check, ChevronsUpDown, CircleMinus, CirclePlus, ListRestart, Loader2, Search, TriangleAlert } from 'lucide-react';
import { useToast } from "@/hooks/use-toast";
import { Button } from '@/Components/ui/button';
import { isFull, shownFull } from '@/Lib/classPlaces';
import { detectTwoScheduleConflict } from '@/Lib/ConflictUtilities';
import { Tabs, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/Components/ui/tooltip';
import SearchSubject from './SearchSubject';
import StudentEnrollmentSkeleton from './Skeleton/StudentEnrollmentSkeleton';
import HistoryButtons from '@/Components/ui/HistoryButtons';
import { ChecksSummary, ClassIssues, ConfirmIssuesDialog, StudentCurriculumLine, firstBlock, useEnrollmentCheck } from './EnrollmentChecks';
import { ClassPlaces, FullClassDialog } from './ClassPlaces';
import { StudentNeeds } from './StudentNeeds';

export default function EnrollStudent({ yearSectionId, courseName, yearlevel, section, schoolYear, departmentId }) {

    const [studentType, setstudentType] = useState('');
    const [suggestedType, setSuggestedType] = useState(null); // { type_id, name, reason } from the student's records
    const [loadingStudent, setLoadingStudent] = useState(false);
    const [searchKey, setSearchKey] = useState(0); // remounts the search to clear it after enrolling
    const [subjectCode, setSubjectCode] = useState('');

    const [studentAlreadyEnrrolled, setStudentAlreadyEnrrolled] = useState(false);
    const [gettingCLasses, setGettingCLasses] = useState(false);
    const [addingSubject, setAddingSubject] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [loading, setLoading] = useState(true);

    const [errors, setErrors] = useState([]);
    const [classes, setClasses] = useState([]);
    const [defaultClasses, setDefaultClasses] = useState([]);
    const [studentInfo, setStudentInfo] = useState([]);
    const [searchedClasses, setSearchedClasses] = useState([]);

    const topRef = useRef(null);

    const totalUnits = classes.reduce((acc, classInfo) => acc + (classInfo?.credit_units || 0), 0);

    const { toast } = useToast();

    // Prerequisites, subjects already passed and the same subject twice, for the chosen student.
    const check = useEnrollmentCheck({
        studentIdNo: studentInfo.user_id_no,
        yearSectionId,
        classIds: classes.map((cls) => cls.id),
        enabled: Boolean(studentInfo.id) && !studentAlreadyEnrrolled,
    });
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [askFull, setAskFull] = useState(null); // the full class that was clicked in the search

    const [scheduleType, setScheduleType] = useState('tabular');

    const getCLasses = async () => {
        await axios.post('/api/enrollment/get-classes', {
            yearSectionId: yearSectionId,
        })
            .then(response => {

                const getCLass = response.data.classes;

                const transformedClasses = getCLass.map(cls => ({
                    id: cls.id,
                    class_code: cls.class_code,
                    subject_code: cls.subject.subject_code,
                    day: cls.day,
                    start_time: cls.start_time,
                    end_time: cls.end_time,
                    descriptive_title: cls.subject?.descriptive_title || '',
                    credit_units: cls.subject?.credit_units || '',
                    students_count: cls.students_count,
                    // first_name: cls.instructor?.instructor_info?.first_name || '',
                    // last_name: cls.instructor?.instructor_info?.last_name || '',
                    // room_name: cls.room?.room_name || '',
                    secondary_schedule: cls.secondary_schedule
                        ? {
                            id: cls.secondary_schedule.id,
                            day: cls.secondary_schedule.day,
                            start_time: cls.secondary_schedule.start_time,
                            end_time: cls.secondary_schedule.end_time,
                            // room_name: cls.secondary_schedule.room?.room_name || ''
                        }
                        : null
                }));
                setClasses(transformedClasses)
                setDefaultClasses(transformedClasses)
            })
            .finally(() => {
                setLoading(false)
            })
    }

    useEffect(() => {
        getCLasses();
    }, [])

    // The student picked in the search: whether they're already enrolled this term, and the
    // suggested type (Old, Returnee, ...) from their records, which staff can still change.
    const studentRequest = useRef(0);
    const handleStudentSelect = async (student) => {
        const request = ++studentRequest.current;

        // What was added for the student before to take again is not for the next one.
        if (studentInfo.id !== student?.id) setClasses(prev => prev.filter(cls => !cls.isPendingAdd));
        setStudentAlreadyEnrrolled(false);
        setSuggestedType(null);

        if (!student) {
            setStudentInfo([]);
            setstudentType('');
            setLoadingStudent(false);
            return;
        }

        setErrors(prevErrors => ({ ...prevErrors, studentID: false }));
        setLoadingStudent(true);
        try {
            const { data } = await axios.post(route('enrollment.student-status'), { student_id: student.id, year_section_id: yearSectionId });
            if (request !== studentRequest.current) return;

            setStudentInfo(data.student);
            setStudentAlreadyEnrrolled(data.enrolled);
            setSuggestedType(data.suggested_type);
            setstudentType(data.suggested_type?.type_id ?? '');
            if (data.suggested_type?.type_id) setErrors(prevErrors => ({ ...prevErrors, studentType: false }));
            if (data.enrolled) alreadyEnrolledAlert();
        } catch (error) {
            if (request !== studentRequest.current) return;
            setStudentInfo([]);
            toast({ description: error.response?.data?.message || "Couldn't load the student's records.", variant: "destructive" });
        } finally {
            if (request === studentRequest.current) setLoadingStudent(false);
        }
    }

    const searchSubjectClasses = async (value) => {
        setGettingCLasses(true)

        axios.post(route('subject.classes', { schoolYearId: schoolYear.id, subjectCode: value }))
            .then(response => {
                setSearchedClasses(response.data);
            })
            .catch(error => {
                if (error.response?.data?.message === 'no classes found') {
                    setSearchedClasses([]);
                }
            })
            .finally(() => {
                setTimeout(() => {
                    setGettingCLasses(false);
                }, 500);
            });
    }

    // The list counts its students under another name than the search.
    const addClass = (classInfo) => setClasses(prev => [...prev, { ...classInfo, students_count: classInfo.student_count }]);

    const removeSubject = (id) => {
        const newClasses = classes.filter(classInfo => classInfo.id != id);
        setClasses(newClasses);
    }

    const alreadyEnrolledAlert = () => {
        toast({
            description: "Student already enrolled!",
            variant: "destructive",
        });
    }

    const detectOwnConflict = (schedule) => {
        if (schedule.day == "TBA" || schedule.start_time == "TBA") return false

        let conflict = false

        classes.forEach((cls) => {
            if (detectTwoScheduleConflict(schedule, cls) && cls.id != schedule.id) {
                conflict = true
                return
            }

            if (cls.secondary_schedule && cls.secondary_schedule.id != schedule.id) {
                const hasConflict = detectTwoScheduleConflict(schedule, cls.secondary_schedule);
                if (hasConflict) {
                    conflict = true
                    return
                }
            }
        });

        return conflict
    }

    const { user } = usePage().props.auth;
    const userRole = user.user_role;
    const corRedirect = departmentId == 1 && (userRole != 'program_head' && userRole != 'registrar');

    const enrollStudent = async () => {
        setSubmitting(true);
        if (studentAlreadyEnrrolled) {
            setSubmitting(false);
            alreadyEnrolledAlert();
            topRef.current?.scrollIntoView({ behavior: "smooth" });
            return
        }

        const errors = {};

        if (!studentType) errors.studentType = true;
        if (!studentInfo.id) errors.studentID = true;

        if (Object.keys(errors).length > 0) {
            setErrors(errors);
            topRef.current?.scrollIntoView({ behavior: "smooth" });
            toast({
                description: "Student info incomplete!",
                variant: "destructive",
            })
            setSubmitting(false);
            return;
        }

        const classID = classes.map(cls => cls.id);

        await axios.post(`/enrollment/enroll-student/${studentInfo.id}/${yearSectionId}/${studentType}/${schoolYear.start_date}`, {
            classID: classID,
            shownFull: shownFull(check),
        })
            .then(response => {
                if (response.data.success) {
                    const data = response.data;
                    if (data.success) {
                        toast({
                            description: "Student enrolled successfully",
                            variant: "success",
                        });

                        // Reset UI
                        setClasses(defaultClasses);
                        setstudentType('');
                        setStudentInfo([]);
                        setSuggestedType(null);
                        setSearchKey((key) => key + 1);

                        // Redirect to COR
                        if (!corRedirect) window.location.href = data.redirect;

                    } else {
                        toast({
                            description: data.message || "Enrollment failed.",
                            variant: "destructive",
                        });
                    }
                } else if (!response.data.success) {
                    toast({
                        description: response.data.message,
                        variant: "destructive",
                    });
                }
            })
            .catch(error => {
                // A class filled up in the meantime: show it as a warning before the next try.
                if (error.response?.status === 409) check.refresh();
                toast({
                    description: error.response?.data?.message || "An unexpected error occurred.",
                    variant: "destructive",
                });
            })
            .finally(() => {
                setSubmitting(false);
            });
    }

    // A full class was already asked about when it was added from the search.
    const warnings = check.warned.filter((item) => {
        const answered = classes.find((cls) => cls.id === item.class_id)?.addedFull;

        return item.issues.some(({ severity, type }) => severity === 'warn' && !(answered && type === 'full'));
    });

    // The usual checks (type, ID, already enrolled) run first in enrollStudent; then a repeated
    // subject stops here, and warnings (prerequisites, already passed) ask before enrolling.
    const requestEnroll = () => {
        if (!studentType || !studentInfo.id || studentAlreadyEnrrolled || !check.active) return enrollStudent();
        if (!check.error && !check.ready) {
            toast({ description: "Still checking the subjects. Try again in a moment." });
            return;
        }
        if (check.blocked.length > 0) {
            toast({ description: firstBlock(check), variant: "destructive" });
            return;
        }
        if (warnings.length > 0) {
            setConfirmOpen(true);
            return;
        }
        enrollStudent();
    }

    if (loading) return <StudentEnrollmentSkeleton />

    return (
        <div className='space-y-4' >
            <Head title='Enroll' />
            <div className='flex gap-2'>
                <HistoryButtons button='back'/>
                <PageTitle ref={topRef} align="center" className='w-full'>{courseName} - {yearlevel}{section}</PageTitle>
            </div>
            <Card>
                <CardHeader>
                    <CardTitle className='text-3xl'>Student info <span className='text-sm italic font-normal'>(Add student details if freshman or transferee to create ID)</span></CardTitle>
                </CardHeader>
                <CardContent className='space-y-4'>
                    <div className='space-y-1.5'>
                        <Label>Student</Label>
                        <div className='flex flex-wrap items-center gap-3'>
                            <StudentSearch
                                key={searchKey}
                                onSelect={handleStudentSelect}
                                className={`max-w-md ${errors.studentID ? 'border-red-500' : ''}`}
                            />
                            {loadingStudent && (
                                <span className="flex items-center gap-1.5 text-sm text-muted-foreground">
                                    <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />Checking records…
                                </span>
                            )}
                        </div>
                        {studentInfo.id && (
                            <p className="text-sm">
                                <span className="font-medium">{formatFullName(studentInfo)}</span>
                                <span className="text-muted-foreground"> · ID {studentInfo.user_id_no}</span>
                                {studentAlreadyEnrrolled && <span className="ml-2 font-medium text-orange-500">is enrolled already!</span>}
                            </p>
                        )}
                        {studentInfo.id && !studentAlreadyEnrrolled && (
                            <StudentCurriculumLine check={check} studentIdNo={studentInfo.user_id_no} />
                        )}
                    </div>
                    <div className='space-y-1.5'>
                        <Label>Student type</Label>
                        <Select
                            value={studentType}
                            onValueChange={(value) => {
                                setstudentType(value)
                                if (value !== "") {
                                    setErrors(prevErrors => ({
                                        ...prevErrors,
                                        studentType: false
                                    }));
                                }
                            }}
                        >
                            <SelectTrigger className={`p-2 rounded-md text-sm w-40 ${errors.studentType ? 'border-red-500' : ''}`}>
                                <SelectValue placeholder="Select..." />
                            </SelectTrigger>
                            <SelectContent>
                                {[
                                    { value: 1, name: 'Freshman' },
                                    { value: 2, name: 'Transferee' },
                                    { value: 3, name: 'Old' },
                                    { value: 4, name: 'Returnee' },
                                ].map((type) => (
                                    <SelectItem key={type.value} value={type.value}>
                                        {type.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {suggestedType && (
                            <p className="text-xs text-muted-foreground">
                                {suggestedType.name && <span className="font-medium text-foreground">Suggested: {suggestedType.name}. </span>}
                                {suggestedType.reason}
                            </p>
                        )}
                    </div>
                </CardContent>
            </Card>
            {studentInfo.id && !studentAlreadyEnrrolled && !loadingStudent && (
                <StudentNeeds
                    studentIdNo={studentInfo.user_id_no}
                    schoolYearId={schoolYear.id}
                    yearSectionId={yearSectionId}
                    subjects={classes}
                    onAdd={(classInfo) => addClass({ ...classInfo, isPendingAdd: true })}
                    onUndo={(classInfo) => removeSubject(classInfo.id)}
                />
            )}
            <Card>
                <CardHeader>
                    <CardTitle className='text-3xl flex justify-between'>
                        <p>Student classes <span className="text-sm italic font-normal">(Classes officially enrolled for the current term)</span></p>
                        <div className='flex gap-2'>
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <ListRestart
                                        size={38}
                                        onClick={() => setClasses(defaultClasses)}
                                        className="cursor-pointer hover:text-blue-500 transition-transform duration-150 active:scale-75"
                                    />
                                </TooltipTrigger>
                                <TooltipContent>Refresh all subjects</TooltipContent>
                            </Tooltip>
                            <Tabs className="w-max mb-2" value={scheduleType} onValueChange={(value) => setScheduleType(value)} defaultValue="account" >
                                <TabsList className="grid max-w-max grid-cols-2">
                                    <TabsTrigger className="w-28" value="tabular">Tabular</TabsTrigger>
                                    <TabsTrigger className="w-28" value="timetable">Timetable</TabsTrigger>
                                </TabsList>
                            </Tabs>
                        </div>
                    </CardTitle>

                </CardHeader>
                <CardContent>
                    <Card>
                        <CardContent className='p-0'>
                            {scheduleType == "tabular" ? (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            {/* <TableHead>Class Code</TableHead> */}
                                            <TableHead className="w-28">Subject Code</TableHead>
                                            <TableHead>Descriptive Title</TableHead>
                                            <TableHead className="text-center">Students</TableHead>
                                            <TableHead className="w-36">Day</TableHead>
                                            <TableHead className="w-40">Time</TableHead>
                                            {/* <TableHead className="w-14">Room</TableHead> */}
                                            {/* <TableHead className="w-32">Instructor</TableHead> */}
                                            <TableHead className="w-12 text-center">Units</TableHead>
                                            <TableHead className="w-12"></TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {classes.map((classInfo) => {
                                            const issues = check.issuesOf(classInfo.id);
                                            return (
                                                <React.Fragment key={classInfo.id}>
                                                    <TableRow className={issues.length > 0 ? 'border-b-0' : ''}>
                                                        <TableCell>{classInfo.subject_code}</TableCell>
                                                        <TableCell className="truncate max-w-48 overflow-hidden whitespace-nowrap">{classInfo.descriptive_title}</TableCell>
                                                        <TableCell className='text-center'>{classInfo.students_count}</TableCell>
                                                        <TableCell>{classInfo.day == 'TBA' ? '-' : classInfo.day}</TableCell>
                                                        <TableCell>
                                                            <div className='flex flex-col'>
                                                                <span>
                                                                    {classInfo.start_time !== "TBA"
                                                                        ? convertToAMPM(classInfo.start_time) + ' - ' + convertToAMPM(classInfo.end_time)
                                                                        : "-"}
                                                                </span>
                                                                <span>
                                                                    {classInfo.secondary_schedule ? (classInfo.secondary_schedule.start_time !== "TBA"
                                                                        ? convertToAMPM(classInfo.secondary_schedule.start_time) + ' - ' + convertToAMPM(classInfo.secondary_schedule.end_time)
                                                                        : '-')
                                                                        : null}
                                                                </span>
                                                            </div>
                                                        </TableCell>
                                                        {/* <TableCell>
                                                    {classInfo.room ? classInfo.room_name : "-"}
                                                </TableCell> */}
                                                        {/* <TableCell className="truncate max-w-32 overflow-hidden whitespace-nowrap">
                                                    {classInfo.first_name ? formatFullName(classInfo) : "-"}
                                                </TableCell> */}
                                                        <TableCell className='text-center'>
                                                            {classInfo.credit_units}
                                                        </TableCell>
                                                        <TableCell>
                                                            <button
                                                                onClick={() => removeSubject(classInfo.id)}
                                                                className="disabled:cursor-not-allowed p-0 h-max text-red-500">
                                                                <CircleMinus
                                                                    size={15}
                                                                />
                                                            </button>
                                                        </TableCell>
                                                    </TableRow>
                                                    {issues.length > 0 && (
                                                        <TableRow className="hover:bg-transparent">
                                                            <TableCell colSpan={7} className="whitespace-normal pb-2 pt-0">
                                                                <ClassIssues issues={issues} />
                                                            </TableCell>
                                                        </TableRow>
                                                    )}
                                                </React.Fragment>
                                            );
                                        })}
                                        <TableRow>
                                            <TableCell colSpan={4} className='text-end'>total units:</TableCell>
                                            <TableCell colSpan={1} className='text-center'>{totalUnits}</TableCell>
                                        </TableRow>
                                    </TableBody>
                                </Table>
                            ) : (
                                <TimeTable data={classes} />
                            )}
                        </CardContent>
                    </Card>
                    <ChecksSummary check={check} className="mt-3" />
                    <Button
                        disabled={classes.length < 1 || submitting}
                        className="disabled:cursor-not-allowed mt-2"
                        onClick={requestEnroll}
                    >
                        Enroll Student
                    </Button>
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle className='text-3xl'>Search classes <span className='text-sm italic font-thin'>(A red background indicates a conflict of day and time with the added classes.)</span></CardTitle>
                </CardHeader>
                <CardContent className='space-y-4'>
                    <div className="flex flex-col mt-2">
                        <div className="flex items-start gap-2 rounded-md border border-muted bg-muted/40 text-sm text-muted-foreground mb-2 px-2">
                            <span className="font-medium">Note:</span>
                            <p>Only subjects available for this school year are shown.</p>
                        </div>
                        <SearchSubject
                            searchSubjectClasses={searchSubjectClasses}
                            schoolYearId={schoolYear.id}
                        />
                    </div>
                    <Card className='shadow-lg'>
                        <CardContent className='p-0'>
                            <Table className=''>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Course & Section</TableHead>
                                        <TableHead>Subject code</TableHead>
                                        <TableHead>Descriptive title</TableHead>
                                        <TableHead>Students</TableHead>
                                        <TableHead>Day</TableHead>
                                        <TableHead>Time</TableHead>
                                        <TableHead>Units</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {gettingCLasses ? (
                                        <TableRow>
                                            <TableCell
                                                colSpan={8}
                                                className="text-center border-y py-6 animate-pulse text-muted-foreground"
                                            >
                                                <div className="flex items-center justify-center gap-2">
                                                    <Loader2 className="w-4 h-4 animate-spin" />
                                                    <span className="font-medium">Searching for classes...</span>
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ) : (
                                        <>
                                            {searchedClasses.length > 0 ? (
                                                searchedClasses.map(classInfo => {
                                                    let conflict = false;

                                                    if (detectOwnConflict(classInfo)) {
                                                        conflict = true;
                                                    } else if (classInfo.secondary_schedule) {
                                                        conflict = detectOwnConflict(classInfo.secondary_schedule)
                                                    }

                                                    const exist = classes.find(classItem => classItem.subject_code === classInfo.subject_code);

                                                    return (
                                                        <TableRow key={classInfo.id} className={`${conflict && !exist ? 'bg-red-500 hover:bg-red-500' : ''}`}> {/* always good to add a unique key */}
                                                            <TableCell className='w-36'>{classInfo.class_code}</TableCell>
                                                            <TableCell className='w-28'>{classInfo.subject_code}</TableCell>
                                                            <TableCell className='truncate max-w-48 overflow-hidden whitespace-nowrap'>
                                                                {classInfo.descriptive_title}
                                                            </TableCell>
                                                            <TableCell><ClassPlaces item={classInfo} onRed={conflict && !exist} /></TableCell>
                                                            <TableCell className="w-36">
                                                                <div className='flex flex-col'>
                                                                    <span>{classInfo.day === 'TBA' ? '-' : classInfo.day}</span>
                                                                    <span>{classInfo.secondary_schedule ? (classInfo.secondary_schedule.day === 'TBA' ? '-' : classInfo.secondary_schedule.day) : null}</span>
                                                                </div>
                                                            </TableCell>
                                                            <TableCell className="w-40">
                                                                <div className='flex flex-col'>
                                                                    <span>
                                                                        {classInfo.start_time !== "TBA"
                                                                            ? convertToAMPM(classInfo.start_time) + ' - ' + convertToAMPM(classInfo.end_time)
                                                                            : "-"}
                                                                    </span>
                                                                    <span>
                                                                        {classInfo.secondary_schedule ? (classInfo.secondary_schedule.start_time !== "TBA"
                                                                            ? convertToAMPM(classInfo.secondary_schedule.start_time) + ' - ' + convertToAMPM(classInfo.secondary_schedule.end_time)
                                                                            : '-')
                                                                            : null}
                                                                    </span>
                                                                </div>
                                                            </TableCell>
                                                            <TableCell className='w-8 text-center'>{classInfo.credit_units}</TableCell>
                                                            <TableCell className="w-8">
                                                                <div className='flex justify-center'>
                                                                    {conflict ? (
                                                                        <Tooltip>
                                                                            <TooltipTrigger asChild>
                                                                                <Button
                                                                                    disabled={exist || addingSubject}
                                                                                    variant="icon"
                                                                                    className={`p-0 h-min ${exist || conflict ? 'text-gray-500 cursor-not-allowed' : 'text-green-500 cursor-pointer'}`}
                                                                                    onClick={() => {
                                                                                        if (conflict) return
                                                                                        addClass(classInfo);
                                                                                    }}
                                                                                >
                                                                                    <CirclePlus
                                                                                        size={15}
                                                                                    />
                                                                                </Button>
                                                                            </TooltipTrigger>
                                                                            <TooltipContent className='flex items-center gap-2 text-orange-500'> <TriangleAlert /> Conflict</TooltipContent>
                                                                        </Tooltip>
                                                                    ) : (

                                                                        <Button
                                                                            disabled={conflict || exist || addingSubject}
                                                                            variant="icon"
                                                                            className={`p-0 h-min ${exist || conflict ? 'text-gray-500 cursor-not-allowed' : 'text-green-500 cursor-pointer'}`}
                                                                            onClick={() => (isFull(classInfo) ? setAskFull(classInfo) : addClass(classInfo))}
                                                                            aria-label={`Add ${classInfo.class_code}`}
                                                                        >
                                                                            <CirclePlus
                                                                                size={15}
                                                                            />
                                                                        </Button>
                                                                    )}
                                                                </div>
                                                            </TableCell>
                                                        </TableRow>
                                                    )
                                                })
                                            ) : (
                                                <TableRow>
                                                    <TableCell colSpan={7} className="text-center border-y">
                                                        No classes.
                                                    </TableCell>
                                                </TableRow>
                                            )}
                                        </>
                                    )}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>
                </CardContent>
            </Card>
            <FullClassDialog item={askFull} found={searchedClasses} subjects={classes} onClose={() => setAskFull(null)} onAdd={addClass} />
            <ConfirmIssuesDialog
                open={confirmOpen}
                onOpenChange={setConfirmOpen}
                items={warnings}
                title="Enroll with these warnings?"
                description="You can still enroll the student, for example for an approved petition or a subject credited under another code."
                confirmLabel="Enroll anyway"
                onConfirm={() => { setConfirmOpen(false); enrollStudent(); }}
            />
        </div>
    )
}

EnrollStudent.layout = (page) => <AuthenticatedLayout title="Enroll">{page}</AuthenticatedLayout>;
