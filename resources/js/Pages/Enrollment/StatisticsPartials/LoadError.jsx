import { AlertCircle, RefreshCw } from "lucide-react";
import { Button } from "@/Components/ui/button";

export const LoadError = ({ what, onRetry }) => (
    <div role="alert" className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-destructive/30 bg-destructive/5 p-4">
        <p className="flex items-start gap-2 text-sm">
            <AlertCircle className="mt-0.5 size-4 shrink-0 text-destructive" aria-hidden="true" />
            We couldn't load the {what}. Check your connection, then try again.
        </p>
        <Button type="button" variant="outline" size="sm" onClick={onRetry}><RefreshCw aria-hidden="true" />Try again</Button>
    </div>
);
