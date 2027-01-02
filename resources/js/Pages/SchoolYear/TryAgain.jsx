import { Button } from '@/Components/ui/button';

/** Says what could not be loaded, with a button to load it again. */
export const TryAgain = ({ children, onClick }) => (
    <div role="alert" className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-destructive/30 bg-destructive/5 p-4 text-sm text-destructive">
        {children}
        <Button type="button" variant="outline" size="sm" className="text-foreground" onClick={onClick}>Try again</Button>
    </div>
);
