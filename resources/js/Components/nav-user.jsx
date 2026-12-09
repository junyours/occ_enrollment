import { useRef, useState } from "react";
import { Link, usePage } from "@inertiajs/react";
import * as DropdownMenuPrimitive from "@radix-ui/react-dropdown-menu";
import { LogOut, Moon, Settings } from "lucide-react";

import { cn, formatFullNameFML } from "@/Lib/Utils";
import { useTheme } from "@/Components/theme-provider";
import { useSeason } from "@/Components/Season/season";
import { avatarRingStyle } from "@/Components/Season/SeasonDecor";
import { Avatar, AvatarFallback } from "@/Components/ui/avatar";
import { Button } from "@/Components/ui/button";
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from "@/Components/ui/dropdown-menu";

// Short words that are acronyms in role names (nstp_faculty: NSTP Faculty).
const ACRONYMS = { nstp: "NSTP", mis: "MIS", vpaa: "VPAA", ojt: "OJT", cwts: "CWTS", rotc: "ROTC", lts: "LTS", gened: "GenEd" };

const roleName = (role = "") => role
    .split("_")
    .map((word) => ACRONYMS[word] ?? word.charAt(0).toUpperCase() + word.slice(1))
    .join(" ");

// Rows tall enough to tap on phones, as usual on bigger screens.
const ROW = "h-11 gap-3 px-3 md:h-9 [&>svg]:text-muted-foreground";

/**
 * Dark mode on or off, kept open to see it. The colour theme (chosen in
 * Settings, Appearance) shows in both.
 */
function DarkModeItem() {
    const { dark, setDark } = useTheme();

    return (
        <DropdownMenuPrimitive.CheckboxItem
            checked={dark}
            onCheckedChange={setDark}
            onSelect={(event) => event.preventDefault()}
            className={cn(
                "relative flex cursor-pointer select-none items-center rounded-sm text-sm outline-none transition-colors focus:bg-accent focus:text-accent-foreground [&>svg]:size-4 [&>svg]:shrink-0",
                ROW,
            )}
        >
            <Moon aria-hidden="true" />
            <span className="flex-1">Dark mode</span>
            {/* A switch's look; the item itself is the checkbox. */}
            <span
                aria-hidden="true"
                className={cn(
                    "flex h-5 w-9 shrink-0 items-center rounded-full p-0.5 transition-colors",
                    dark ? "bg-primary" : "bg-input",
                )}
            >
                <span
                    className={cn(
                        "size-4 rounded-full bg-background shadow-sm transition-transform",
                        dark && "translate-x-4",
                    )}
                />
            </span>
        </DropdownMenuPrimitive.CheckboxItem>
    );
}

/**
 * The account menu: a round avatar at the right of the header, beside the
 * notifications. It opens who's signed in (name, role and email), Settings,
 * dark mode and Log out; the colour themes are in Settings. In the header
 * rather than the sidebar, so it's one tap away on phones too.
 */
export function NavUser() {
    const { auth } = usePage().props;
    const user = auth?.user;
    const [menuOpen, setMenuOpen] = useState(false);
    const navigating = useRef(false);
    // A live season can ring the avatar in its colours.
    const season = useSeason();
    const ring = season?.decorations?.avatar ? avatarRingStyle(season.decorations) : undefined;

    const handleMenuOpenChange = (nextOpen) => {
        if (nextOpen) navigating.current = false;
        setMenuOpen(nextOpen);
    };

    const closeForNavigation = () => {
        navigating.current = true;
        setMenuOpen(false);
    };

    if (!user) return null;

    const role = roleName(user.user_role);
    const displayName = user.first_name ? formatFullNameFML(user) : role;
    const displayInitial = displayName.charAt(0).toUpperCase();

    const avatar = (size) => (
        <Avatar className={size}>
            <AvatarFallback className="bg-primary font-semibold text-primary-foreground">
                {displayInitial}
            </AvatarFallback>
        </Avatar>
    );

    return (
        <DropdownMenu open={menuOpen} onOpenChange={handleMenuOpenChange}>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={`Account menu for ${displayName}`}
                    title={displayName}
                    className={cn("size-9 shrink-0 rounded-full p-0 text-sm", ring && "p-[2px] [&>span]:size-full [&>span]:ring-2 [&>span]:ring-background")}
                    style={ring}
                >
                    {avatar("size-8")}
                </Button>
            </DropdownMenuTrigger>

            <DropdownMenuContent
                className="z-[70] w-64 max-w-[calc(100vw-1rem)] rounded-xl p-1.5"
                side="bottom"
                align="end"
                sideOffset={8}
                onCloseAutoFocus={(event) => {
                    if (navigating.current) {
                        event.preventDefault();
                        navigating.current = false;
                    }
                }}
            >
                {/* Who's signed in */}
                <DropdownMenuLabel className="flex items-center gap-3 px-2.5 py-2 font-normal">
                    <span className="text-base">{avatar("size-10")}</span>
                    <span className="grid min-w-0 flex-1 leading-tight">
                        <span className="truncate text-sm font-semibold">{displayName}</span>
                        {user.first_name && <span className="truncate text-xs text-muted-foreground">{role}</span>}
                        {user.email_address && <span className="truncate text-xs text-muted-foreground">{user.email_address}</span>}
                    </span>
                </DropdownMenuLabel>

                <DropdownMenuSeparator />

                <DropdownMenuItem asChild className={ROW}>
                    <Link href={route("settings")} onClick={closeForNavigation} className="cursor-pointer">
                        <Settings aria-hidden="true" />
                        Settings
                    </Link>
                </DropdownMenuItem>

                <DarkModeItem />

                <DropdownMenuSeparator />

                <DropdownMenuItem
                    asChild
                    className={cn(ROW, "focus:bg-destructive/10 focus:text-destructive [&>svg]:text-current")}
                >
                    <Link
                        href={route("logout")}
                        method="post"
                        as="button"
                        onClick={closeForNavigation}
                        className="w-full cursor-pointer"
                    >
                        <LogOut aria-hidden="true" />
                        Log out
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
