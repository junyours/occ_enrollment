import React, { useState } from "react";
import axios from "axios";
import { useQuery } from "@tanstack/react-query";
import { ArrowRight, Ban, History, Minus, Plus, RefreshCw, TriangleAlert, UserMinus } from "lucide-react";
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from "@/Components/ui/alert-dialog";
import { Button } from "@/Components/ui/button";
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle, SheetTrigger } from "@/Components/ui/sheet";
import { Skeleton } from "@/Components/ui/skeleton";
import { userRoles } from "@/Lib/UsersUtility";
import { cn } from "@/Lib/Utils";
import { ClassIssues } from "./EnrollmentChecks";

/*
 * On an enrolled student's subjects page (App\Services\SubjectChanges): the window that asks
 * before saving, and the history of who changed the subjects.
 */

// "1.5" and "2.0", and never rounded: this is what the student really had.
const grade = (value) => new Intl.NumberFormat("en", { minimumFractionDigits: 1, maximumFractionDigits: 3 }).format(Number(value));
const hasGrade = (value) => value !== null && value !== undefined && value !== "";

/** ["midterm 1.5", "final 1.8"], only the ones there are. */
export const gradesOf = (subject) => [
    hasGrade(subject.midterm) && `midterm ${grade(subject.midterm)}`,
    hasGrade(subject.final) && `final ${grade(subject.final)}`,
].filter(Boolean);

/** Everything that is deleted with a subject, in words, or "" for nothing. */
function lostWith(subject) {
    const lost = [
        ...gradesOf(subject),
        subject.scores > 0 && `${subject.scores} ${subject.scores === 1 ? "score" : "scores"}`,
        subject.evaluated && "the student's evaluation of the instructor",
    ].filter(Boolean);

    return new Intl.ListFormat("en", { type: "conjunction" }).format(lost);
}

function TryAgain({ children, onClick }) {
    return (
        <div role="alert" className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-destructive/30 bg-destructive/5 p-3 text-sm">
            {children}
            <Button type="button" variant="outline" size="sm" onClick={onClick}><RefreshCw aria-hidden="true" />Try again</Button>
        </div>
    );
}

