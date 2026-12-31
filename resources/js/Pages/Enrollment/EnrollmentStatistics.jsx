import React, { useEffect, useMemo, useState } from 'react'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import axios from 'axios';
import { usePage } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Tabs, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/Components/ui/card';
import { ChartContainer, ChartLegend, ChartLegendContent, ChartTooltip, ChartTooltipContent } from '@/Components/ui/chart';
import { Area, AreaChart, Bar, BarChart, CartesianGrid, Cell, LabelList, Line, LineChart, XAxis, YAxis } from 'recharts';
import { PageTitle } from '@/Components/ui/PageTitle';
import { AlertCircle, RefreshCw, UserCheck, Users } from "lucide-react";
import { useQuery } from '@tanstack/react-query';
import { semesterName } from '@/Lib/semester';
import EnrollmentStatisticsSkeleton from './Skeleton/EnrollmentStatisticsSkeleton';

const studentTypeChartConfig = {
    Freshman: { color: "#FFD700" },  // Yellow
    Old: { color: "#8A2BE2" },       // Purple
    Returnee: { color: "#20B2AA" },  // Greenish
    Transferee: { color: "#FF1493" } // Pink
};

const genderStatChartConfig = {
    male: { label: "Male", color: "#007BFF" }, // Blue
    female: { label: "Female", color: "#FF69B4" }, // Pink
};

const chartConfig = {
    total_students: {
        label: "Total",
        color: "hsl(var(--chart-1))",
    },
}


const getStudentTypeData = (reports, selectedCourse) => {
    if (!reports || !Array.isArray(reports)) return [];

    const filteredCourses = reports
        .filter(course => course.id == selectedCourse || selectedCourse == 0);

    const studentTypeTotals = filteredCourses.reduce(
        (totals, course) => ({
            Freshman: totals.Freshman + (course.freshman_count || 0),
            Old: totals.Old + (course.old_count || 0),
            Returnee: totals.Returnee + (course.returnee_count || 0),
            Transferee: totals.Transferee + (course.transferee_count || 0),
        }),
        { Freshman: 0, Old: 0, Returnee: 0, Transferee: 0 }
    );

    return Object.entries(studentTypeTotals).map(([name, count]) => ({ name, count }));
};

const getGenderStatisticsData = (reports, selectedCourse) => {
    if (!reports || !Array.isArray(reports)) return [];

    const filteredCourses = reports
        .filter(course => course.id == selectedCourse || selectedCourse == 0);

    const genderTotals = filteredCourses.reduce(
        (totals, course) => ({
            "1st Year": {
                Male: (totals["1st Year"]?.Male || 0) + (course.first_year_male_count || 0),
                Female: (totals["1st Year"]?.Female || 0) + (course.first_year_female_count || 0),
            },
            "2nd Year": {
                Male: (totals["2nd Year"]?.Male || 0) + (course.second_year_male_count || 0),
                Female: (totals["2nd Year"]?.Female || 0) + (course.second_year_female_count || 0),
            },
            "3rd Year": {
                Male: (totals["3rd Year"]?.Male || 0) + (course.third_year_male_count || 0),
                Female: (totals["3rd Year"]?.Female || 0) + (course.third_year_female_count || 0),
            },
            "4th Year": {
                Male: (totals["4th Year"]?.Male || 0) + (course.fourth_year_male_count || 0),
                Female: (totals["4th Year"]?.Female || 0) + (course.fourth_year_female_count || 0),
            }
        }),
        {
            "1st Year": { Male: 0, Female: 0 },
            "2nd Year": { Male: 0, Female: 0 },
            "3rd Year": { Male: 0, Female: 0 },
            "4th Year": { Male: 0, Female: 0 }
        }
    );

    return Object.entries(genderTotals).map(([year, { Male, Female }]) => ({
        year,
        male: Male,
        female: Female
    }));
};

const getEnrollmentStatisticsData = (reports, selectedCourse) => {
    if (!reports || !Array.isArray(reports)) return [];

    const filteredCourses = reports
        .filter(course => course.id == selectedCourse || selectedCourse == 0);

    const enrollmentTotals = filteredCourses.reduce((totals, course) => {
        course.year_section.forEach(entry => {
            const date = entry.date_enrolled;
            totals[date] = (totals[date] || 0) + entry.total_students;
        });

        return totals;
    }, {});

    // Each program brings its own dates, so together they still have to be put in order.
    return Object.entries(enrollmentTotals).sort(([a], [b]) => a.localeCompare(b)).map(([date, totalStudents]) => ({
        date,
        total_students: totalStudents
    }));
};

