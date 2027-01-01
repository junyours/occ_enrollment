import { useId } from 'react';

/** One part of the Semester Settings: what it is on the left, and its switch or state on the right. */
export function SettingsSection({ title, text, aside, children }) {
    const id = useId();

    return (
        <section aria-labelledby={id} className="py-5">
            <div className="flex items-start justify-between gap-4">
                <div className="min-w-0">
                    <h3 id={id} className="text-[15px] font-semibold leading-6">{title}</h3>
                    {text && <p className="text-[13px] leading-5 text-muted-foreground">{text}</p>}
                </div>
                {aside}
            </div>
            {children}
        </section>
    );
}
