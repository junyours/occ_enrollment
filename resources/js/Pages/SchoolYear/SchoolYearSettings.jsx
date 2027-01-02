import { Accordion } from '@/Components/ui/accordion';
import { Button } from '@/Components/ui/button';
import { Drawer, DrawerContent, DrawerDescription, DrawerHeader, DrawerTitle } from '@/Components/ui/drawer';
import { Skeleton } from '@/Components/ui/skeleton';
import { useIsMobile } from '@/hooks/use-mobile';
import { termName } from '@/Lib/semester';
import { useGradeUpload } from '@/Pages/Grades/GradeUploadPanel';
import { router } from '@inertiajs/react';
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';
import { CalendarCog, Check, Flag, Loader2, MessageSquareHeart, Upload, UserRoundPlus, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { EnrollmentSettings } from './EnrollmentSettings';
import { GradeUploadSettings } from './GradeUploadSettings';
import { MakeCurrent } from './MakeCurrent';
import { SchedulingSettings, schedulingSummary } from './SchedulingSettings';
import { SettingsRow, StateBadge } from './SettingsRow';
import { compareSemesters, evaluationSummary, formatDate, getEnrollmentStatus, gradeUploadSummary, isEnabled, readinessChecks } from './schoolYearUtils';
import { TryAgain } from './TryAgain';

function readinessSummary(checks) {
    if (!checks) return { text: 'See what is ready first' };
    const waiting = checks.filter(({ ok }) => !ok).length;

    return waiting === 0
        ? { text: 'Everything is ready', tone: 'Open', label: 'Ready' }
        : { text: `${waiting} of ${checks.length} things are not ready yet`, tone: 'Paused', label: 'Not ready' };
}

/**
 * Everything the registrar sets for one semester, in a drawer: each setting is a line that says how
 * it stands, and opens to change it. `line` is the one to open first.
 */
export default function SchoolYearSettings({ schoolYear, current, open, line, onClose, onUpdated }) {
    const { id } = schoolYear;
    const isCurrent = isEnabled(schoolYear.is_current);
    const [opened, setOpened] = useState(line ?? (isCurrent || (current && compareSemesters(schoolYear, current) < 0) ? 'enrollment' : 'current'));
    const [departments, setDepartments] = useState(null);
    const [loadError, setLoadError] = useState(false);
    const [loads, setLoads] = useState(0);
    const [waiting, setWaiting] = useState(0);
    const [saved, setSaved] = useState(false);
    const [saveError, setSaveError] = useState('');
    // The enrollment dates while they are not saved, or null.
    const [newDates, setNewDates] = useState(null);
    const queue = useRef(Promise.resolve());
    const settings = useRef(null);
    const isMobile = useIsMobile();
    // Starts closed, because a drawer that is open from its first moment doesn't slide in.
    const [hasStarted, setHasStarted] = useState(false);
    useEffect(() => setHasStarted(true), []);

    // The card that opened it can be from a while ago.
    useEffect(() => {
        const controller = new AbortController();
        const options = { signal: controller.signal };
        setLoadError(false);

        Promise.all([
            axios.post(route('get.school-year', { id }), {}, options),
            axios.get(route('school-year.schedule-locks', { schoolYearId: id }), options),
        ])
            .then(([year, scheduling]) => {
                onUpdated(year.data);
                setDepartments(scheduling.data.departments);
            })
            .catch(() => {
                if (!controller.signal.aborted) setLoadError(true);
            });

        return () => controller.abort();
    }, [id, loads, onUpdated]);

    const upload = useGradeUpload(id);
    const uploads = upload.data?.periods ?? schoolYear.grade_upload;
    // So the card shows it too.
    useEffect(() => {
        if (upload.data) onUpdated({ id, grade_upload: upload.data.periods });
    }, [id, upload.data, onUpdated]);

    const readiness = useQuery({
        queryKey: ['semester-readiness', id],
        queryFn: async ({ signal }) => (await axios.get(route('school-year.readiness', { schoolYearId: id }), { signal })).data,
        enabled: open && !isCurrent,
        staleTime: 0,
    });
    const checks = readiness.data && readinessChecks({ ...readiness.data, likeName: readiness.data.like && `${termName(readiness.data.like)} ${readiness.data.like.start_year}–${readiness.data.like.end_year}` }, uploads);

    const reload = () => setLoads((count) => count + 1);

    // Saves one change after the other, in the order they were made, and shows in the footer how it
    // went. Gives back the response data, or null when it was not saved.
    const save = (request) => {
        setWaiting((count) => count + 1);
        setSaveError('');

        queue.current = queue.current.then(request).then(
            ({ data }) => {
                setSaved(true);
                return data;
            },
            (error) => {
                const message = Object.values(error.response?.data?.errors || {}).flat()[0] || error.response?.data?.message;
                setSaveError(message || 'This change was not saved. Please try again.');
                return null;
            },
        ).finally(() => setWaiting((count) => count - 1));

        return queue.current;
    };

    const pause = async (paused) => {
        onUpdated({ id, allow_enrollment: paused ? 0 : 1, enrollment_status: undefined });

        const data = await save(() => axios.patch(`/school-year/allow_enrollment/${id}`, { value: paused ? 0 : 1 }));
        if (data) onUpdated(data.schoolYear);
        else reload();
    };

    const changeDates = (change) => {
        const dates = { start_date: schoolYear.start_date, end_date: schoolYear.end_date, ...newDates, ...change };
        setNewDates(dates.start_date === schoolYear.start_date && dates.end_date === schoolYear.end_date ? null : dates);
        setSaveError('');
    };

    const saveDates = async () => {
        const { semester_id, start_year, end_year } = schoolYear;
        const data = await save(() => axios.patch(route('edit.school-year', { id }), { semester_id, start_year, end_year, ...newDates }));
        if (!data) return;
        onUpdated(data.schoolYear);
        setNewDates(null);
    };

    const makeCurrent = async () => {
        const data = await save(() => axios.patch(`/school-year/is_current/${id}`, { value: 1 }));
        if (!data) return;
        onUpdated(data.schoolYear);
        setOpened('enrollment');
    };

    const isSaving = waiting > 0;

    // Says whether it could close.
    const close = () => {
        if (isSaving) return false;
        if (newDates) {
            setOpened('enrollment');
            setSaveError('Save the new enrollment dates first, or cancel them.');
            return false;
        }
        // The menu shows the semesters too.
        if (saved) router.reload({ only: ['auth'] });
        onClose();
        return true;
    };

    // The windows and calendars that open from here lie on top of the drawer, not inside it. Closing
    // one of them must not close the drawer too. A click that closes one has already done so when the
    // drawer hears of it, so this looks when the mouse goes down.
    const pressedWithAnother = useRef(false);
    const lastFocused = useRef(null);
    useEffect(() => {
        if (!open) return undefined;
        const look = () => {
            pressedWithAnother.current = Boolean(document.querySelector(
                '[data-radix-popper-content-wrapper], [role="dialog"][data-state="open"], [role="alertdialog"][data-state="open"]',
            ));
        };
        // Their focus is lost when they close, and Tab would go on in the page behind the drawer.
        const goBack = (event) => {
            if (event.key !== 'Tab' || document.activeElement !== document.body) return;
            event.preventDefault();
            (lastFocused.current?.isConnected ? lastFocused.current : settings.current)?.focus();
        };
        document.addEventListener('pointerdown', look, true);
        document.addEventListener('keydown', goBack, true);

        return () => {
            document.removeEventListener('pointerdown', look, true);
            document.removeEventListener('keydown', goBack, true);
        };
    }, [open]);
    const isForAnother = ({ reason, event }) => (
        reason === 'focus-out'
        || (reason === 'escape-key' && event.defaultPrevented)
        || (reason === 'outside-press' && pressedWithAnother.current)
    );

    const currentLine = !isCurrent && (
        <SettingsRow value="current" icon={Flag} title="Make it current" {...readinessSummary(checks)}>
            <MakeCurrent schoolYear={schoolYear} current={current} checks={checks} query={readiness} onConfirm={makeCurrent} />
        </SettingsRow>
    );
    const isComing = !current || compareSemesters(schoolYear, current) > 0;
    const status = getEnrollmentStatus(schoolYear);

    return (
        <Drawer
            open={open && hasStarted}
            swipeDirection={isMobile ? 'down' : 'right'}
            showSwipeHandle={isMobile}
            onOpenChange={(next, details) => { if (!next && (isForAnother(details) || !close())) details.cancel(); }}
        >
            <DrawerContent
                // Starts on the settings themselves, or the Close button would be ringed right away.
                initialFocus={settings}
                className="data-[swipe-axis=y]:h-[92dvh] data-[swipe-axis=y]:max-h-[92dvh] data-[swipe-axis=x]:sm:w-[37.5rem]"
            >
                <DrawerHeader className="flex-row items-start justify-between gap-3 border-b px-6 pb-4 pt-4 text-left group-data-[swipe-axis=y]/drawer-popup:text-left">
                    <div className="min-w-0">
                        <div className="flex items-center gap-2.5">
                            <DrawerTitle className="text-xl font-semibold">{termName(schoolYear)}</DrawerTitle>
                            {isCurrent && <StateBadge tone="Open">Current</StateBadge>}
                        </div>
                        <DrawerDescription>Settings for school year {schoolYear.start_year}–{schoolYear.end_year}</DrawerDescription>
                    </div>
                    <Button type="button" variant="ghost" size="icon" aria-label="Close" disabled={isSaving} onClick={close} className="-mr-2 shrink-0">
                        <X className="size-4" aria-hidden="true" />
                    </Button>
                </DrawerHeader>

                <div
                    ref={settings}
                    tabIndex={-1}
                    className="min-h-0 flex-1 overflow-y-auto overscroll-contain focus:outline-none"
                    onFocus={({ target }) => { if (settings.current.contains(target)) lastFocused.current = target; }}
                >
                    <Accordion type="single" collapsible value={opened} onValueChange={setOpened}>
                        {/* First for the semester that comes next, and last for one that is over. */}
                        {isComing && currentLine}
                        <SettingsRow
                            value="enrollment"
                            icon={UserRoundPlus}
                            title="Enrollment"
                            text={`${formatDate(schoolYear.start_date)} – ${formatDate(schoolYear.end_date)}`}
                            tone={newDates ? 'Paused' : status}
                            label={newDates ? 'Not saved yet' : status}
                        >
                            <EnrollmentSettings
                                schoolYear={schoolYear}
                                newDates={newDates}
                                onChange={changeDates}
                                onSave={saveDates}
                                onCancel={() => { setNewDates(null); setSaveError(''); }}
                                onPause={pause}
                            />
                        </SettingsRow>
                        <SettingsRow value="scheduling" icon={CalendarCog} title="Scheduling" {...(departments ? schedulingSummary(departments) : { text: 'Whether program heads can change the schedules' })}>
                            {departments ? (
                                <SchedulingSettings schoolYearId={id} departments={departments} setDepartments={setDepartments} save={save} reload={reload} />
                            ) : loadError ? (
                                <TryAgain onClick={reload}>The departments could not be loaded.</TryAgain>
                            ) : (
                                <div role="status" aria-label="Loading the departments"><Skeleton className="h-64 w-full rounded-lg" /></div>
                            )}
                        </SettingsRow>
                        <SettingsRow value="grades" icon={Upload} title="Grade upload" {...gradeUploadSummary(uploads)}>
                            <GradeUploadSettings schoolYear={schoolYear} query={upload} />
                        </SettingsRow>
                        <SettingsRow icon={MessageSquareHeart} title="Student evaluation" {...evaluationSummary(schoolYear)} />
                        {!isComing && currentLine}
                    </Accordion>
                </div>

                <div className="flex shrink-0 items-center justify-between gap-3 border-t px-6 py-3">
                    <div className="min-w-0 flex-1 text-[13px] text-muted-foreground" role="status">
                        {isSaving ? <span className="flex items-center gap-1.5"><Loader2 className="size-3.5 animate-spin" aria-hidden="true" />Saving…</span>
                            : saveError ? <span className="text-destructive">{saveError}</span>
                                : newDates ? 'The new enrollment dates are not saved yet.'
                                    : saved ? <span className="flex items-center gap-1.5 text-emerald-700 dark:text-emerald-400"><Check className="size-3.5" aria-hidden="true" />Saved</span>
                                        : 'Changes save immediately.'}
                    </div>
                    <Button type="button" variant="outline" disabled={isSaving} onClick={close}>Done</Button>
                </div>
            </DrawerContent>
        </Drawer>
    );
}
