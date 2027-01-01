import { Wifi } from 'lucide-react';
import { cn } from '@/Lib/Utils';

// Next to an online room: any number of classes can be there at the same time.
export default function NeverFull({ className }) {
    return (
        <span className={cn('inline-flex shrink-0 items-center gap-1 whitespace-nowrap text-xs text-blue-700 dark:text-blue-400', className)}>
            <Wifi aria-hidden="true" className="size-3.5" />
            never full
        </span>
    );
}

// Under the name of an online room in the room schedules. As a week, its classes would cover each other.
export const ShownAsList = () => (
    <p className="flex flex-wrap items-center gap-x-2 text-sm text-muted-foreground">
        <NeverFull className="text-sm" />
        Its classes can be at the same time, so they are shown as a list.
    </p>
);
