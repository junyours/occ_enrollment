import { useState } from 'react';
import { Head } from '@inertiajs/react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import axios from 'axios';
import { AlertCircle, RefreshCw, Undo2 } from 'lucide-react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { FeedbackModal } from '@/Components/FeedbackModalProvider';
import LeaveGuard from '@/Components/LeaveGuard';
import { Button } from '@/Components/ui/button';
import HistoryButtons from '@/Components/ui/HistoryButtons';
import { PageTitle } from '@/Components/ui/PageTitle';
import { useToast } from '@/hooks/use-toast';
import { shownFull } from '@/Lib/classPlaces';
import { editIssues, unitsOf } from '@/Lib/enrollList';
import { formatFullNameFML } from '@/Lib/Utils';
import { ChecksSummary, StudentCurriculumLine, firstBlock, useEnrollmentCheck } from './EnrollmentChecks';
import { ClassList, TakenOut, units } from './EnrollPartials/ClassLists';
import { ClassSearch } from './EnrollPartials/ClassSearch';
import { EnrollWeek } from './EnrollPartials/EnrollWeek';
import { useEnrollList } from './EnrollPartials/useEnrollList';
import StudentSubjectsViewSkeleton from './Skeleton/StudentSubjectsViewSkeleton';
import { StudentNeeds } from './StudentNeeds';
import { SaveSubjectsDialog, SubjectHistoryButton } from './SubjectChanges';

// One empty list for while the subjects load, so that it isn't a new one on every draw.
const NO_SUBJECTS = [];

