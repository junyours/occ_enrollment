/** The amber box above an enrollment page: what can't be done in this semester, and why. */
export function SemesterNote({ icon: Icon, title, children }) {
    return (
        <div role="note" className="mb-4 flex items-start gap-3 rounded-lg border border-amber-500/50 bg-amber-50 px-4 py-3 text-sm text-amber-950 print:hidden dark:bg-amber-500/10 dark:text-amber-100">
            <Icon className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <div>
                <p className="font-medium">{title}</p>
                {children && <p>{children}</p>}
            </div>
        </div>
    );
}
