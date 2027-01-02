import { Label } from '@/Components/ui/label';
import { cn } from '@/Lib/Utils';

export function Field({ id, label, problem, note, className, children }) {
    return (
        <div className={cn('space-y-1.5', className)}>
            <Label id={`${id}-label`} htmlFor={id}>{label}</Label>
            {children}
            {note && <p className="text-xs text-muted-foreground">{note}</p>}
            {problem && <p id={`${id}-problem`} role="alert" className="text-xs text-destructive dark:text-red-400">{problem}</p>}
        </div>
    );
}

export const Group = ({ title, children }) => (
    <fieldset>
        <legend className="mb-3 text-sm font-semibold">{title}</legend>
        <div className="grid gap-4 sm:grid-cols-2">{children}</div>
    </fieldset>
);
