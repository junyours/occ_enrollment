import { Link } from '@inertiajs/react';
import { Skeleton } from '@/Components/ui/skeleton';
import { useSchoolYearStore } from '@/Components/useSchoolYearStore';
import { GradeUploadControls, MidtermDeployButton, midtermDeployText, uploadDetail } from '@/Pages/Grades/GradeUploadPanel';
import { LABEL } from '@/Pages/Grades/gradeUpload';
import { TryAgain } from './TryAgain';

const Item = ({ title, text, children }) => (
    <li className="flex flex-wrap items-center gap-x-3 gap-y-2.5 px-4 py-3">
        <div className="min-w-0 flex-1 basis-56">
            <p className="text-sm font-medium">{title}</p>
            <p className="text-[13px] leading-5 text-muted-foreground">{text}</p>
        </div>
        {children}
    </li>
);

/** When instructors can upload their grades. The same as on the Grade Submission page, for this semester. */
export function GradeUploadSettings({ schoolYear, query }) {
    const openOn = useSchoolYearStore((store) => store.openOn);
    const { data } = query;

    if (!data) {
        return query.isError
            ? <TryAgain onClick={() => query.refetch()}>The grade upload dates could not be loaded.</TryAgain>
            : <div role="status" aria-label="Loading the grade upload dates"><Skeleton className="h-52 w-full rounded-lg" /></div>;
    }

    return (
        <>
            <ul className="divide-y rounded-lg border bg-card">
                {Object.entries(LABEL).map(([period, label]) => (
                    <Item key={period} title={label} text={uploadDetail(data.periods[period], data.time_zone)}>
                        <GradeUploadControls schoolYearId={schoolYear.id} period={period} data={data} />
                    </Item>
                ))}
                <Item title="Midterm deployment" text={midtermDeployText(data.midterm_deploy)}>
                    <MidtermDeployButton schoolYearId={schoolYear.id} setting={data.midterm_deploy} />
                </Item>
            </ul>
            <p className="mt-3 text-[13px] text-muted-foreground">
                See who has submitted on the <Link href={route('verified-grades')} onClick={() => openOn(schoolYear)} className="font-medium text-primary underline underline-offset-4 hover:no-underline">Grade Submission</Link> page.
            </p>
        </>
    );
}