const AnimatedCount = ({ target }) => {
    const [count, setCount] = useState(() => {
        return Number(localStorage.getItem("total")) || 0; // Load last count
    });

    useEffect(() => {
        const prevTotal = Number(localStorage.getItem("total")) || 0; // Get last count
        const difference = target - prevTotal;
        const duration = 450;
        const stepTime = 30;
        const steps = Math.ceil(duration / stepTime);
        let step = 0;

        if (difference !== 0) {
            const timer = setInterval(() => {
                step++;
                const progress = step / steps;
                const currentValue = Math.round(prevTotal + difference * progress);

                if (step >= steps) {
                    setCount(target);
                    localStorage.setItem("total", target); // Save to localStorage
                    clearInterval(timer);
                } else {
                    setCount(currentValue);
                }
            }, stepTime);

            return () => clearInterval(timer);
        }
    }, [target]);

    return <span className="text-md sm:text-4xl font-bold">{count}</span>;
};

const EnrolledCard = ({ totalEnrolled }) => {
    return (
        <Card className="items-center flex flex-col justify-center">
            {/* <div> */}
            <CardHeader className="flex items-center justify-between">
                <CardTitle>Total Enrolled</CardTitle>
                <UserCheck className="w-6 h-6 text-gray-500" />
            </CardHeader>

            <CardContent className="flex flex-col items-center gap-2 pt-4">
                <AnimatedCount target={totalEnrolled} />
                <span className="text-gray-500 text-sm">students enrolled</span>
            </CardContent>
            {/* </div> */}
        </Card>
    );
};

const NobodyEnrolled = ({ program }) => (
    <div className="flex flex-col items-center rounded-xl border border-dashed px-6 py-16 text-center">
        <Users aria-hidden="true" className="size-10 text-muted-foreground/50" />
        <p className="mt-3 text-sm font-medium">No one is enrolled{program && ` in ${program}`} this semester.</p>
    </div>
);

