import { PageTitle } from '@/Components/ui/PageTitle';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { convertToAMPM, formatFullNameFML } from '@/Lib/Utils';
import { Head, usePage } from '@inertiajs/react';
import axios from 'axios';
import React, { useEffect, useState } from 'react';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/Components/ui/table";
import { AlertCircle, CirclePlus, Loader2, RefreshCw, Trash2, TriangleAlert, Undo2, Save, X } from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { isFull, shownFull } from '@/Lib/classPlaces';
import { detectTwoScheduleConflict } from '@/Lib/ConflictUtilities';
import { sameSubject } from '@/Lib/sameSubject';
import { ownFirst } from '@/Lib/studentNeeds';
import { Tabs, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import TimeTable from '../ScheduleFormats/TimeTable';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/Components/ui/tooltip';
import SearchSubject from './SearchSubject';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { FeedbackModal } from '@/Components/FeedbackModalProvider';
import StudentSubjectsViewSkeleton from './Skeleton/StudentSubjectsViewSkeleton';
import HistoryButtons from '@/Components/ui/HistoryButtons';
import { useToast } from '@/hooks/use-toast';
import { ChecksSummary, ClassIssues, StudentCurriculumLine, firstBlock, useEnrollmentCheck } from './EnrollmentChecks';
import { ClassPlaces, FullClassDialog } from './ClassPlaces';
import { StudentNeeds } from './StudentNeeds';
import { SaveSubjectsDialog, SubjectHistoryButton } from './SubjectChanges';

// One empty list for while there are no subjects yet: a new one on every draw would make the page draw itself again and again.
const NO_SUBJECTS = [];

export default function StudentSubjects() {
    const { courseName, yearlevel, section, student, schoolYear, viewOnly } = usePage().props;

    const [stagedAdds, setStagedAdds] = useState([]);
    const [stagedRemoves, setStagedRemoves] = useState([]);
    const [currentSubjects, setCurrentSubjects] = useState([]); // Initialize empty

    // UI States
    const [editing, setEditing] = useState(false);
    const [saving, setSaving] = useState(false);
    const [gettingClasses, setGettingClasses] = useState(false);
    const [searchedClasses, setSearchedClasses] = useState([]);
    const [scheduleType, setScheduleType] = useState('tabular');

    const hasPendingChanges = stagedAdds.length > 0 || stagedRemoves.length > 0;

    const fetchStudentSubjects = async () => {
        const response = await axios.post('/api/enrollment/get-student-subjects', {
            schoolYearId: schoolYear.id,
            studentId: student.user_id_no
        });
        return response.data;
    };

    const { data: originalSubjects = NO_SUBJECTS, isLoading: loading, isLoadingError: failed, refetch } = useQuery({
        queryKey: ['student-subjects', schoolYear.id, student.user_id_no],
        queryFn: fetchStudentSubjects
    });

    useEffect(() => {
        if (originalSubjects) {
            setCurrentSubjects(originalSubjects);
        }
    }, [originalSubjects]);

    // Prerequisites, subjects already passed and the same subject twice, for the classes being added.
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const check = useEnrollmentCheck({
        studentIdNo: student.user_id_no,
        schoolYearId: schoolYear.id,
        classIds: currentSubjects.filter((c) => !c.isPendingRemoval).map((c) => c.id),
        newClassIds: stagedAdds.map((c) => c.id),
        enabled: !viewOnly && !loading && !failed,
    });
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [askFull, setAskFull] = useState(null); // the full class that was clicked in the search

    // Staging Helpers
    const handleStageAdd = (classInfo) => {
        // If undoing a previous removal
        if (stagedRemoves.find(c => c.id === classInfo.id)) {
            setStagedRemoves(prev => prev.filter(c => c.id !== classInfo.id));
            setCurrentSubjects(prev => prev.map(c =>
                c.id === classInfo.id ? { ...c, isPendingRemoval: false } : c
            ));
            return;
        }

        const newClass = { ...classInfo, isPendingAdd: true };
        setStagedAdds(prev => [...prev, newClass]);
        setCurrentSubjects(prev => [...prev, newClass]);
    };

    const handleStageRemove = (classInfo) => {
        // If undoing a previous add
        if (classInfo.isPendingAdd) {
            setStagedAdds(prev => prev.filter(c => c.id !== classInfo.id));
            setCurrentSubjects(prev => prev.filter(c => c.id !== classInfo.id));
            return;
        }

        setStagedRemoves(prev => [...prev, classInfo]);
        setCurrentSubjects(prev => prev.map(c =>
            c.id === classInfo.id ? { ...c, isPendingRemoval: true } : c
        ));
    };

    const handleCancelEdit = () => {
        setEditing(false);
        setStagedAdds([]);
        setStagedRemoves([]);
        setCurrentSubjects(originalSubjects); // Restores perfectly now
        setSearchedClasses([]);
    };

    const handleSaveStagedChanges = async () => {
        setEditing(true);

        const payload = {
            studentId: student.user_id_no,
            schoolYearId: schoolYear.id,
            addedSubjects: stagedAdds.map(subj => ({ classId: subj.id })),
            removedSubjects: stagedRemoves.map(subj => ({ studentSubjectId: subj.student_subject_id })),
            shownFull: shownFull(check),
        };

        try {
            FeedbackModal.Show('Saving student subjects...');

            await axios.post(route('enrollment.save.staged-subjects'), payload)

            await refetch();
            // Its classes have other places left now.
            queryClient.invalidateQueries({ queryKey: ['student-retakes', schoolYear.id] });

            setEditing(false);
            setStagedAdds([]);
            setStagedRemoves([]);
            setSearchedClasses([]);

            FeedbackModal.Success('Student subjects updated successfully!');
        } catch (error) {
            console.error(error);
            // A class filled up in the meantime: show it as a warning before the next save.
            if (error.response?.status === 409) check.refresh();
            FeedbackModal.Error(error?.response?.data?.message || 'Failed to save student subjects. Please try again.')
        }
    };

    // A repeated subject stops the save. Everything else is listed first, with its warnings.
    const requestSave = () => {
        if (stagedAdds.length > 0 && check.active) {
            if (!check.error && !check.ready) {
                toast({ description: "Still checking the added subjects. Try again in a moment." });
                return;
            }
            if (check.blocked.length > 0) {
                toast({ description: firstBlock(check), variant: "destructive" });
                return;
            }
        }
        setConfirmOpen(true);
    };

    // Conflict Detection (Evaluates strictly against visible staged subjects)
    const detectOwnConflict = (schedule) => {
        if (schedule.day === "TBA" || schedule.start_time === "TBA") return false;
        let conflict = false;

        // Ignore subjects that are staged for removal
        const activeSubjects = currentSubjects.filter(cls => !cls.isPendingRemoval);

        activeSubjects.forEach((cls) => {
            if (detectTwoScheduleConflict(schedule, cls) && cls.id !== schedule.id) {
                conflict = true;
                return;
            }

            if (cls.secondary_schedule && cls.secondary_schedule.id !== schedule.id) {
                if (detectTwoScheduleConflict(schedule, cls.secondary_schedule)) {
                    conflict = true;
                    return;
                }
            }
        });

        return conflict;
    };

    const searchSubjectClasses = async (value) => {
        setGettingClasses(true);
        axios.post(route('subject.classes', { schoolYearId: schoolYear.id, subjectCode: value }))
            .then(response => setSearchedClasses(response.data.sort(ownFirst(courseName))))
            .catch(error => {
                console.error(error);
                setSearchedClasses([]);
            })
            .finally(() => setGettingClasses(false));
    };

    if (loading) return <StudentSubjectsViewSkeleton />;

    const header = (
        <>
            <Head title="Subjects" />
            <div className='flex gap-2 w-full'>
                <HistoryButtons button='back' />
                <PageTitle align="center" className='w-full'>{formatFullNameFML(student)} | {courseName} - {yearlevel}{section}</PageTitle>
            </div>
        </>
    );

    // Never as an empty list: that would look like a student without subjects.
    if (failed) {
        return (
            <div className='space-y-4'>
                {header}
                <div role="alert" className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-destructive/30 bg-destructive/5 p-4">
                    <p className="flex items-start gap-2 text-sm">
                        <AlertCircle className="mt-0.5 size-4 shrink-0 text-destructive" aria-hidden="true" />
                        We couldn't load this student's subjects. Check your connection, then try again.
                    </p>
                    <Button type="button" variant="outline" size="sm" onClick={() => refetch()}><RefreshCw aria-hidden="true" />Try again</Button>
                </div>
            </div>
        );
    }

    // Net Change calculations for badging
    const totalUnitsAdded = stagedAdds.reduce((acc, curr) => acc + (curr.credit_units || 0), 0);
    const totalUnitsRemoved = stagedRemoves.reduce((acc, curr) => acc + (curr.credit_units || 0), 0);

    // Calculate how many subjects will actually remain after saving
    const activeSubjectsCount = currentSubjects.filter(c => !c.isPendingRemoval).length;

    return (
        <div className='space-y-4'>
            {header}
            <StudentCurriculumLine check={check} studentIdNo={student.user_id_no} className="justify-center" />

            <div className="flex justify-between items-center">
                <Tabs className="w-max" value={scheduleType} onValueChange={setScheduleType} defaultValue="tabular">
                    <TabsList className="grid max-w-max grid-cols-2">
                        <TabsTrigger className="w-28" value="tabular">Tabular</TabsTrigger>
                        <TabsTrigger className="w-28" value="timetable">Timetable</TabsTrigger>
                    </TabsList>
                </Tabs>

                <div className="flex gap-2">
                    <SubjectHistoryButton studentIdNo={student.user_id_no} studentName={formatFullNameFML(student)} schoolYearId={schoolYear.id} />
                    {!editing && !viewOnly && (
                        <Button onClick={() => setEditing(true)} variant="outline">
                            Edit Subjects
                        </Button>
                    )}
                </div>
            </div>

            {!viewOnly && (
                <StudentNeeds
                    studentIdNo={student.user_id_no}
                    schoolYearId={schoolYear.id}
                    program={courseName}
                    subjects={currentSubjects}
                    onAdd={(classInfo) => { setEditing(true); handleStageAdd(classInfo); }}
                    onUndo={handleStageRemove}
                />
            )}

            <Card>
                <CardHeader className="flex flex-row gap-2 mb-2">
                    <CardTitle className="text-2xl font-bold w-full content-center flex justify-between items-center">
                        Current Subjects
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    {scheduleType === 'tabular' ? (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    {/* <TableHead className="w-32">Subject Code</TableHead> */}
                                    <TableHead>Descriptive Title</TableHead>
                                    <TableHead className="w-40">Day</TableHead>
                                    <TableHead className="w-40">Time</TableHead>
                                    <TableHead className="w-3">Units</TableHead>
                                    {editing && <TableHead className="w-48 text-center">Status / Action</TableHead>}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {currentSubjects.length === 0 ? (
                                    <TableRow>
                                        <TableCell colSpan={6} className="text-center text-muted-foreground py-6">
                                            No subjects enrolled.
                                        </TableCell>
                                    </TableRow>
                                ) : currentSubjects.map((classInfo) => {
                                    const mainHasConflict = detectOwnConflict(classInfo);
                                    let secondHasConflict = false;
                                    if (classInfo.secondary_schedule) {
                                        secondHasConflict = detectOwnConflict(classInfo.secondary_schedule);
                                    }

                                    const issues = classInfo.isPendingAdd ? check.issuesOf(classInfo.id) : [];

                                    return (
                                        <React.Fragment key={classInfo.id}>
                                        <TableRow
                                            className={`${classInfo.isPendingRemoval ? 'opacity-50 bg-muted/50' : ''} ${issues.length > 0 ? 'border-b-0' : ''}`}
                                        >
                                            {/* <TableCell>{classInfo.subject_code}</TableCell> */}
                                            <TableCell className="truncate max-w-48 overflow-hidden whitespace-nowrap">
                                                {classInfo.descriptive_title}
                                            </TableCell>
                                            <TableCell>
                                                <div className='flex flex-col'>
                                                    <span className={`${mainHasConflict && !classInfo.isPendingRemoval ? 'bg-destructive text-white px-1 rounded' : ''}`}>
                                                        {classInfo.day === 'TBA' ? '-' : classInfo.day}
                                                    </span>
                                                    {classInfo.secondary_schedule && (
                                                        <span className={`${secondHasConflict && !classInfo.isPendingRemoval ? 'bg-destructive text-white px-1 rounded' : ''}`}>
                                                            {classInfo.secondary_schedule.day === 'TBA' ? '-' : classInfo.secondary_schedule.day}
                                                        </span>
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <div className='flex flex-col'>
                                                    <span className={`${mainHasConflict && !classInfo.isPendingRemoval ? 'bg-destructive text-white px-1 rounded' : ''}`}>
                                                        {classInfo.start_time !== "TBA" ? `${convertToAMPM(classInfo.start_time)} - ${convertToAMPM(classInfo.end_time)}` : "-"}
                                                    </span>
                                                    {classInfo.secondary_schedule && (
                                                        <span className={`${secondHasConflict && !classInfo.isPendingRemoval ? 'bg-destructive text-white px-1 rounded' : ''}`}>
                                                            {classInfo.secondary_schedule.start_time !== "TBA" ? `${convertToAMPM(classInfo.secondary_schedule.start_time)} - ${convertToAMPM(classInfo.secondary_schedule.end_time)}` : '-'}
                                                        </span>
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell className='text-center'>{classInfo.credit_units}</TableCell>
                                            {editing && (
                                                <TableCell className="text-center space-x-2 flex items-center justify-end">
                                                    {classInfo.isPendingAdd && <Badge className="bg-green-600 hover:bg-green-700">Pending Add</Badge>}
                                                    {classInfo.isPendingRemoval && <Badge variant="destructive">Pending Removal</Badge>}

                                                    {!classInfo.isPendingRemoval && (
                                                        <Tooltip>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="icon" onClick={() => handleStageRemove(classInfo)} className="h-8 w-8 text-destructive">
                                                                    <Trash2 size={16} />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent>Remove Subject</TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                    {classInfo.isPendingRemoval && (
                                                        <Tooltip>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="icon" onClick={() => handleStageAdd(classInfo)} className="h-8 w-8">
                                                                    <Undo2 size={16} />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent>Undo Removal</TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                </TableCell>
                                            )}
                                        </TableRow>
                                        {issues.length > 0 && (
                                            <TableRow className="hover:bg-transparent">
                                                <TableCell colSpan={editing ? 5 : 4} className="whitespace-normal pb-2 pt-0">
                                                    <ClassIssues issues={issues} />
                                                </TableCell>
                                            </TableRow>
                                        )}
                                        </React.Fragment>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    ) : (
                        <TimeTable data={currentSubjects.filter(c => !c.isPendingRemoval)} />
                    )}
                </CardContent>
            </Card>

            {editing && (
                <>
                    <Card>
                        <CardHeader>
                            <CardTitle className='text-3xl'>Search Classes</CardTitle>
                            <span className='text-sm italic font-thin text-muted-foreground'>
                                (A red background indicates a conflict of day and time with the active classes.)
                            </span>
                        </CardHeader>
                        <CardContent className='space-y-4'>
                            <div className="flex flex-col mt-2">
                                <SearchSubject searchSubjectClasses={searchSubjectClasses} schoolYearId={schoolYear.id} />
                            </div>
                            <Card className='shadow-lg'>
                                <CardContent className='p-0'>
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>Course & Section</TableHead>
                                                {/* <TableHead>Subject Code</TableHead> */}
                                                <TableHead>Descriptive Title</TableHead>
                                                <TableHead>Students</TableHead>
                                                <TableHead>Day</TableHead>
                                                <TableHead>Time</TableHead>
                                                <TableHead>Units</TableHead>
                                                <TableHead></TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {gettingClasses ? (
                                                <TableRow>
                                                    <TableCell colSpan={8} className="text-center border-y py-6 animate-pulse text-muted-foreground">
                                                        <div className="flex items-center justify-center gap-2">
                                                            <Loader2 className="w-4 h-4 animate-spin" />
                                                            <span className="font-medium">Searching for classes...</span>
                                                        </div>
                                                    </TableCell>
                                                </TableRow>
                                            ) : searchedClasses.length > 0 ? (
                                                searchedClasses.map(classInfo => {
                                                    const mainConflict = detectOwnConflict(classInfo);
                                                    const secondConflict = classInfo.secondary_schedule ? detectOwnConflict(classInfo.secondary_schedule) : false;
                                                    const conflict = mainConflict || secondConflict;

                                                    // Ensure we ignore subjects marked as "Pending Removal" when looking up duplicates
                                                    const isCurrentlyEnrolled = currentSubjects.find(c => sameSubject(c, classInfo) && !c.isPendingRemoval);

                                                    return (
                                                        <TableRow key={classInfo.id} className={`${conflict && !isCurrentlyEnrolled ? 'bg-destructive hover:bg-destructive/90 text-destructive-foreground' : ''}`}>
                                                            <TableCell className='w-36'>{classInfo.class_code}</TableCell>
                                                            {/* <TableCell className='w-28'>{classInfo.subject_code}</TableCell> */}
                                                            <TableCell className='truncate max-w-48'>{classInfo.descriptive_title}</TableCell>
                                                            <TableCell><ClassPlaces item={classInfo} onRed={conflict && !isCurrentlyEnrolled} /></TableCell>
                                                            <TableCell className="w-36">
                                                                <div className='flex flex-col'>
                                                                    <span>{classInfo.day === 'TBA' ? '-' : classInfo.day}</span>
                                                                    <span>{classInfo.secondary_schedule ? (classInfo.secondary_schedule.day === 'TBA' ? '-' : classInfo.secondary_schedule.day) : null}</span>
                                                                </div>
                                                            </TableCell>
                                                            <TableCell className="w-40">
                                                                <div className='flex flex-col'>
                                                                    <span>{classInfo.start_time !== "TBA" ? `${convertToAMPM(classInfo.start_time)} - ${convertToAMPM(classInfo.end_time)}` : "-"}</span>
                                                                    <span>{classInfo.secondary_schedule ? (classInfo.secondary_schedule.start_time !== "TBA" ? `${convertToAMPM(classInfo.secondary_schedule.start_time)} - ${convertToAMPM(classInfo.secondary_schedule.end_time)}` : '-') : null}</span>
                                                                </div>
                                                            </TableCell>
                                                            <TableCell className='w-8 text-center'>{classInfo.credit_units}</TableCell>
                                                            <TableCell className="w-8">
                                                                <div className='flex justify-center'>
                                                                    {conflict ? (
                                                                        <Tooltip>
                                                                            <TooltipTrigger asChild>
                                                                                <Button disabled variant="ghost" size="icon" className="text-gray-500 cursor-not-allowed">
                                                                                    <TriangleAlert size={16} />
                                                                                </Button>
                                                                            </TooltipTrigger>
                                                                            <TooltipContent className='flex items-center gap-2 text-orange-500'>
                                                                                <TriangleAlert /> Schedule Conflict
                                                                            </TooltipContent>
                                                                        </Tooltip>
                                                                    ) : (
                                                                        <Button
                                                                            disabled={isCurrentlyEnrolled}
                                                                            variant="ghost"
                                                                            size="icon"
                                                                            className={`${isCurrentlyEnrolled ? 'text-gray-500 cursor-not-allowed' : 'text-green-600 hover:text-green-700'}`}
                                                                            onClick={() => (isFull(classInfo) ? setAskFull(classInfo) : handleStageAdd(classInfo))}
                                                                            aria-label={`Add ${classInfo.class_code}`}
                                                                        >
                                                                            <CirclePlus size={20} />
                                                                        </Button>
                                                                    )}
                                                                </div>
                                                            </TableCell>
                                                        </TableRow>
                                                    )
                                                })
                                            ) : (
                                                <TableRow>
                                                    <TableCell colSpan={8} className="text-center border-y text-muted-foreground py-6">
                                                        No classes found.
                                                    </TableCell>
                                                </TableRow>
                                            )}
                                        </TableBody>
                                    </Table>
                                </CardContent>
                            </Card>
                        </CardContent>
                    </Card>

                    {/* Never wider than the page: on small screens the buttons go under the summary. It stays above the
                        evaluator's tabs on phones (--bottom-bar), and under the open list of the subject search (z-50). */}
                    <Card className="sticky bottom-[calc(1rem+var(--bottom-bar,0px))] z-40 w-fit max-w-full">
                        <CardContent className="flex flex-wrap items-end gap-x-10 gap-y-3 p-4 sm:px-6 sm:pb-6">
                            <div className="min-w-0">
                                <p className="text-sm font-semibold text-muted-foreground">Changes Summary</p>
                                {hasPendingChanges ? (
                                    <>
                                        <div className="mt-1 flex flex-wrap gap-x-2 gap-y-1 sm:gap-x-4">
                                            <Badge className="bg-green-600">Added: {stagedAdds.length} ({totalUnitsAdded} Units)</Badge>
                                            <Badge variant="destructive">Removed: {stagedRemoves.length} ({totalUnitsRemoved} Units)</Badge>
                                            <Badge variant="outline">Net Units: {(totalUnitsAdded - totalUnitsRemoved) > 0 ? '+' : ''}{totalUnitsAdded - totalUnitsRemoved}</Badge>
                                        </div>
                                        {stagedAdds.length > 0 && <ChecksSummary check={check} className="mt-2 max-w-xl" />}
                                        {activeSubjectsCount === 0 && (
                                            <p className="mt-2 max-w-xl text-sm">At least one subject has to stay. To remove them all, unenroll the student instead.</p>
                                        )}
                                    </>
                                ) : (
                                    <p className="text-sm text-muted-foreground">No pending changes.</p>
                                )}
                            </div>

                            <div className="flex grow gap-2 sm:gap-4">
                                <Button variant="outline" className="grow" onClick={handleCancelEdit} disabled={saving}>
                                    <X className="mr-2 h-4 w-4" /> Cancel
                                </Button>
                                <Button
                                    className="grow"
                                    onClick={requestSave}
                                    disabled={!hasPendingChanges || saving || activeSubjectsCount === 0}
                                >
                                    {saving ? <Loader2 className="mr-2 h-4 w-4 animate-spin" /> : <Save className="mr-2 h-4 w-4" />}
                                    {saving ? "Saving Changes..." : "Save Changes"}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                </>
            )}
            <FullClassDialog item={askFull} found={searchedClasses} subjects={currentSubjects} onClose={() => setAskFull(null)} onAdd={handleStageAdd} />
            <SaveSubjectsDialog
                open={confirmOpen}
                onOpenChange={setConfirmOpen}
                added={stagedAdds}
                removed={stagedRemoves}
                check={check}
                studentIdNo={student.user_id_no}
                schoolYearId={schoolYear.id}
                onConfirm={() => { setConfirmOpen(false); handleSaveStagedChanges(); }}
            />
        </div>
    );
}

StudentSubjects.layout = (page) => <AuthenticatedLayout stickyContent>{page}</AuthenticatedLayout>;