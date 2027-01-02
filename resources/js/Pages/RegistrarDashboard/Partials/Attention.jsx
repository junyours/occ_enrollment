import { forwardRef, useState } from "react";
import { Link } from "@inertiajs/react";
import { CalendarClock, CalendarCog, CircleCheckBig, FilePenLine, History, Presentation, Send, UserRoundX } from "lucide-react";
import { cn } from "@/Lib/Utils";
import { semesterTitle, termName } from "@/Lib/semester";
import { Button } from "@/Components/ui/button";
import { Skeleton } from "@/Components/ui/skeleton";
import { useSchoolYearStore } from "@/Components/useSchoolYearStore";
import { refreshDashboard } from "@/hooks/use-fresh-dashboard";
import DeployAllButton from "@/Pages/Grades/DeployAll";
import { UploadDialog } from "@/Pages/Grades/GradeUploadPanel";
import { daysBetween, formatClock, formatShortDay, PERIOD_LABEL, plural, SCHOOL_TIME_ZONE } from "@/Pages/InstructorDashboard/dashboardUtils";
import { ClassesWithoutTeacher, UnfinishedClasses } from "./ClassLists";
import { Panel } from "./Panel";

const TONES = {
    rose: "bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300",
    primary: "bg-primary/10 text-primary dark:bg-primary/20",
    sky: "bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300",
    amber: "bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300",
    emerald: "bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300",
    slate: "bg-muted text-muted-foreground",
};

const classes = (count) => `${count.toLocaleString()} ${count === 1 ? "class" : "classes"}`;

/** "today", "yesterday", "tomorrow", or "Oct 19". */
const day = (date, today) => ({ "-1": "yesterday", 0: "today", 1: "tomorrow" })[daysBetween(today, date)] ?? formatShortDay(date);

/** One thing to do: `title` says what, `children` says why, and `action` is the button for it. */
function Row({ icon: Icon, tone, title, action, children }) {
    return (
        <li className="flex gap-3.5 px-5 py-3 sm:items-center">
            <span aria-hidden="true" className={cn("flex size-[38px] shrink-0 items-center justify-center rounded-xl", TONES[tone])}>
                <Icon className="size-[18px]" />
            </span>
            <div className="flex min-w-0 flex-1 flex-col items-start gap-x-4 gap-y-2.5 sm:flex-row sm:items-center">
                <div className="min-w-0 sm:flex-1">
                    <p className="font-semibold leading-snug">{title}</p>
                    <p className="text-[13px] text-muted-foreground">{children}</p>
                </div>
                {action}
            </div>
        </li>
    );
}

// With a ref, so a list that it opens can give the focus back to it.
const RowButton = forwardRef(function RowButton(props, ref) {
    return <Button ref={ref} variant="outline" size="sm" className="shrink-0 sm:min-w-[7.5rem]" {...props} />;
});

/** For a page that shows one semester at a time: it opens on this one. */
function SemesterLink({ semester, href, children }) {
    const openOn = useSchoolYearStore((store) => store.openOn);

    return <RowButton asChild><Link href={href} onClick={() => openOn(semester)}>{children}</Link></RowButton>;
}

function Upload({ period, semester, upload, missing, missing_nstp: missingNstp, none_submitted: none, today, about }) {
    const [open, setOpen] = useState(false);
    const isClosed = upload.status === "closed";
    const label = PERIOD_LABEL[period];
    const who = [missing > 0 && classes(missing), missingNstp > 0 && plural(missingNstp, "NSTP section")].filter(Boolean).join(" and ");
    const verb = missing + missingNstp === 1 ? "has" : "have";

    return (
        <Row
            icon={CalendarClock}
            tone="rose"
            title={`${label} grade upload ${isClosed ? "closed" : "closes"} ${day(upload.closes_at.slice(0, 10), today)} at ${formatClock(upload.closes_at.slice(11, 16)).replace(" ", "\u00a0")}`}
            // An open dialog stays, also when the upload closes in the meantime.
            action={isClosed && missing > 0 && !open ? (
                <SemesterLink semester={semester} href={route("verified-grades", { period, show: "not_submitted" })}>See teachers</SemesterLink>
            ) : (
                <>
                    <RowButton onClick={() => setOpen(true)}>Change the date</RowButton>
                    <UploadDialog
                        open={open}
                        onOpenChange={(next) => {
                            setOpen(next);
                            if (!next) refreshDashboard();
                        }}
                        schoolYearId={semester.id}
                        period={period}
                        upload={upload}
                        timeZone={SCHOOL_TIME_ZONE}
                    />
                </>
            )}
        >
            {about}
            {none ? `No class has submitted its ${period} grades yet.` : `${who} ${verb} not submitted yet.`}
            {isClosed && " The teachers can still submit. Those show as late."}
        </Row>
    );
}

function NoDean({ departments }) {
    const names = new Intl.ListFormat("en", { type: "conjunction" }).format(departments.map(({ name }) => name));
    const total = departments.reduce((sum, department) => sum + department.classes, 0);
    const one = departments.length === 1;

    return (
        <Row
            icon={UserRoundX}
            tone="rose"
            title={`${names} ${one ? "has" : "have"} no dean`}
            action={<RowButton asChild><Link href={route("department")}>Assign a dean</Link></RowButton>}
        >
            Nobody can check the grades of {one ? "its" : "their"} {classes(total)} until you assign one.
        </Row>
    );
}

