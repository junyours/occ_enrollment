"use client";

import { Moon, Sun } from "lucide-react";
import { Button } from "@/Components/ui/button";
import { useTheme } from "@/Components/theme-provider";
import { cn } from "@/Lib/Utils";

export function TwoModeToggle({ className }) {
    const { dark, setDark } = useTheme();

    // The colour theme chosen in Settings stays, in light and dark.
    const toggleTheme = () => setDark(!dark);

    return (
        <Button
            variant="outline"
            size="icon"
            onClick={toggleTheme}
            className={cn("relative", className)}
        >
            <Sun className="h-5 w-5 rotate-0 scale-100 transition-all dark:-rotate-90 dark:scale-0" />
            <Moon className="absolute h-5 w-5 rotate-90 scale-0 transition-all dark:rotate-0 dark:scale-100" />
            <span className="sr-only">Toggle theme</span>
        </Button>
    );
}
