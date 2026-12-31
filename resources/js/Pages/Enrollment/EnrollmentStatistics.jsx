import { useState } from 'react'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import axios from 'axios';
import { usePage } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import { Tabs, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import { AlertCircle, RefreshCw, Users } from "lucide-react";
import { useQuery } from '@tanstack/react-query';
import { semesterName } from '@/Lib/semester';
import { cn } from '@/Lib/Utils';
import EnrollmentStatisticsSkeleton from './Skeleton/EnrollmentStatisticsSkeleton';
import { countPlaces } from './StatisticsPartials/counts';
import { EnrolledPerDay } from './StatisticsPartials/EnrolledPerDay';
import { Genders } from './StatisticsPartials/Genders';
import { ProgramsTable } from './StatisticsPartials/ProgramsTable';
import { SectionsMap } from './StatisticsPartials/SectionsMap';
import { StudentTypes } from './StatisticsPartials/StudentTypes';
import { Tiles } from './StatisticsPartials/Tiles';
import { TotalSoFar } from './StatisticsPartials/TotalSoFar';

const ALL = 'all';

const NobodyEnrolled = ({ program }) => (
    <div className="flex flex-col items-center rounded-xl border border-dashed px-6 py-16 text-center">
        <Users aria-hidden="true" className="size-10 text-muted-foreground/50" />
        <p className="mt-3 text-sm font-medium">No one is enrolled{program && ` in ${program}`} this semester.</p>
    </div>
);

const LoadError = ({ onRetry }) => (
    <div role="alert" className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-destructive/30 bg-destructive/5 p-4">
        <p className="flex items-start gap-2 text-sm">
            <AlertCircle className="mt-0.5 size-4 shrink-0 text-destructive" aria-hidden="true" />
            We couldn't load the statistics. Check your connection, then try again.
        </p>
        <Button type="button" variant="outline" size="sm" onClick={onRetry}><RefreshCw aria-hidden="true" />Try again</Button>
    </div>
);

export default function EnrollmentStatistics({ schoolYear, hide }) {
    const { semester } = usePage().props.auth;

    const [picked, setPicked] = useState(ALL);

    const { data, isError, refetch } = useQuery({
        queryKey: ['enrollment.statistics', schoolYear.id],
        queryFn: async () => (await axios.post(route('get.enrollment.statistics'), { schoolYearId: schoolYear.id })).data,
    })

    // The School Year page has a title of its own above these numbers.
    const title = !hide && <h2 className="text-xl font-bold tracking-tight">{semesterName(semester)}</h2>;

    if (!data) {
        return (
            <div className='space-y-4'>
                <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 empty:hidden">
                    {title}
                    {!isError && <Skeleton className="h-9 w-full rounded-lg sm:w-96" />}
                </div>
                {isError ? <LoadError onRetry={() => refetch()} /> : <EnrollmentStatisticsSkeleton />}
            </div>
        )
    }

    // The registrar gets every program, the others the ones of their department.
    const every = data.programs;
    const program = every.length === 1 ? every[0] : every.find(({ id }) => String(id) === picked);
    const programs = program ? [program] : every;
    const total = countPlaces(programs.flatMap(({ sections }) => sections)).students;

    // A short table or list goes above the student types and genders. Beside them it leaves a hole.
    const isShort = program ? new Set(program.sections.map(({ year }) => year)).size < 3 : every.length < 6;

    return (
        <div className='space-y-4'>
            <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 empty:hidden">
                {title}
                {every.length > 1 ? (
                    <Tabs value={program ? picked : ALL} onValueChange={setPicked}>
                        <TabsList className="h-auto flex-wrap justify-start">
                            <TabsTrigger value={ALL}>All</TabsTrigger>
                            {every.map(({ id, abbreviation }) => (
                                <TabsTrigger key={id} value={String(id)}>{abbreviation}</TabsTrigger>
                            ))}
                        </TabsList>
                    </Tabs>
                ) : program && (
                    <p className="font-medium text-muted-foreground">{program.name}</p>
                )}
            </div>

            {total === 0 ? <NobodyEnrolled program={every.length > 1 && program?.abbreviation} /> : (
                <>
                    <Tiles programs={programs} statistics={data} total={total} />
                    <div className={cn('grid gap-4', !isShort && 'min-[1400px]:grid-cols-[minmax(0,1fr)_380px]')}>
                        {program
                            ? <SectionsMap sections={program.sections} />
                            : <ProgramsTable programs={every} statistics={data} onPick={(id) => setPicked(String(id))} />}
                        <div className={cn('grid gap-4 lg:grid-cols-2', !isShort && 'min-[1400px]:grid-cols-1 min-[1400px]:grid-rows-[auto_1fr]')}>
                            <StudentTypes programs={programs} />
                            <Genders programs={programs} />
                        </div>
                    </div>
                    <div className="grid gap-4 lg:grid-cols-2">
                        <EnrolledPerDay programs={programs} every={every} />
                        <TotalSoFar programs={programs} statistics={data} />
                    </div>
                </>
            )}
        </div>
    )
}

EnrollmentStatistics.layout = (page) => <AuthenticatedLayout title="Enrollment Statistics">{page}</AuthenticatedLayout>;
