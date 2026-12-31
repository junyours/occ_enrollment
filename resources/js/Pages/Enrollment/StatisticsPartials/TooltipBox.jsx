/** What a chart shows for the day under the mouse. */
export function TooltipBox({ title, children }) {
    return (
        <div className="rounded-lg border bg-popover px-3 py-2 text-xs text-popover-foreground shadow-md">
            <p className="mb-1 font-semibold">{title}</p>
            <div className="space-y-0.5 tabular-nums">{children}</div>
        </div>
    );
}
