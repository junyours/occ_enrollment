import { SidebarMenu } from "@/Components/ui/sidebar";
import { cn } from "@/Lib/Utils";

/**
 * The tabs of one group in the left menu. With `line`, a thin line beside them shows that
 * they belong together: one piece per tab, and the last piece curves into the last tab.
 */
export function NavGroupTabs({ line = false, children }) {
    return (
        <SidebarMenu
            className={cn(
                "gap-1",
                line && [
                    "ml-5 w-auto [&_a]:px-2.5",
                    "before:[&>li]:absolute before:[&>li]:-left-2 before:[&>li]:-top-1 before:[&>li]:bottom-0 before:[&>li]:w-px before:[&>li]:bg-sidebar-foreground/20",
                    "before:[&>li:first-child]:top-0",
                    "before:[&>li:last-child]:bottom-1/2 before:[&>li:last-child]:w-2 before:[&>li:last-child]:rounded-bl-lg before:[&>li:last-child]:border-b before:[&>li:last-child]:border-l before:[&>li:last-child]:border-sidebar-foreground/20 before:[&>li:last-child]:bg-transparent",
                ],
            )}
        >
            {children}
        </SidebarMenu>
    );
}
