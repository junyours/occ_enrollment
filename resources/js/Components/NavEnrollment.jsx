import { Link, usePage } from "@inertiajs/react";
import {
    BookOpen,
    CalendarX2,
    ChartColumn,
    DoorClosed,
    GraduationCap,
    LayoutDashboard,
    NotebookText,
    RotateCcw,
    User,
    UserCheck,
    Users,
} from "lucide-react";
import { cn } from "@/Lib/Utils";
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from "@/Components/ui/sidebar";
import { NavGroupTabs } from "./NavGroupTabs";
import { SemesterSwitch } from "./SemesterSwitch";

function getPath(url) {
    return new URL(url, "http://localhost").pathname.replace(/\/+$/, "") || "/";
}

export function NavEnrollment() {
    const { props, url } = usePage();
    const { user, courses = [], semester, semesters } = props.auth;
    const { setOpenMobile, expanded } = useSidebar();

    // Only the registrar, program heads and evaluators get one (HandleInertiaRequests).
    if (!semester) return null;

    const pathname = getPath(url);
    // Each link names its semester, so the Back button or a second tab can't mix them up.
    const inSemester = { semester: semester.id };
    const statistics = { name: "Enrollment Statistics", route: "enrollment.statistics", params: inSemester, icon: ChartColumn };
    const overlapping = { name: "Overlapping Classes", route: "enrollment.overlapping-classes", params: inSemester, icon: CalendarX2 };
    const regular = { name: "Regular Students", route: "enrollment.regular-students", params: inSemester, icon: Users };
    const retake = { name: "Subjects to Take Again", route: "enrollment.subjects-to-retake", params: inSemester, icon: RotateCcw };
    const programs = courses.map((course) => ({
        name: course.course_name_abbreviation,
        route: "enrollment.view",
        params: { id: course.hashed_course_id, ...inSemester },
        icon: BookOpen,
        course: true,
    }));
    const schedules = user.user_role === "program_head" ? [
        { name: "Rooms", tooltip: "Room Schedules", route: "enrollment.room-schedules", params: inSemester, icon: DoorClosed },
        { name: "Faculty", tooltip: "Faculty Schedules", route: "enrollment.faculties-schedules", params: inSemester, icon: User },
        { name: "Subjects", tooltip: "Subject Schedules", route: "enrollment.subjects-schedules", params: inSemester, icon: NotebookText },
        { name: "Assign Instructors", route: "enrollment.assign-instructors", params: inSemester, icon: UserCheck },
    ] : [];

    function isOpen(item) {
        const itemPath = getPath(route(item.route, item.params));
        return pathname === itemPath || pathname.startsWith(`${itemPath}/`);
    }

    // Another semester opens on the same page, or on its statistics from outside these pages.
    const openItem = [statistics, ...programs, ...schedules, regular, retake, overlapping].find(isOpen) ?? statistics;

    function renderItem(item) {
        const href = route(item.route, item.params);
        const isActive = isOpen(item);

        return (
            <SidebarMenuItem key={href}>
                <SidebarMenuButton
                    tooltip={item.tooltip || item.name}
                    isActive={isActive}
                    className={cn(
                        "h-9 gap-3 px-3",
                        item.course && !expanded && "group-data-[collapsible=icon]:!p-0",
                    )}
                    asChild
                >
                    <Link
                        href={href}
                        aria-current={isActive ? "page" : undefined}
                        aria-label={item.name}
                        onClick={() => setOpenMobile(false)}
                    >
                        {item.course && !expanded ? (
                            <span
                                aria-hidden="true"
                                className="flex size-8 shrink-0 items-center justify-center rounded-md border border-sidebar-border bg-sidebar-foreground/5 text-[9px] font-bold leading-none tracking-tighter"
                            >
                                {item.name}
                            </span>
                        ) : (
                            <item.icon aria-hidden="true" className="size-4 shrink-0" />
                        )}
                        <span className="truncate">{item.name}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        );
    }

    return (
        <SidebarGroup className={cn("border-b border-sidebar-border pb-4", expanded ? "gap-4" : "gap-3")}>
            {user.user_role === "registrar" && (
                <SidebarMenu className="gap-1">
                    {renderItem({ name: "Dashboard", route: "dashboard", icon: LayoutDashboard })}
                </SidebarMenu>
            )}

            {expanded && (
                <SemesterSwitch
                    semester={semester}
                    semesters={semesters}
                    hrefFor={(id) => route(openItem.route, { ...openItem.params, semester: id })}
                />
            )}

            <SidebarMenu className="gap-1">
                {renderItem(statistics)}
            </SidebarMenu>

            {programs.length > 0 && (
                <div>
                    {expanded && (
                        <SidebarGroupLabel className="h-7 px-3 text-[11px] font-semibold uppercase tracking-wider text-sidebar-foreground/60">
                            Courses
                        </SidebarGroupLabel>
                    )}
                    <NavGroupTabs line={expanded}>
                        {programs.map(renderItem)}
                    </NavGroupTabs>
                </div>
            )}

            {schedules.length > 0 && (
                <div>
                    {expanded && (
                        <SidebarGroupLabel className="h-7 px-3 text-[11px] font-semibold uppercase tracking-wider text-sidebar-foreground/60">
                            Schedules
                        </SidebarGroupLabel>
                    )}
                    <NavGroupTabs line={expanded}>
                        {schedules.map(renderItem)}
                    </NavGroupTabs>
                </div>
            )}

            <SidebarMenu className="gap-1">
                {["program_head", "evaluator"].includes(user.user_role) && [regular, retake].map(renderItem)}
                {renderItem(overlapping)}
                {renderItem({ name: "Student Grades", route: "enrollment.student-grades", icon: GraduationCap })}
            </SidebarMenu>
        </SidebarGroup>
    );
}
