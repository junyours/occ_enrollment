import { cn } from "@/Lib/Utils";

export const TAKEN = "bg-current text-primary";
export const ALMOST_FULL = "bg-amber-500 dark:bg-orange-600";

/** A thin bar of how many places are taken; it changes colour when hardly any are left. */
export function PlacesMeter({ taken, places, almostFull = false, className }) {
    // A few students in a big section would otherwise be too thin to see.
    const width = taken ? Math.max((taken / places) * 100, 4) : 0;
    const text = `${taken.toLocaleString()} of ${places.toLocaleString()} places taken`;

    return (
        <span
            role="img"
            aria-label={text}
            title={text}
            className={cn("block h-[5px] overflow-hidden rounded-full", almostFull ? "bg-amber-500/20 dark:bg-orange-600/25" : "bg-primary/15", className)}
        >
            <span className={cn("block h-full rounded-full", almostFull ? ALMOST_FULL : TAKEN)} style={{ width: `${width}%` }} />
        </span>
    );
}

/** What a colour or a line of a card means. */
export function Key({ className, children }) {
    return (
        <span className="flex items-center gap-1.5 whitespace-nowrap">
            <span aria-hidden="true" className={cn("h-[5px] w-4 rounded-full", className)} />
            {children}
        </span>
    );
}
