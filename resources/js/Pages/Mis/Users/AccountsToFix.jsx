import { Ban, Hourglass, KeyRound, MailX, Mails, UserRoundX, X } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { cn } from '@/Lib/Utils';

const KINDS = [
    {
        key: 'no-email',
        icon: MailX,
        label: 'No email',
        text: 'They have no email, or one that does not work, so they cannot use “Forgot password”. Open their details to change it.',
    },
    {
        key: 'no-name',
        icon: UserRoundX,
        label: 'No name',
        text: 'The SIS knows only their ID number. Open their details, then Edit, to fill in the name.',
    },
    {
        key: 'shared-email',
        icon: Mails,
        label: 'Shared email',
        text: 'More than one account has the same email, so whoever reads it can get into all of them. They stand next to each other here.',
    },
    {
        key: 'never-signed-in',
        icon: Hourglass,
        label: 'Never signed in',
        text: 'Staff, and students of this semester, who have not been in the SIS yet. If they lost their first password, reset it.',
    },
    {
        key: 'temporary-password',
        icon: KeyRound,
        label: 'Temporary password',
        text: 'They were given a temporary password and have not chosen their own yet.',
    },
    {
        key: 'switched-off',
        icon: Ban,
        label: 'Switched off',
        text: 'They cannot sign in. Check that this is still right.',
    },
];

/** How many accounts need a look, by what is wrong. Choosing one shows only those in the list. */
export default function AccountsToFix({ counts, chosen, onChoose }) {
    const kinds = KINDS.filter(({ key }) => counts[key] > 0 || key === chosen);
    const current = KINDS.find(({ key }) => key === chosen);

    if (kinds.length === 0) return null;

    return (
        <section aria-labelledby="accounts-to-fix">
            <h2 id="accounts-to-fix" className="mb-2.5 text-sm font-semibold">Accounts to check</h2>
            <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3 xl:flex">
                {kinds.map(({ key, icon: Icon, label }) => (
                    <button
                        key={key}
                        type="button"
                        aria-pressed={key === chosen}
                        onClick={() => onChoose(key === chosen ? null : key)}
                        className={cn(
                            'flex min-w-0 items-center gap-3 rounded-xl border bg-card px-3 py-2.5 text-left shadow-sm transition-colors xl:flex-1',
                            'hover:border-primary/40 hover:bg-primary/5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                            key === chosen && 'border-primary bg-primary/10 hover:border-primary hover:bg-primary/10 dark:bg-primary/20',
                        )}
                    >
                        <span aria-hidden="true" className={cn('flex size-9 shrink-0 items-center justify-center rounded-lg', key === chosen ? 'bg-primary text-primary-foreground' : 'bg-primary/10 text-primary dark:bg-primary/20')}>
                            <Icon className="size-[18px]" />
                        </span>
                        <span className="min-w-0">
                            <span className="block text-lg font-semibold leading-5 tabular-nums">{counts[key].toLocaleString()}</span>
                            <span className="block text-[13px] leading-4 text-muted-foreground">{label}</span>
                        </span>
                    </button>
                ))}
            </div>
            {current && (
                <div className="mt-2.5 flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                    <p className="text-sm text-muted-foreground">{current.text}</p>
                    <Button type="button" variant="ghost" size="sm" className="max-md:-ml-3" onClick={() => onChoose(null)}><X aria-hidden="true" />Show everyone</Button>
                </div>
            )}
        </section>
    );
}
