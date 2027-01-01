import { useRef, useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';
import { AlertCircle, RefreshCw } from 'lucide-react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button } from '@/Components/ui/button';
import HistoryButtons from '@/Components/ui/HistoryButtons';
import { PageTitle } from '@/Components/ui/PageTitle';
import { useToast } from '@/hooks/use-toast';
import { shownFull } from '@/Lib/classPlaces';
import { toneOf, unitsOf } from '@/Lib/enrollList';
import { needsToShow } from '@/Lib/studentNeeds';
import { cn } from '@/Lib/Utils';
import { GuideButton, useGuide } from '../InstructorClasses/ClassComponents/Classwork/Shared/GuideTour';
import { ChecksSummary, ConfirmIssuesDialog, firstBlock, useEnrollmentCheck } from './EnrollmentChecks';
import { ClassList, TakenOut, units } from './EnrollPartials/ClassLists';
import { ClassSearch } from './EnrollPartials/ClassSearch';
import { enrollGuide, Tried } from './EnrollPartials/enrollGuide';
import { EnrollWeek } from './EnrollPartials/EnrollWeek';
import { practiceCheck, practiceFor } from './EnrollPartials/practice';
import { StudentPicker } from './EnrollPartials/StudentPicker';
import { useEnrollList } from './EnrollPartials/useEnrollList';
import StudentEnrollmentSkeleton from './Skeleton/StudentEnrollmentSkeleton';
import { NeedsBox, StudentNeeds } from './StudentNeeds';

// One empty list for while the classes load, so that it isn't a new one on every draw.
const NO_CLASSES = [];
const NOBODY = {};

const EXAMPLE = <span className="rounded-full border border-current px-2.5 py-0.5 text-xs font-medium">Example</span>;

// The lists, with the week beside them on a computer and below them on a phone.
const COLUMNS = 'grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_22rem] xl:grid-cols-[minmax(0,1fr)_27rem]';

// The classes of the section, in the same shape as those of the search.
const readClass = ({ subject, students_count, ...item }) => ({
    id: item.id,
    class_code: item.class_code,
    subject_code: subject?.subject_code ?? '',
    descriptive_title: subject?.descriptive_title ?? '',
    credit_units: subject?.credit_units ?? 0,
    day: item.day,
    start_time: item.start_time,
    end_time: item.end_time,
    secondary_schedule: item.secondary_schedule,
    student_count: students_count,
});

export default function EnrollStudent({ yearSectionId, courseName, yearlevel, section, schoolYear, departmentId }) {
    const { toast } = useToast();
    const { user_role: role } = usePage().props.auth.user;
    const top = useRef(null);
    const sectionName = `${courseName}-${yearlevel}${section}`;

    const { data: own = NO_CLASSES, isLoading, isLoadingError, refetch } = useQuery({
        queryKey: ['classes-to-enroll-in', yearSectionId],
        queryFn: async () => (await axios.post(route('enrollment.get.classes'), { yearSectionId })).data.classes.map(readClass),
        staleTime: 0,
    });
    const list = useEnrollList(own);
    const { classes } = list;

    const [student, setStudent] = useState(NOBODY);
    const [enrolled, setEnrolled] = useState(false); // in this semester already
    const [type, setType] = useState('');
    const [suggested, setSuggested] = useState(null); // { type_id, name, reason } from the student's records
    const [loadingStudent, setLoadingStudent] = useState(false);
    const [searchKey, setSearchKey] = useState(0); // draws the search again, empty, after enrolling
    const [errors, setErrors] = useState({});
    const [submitting, setSubmitting] = useState(false);
    const [confirmOpen, setConfirmOpen] = useState(false);

    // Prerequisites, subjects already passed, the same subject twice and full classes.
    const check = useEnrollmentCheck({
        studentIdNo: student.user_id_no,
        yearSectionId,
        classIds: classes.map(({ id }) => id),
        enabled: Boolean(student.id) && !enrolled && !loadingStudent,
    });

    const request = useRef(0);
    const listFor = useRef(null); // whose subjects the list was changed for
    const selectStudent = async (chosen) => {
        const mine = ++request.current;
        setEnrolled(false);
        setSuggested(null);

        if (!chosen) {
            setStudent(NOBODY);
            setType('');
            setLoadingStudent(false);
            return;
        }

        // What was added and taken out was for the student before. Changes made before anyone was chosen stay.
        if (listFor.current !== null && listFor.current !== chosen.id && list.changed) {
            list.reset();
            toast({ description: `The list is back to the classes of ${sectionName}, for the next student.` });
        }
        listFor.current = chosen.id;

        setErrors((before) => ({ ...before, studentID: false }));
        setLoadingStudent(true);
        try {
            const { data } = await axios.post(route('enrollment.student-status'), { student_id: chosen.id, year_section_id: yearSectionId });
            if (mine !== request.current) return;

            setStudent(data.student);
            setEnrolled(data.enrolled);
            setSuggested(data.suggested_type);
            setType(data.suggested_type?.type_id ?? '');
            if (data.suggested_type?.type_id) setErrors((before) => ({ ...before, studentType: false }));
        } catch (error) {
            if (mine !== request.current) return;
            setStudent(NOBODY);
            toast({ description: error.response?.data?.message || "Couldn't load the student's records.", variant: 'destructive' });
        } finally {
            if (mine === request.current) setLoadingStudent(false);
        }
    };

    const warnings = check.warned.filter(({ class_id, issues }) => toneOf(classes.find(({ id }) => id === class_id) ?? {}, issues) === 'warn');

    const stop = (description) => {
        toast({ description, variant: 'destructive' });
        top.current?.scrollIntoView({ behavior: 'smooth' });
    };

    const enroll = async () => {
        setSubmitting(true);
        try {
            const { data } = await axios.post(`/enrollment/enroll-student/${student.id}/${yearSectionId}/${type}/${schoolYear.start_date}`, {
                classID: classes.map(({ id }) => id),
                shownFull: shownFull(check),
            });
            toast({ description: 'Student enrolled successfully', variant: 'success' });

            list.reset();
            listFor.current = null;
            setStudent(NOBODY);
            setType('');
            setSuggested(null);
            setSearchKey((key) => key + 1);

            // The evaluators of this department go on with the next student. The others see the COR.
            if (Number(departmentId) === 1 && !['program_head', 'registrar'].includes(role)) refetch();
            else window.location.href = data.redirect;
        } catch (error) {
            // A class filled up in the meantime: show it as a warning before the next try.
            if (error.response?.status === 409) check.refresh();
            toast({ description: error.response?.data?.message || 'An unexpected error occurred.', variant: 'destructive' });
        } finally {
            setSubmitting(false);
        }
    };

    // A repeated subject stops here, and warnings (prerequisites, already passed) ask before enrolling.
    const requestEnroll = () => {
        if (enrolled) return stop('This student is already enrolled this semester.');
        if (!student.id || !type) {
            setErrors({ studentID: !student.id, studentType: !type });
            return stop(student.id ? 'Choose the student type first.' : 'Choose a student first.');
        }
        if (check.active && !check.error && !check.ready) return toast({ description: 'Still checking the subjects. Try again in a moment.' });
        if (check.blocked.length > 0) return toast({ description: firstBlock(check), variant: 'destructive' });
        if (warnings.length > 0) return setConfirmOpen(true);

        return enroll();
    };

    // While the guide is open the page shows a made-up list to try things on. The real one waits as it is.
    const example = practiceFor({ courseName, yearlevel, section });
    const practice = useEnrollList(example.classes);
    const guide = useGuide({
        guide: 'enroll-student',
        steps: () => {
            practice.reset();
            return enrollGuide({ sectionName });
        },
        ready: !isLoading && !isLoadingError,
    });

    if (isLoading) return <StudentEnrollmentSkeleton />;

    const enrolling = Boolean(student.id) && !loadingStudent && !enrolled;
    const isPractice = guide.running;
    const shown = isPractice
        ? { ...practice, check: practiceCheck(practice.classes), enrolling: true, tag: EXAMPLE }
        : { ...list, check, enrolling };
    const total = units(unitsOf(shown.classes));
    const found = [[shown.check.blocked, "can't be added"], [shown.check.warned, 'with warnings']].find(([items]) => items.length > 0);
    const enrollButton = { disabled: classes.length === 0 || submitting, onClick: requestEnroll, children: submitting ? 'Enrolling...' : 'Enroll Student' };

    return (
        <div className="space-y-4">
            <Head title="Enroll" />
            <div ref={top} className="flex scroll-mt-20 gap-2">
                <HistoryButtons button="back" />
                <PageTitle align="center" className="w-full max-sm:[&>h1]:text-2xl">Enroll in {sectionName}</PageTitle>
                <GuideButton compact onClick={guide.start} className="h-auto" />
            </div>

            <div className={COLUMNS}>
                <div className="min-w-0 space-y-4">
                    <StudentPicker
                        searchKey={searchKey}
                        student={student}
                        loading={loadingStudent}
                        enrolled={enrolled}
                        type={type}
                        suggested={suggested}
                        errors={errors}
                        check={check}
                        onSelect={selectStudent}
                        onType={(value) => { setType(value); setErrors((before) => ({ ...before, studentType: false })); }}
                    />
                    <div data-tour="enroll-needs" className="scroll-mt-20 empty:hidden">
                        {isPractice && (
                            <NeedsBox
                                id="example-title"
                                needs={needsToShow(example.needs, practice.classes, courseName)}
                                tag={EXAMPLE}
                                onAdd={practice.add}
                                onUndo={(item) => practice.takeOut([{ item }])}
                            />
                        )}
                    </div>
                    {enrolling && (
                        <div className={cn('empty:hidden', isPractice && 'hidden')}>
                            <StudentNeeds
                                studentIdNo={student.user_id_no}
                                schoolYearId={schoolYear.id}
                                yearSectionId={yearSectionId}
                                program={courseName}
                                subjects={classes}
                                onAdd={list.add}
                                onUndo={(item) => list.takeOut([{ item }])}
                            />
                        </div>
                    )}
                    {isLoadingError ? (
                        <div role="alert" className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-destructive/30 bg-destructive/5 p-4">
                            <p className="flex items-start gap-2 text-sm">
                                <AlertCircle className="mt-0.5 size-4 shrink-0 text-destructive" aria-hidden="true" />
                                We couldn't load the classes of this section. Check your connection, then try again.
                            </p>
                            <Button type="button" variant="outline" size="sm" onClick={() => refetch()}><RefreshCw aria-hidden="true" />Try again</Button>
                        </div>
                    ) : (
                        <div data-tour="enroll-list" className="scroll-mt-20 space-y-4">
                            <ClassList sectionName={sectionName} enrolling={shown.enrolling} classes={shown.classes} check={shown.check} tag={shown.tag} onTakeOut={shown.takeOut} />
                            <TakenOut items={shown.takenOut} classes={shown.classes} onPutBack={shown.add} />
                        </div>
                    )}
                    <ClassSearch schoolYearId={schoolYear.id} program={courseName} classes={classes} onAdd={list.add} />
                </div>

                {/* Always in view beside the lists, so that every change shows at once. */}
                <aside data-tour="enroll-week" aria-labelledby="week-title" className="scroll-mt-20 rounded-xl border bg-card pb-4 shadow-sm lg:sticky lg:top-[4.5rem]">
                    <div className="flex items-center justify-between px-4 py-2.5">
                        <h2 id="week-title" className="flex items-center gap-2 font-semibold">The week{shown.tag}</h2>
                        <span className="text-sm font-medium">{total}</span>
                    </div>
                    <EnrollWeek classes={shown.classes} enrolling={shown.enrolling} issuesOf={shown.check.issuesOf} className="h-[28rem] lg:h-[clamp(18rem,calc(100dvh-23rem),36rem)]" />
                    <div className="mt-3 hidden space-y-3 border-t px-4 pt-3 lg:block">
                        {shown.check.active
                            ? <ChecksSummary check={shown.check} />
                            : <p className="text-sm text-muted-foreground">{enrolled ? 'This student is already enrolled this semester.' : 'Choose a student to check their subjects.'}</p>}
                        <Button type="button" size="lg" className="w-full" {...enrollButton} />
                    </div>
                </aside>
            </div>

            {/* On phones the week is below the lists, so these stay at the bottom of the screen. */}
            <div className="sticky bottom-[calc(0.5rem+var(--bottom-bar,0px))] z-40 flex items-center justify-between gap-4 rounded-xl border bg-card py-2.5 pl-4 pr-2.5 shadow-lg lg:hidden">
                <p className="text-sm leading-snug">
                    <span className="font-semibold">{total}</span>
                    {found && <span className={cn('block text-[13px]', shown.check.blocked.length > 0 ? 'text-red-700 dark:text-red-400' : 'text-amber-700 dark:text-amber-400')}>{found[0].length} {found[1]}</span>}
                </p>
                <Button type="button" size="lg" {...enrollButton} />
            </div>

            <ConfirmIssuesDialog
                open={confirmOpen}
                onOpenChange={setConfirmOpen}
                items={warnings}
                title="Enroll with these warnings?"
                description="You can still enroll the student, for example for an approved petition or a subject credited under another code."
                confirmLabel="Enroll anyway"
                onConfirm={() => { setConfirmOpen(false); enroll(); }}
            />
            <Tried.Provider value={{ add: practice.classes.some(({ isAdded }) => isAdded), takeOut: practice.takenOut.length > 0 }}>{guide.tour}</Tried.Provider>
        </div>
    );
}

EnrollStudent.layout = (page) => <AuthenticatedLayout title="Enroll" stickyContent>{page}</AuthenticatedLayout>;