/** The subjects of an enrolled student. Nothing changes until it is saved, and a closed semester can only be viewed. */
export default function StudentSubjects({ courseName, yearlevel, section, student, schoolYear, viewOnly }) {
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const studentIdNo = student.user_id_no;

    const { data: saved = NO_SUBJECTS, isLoading, isLoadingError, refetch } = useQuery({
        queryKey: ['student-subjects', schoolYear.id, studentIdNo],
        queryFn: async () => (await axios.post('/api/enrollment/get-student-subjects', { schoolYearId: schoolYear.id, studentId: studentIdNo })).data,
    });
    const list = useEnrollList(saved);
    const { classes, takenOut } = list;
    const added = classes.filter(({ isAdded }) => isAdded);

    const [saving, setSaving] = useState(false);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [searchKey, setSearchKey] = useState(0); // draws the search again, empty, after saving

    // Prerequisites, subjects already passed, the same subject twice and full classes, for what is being added.
    const check = useEnrollmentCheck({
        studentIdNo,
        schoolYearId: schoolYear.id,
        classIds: classes.map(({ id }) => id),
        newClassIds: added.map(({ id }) => id),
        enabled: !viewOnly && !isLoading && !isLoadingError,
    });

    const save = async () => {
        setSaving(true);
        try {
            FeedbackModal.Show('Saving student subjects...');
            await axios.post(route('enrollment.save.staged-subjects'), {
                studentId: studentIdNo,
                schoolYearId: schoolYear.id,
                addedSubjects: added.map(({ id }) => ({ classId: id })),
                removedSubjects: takenOut.map(({ student_subject_id }) => ({ studentSubjectId: student_subject_id })),
                shownFull: shownFull(check),
            });

            await refetch();
            // Its classes have other places left now.
            queryClient.invalidateQueries({ queryKey: ['student-retakes', schoolYear.id] });
            list.reset();
            setSearchKey((key) => key + 1);
            FeedbackModal.Success('Student subjects updated successfully!');
        } catch (error) {
            // A class filled up in the meantime: show it as a warning before the next save.
            if (error.response?.status === 409) check.refresh();
            FeedbackModal.Error(error.response?.data?.message || 'Failed to save student subjects. Please try again.');
        } finally {
            setSaving(false);
        }
    };

    // A repeated subject stops the save. Everything else is listed first, with its warnings.
    const requestSave = () => {
        if (added.length > 0 && check.active) {
            if (!check.error && !check.ready) return toast({ description: 'Still checking the added subjects. Try again in a moment.' });
            if (check.blocked.length > 0) return toast({ description: firstBlock(check), variant: 'destructive' });
        }

        return setConfirmOpen(true);
    };

    if (isLoading) return <StudentSubjectsViewSkeleton />;

    const name = formatFullNameFML(student);
    const header = (
        <>
            <Head title="Subjects" />
            <div className="flex gap-2">
                <HistoryButtons button="back" />
                <PageTitle align="center" className="w-full max-sm:[&>h1]:text-xl">{name}</PageTitle>
                <SubjectHistoryButton studentIdNo={studentIdNo} studentName={name} schoolYearId={schoolYear.id} />
            </div>
        </>
    );

    // Never as an empty list: that would look like a student without subjects.
    if (isLoadingError) {
        return (
            <div className="space-y-4">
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

    const issuesOf = editIssues(classes, check);
    const before = unitsOf(saved);
    const after = unitsOf(classes);
    const total = before === after ? units(after) : `${before} to ${units(after)}`;
    const changes = [added.length > 0 && `${added.length} added`, takenOut.length > 0 && `${takenOut.length} taken out`].filter(Boolean).join(', ');
    const isEmpty = list.changed && classes.length === 0;
    const undoButton = { type: 'button', variant: 'outline', size: 'lg', disabled: saving, onClick: list.reset };
    const saveButton = { type: 'button', size: 'lg', disabled: !list.changed || isEmpty || saving, onClick: requestSave, children: saving ? 'Saving...' : 'Save changes' };

    return (
        <div className="space-y-4">
            {header}
            <div className="flex min-h-7 flex-wrap items-center justify-center gap-x-3 gap-y-1 text-sm">
                <span className="text-muted-foreground"><span className="font-medium text-foreground">{courseName}-{yearlevel}{section}</span> · {studentIdNo}</span>
                <StudentCurriculumLine check={check} studentIdNo={studentIdNo} className="justify-center" />
            </div>

            <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_22rem] xl:grid-cols-[minmax(0,1fr)_27rem]">
                <div className="min-w-0 space-y-4">
                    {!viewOnly && (
                        <StudentNeeds
                            studentIdNo={studentIdNo}
                            schoolYearId={schoolYear.id}
                            program={courseName}
                            subjects={classes}
                            onAdd={list.add}
                            onUndo={(item) => list.takeOut([{ item }])}
                        />
                    )}
                    <ClassList editing classes={classes} check={{ ...check, issuesOf }} onTakeOut={viewOnly ? undefined : list.takeOut} />
                    <TakenOut items={takenOut} classes={classes} onPutBack={list.add} />
                    {!viewOnly && <ClassSearch key={searchKey} schoolYearId={schoolYear.id} program={courseName} classes={classes} onAdd={list.add} />}
                </div>

                {/* Always in view beside the lists, so that every change shows at once. */}
                <aside aria-labelledby="week-title" className="scroll-mt-20 rounded-xl border bg-card pb-4 shadow-sm lg:sticky lg:top-[4.5rem]">
                    <div className="flex items-center justify-between px-4 py-2.5">
                        <h2 id="week-title" className="font-semibold">The week</h2>
                        <span className="text-sm font-medium">{total}</span>
                    </div>
                    <EnrollWeek editing classes={classes} issuesOf={issuesOf} className="h-[28rem] lg:h-[clamp(18rem,calc(100dvh-25rem),36rem)]" />
                    {!viewOnly && (
                        <div className="mt-3 hidden space-y-3 border-t px-4 pt-3 lg:block">
                            <div aria-live="polite" className="space-y-1 text-sm">
                                <p className={list.changed ? 'font-medium' : 'text-muted-foreground'}>{list.changed ? `${changes}. Not saved yet.` : 'No changes yet.'}</p>
                                {isEmpty && <p>At least one subject has to stay. To remove them all, unenroll the student instead.</p>}
                                {added.length > 0 && <ChecksSummary check={check} />}
                            </div>
                            <div className="flex gap-2">
                                {list.changed && <Button {...undoButton}><Undo2 aria-hidden="true" />Undo all</Button>}
                                <Button className="grow" {...saveButton} />
                            </div>
                        </div>
                    )}
                </aside>
            </div>

            {/* On phones the week is below the lists, so what was changed stays at the bottom of the screen. */}
            {list.changed && (
                <div className="sticky bottom-[calc(0.5rem+var(--bottom-bar,0px))] z-40 space-y-2 rounded-xl border bg-card p-2.5 shadow-lg lg:hidden">
                    <p className="px-1.5 text-sm"><span className="font-semibold">{changes}</span> · {total}</p>
                    {isEmpty && <p className="px-1.5 text-[13px]">At least one subject has to stay. To remove them all, unenroll the student instead.</p>}
                    {check.blocked.length + check.warned.length > 0 && <ChecksSummary check={check} className="px-1.5 text-[13px]" />}
                    <div className="flex gap-2">
                        <Button {...undoButton}><Undo2 aria-hidden="true" />Undo all</Button>
                        <Button className="grow" {...saveButton} />
                    </div>
                </div>
            )}

            <SaveSubjectsDialog
                open={confirmOpen}
                onOpenChange={setConfirmOpen}
                added={added}
                removed={takenOut}
                check={check}
                studentIdNo={studentIdNo}
                schoolYearId={schoolYear.id}
                onConfirm={() => { setConfirmOpen(false); save(); }}
            />
            <LeaveGuard when={list.changed && !saving}>The changes to the subjects of {name} are not saved yet.</LeaveGuard>
        </div>
    );
}

StudentSubjects.layout = (page) => <AuthenticatedLayout title="Subjects" stickyContent>{page}</AuthenticatedLayout>;
