import { AccordionContent, AccordionItem, AccordionTrigger } from '@/Components/ui/accordion';
import { Badge } from '@/Components/ui/badge';
import { cn } from '@/Lib/Utils';
import { getEnrollmentStatusClass } from './schoolYearUtils';

/** A state in a word or two. `tone` is an enrollment status, for its colors. */
export const StateBadge = ({ tone, children }) => (
    <Badge variant="outline" className={cn('shrink-0 whitespace-nowrap', getEnrollmentStatusClass(tone))}>{children}</Badge>
);

const Line = ({ icon: Icon, title, text, tone, label }) => (
    <>
        <span aria-hidden="true" className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary dark:bg-primary/20">
            <Icon className="size-5" />
        </span>
        <span className="min-w-0 flex-1">
            <span className="block text-[15px] font-semibold leading-6">{title}</span>
            <span className="block text-[13px] font-normal leading-5 text-muted-foreground">{text}</span>
        </span>
        {label && <StateBadge tone={tone}>{label}</StateBadge>}
    </>
);

/**
 * One of the Semester Settings: a line that says how it stands, and opens to change it. Without
 * anything to change (no `children`) it is only the line.
 */
export function SettingsRow({ value, children, ...line }) {
    if (!children) {
        return <div className="flex items-center gap-3.5 border-b py-3 pl-5 pr-[3.125rem] sm:pl-6 sm:pr-[3.375rem] last:border-b-0"><Line {...line} /></div>;
    }

    return (
        <AccordionItem value={value} className="last:border-b-0 data-[state=open]:bg-muted/50">
            <AccordionTrigger className="gap-3.5 px-5 py-3 sm:px-6 hover:bg-muted/50 hover:no-underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring">
                <Line {...line} />
            </AccordionTrigger>
            <AccordionContent className="px-5 pb-5 pt-1.5 sm:pl-[4.875rem] sm:pr-6">{children}</AccordionContent>
        </AccordionItem>
    );
}
