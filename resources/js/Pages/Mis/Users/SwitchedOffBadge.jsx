import { Badge } from '@/Components/ui/badge';

/** For an account that can't sign in. */
export default function SwitchedOffBadge() {
    return (
        <Badge variant="outline" className="shrink-0 whitespace-nowrap border-red-200 bg-red-50 text-red-700 dark:border-red-900 dark:bg-red-950 dark:text-red-300">Switched off</Badge>
    );
}
