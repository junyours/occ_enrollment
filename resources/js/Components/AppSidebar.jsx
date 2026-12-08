import { NavMain } from "./nav-main"
import { TeamSwitcher } from "./team-switcher"
import {
    Sidebar,
    SidebarContent,
    SidebarHeader,
} from "@/Components/ui/sidebar"
import { NavEnrollment } from "./NavEnrollment"

export function AppSidebar({ ...props }) {
    return (
        <Sidebar collapsible="icon" expandOnHover {...props}>
            <SidebarHeader>
                <TeamSwitcher />
            </SidebarHeader>
            <SidebarContent role="navigation" aria-label="Main navigation">
                <NavEnrollment />
                <NavMain />
            </SidebarContent>
        </Sidebar>
    )
}
