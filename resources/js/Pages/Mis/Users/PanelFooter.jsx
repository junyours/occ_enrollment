import { Check } from 'lucide-react';

/** The bottom of the panel: how the last change went, and the buttons. A toast would lie on the Close button. */
export default function PanelFooter({ message, children }) {
    return (
        <div className="flex shrink-0 items-center justify-between gap-3 border-t px-5 py-3 sm:px-6">
            <div role="status" className="min-w-0 flex-1 text-[13px] leading-5">
                {message && (message.failed
                    ? <span className="text-destructive dark:text-red-400">{message.text}</span>
                    : <span className="flex items-center gap-1.5 text-emerald-700 dark:text-emerald-400"><Check className="size-3.5 shrink-0" aria-hidden="true" />{message.text}</span>)}
            </div>
            <div className="flex shrink-0 gap-2">{children}</div>
        </div>
    );
}
