/** More or fewer than last year, as an arrow and a number. */
export function Change({ now, before }) {
    const difference = now - before;

    if (difference === 0) return <span className="text-muted-foreground">Same</span>;

    return (
        <span className="whitespace-nowrap">
            <span aria-hidden="true" className={`mr-1 inline-block -translate-y-px text-[10px] ${difference > 0 ? "text-emerald-600 dark:text-emerald-500" : "text-muted-foreground"}`}>
                {difference > 0 ? "▲" : "▼"}
            </span>
            <span className="sr-only">{difference > 0 ? "up" : "down"} </span>
            <span className="font-medium text-foreground">{Math.abs(difference).toLocaleString()}</span>
        </span>
    );
}