export default function EnrollmentStatistics({ schoolYear, hide }) {
    const { user, semester } = usePage().props.auth;

    const [selectedCourse, setSelectedCourse] = useState(0);

    const { data, isError, refetch } = useQuery({
        queryKey: ['enrollment.statistics', schoolYear.id],
        queryFn: async () => (await axios.post(route('get.enrollment.statistics'), { schoolYearId: schoolYear.id })).data,
    })

    // The School Year page has a title of its own above these numbers.
    const title = !hide && <PageTitle align="center">{semesterName(semester)}</PageTitle>;

    if (!data) {
        return (
            <div className='space-y-4'>
                {title}
                {isError ? (
                    <div role="alert" className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-destructive/30 bg-destructive/5 p-4">
                        <p className="flex items-start gap-2 text-sm">
                            <AlertCircle className="mt-0.5 size-4 shrink-0 text-destructive" aria-hidden="true" />
                            We couldn't load the statistics. Check your connection, then try again.
                        </p>
                        <Button type="button" variant="outline" size="sm" onClick={() => refetch()}><RefreshCw aria-hidden="true" />Try again</Button>
                    </div>
                ) : (
                    <EnrollmentStatisticsSkeleton />
                )}
            </div>
        )
    }

    // The registrar sees every program, the others the ones of their department.
    const reports = user.user_role == 'registrar' ? data.coursesReports : data.coursesReports?.department?.course ?? [];
    const selected = reports.filter((course) => selectedCourse == 0 || course.id == selectedCourse);
    const totalEnrolled = selected.reduce((total, course) => total + course.enrolled_student_count, 0);

    const selectCourse = (value) => {
        setSelectedCourse(value)
    }

    const programs = reports.length > 1 ? (
        <Tabs value={selectedCourse} onValueChange={(value) => selectCourse(value)} defaultValue="">
            <TabsList className="h-auto flex-wrap justify-start">
                <TabsTrigger value={0}>
                    All
                </TabsTrigger>
                {reports.map((course, index) => (
                    <TabsTrigger key={index} value={String(course.id)}>
                        {course.course_name_abbreviation}
                    </TabsTrigger>
                ))}
            </TabsList>
        </Tabs>
    ) : reports[0] && (
        <PageTitle align="center" size="md" className="">{reports[0].course_name}</PageTitle>
    );

    if (totalEnrolled === 0) {
        return (
            <div className='space-y-4'>
                {title}
                {programs}
                <NobodyEnrolled program={selectedCourse != 0 && selected[0].course_name_abbreviation} />
            </div>
        )
    }

    return (
        <div className='space-y-4'>
            {title}
            {programs}
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 w-full">
                <EnrolledCard totalEnrolled={totalEnrolled} />
                <Card>
                    <CardHeader>
                        <CardTitle>Student Types</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <ChartContainer config={studentTypeChartConfig}>
                            <BarChart
                                width={600}
                                height={300}
                                data={getStudentTypeData(reports, selectedCourse)}
                                margin={{ top: 20 }}
                            >
                                <CartesianGrid strokeDasharray="3 3" />
                                <XAxis dataKey="name" />
                                <ChartTooltip content={<ChartTooltipContent hideIndicator={true} />} />
                                <Bar dataKey="count" radius={8}>
                                    <LabelList dataKey="count" position="top" fontSize={14} />
                                    {getStudentTypeData(reports, selectedCourse).map((entry) => (
                                        <Cell key={entry.name} fill={studentTypeChartConfig[entry.name]?.color || "#000"} />
                                    ))}
                                </Bar>
                            </BarChart>
                        </ChartContainer>
                    </CardContent>
                </Card>

                <Card className="">
                    <CardHeader>
                        <CardTitle>Gender Statistics</CardTitle>
                    </CardHeader>
                    <CardContent className="p-3 pb-2 pt-0">
                        <ChartContainer config={genderStatChartConfig}>
                            <BarChart width={600} height={300} data={getGenderStatisticsData(reports, selectedCourse)}>
                                <CartesianGrid vertical={false} />
                                <XAxis
                                    dataKey="year"
                                    tickLine={false}
                                    tickMargin={10}
                                    axisLine={false}
                                    tickFormatter={(value) => value.slice(0, 3)}
                                />
                                <ChartTooltip content={<ChartTooltipContent hideLabel />} />
                                <ChartLegend content={<ChartLegendContent />} />

                                {/* Male Bar */}
                                <Bar dataKey="male" stackId="a" fill="var(--color-male)" radius={[0, 0, 4, 4]}>
                                    <LabelList dataKey="male" position="insideTop" fill="hsl(var(--male-label-color))" />
                                </Bar>

                                {/* Female Bar */}
                                <Bar dataKey="female" stackId="a" fill="var(--color-female)" radius={[4, 4, 0, 0]}>
                                    <LabelList dataKey="female" position="center" fill="hsl(var(--female-label-color))" />
                                </Bar>
                            </BarChart>
                        </ChartContainer>
                    </CardContent>
                </Card>
                <Card className="col-span-full">
                    <CardHeader>
                        <CardTitle>Enrollment Timeline</CardTitle>
                    </CardHeader>
                    <CardContent className="px-2 sm:p-6">
                        <ChartContainer config={chartConfig} className="aspect-auto h-[250px] w-full">
                            <AreaChart
                                accessibilityLayer
                                data={getEnrollmentStatisticsData(reports, selectedCourse)}
                                margin={{
                                    left: 12,
                                    right: 12,
                                }}
                                className='overflow-visible'
                            >
                                <CartesianGrid vertical={false} />
                                <YAxis
                                    width={20}
                                    tickCount={5}
                                />
                                <XAxis
                                    dataKey="date"
                                    tickLine={false}
                                    axisLine={false}
                                    tickMargin={8}

                                    // As many dates as fit: a semester can have more than 40.
                                    interval="preserveStart"
                                    minTickGap={12}
                                    tickFormatter={(value) => {
                                        const date = new Date(value);
                                        return date.toLocaleDateString("en-US", {
                                            month: "short",
                                            day: "numeric",
                                        });
                                    }}
                                />

                                <ChartTooltip
                                    content={
                                        <ChartTooltipContent
                                            className="w-[150px]"
                                            nameKey="total_students" // Ensure this matches your data structure
                                            labelFormatter={(value) => {
                                                return new Date(value).toLocaleDateString("en-US", {
                                                    month: "short",
                                                    day: "numeric",
                                                    year: "numeric",
                                                });
                                            }}
                                        />
                                    }
                                />
                                <Area
                                    dataKey="total_students" // This ensures it maps to your data correctly
                                    type="monotone"
                                    stroke={chartConfig.total_students.color} // Corrected color reference
                                    strokeWidth={2}
                                    dot={false}
                                    fillOpacity={0.3}
                                />
                            </AreaChart>
                        </ChartContainer>
                    </CardContent>
                </Card>
            </div>
        </div>
    )
}

EnrollmentStatistics.layout = (page) => <AuthenticatedLayout title="Enrollment Statistics">{page}</AuthenticatedLayout>;
