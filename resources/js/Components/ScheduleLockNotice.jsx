import { Lock } from 'lucide-react';
import { describeLocks } from '@/Lib/scheduleLocks';

// Tells a program head what the registrar has locked in the schedules.
export default function ScheduleLockNotice({ locked }) {
    const notice = describeLocks(locked);
    if (!notice) return null;

    return (
        <div role="status" className="flex items-start gap-3 rounded-lg border border-amber-300 bg-amber-50 p-4 text-amber-950 shadow-sm dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
            <Lock className="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true" />
            <div>
                <p className="text-sm font-semibold">{notice.title}</p>
                <p className="mt-0.5 text-sm">{notice.text}</p>
            </div>
        </div>
    );
}
