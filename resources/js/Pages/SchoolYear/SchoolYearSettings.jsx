import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Skeleton } from '@/Components/ui/skeleton';
import { Switch } from '@/Components/ui/switch';
import { semesterName } from '@/Lib/semester';
import axios from 'axios';
import { Check, Loader2, Settings2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Link } from '@inertiajs/react';
import { EnrollmentSettings } from './EnrollmentSettings';
import { SchedulingSettings } from './SchedulingSettings';
import { SettingsSection } from './SettingsSection';
import { gradeUploadDetail, gradeUploadLabel, isEnabled } from './schoolYearUtils';

// Grade upload opens and closes on dates set on the Grade Submission page.
const gradeUploads = [
    { period: 'midterm', label: 'Midterm' },
    { period: 'final', label: 'Final' },
];

const GREEN = 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-300';

const SettingsSkeleton = () => (
    <div className="divide-y" role="status" aria-label="Loading the settings">
        {[0, 3, 1, 0].map((rows, index) => (
            <div key={index} className="py-5">
                <div className="flex items-start justify-between gap-4">
                    <div className="space-y-2"><Skeleton className="h-4 w-32" /><Skeleton className="h-3.5 w-60 max-w-full" /></div>
                    <Skeleton className="h-5 w-16 rounded-full" />
                </div>
                {rows > 0 && <Skeleton className="mt-4 w-full rounded-lg" style={{ height: `${rows * 4.5}rem` }} />}
            </div>
        ))}
    </div>
);

function SchoolYearSettings({ schoolYearId, open, setOpen, onUpdated, onEditDates }) {
    const [schoolYear, setSchoolYear] = useState(null);
    const [departments, setDepartments] = useState([]);
    const [loadError, setLoadError] = useState('');
    const [loads, setLoads] = useState(0);
    const [waiting, setWaiting] = useState(0);
    const [saved, setSaved] = useState(false);
    const [saveError, setSaveError] = useState('');
    const queue = useRef(Promise.resolve());

    useEffect(() => {
        const controller = new AbortController();
        const options = { signal: controller.signal };
        setLoadError('');

        Promise.all([
            axios.post(route('get.school-year', { id: schoolYearId }), {}, options),
            axios.get(route('school-year.schedule-locks', { schoolYearId }), options),
        ])
            .then(([year, scheduling]) => {
                setSchoolYear(year.data);
                setDepartments(scheduling.data.departments);
            })
            .catch((error) => {
                if (!controller.signal.aborted) setLoadError(error.response?.data?.message || 'The settings could not be loaded. Please try again.');
            });

        return () => controller.abort();
    }, [schoolYearId, loads]);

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

    const set = async (field, enabled) => {
        setSchoolYear((current) => ({ ...current, [field]: enabled ? 1 : 0, enrollment_status: undefined }));

        const data = await save(() => axios.patch(`/school-year/${field}/${schoolYearId}`, { value: enabled ? 1 : 0 }));
        if (!data) return reload();
        setSchoolYear((current) => ({ ...current, ...data.schoolYear }));
        onUpdated(data.schoolYear);
    };

    const isSaving = waiting > 0;
    const close = (event) => { if (isSaving) event.preventDefault(); };
    const isCurrent = isEnabled(schoolYear?.is_current);

    return (
        <Dialog open={open} onOpenChange={(next) => { if (!isSaving) setOpen(next); }}>
            <DialogContent
                className="flex max-h-[90dvh] w-[calc(100%_-_2rem)] flex-col gap-0 p-0 sm:max-w-[540px]"
                onEscapeKeyDown={close}
                onPointerDownOutside={close}
            >
                <DialogHeader className="border-b px-6 py-5">
                    <DialogTitle className="flex items-center gap-2 text-xl max-sm:justify-center">
                        <Settings2 className="h-5 w-5 text-muted-foreground" aria-hidden="true" />
                        Semester Settings
                    </DialogTitle>
                    <DialogDescription>{schoolYear ? semesterName(schoolYear) : 'Loading…'}</DialogDescription>
                </DialogHeader>

                <div className="min-h-0 flex-1 overflow-y-auto px-6">
                    {loadError ? (
                        <div className="my-5 space-y-3 rounded-lg border border-destructive/20 bg-destructive/5 p-4">
                            <p className="text-sm text-destructive" role="alert">{loadError}</p>
                            <Button type="button" variant="outline" size="sm" onClick={reload}>Try Again</Button>
                        </div>
                    ) : !schoolYear ? <SettingsSkeleton /> : (
                        <div className="divide-y">
                            <SettingsSection
                                title="Current semester"
                                text={isCurrent ? 'The active term, whatever the enrollment dates are.' : 'Making it current replaces the one that is current now.'}
                                aside={isCurrent
                                    ? <Badge variant="outline" className={GREEN}>Current</Badge>
                                    : <Button type="button" size="sm" variant="outline" className="shrink-0" onClick={() => set('is_current', true)}>Make it current</Button>}
                            />
                            <SchedulingSettings schoolYearId={schoolYearId} departments={departments} setDepartments={setDepartments} save={save} reload={reload} />
                            <EnrollmentSettings schoolYear={schoolYear} onPause={(paused) => set('allow_enrollment', !paused)} onEditDates={() => onEditDates(schoolYear)} />
                            <SettingsSection
                                title="Student evaluation"
                                text="Enable student evaluation."
                                aside={<Switch aria-label="Student evaluation" className="mt-0.5" checked={isEnabled(schoolYear.evaluating)} onCheckedChange={(checked) => set('evaluating', checked)} />}
                            />
                            <SettingsSection
                                title="Grade upload"
                                text="Opens and closes on the dates set on the Grade Submission page."
                                aside={<Button asChild size="sm" variant="outline" className="shrink-0"><Link href={route('verified-grades')}>Set dates</Link></Button>}
                            >
                                <ul className="mt-3 divide-y rounded-lg border bg-card">
                                    {gradeUploads.map(({ period, label }) => {
                                        const upload = schoolYear.grade_upload?.[period];

                                        return (
                                            <li key={period} className="flex items-center justify-between gap-4 px-4 py-3">
                                                <div>
                                                    <p className="text-sm font-medium">{label}</p>
                                                    <p className="text-[13px] leading-5 text-muted-foreground">{gradeUploadDetail(upload)}</p>
                                                </div>
                                                <Badge variant="outline" className={upload?.status === 'open' ? GREEN : 'text-muted-foreground'}>{gradeUploadLabel(upload)}</Badge>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </SettingsSection>
                        </div>
                    )}
                </div>

                <DialogFooter className="flex-row items-center justify-between gap-3 border-t px-6 py-4 sm:justify-between">
                    <div className="min-w-0 flex-1 text-xs text-muted-foreground" role="status">
                        {isSaving ? <span className="flex items-center gap-1.5"><Loader2 className="h-3.5 w-3.5 animate-spin" aria-hidden="true" />Saving…</span>
                            : saveError ? <span className="text-destructive">{saveError}</span>
                                : saved ? <span className="flex items-center gap-1.5 text-emerald-700 dark:text-emerald-400"><Check className="h-3.5 w-3.5" aria-hidden="true" />Saved</span>
                                    : 'Changes save immediately.'}
                    </div>
                    <Button type="button" variant="outline" disabled={isSaving} onClick={() => setOpen(false)}>Done</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export default SchoolYearSettings;
