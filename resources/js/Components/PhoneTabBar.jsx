import { useLayoutEffect } from "react"
import { Link, usePage } from "@inertiajs/react"
import { Menu } from "lucide-react"

import { cn } from "@/Lib/Utils"
import { useSidebar } from "@/Components/ui/sidebar"
import { MENU_CONFIG, PHONE_TABS } from "@/Components/Config/menuConfig"

function getPath(url) {
    return new URL(url, "http://localhost").pathname.replace(/\/+$/, "") || "/"
}

// The role's bottom-bar pages, as its menu names them.
function tabsFor(user, courses) {
    const routes = PHONE_TABS[user.user_role]
    if (!routes) return []
    const config = MENU_CONFIG[user.user_role]
    const sections = typeof config === "function" ? config(courses) : config || []
    const items = sections.flatMap((section) => section.items)
    return routes.map((name) => items.find((item) => item.route === name)).filter(Boolean)
}

const TAB = "flex h-full w-full flex-col items-center justify-center gap-1 text-[11px] font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring"

function TabFace({ icon: Icon, name, active }) {
    return (
        <>
            <span className={cn("flex h-7 w-12 items-center justify-center rounded-full transition-colors", active && "bg-primary/10")}>
                <Icon aria-hidden="true" className="size-5" />
            </span>
            <span className="max-w-full truncate px-1">{name}</span>
        </>
    )
}

/**
 * On phones, a bar at the bottom with the role's main pages one tap away,
 * and More to open the full menu. Only for the roles in PHONE_TABS; the
 * rest keep the menu button in the header. While it shows, the html element
 * has .has-phone-tabs, which sets --bottom-bar (app.css) so the page, the
 * timer pills and anything else stuck to the bottom keep clear of it.
 */
export function PhoneTabBar() {
    const { props, url } = usePage()
    const { user, courses = [] } = props.auth
    const { openMobile, setOpenMobile } = useSidebar()
    const tabs = tabsFor(user, courses)
    const shown = tabs.length > 0

    useLayoutEffect(() => {
        if (!shown) return undefined
        document.documentElement.classList.add("has-phone-tabs")
        return () => document.documentElement.classList.remove("has-phone-tabs")
    }, [shown])

    if (!shown) return null

    const pathname = getPath(url)
    const items = tabs.map((item) => {
        const href = route(item.route, item.params)
        const itemPath = getPath(href)
        return { ...item, href, active: pathname === itemPath || pathname.startsWith(`${itemPath}/`) }
    })
    // A page not on the bar is one of More's.
    const moreActive = openMobile || !items.some((item) => item.active)

    return (
        <nav
            aria-label="Main pages"
            className="fixed inset-x-0 bottom-0 z-40 border-t bg-background/95 pb-[env(safe-area-inset-bottom)] backdrop-blur-sm supports-[backdrop-filter]:bg-background/80 md:hidden print:hidden"
        >
            <ul className="grid h-16" style={{ gridTemplateColumns: `repeat(${items.length + 1}, minmax(0, 1fr))` }}>
                {items.map((item) => (
                    <li key={item.route}>
                        <Link
                            href={item.href}
                            aria-current={item.active ? "page" : undefined}
                            onClick={() => setOpenMobile(false)}
                            className={cn(TAB, item.active ? "text-primary" : "text-muted-foreground hover:text-foreground")}
                        >
                            <TabFace icon={item.icon} name={item.name} active={item.active} />
                        </Link>
                    </li>
                ))}
                <li>
                    <button
                        type="button"
                        aria-label="More pages"
                        aria-expanded={openMobile}
                        onClick={() => setOpenMobile(!openMobile)}
                        className={cn(TAB, moreActive ? "text-primary" : "text-muted-foreground hover:text-foreground")}
                    >
                        <TabFace icon={Menu} name="More" active={moreActive} />
                    </button>
                </li>
            </ul>
        </nav>
    )
}
