import { Toaster } from "@/Components/ui/toaster"
import { AppSidebar } from "../Components/AppSidebar"
import { SidebarInset, SidebarTrigger, SidebarProvider, } from "@/Components/ui/sidebar"
import { Separator } from "@/Components/ui/separator"
import { Head, usePage } from "@inertiajs/react"
import { Button } from "@/Components/ui/button"
import axios from "axios"
import { useState } from "react"
import AttendanceSyncProvider from "@/Pages/InstructorClasses/ClassComponents/AttendancePartials/AttendanceSyncProvider"
import NotificationBell from "@/Components/NotificationBell"
import { NavUser } from "@/Components/nav-user"
import { PhoneTabBar } from "@/Components/PhoneTabBar"
import ClassTimerWatcher from "@/Pages/InstructorClasses/ClassComponents/StudentTools/ClassTimerWatcher"
import { DashboardSeasonBackdrop, DashboardSeasonBand, useSeasonWallpaper } from "@/Components/Season/SeasonArt"
import { ClosedSemesterNote } from "@/Components/ClosedSemesterNote"
import { semesterName } from "@/Lib/semester"

// stickyContent: lets `position: sticky` inside the page stick to the window while scrolling.
// overflow-auto on <main> makes it the sticky container (and it never scrolls itself), so
// pages that opt in get overflow-x-clip instead; their wide tables keep their own scroll.
// seasonal: the dashboards, where the live season's band, scene and dashboard background show
// (other pages get the other-pages background). seasonScene={false}: the page draws the scene
// itself, because it has something else in that corner.
export default function AuthenticatedLayout({ children, title, headerContent, fullWidth = false, stickyContent = false, seasonal = false, seasonScene = true }) {
    const { impersonating } = usePage().props.auth
    const [loading, setLoading] = useState(false)
    // Only the enrollment pages send viewOnly: true for a closed semester.
    const { auth, viewOnly } = usePage().props
    // The season's shapes behind the page (its own background image: nothing to stack under it).
    const wallpaper = useSeasonWallpaper(seasonal)

    const stopImpersonate = async () => {
        setLoading(true)

        await axios.post(route("stop-impersonate"))

        window.location.href = "/users"
    }

    return (
        <SidebarProvider>
            <AppSidebar />

            {/* min-w-0: a long header title must truncate, not widen the page on phones */}
            <SidebarInset className="min-w-0">
                <header
                    className="
                        sticky top-0 z-50
                        flex h-14 shrink-0 items-center
                        border-b border-border
                        bg-background/95
                        px-4
                        backdrop-blur-sm
                        supports-[backdrop-filter]:bg-background/80
                    "
                >
                    {/* Left */}
                    <div className="flex min-w-0 flex-1 items-center gap-2">
                        <SidebarTrigger className="-ml-1 shrink-0" />

                        <Separator
                            orientation="vertical"
                            className="h-4 shrink-0"
                        />

                        {headerContent ?? (
                            <div className="min-w-0 flex-1">
                                <h1 className="truncate text-sm font-medium text-foreground md:text-base">
                                    {title}
                                </h1>
                                {/* Two semesters can be open at once, and phones hide the menu that names it. */}
                                {viewOnly === false && auth.semester && (
                                    <p className="truncate text-xs text-muted-foreground">{semesterName(auth.semester)}</p>
                                )}
                            </div>
                        )}
                    </div>

                    {/* Right */}
                    <div className="ml-2 flex shrink-0 items-center gap-2">
                        <NotificationBell />

                        {impersonating && (
                            <Button
                                disabled={loading}
                                onClick={stopImpersonate}
                                variant="destructive"
                                size="sm"
                                className="ml-1 shrink-0"
                            >
                                {loading
                                    ? "Returning..."
                                    : "Stop Impersonating"}
                            </Button>
                        )}

                        <NavUser />
                    </div>
                </header>

                {/* pb: room for the phone tab bar, where there is one (--bottom-bar). */}
                <main
                    className={`flex-1 p-4 pb-[calc(1rem+var(--bottom-bar,0px))] ${stickyContent ? "overflow-x-clip" : "overflow-auto"} ${seasonal ? "relative" : ""} ${wallpaper ? "print:!bg-none" : ""}`}
                    style={wallpaper}
                >
                    {seasonal && seasonScene && <DashboardSeasonBackdrop />}
                    {seasonal && <DashboardSeasonBand />}
                    {/* relative when seasonal: the page paints over the background. */}
                    <div className={`${fullWidth ? "mx-auto w-full" : "container mx-auto max-w-7xl"} ${seasonal ? "relative" : ""}`}>
                        <Head title={title} />

                        {viewOnly && <ClosedSemesterNote />}

                        <AttendanceSyncProvider userId={auth.user.id}>
                            {children}
                        </AttendanceSyncProvider>
                    </div>
                </main>
                <PhoneTabBar />
                <Toaster />
                {/* A class timer left running keeps showing (and ringing) on every page. */}
                <ClassTimerWatcher userId={auth.user.id} />
            </SidebarInset>
        </SidebarProvider>
    )
}