function Deploy({ period, semester, ready, held, missing, since, today, about }) {
    const waited = since && (day(since.slice(0, 10), today) === "today" ? "They were checked today."
        : `${ready === 1 ? "They have" : "The first ones have"} waited since ${day(since.slice(0, 10), today)}.`);
    // Beside the ones that are ready. Not "3 more", which reads as "Nov 1.3" after a date.
    const others = (count) => (ready === 0 ? classes(count) : count === 1 ? "One more class" : `Another ${classes(count)}`);
    const leftOut = [
        held > 0 && `${others(held)} ${held === 1 ? "is" : "are"} on hold.`,
        missing > 0 && `${others(missing)} still ${missing === 1 ? "misses" : "miss"} a grade.`,
    ];

    return (
        <Row
            icon={Send}
            tone="primary"
            title={`${PERIOD_LABEL[period]} grades of ${classes(ready || held + missing)} are ${ready > 0 ? "ready to deploy" : "checked, but not deployed"}`}
            action={(
                <DeployAllButton
                    schoolYear={semester}
                    period={period}
                    size="sm"
                    placeholder={<Skeleton className="h-8 w-[7.5rem] shrink-0" />}
                    onDeployed={refreshDashboard}
                />
            )}
        >
            {about}
            {[waited, ...leftOut].filter(Boolean).join(" ")}
        </Row>
    );
}

const Requests = ({ semester, teachers, oldest, today, about }) => (
    <Row
        icon={FilePenLine}
        tone="sky"
        title={`${plural(teachers, "teacher asks", "teachers ask")} to correct grades`}
        action={<SemesterLink semester={semester} href={route("change-requests")}>Answer</SemesterLink>}
    >
        {about}
        The oldest request is from {day(oldest.slice(0, 10), today)}.
    </Row>
);

/** It stays on until the registrar turns it off, so this asks for it before enrollment opens and after it ended. */
const Scheduling = ({ semester, opens, departments, all, today, about }) => (
    <Row
        icon={CalendarCog}
        tone="amber"
        title={`Scheduling is still on for ${all ? "all departments" : new Intl.ListFormat("en", { type: "conjunction" }).format(departments)}`}
        action={<RowButton asChild><Link href={route("school-year", { open: "scheduling", settings: semester.id })}>Open settings</Link></RowButton>}
    >
        {about}
        {opens ? `Enrollment opens ${day(opens, today)}.` : "Enrollment has ended."} Program heads can still change the schedules.
    </Row>
);

const NoTeacher = ({ classes: count, students }) => (
    <Row
        icon={Presentation}
        tone="amber"
        title={`${classes(count)} ${count === 1 ? "has" : "have"} students but no teacher`}
        action={<ClassesWithoutTeacher trigger={<RowButton>See classes</RowButton>} />}
    >
        Nobody can give {count === 1 ? "its" : "their"} {plural(students, "student")} a grade.
    </Row>
);

const Unfinished = ({ classes: count, semesters, current }) => {
    // The years only when it takes them to tell these apart, also from the current semester.
    const needsYears = new Set(semesters.map((semester) => semester.start_year)).size > 1
        || semesters.some((semester) => semester.semester_name === current.semester_name);
    const name = needsYears ? semesterTitle : termName;

    return (
        <Row
            icon={History}
            tone="slate"
            title={`${classes(count)} of past semesters ${count === 1 ? "is" : "are"} not finished`}
            action={<UnfinishedClasses semesters={semesters} trigger={<RowButton>See classes</RowButton>} />}
        >
            Grades never submitted or never deployed: {semesters.map((semester) => `${semester.classes} in ${name(semester)}`).join(", ")}.
        </Row>
    );
};

const ROWS = { upload: Upload, no_dean: NoDean, deploy: Deploy, requests: Requests, scheduling: Scheduling, no_teacher: NoTeacher, unfinished: Unfinished };

/** What only the registrar can do something about, with the button to do it. A row leaves once it is done. */
export function Attention({ rows, semester, today, corner }) {
    return (
        <div className="relative">
            <Panel
                flush
                title="Needs your attention"
                aside={rows.length > 0 && (
                    <span className="flex h-[22px] min-w-[22px] items-center justify-center rounded-full bg-primary px-1.5 text-xs font-bold text-primary-foreground">{rows.length}</span>
                )}
            >
                {rows.length === 0 ? (
                    <div className="flex items-center gap-3.5 px-5 py-4">
                        <span aria-hidden="true" className={cn("flex size-[38px] shrink-0 items-center justify-center rounded-xl", TONES.emerald)}><CircleCheckBig className="size-5" /></span>
                        <div>
                            <p className="font-semibold leading-snug">Nothing is waiting for you</p>
                            <p className="text-[13px] text-muted-foreground">New requests and grades show up here by themselves.</p>
                        </div>
                    </div>
                ) : (
                    <ul className="divide-y">
                        {rows.map((row) => {
                            const RowOfType = ROWS[row.type];
                            // Of another semester than the one that is current.
                            const about = row.semester && row.semester.id !== semester.id && `${semesterTitle(row.semester)}. `;

                            return <RowOfType key={`${row.type} ${row.period ?? ""} ${row.semester?.id ?? ""}`} {...row} current={semester} today={today} about={about} />;
                        })}
                    </ul>
                )}
            </Panel>
            {corner}
        </div>
    );
}
