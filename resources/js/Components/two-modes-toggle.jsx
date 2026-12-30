"use client";

import { flushSync } from "react-dom";
import { Moon, Sun } from "lucide-react";
import { Button } from "@/Components/ui/button";
import { useTheme } from "@/Components/theme-provider";
import { cn } from "@/Lib/Utils";

/**
 * Changes the page's colors in a circle that spreads from the button, as in the mobile app.
 * The old page stays on top as a picture with a hole that grows. The new page shows through
 * it, and can already be clicked.
 */
function spreadFrom(button, change) {
    // At once in a browser that can't do this, and for people who turned animations off.
    if (!document.startViewTransition || window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
        change();
        return;
    }

    const page = document.documentElement;
    const { left, top, width, height } = button.getBoundingClientRect();
    const x = left + width / 2;
    const y = top + height / 2;
    // Everything but a circle around the button. Drawn with 90 short sides, because Chrome
    // doesn't always grow a real curve: at some sizes it jumps halfway.
    const hole = (r) => {
        const side = (_, i) => `${x + r * Math.cos(i * Math.PI / 45)}px ${y + r * Math.sin(i * Math.PI / 45)}px`;
        return `polygon(evenodd, 0 0, 9999px 0, 9999px 9999px, 0 9999px, 0 0, ${Array.from({ length: 91 }, side)})`;
    };

    const circle = document.startViewTransition(() => {
        page.style.viewTransitionName = "none"; // Only the old page becomes a picture.
        flushSync(change);
    });
    circle.ready.then(() => {
        const spread = page.animate(
            { clipPath: [hole(0), hole(Math.hypot(window.innerWidth, window.innerHeight))] },
            { duration: 420, easing: "ease-in-out", fill: "forwards", pseudoElement: "::view-transition-old(root)" },
        );
        circle.finished.then(() => spread.cancel());
    }, () => {}); // Clicked again before it started: that click has its own circle.
    circle.finished.then(() => {
        page.style.viewTransitionName = "";
    });
}

export function TwoModeToggle({ className }) {
    const { dark, setDark } = useTheme();

    return (
        <Button
            variant="outline"
            size="icon"
            // The colour theme chosen in Settings stays, in light and dark.
            onClick={(event) => spreadFrom(event.currentTarget, () => setDark(!dark))}
            className={cn("relative", className)}
        >
            <Sun className="h-5 w-5 rotate-0 scale-100 transition-all dark:-rotate-90 dark:scale-0" />
            <Moon className="absolute h-5 w-5 rotate-90 scale-0 transition-all dark:rotate-0 dark:scale-100" />
            <span className="sr-only">Toggle theme</span>
        </Button>
    );
}
