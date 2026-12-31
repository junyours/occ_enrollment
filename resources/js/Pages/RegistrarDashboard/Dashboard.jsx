import { Link, usePage } from "@inertiajs/react";
import { CalendarPlus } from "lucide-react";
import { CardSeasonCorner, DashboardSeasonScene } from "@/Components/Season/SeasonArt";
import SeasonGreeting from "@/Components/Season/SeasonGreeting";
import { Button } from "@/Components/ui/button";
import { useFreshDashboard } from "@/hooks/use-fresh-dashboard";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { formatName } from "@/Lib/InfoUtils";
import { semesterTitle } from "@/Lib/semester";
import { formatDay, greeting, schoolHour } from "@/Pages/InstructorDashboard/dashboardUtils";
import { Attention } from "./Partials/Attention";
import { ComingUp } from "./Partials/ComingUp";
import { Enrollment } from "./Partials/Enrollment";
import { FindStudent } from "./Partials/FindStudent";
import { GradeSteps } from "./Partials/GradeSteps";
import { NextSemester } from "./Partials/NextSemester";

const NoSemester = () => (
    <div className="flex flex-col items-center rounded-xl border border-dashed px-6 py-16 text-center">
        <CalendarPlus aria-hidden="true" className="size-10 text-muted-foreground/50" />
        <p className="mt-3 text-sm font-medium">No current semester</p>
        <p className="mt-1 max-w-sm text-sm text-muted-foreground">Add one on the School Year page and make it the current one. Its numbers show up here.</p>
        <Button asChild variant="outline" size="sm" className="mt-4"><Link href={route("school-year")}>School Year</Link></Button>
    </div>
);

export default function Dashboard({ dashboard }) {
    useFreshDashboard();

    const { user } = usePage().props.auth;
    const { now, semester } = dashboard;
    // `now` is school time, so its date is the school's today.
    const today = now.slice(0, 10);
    const name = formatName({ first_name: user.first_name }, { defaultValue: "" });

    return (
        <div className="space-y-5 pb-8">
            <div className="relative isolate flex flex-wrap items-center justify-between gap-x-6 gap-y-4">
                {/* Beside the search bar, standing on the first card, with its sides faded out. */}
                <DashboardSeasonScene className="-bottom-5 right-[27rem] -z-10 [mask-image:linear-gradient(to_right,transparent,black_16%,black_84%,transparent)]" />
                <div>
                    <SeasonGreeting
                        className="text-2xl font-semibold tracking-tight"
                        firstName={name}
                        fallback={`${greeting(schoolHour(now))}${name ? `, ${name}` : ""}`}
                    />
                    <p className="text-sm text-muted-foreground">
                        {formatDay(today, { weekday: "long", month: "long", year: "numeric" })}
                        {semester && <> · <span className="whitespace-nowrap">{semesterTitle(semester)}</span></>}
                    </p>
                </div>
                <FindStudent className="w-full sm:w-96" />
            </div>

            {semester ? (
                <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_24rem]">
                    <div className="grid min-w-0 gap-5">
                        <Attention rows={dashboard.attention} semester={semester} today={today} corner={<CardSeasonCorner />} />
                        <GradeSteps grades={dashboard.grades} semester={semester} />
                    </div>
                    <div className="grid min-w-0 items-start gap-5 lg:grid-cols-2 xl:grid-cols-1">
                        <Enrollment enrollment={dashboard.enrollment} />
                        <NextSemester next={dashboard.next} semester={semester} enrollment={dashboard.enrollment} />
                        <ComingUp dates={dashboard.coming_up} semester={semester} today={today} className="lg:col-span-2 xl:col-span-1" />
                    </div>
                </div>
            ) : <NoSemester />}
        </div>
    );
}

// The search bar has the corner where the other dashboards show the season's scene.
Dashboard.layout = (page) => <AuthenticatedLayout title="Dashboard" seasonal seasonScene={false} children={page} />;