/** Lists what will be added and removed, with the grades that go with it, before saving. */
export function SaveSubjectsDialog({ open, onOpenChange, added, removed, check, studentIdNo, schoolYearId, onConfirm }) {
    const ids = removed.map((subject) => subject.student_subject_id);
    // Always asked again: a grade can be entered while this page is open.
    const { data, isFetching, isError, refetch } = useQuery({
        queryKey: ["subject-removals", schoolYearId, studentIdNo, ids],
        queryFn: async () => (await axios.post(route("enrollment.subject-removals"), { studentId: studentIdNo, schoolYearId, studentSubjectIds: ids })).data,
        enabled: open && ids.length > 0,
        staleTime: 0,
        gcTime: 0,
        retry: false,
    });
    const known = ids.length === 0 || (!!data && !isFetching && !isError);
    const blocked = known && ids.length > 0 && data.some((subject) => subject.blocked);

    return (
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            <AlertDialogContent className="max-h-[85dvh] overflow-y-auto">
                <AlertDialogHeader>
                    <AlertDialogTitle>Save these changes?</AlertDialogTitle>
                    <AlertDialogDescription>Your name and these changes will be kept in this student's history.</AlertDialogDescription>
                </AlertDialogHeader>

                {removed.length > 0 && (
                    <section className="space-y-2">
                        <h3 className="text-sm font-semibold text-red-700 dark:text-red-400">Remove {removed.length}</h3>
                        {isError && !isFetching ? (
                            <TryAgain onClick={() => refetch()}>We couldn't check what would be deleted.</TryAgain>
                        ) : (
                            <ul className="space-y-2">
                                {removed.map((subject) => {
                                    const detail = known ? data.find((item) => item.id === subject.student_subject_id) : null;
                                    const lost = detail ? lostWith(detail) : "";

                                    return (
                                        <li key={subject.id} className="rounded-md border border-red-200 bg-red-50/60 p-3 dark:border-red-900/60 dark:bg-red-950/20">
                                            <p className="text-sm font-medium">{subject.subject_code} {subject.descriptive_title}</p>
                                            {!known ? (
                                                <Skeleton className="mt-2 h-3 w-40" />
                                            ) : (
                                                <>
                                                    {detail && <p className="text-xs text-muted-foreground">{detail.section}</p>}
                                                    {detail?.blocked ? (
                                                        <p className="mt-1.5 flex items-start gap-1.5 text-xs text-red-700 dark:text-red-400">
                                                            <Ban className="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                                            <span>This can't be removed. {detail.blocked}</span>
                                                        </p>
                                                    ) : lost && (
                                                        <p className="mt-1.5 flex items-start gap-1.5 text-xs font-medium text-red-700 dark:text-red-400">
                                                            <TriangleAlert className="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                                            <span>This also deletes: {lost}.</span>
                                                        </p>
                                                    )}
                                                </>
                                            )}
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                        {blocked && <p className="text-sm">Go back and undo the subjects that can't be removed to save the rest.</p>}
                    </section>
                )}

                {added.length > 0 && (
                    <section className="space-y-2">
                        <h3 className="text-sm font-semibold text-green-700 dark:text-green-400">Add {added.length}</h3>
                        <ul className="space-y-2">
                            {added.map((subject) => (
                                <li key={subject.id} className="rounded-md border border-green-200 bg-green-50/60 p-3 dark:border-green-900/60 dark:bg-green-950/20">
                                    <p className="text-sm font-medium">{subject.subject_code} {subject.descriptive_title}</p>
                                    {subject.class_code && <p className="text-xs text-muted-foreground">{subject.class_code}</p>}
                                    <ClassIssues issues={check.issuesOf(subject.id).filter((issue) => issue.severity === "warn")} className="mt-1.5" />
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <AlertDialogFooter>
                    <AlertDialogCancel>Go back</AlertDialogCancel>
                    <AlertDialogAction onClick={onConfirm} disabled={!known || blocked}>
                        {check.warned.length > 0 ? "Save anyway" : "Save changes"}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}

const LINE = {
    added: { icon: Plus, className: "bg-green-100 text-green-700 dark:bg-green-950 dark:text-green-400", label: "Added" },
    removed: { icon: Minus, className: "bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-400", label: "Removed" },
    moved: { icon: ArrowRight, className: "bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-400", label: "" },
    unenrolled: { icon: UserMinus, className: "bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-400", label: "" },
};

function Line({ kind, children, note }) {
    const { icon: Icon, className, label } = LINE[kind];

    return (
        <li className="flex items-start gap-2.5 text-sm">
            <span className={cn("mt-px flex h-5 w-5 shrink-0 items-center justify-center rounded-full", className)}><Icon className="h-3 w-3" aria-hidden="true" /></span>
            <div className="min-w-0">
                <p><span className="sr-only">{label} </span>{children}</p>
                {note && <p className="text-xs text-muted-foreground">{note}</p>}
            </div>
        </li>
    );
}

const subjectLines = (kind, subjects = []) => subjects.map((subject, index) => (
    <Line key={`${kind}-${index}`} kind={kind} note={[subject.section, ...gradesOf(subject)].join(" · ")}>{subject.code} {subject.title}</Line>
));

const when = new Intl.DateTimeFormat("en-US", { month: "short", day: "numeric", year: "numeric", hour: "numeric", minute: "2-digit" });

function Change({ change }) {
    const { details } = change;
    const role = userRoles().find((item) => item.value === change.user_role)?.label;

    return (
        <li className="rounded-lg border bg-card p-4 shadow-sm">
            <p className="text-sm font-semibold">{change.user_name}{role && <span className="font-normal text-muted-foreground"> · {role}</span>}</p>
            {details.signed_in_as && <p className="text-xs text-muted-foreground">Signed in as {details.signed_in_as}</p>}
            <time dateTime={change.created_at} className="text-xs text-muted-foreground">{when.format(new Date(change.created_at))}</time>
            <ul className="mt-3 space-y-2.5">
                {change.type === "moved" && (
                    <Line kind="moved" note={`${details.moved} ${details.moved === 1 ? "subject" : "subjects"} moved with their grades`}>Moved from {details.from} to {details.to}</Line>
                )}
                {change.type === "unenrolled" && <Line kind="unenrolled">Unenrolled from {details.from}</Line>}
                {subjectLines("removed", details.removed)}
                {subjectLines("added", details.added)}
            </ul>
        </li>
    );
}

/** Who changed this student's subjects this semester, newest first. */
export function SubjectHistoryButton({ studentIdNo, studentName, schoolYearId }) {
    const [open, setOpen] = useState(false);
    const { data: changes, isError, isFetching, refetch } = useQuery({
        queryKey: ["subject-history", schoolYearId, studentIdNo],
        queryFn: async () => (await axios.post(route("enrollment.subject-history"), { studentId: studentIdNo, schoolYearId })).data,
        enabled: open,
        staleTime: 0,
        retry: false,
    });

    return (
        <Sheet open={open} onOpenChange={setOpen}>
            <SheetTrigger asChild>
                <Button variant="outline" className="h-auto shrink-0 max-sm:w-14 max-sm:px-0"><History aria-hidden="true" /><span className="max-sm:sr-only">History</span></Button>
            </SheetTrigger>
            <SheetContent className="flex w-full flex-col gap-4 overflow-y-auto sm:max-w-md">
                <SheetHeader>
                    <SheetTitle>Subject history</SheetTitle>
                    <SheetDescription>Changes to {studentName}'s subjects this semester, newest first.</SheetDescription>
                </SheetHeader>
                {isError && !isFetching ? (
                    <TryAgain onClick={() => refetch()}>We couldn't load the history.</TryAgain>
                ) : !changes ? (
                    <div className="space-y-3" aria-label="Loading the history">
                        {[0, 1, 2].map((key) => (
                            <div key={key} className="space-y-3 rounded-lg border p-4">
                                <Skeleton className="h-4 w-44" />
                                <Skeleton className="h-3 w-28" />
                                <Skeleton className="h-4 w-60" />
                            </div>
                        ))}
                    </div>
                ) : changes.length === 0 ? (
                    <div className="flex flex-col items-center gap-2 rounded-lg bg-muted/50 px-6 py-10 text-center">
                        <History className="h-8 w-8 text-muted-foreground" aria-hidden="true" />
                        <p className="text-sm font-medium">No changes yet</p>
                        <p className="text-sm text-muted-foreground">Changes made before this history was added aren't listed.</p>
                    </div>
                ) : (
                    <ol className="space-y-3">{changes.map((change) => <Change key={change.id} change={change} />)}</ol>
                )}
            </SheetContent>
        </Sheet>
    );
}
