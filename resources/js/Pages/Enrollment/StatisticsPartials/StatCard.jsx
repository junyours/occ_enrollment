import { cn } from "@/Lib/Utils";
import { Card } from "@/Components/ui/card";

/** A titled card, with what its colours mean on the right. */
export function StatCard({ title, keys, className, children }) {
    return (
        <Card className={cn("flex min-w-0 flex-col rounded-xl px-5 py-4", className)}>
            <div className="mb-3 flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                <h3 className="font-semibold leading-snug tracking-tight">{title}</h3>
                {keys && <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">{keys}</div>}
            </div>
            {children}
        </Card>
    );
}
