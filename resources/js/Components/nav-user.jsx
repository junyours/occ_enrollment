import { useRef, useState } from "react";
import { Link, usePage } from "@inertiajs/react";
import { formatFullNameFML } from "@/Lib/Utils";
import { ModeToggle } from "@/Components/mode-toggle";

import {
    LogOut,
    Palette,
    Settings,
} from "lucide-react";

import {
    Avatar,
    AvatarFallback,
} from "@/Components/ui/avatar";

import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from "@/Components/ui/dropdown-menu";

import { Button } from "@/Components/ui/button";

/**
 * The account menu: a round avatar at the right of the header, beside the
 * notifications, opening the name and email, Settings, Theme and Log out.
 * In the header rather than the sidebar, so it's one tap away on phones too.
 */
export function NavUser() {
    const { auth } = usePage().props;
    const user = auth?.user;
    const [menuOpen, setMenuOpen] = useState(false);
    const navigating = useRef(false);

    const handleMenuOpenChange = (nextOpen) => {
        if (nextOpen) navigating.current = false;
        setMenuOpen(nextOpen);
    };

    const closeForNavigation = () => {
        navigating.current = true;
        setMenuOpen(false);
    };

    if (!user) return null;

    const displayName = user.first_name
        ? formatFullNameFML(user)
        : user.user_role.replace(/_/g, " ").toUpperCase();

    const displayInitial = user.first_name
        ? user.first_name.charAt(0)
        : user.user_role.charAt(0).toUpperCase();

    return (
        <DropdownMenu open={menuOpen} onOpenChange={handleMenuOpenChange}>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={`Account menu for ${displayName}`}
                    title={displayName}
                    className="size-9 shrink-0 rounded-full p-0"
                >
                    <Avatar className="size-8">
                        <AvatarFallback className="bg-primary text-sm font-semibold text-primary-foreground">
                            {displayInitial}
                        </AvatarFallback>
                    </Avatar>
                </Button>
            </DropdownMenuTrigger>

            <DropdownMenuContent
                className="z-[70] w-64 max-w-[calc(100vw-1rem)] rounded-lg"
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
                {/* Profile Header */}
                <DropdownMenuLabel className="p-0 font-normal">
                    <div className="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                        <Avatar className="h-8 w-8 rounded-lg">
                            <AvatarFallback className="rounded-lg">
                                {displayInitial}
                            </AvatarFallback>
                        </Avatar>
                        <div className="grid flex-1 text-left text-sm leading-tight">
                            <span className="truncate font-semibold">
                                {displayName}
                            </span>
                            <span className="truncate text-xs">
                                {user.email_address}
                            </span>
                        </div>
                    </div>
                </DropdownMenuLabel>

                <DropdownMenuSeparator />

                {/* Profile */}
                <DropdownMenuItem asChild>
                    <Link
                        href={route("settings")}
                        onClick={closeForNavigation}
                        className="hover:cursor-pointer"
                    >
                        <Settings className="mr-2 h-4 w-4" />
                        Settings
                    </Link>
                </DropdownMenuItem>

                <DropdownMenuSeparator />

                {/* Theme Toggle */}
                <div className="px-2 flex justify-between items-center">
                    <div className="flex items-center text-sm gap-2">
                        <Palette className="h-4 w-4 mr-2" />
                        Theme
                    </div>
                    <ModeToggle popupClassName="z-[80]" />
                </div>

                <DropdownMenuSeparator />

                {/* Logout */}
                <DropdownMenuItem asChild>
                    <Link
                        href={route("logout")}
                        method="post"
                        onClick={closeForNavigation}
                        as="button"
                        className="w-full"
                    >
                        <LogOut className="mr-2 h-4 w-4" />
                        Log out
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}