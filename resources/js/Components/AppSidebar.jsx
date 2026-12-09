import { NavMain } from "./nav-main"
import { TeamSwitcher } from "./team-switcher"
import {
    Sidebar,
    SidebarContent,
    SidebarHeader,
} from "@/Components/ui/sidebar"
import { NavEnrollment } from "./NavEnrollment"
import { SidebarSeasonArt } from "./Season/SeasonArt"

export function AppSidebar({ ...props }) {
    return (
        <Sidebar collapsible="icon" expandOnHover {...props}>
            {/* The season's picture, behind the menu (relative: the menu paints over it). */}
            <SidebarSeasonArt />
            <SidebarHeader className="relative">
                <TeamSwitcher />
            </SidebarHeader>
            <SidebarContent role="navigation" aria-label="Main navigation" className="relative">
                <NavEnrollment />
                <NavMain />
            </SidebarContent>
        </Sidebar>
    )
}
