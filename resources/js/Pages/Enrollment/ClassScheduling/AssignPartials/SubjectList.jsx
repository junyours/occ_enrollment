import { useEffect, useRef, useState } from 'react';
import { CircleCheck } from 'lucide-react';
import { Card } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { instructorOf } from '@/Lib/assignInstructors';
import { cn, hasEveryWord } from '@/Lib/Utils';

const YEARS = { 1: 'First year', 2: 'Second year', 3: 'Third year', 4: 'Fourth year' };

/** The subjects of the department by year level, and how many of their classes have an instructor. */
export default function SubjectList({ subjects, edits, picked, onPick, className }) {
    const [search, setSearch] = useState('');
    const list = useRef(null);

    const given = (classes) => classes.filter((cls) => instructorOf(cls, edits) !== null).length;
    const classes = subjects.flatMap((subject) => subject.classes);
    const done = given(classes);
    const unsaved = given(classes.filter((cls) => cls.id in edits));
    const share = (count) => ({ width: `${(count / classes.length) * 100}%` });

    const found = subjects.filter(({ title, code }) => hasEveryWord('', search.trim(), [title, code]));
    const years = [...new Set(found.map(({ year }) => year))];

    useEffect(() => {
        // Only in a list that scrolls by itself. On phones it is as long as the page, which stays where it is.
        if (list.current.scrollHeight > list.current.clientHeight) {
            list.current.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest' });
        }
    }, [picked]);

    const item = (subject) => {
        const count = given(subject.classes);
        const total = subject.classes.length;
        const isPicked = subject.key === picked;

        return (
            <li key={subject.key}>
                <button
                    type="button"
                    aria-current={isPicked || undefined}
                    onClick={() => onPick(subject.key)}
                    className={cn(
                        'w-full rounded-lg border px-3 py-2 text-left outline-none focus-visible:ring-2 focus-visible:ring-ring',
                        isPicked ? 'border-primary bg-primary/10' : 'border-transparent hover:bg-accent',
                    )}
                >
                    <span className="flex items-start gap-2">
                        <span className="min-w-0 flex-1 text-sm font-medium leading-snug">{subject.title}</span>
                        {count === total ? (
                            <CircleCheck className="mt-0.5 size-4 shrink-0 text-green-600 dark:text-green-500" role="img" aria-label={`All ${total} have an instructor`} />
                        ) : (
                            <span className="mt-px shrink-0 text-xs tabular-nums text-muted-foreground">{count} of {total}</span>
                        )}
                    </span>
                    {/* One piece for each class. */}
                    <span aria-hidden="true" className="mt-1.5 flex gap-0.5">
                        {subject.classes.map((cls) => (
                            <span
                                key={cls.id}
                                className={cn('h-1 flex-1 rounded-full', cls.id in edits ? 'bg-primary' : cls.instructor === null ? 'bg-border' : 'bg-green-500 dark:bg-green-600')}
                            />
                        ))}
                    </span>
                </button>
            </li>
        );
    };

    return (
        <Card className={cn('flex flex-col overflow-hidden rounded-xl lg:sticky lg:top-[4.5rem] lg:max-h-[calc(100dvh-5.5rem)]', className)}>
            <div className="space-y-3 border-b p-4">
                <div className="space-y-1.5">
                    <p className="text-sm text-muted-foreground">
                        <b className="text-lg font-semibold tabular-nums text-foreground">{done}</b> of {classes.length} classes have an instructor
                    </p>
                    {/* Green, and blue for what is not saved yet, as in the pieces of each subject below. */}
                    <div aria-hidden="true" className="flex h-1.5 overflow-hidden rounded-full bg-border [&>*]:transition-[width] motion-reduce:[&>*]:transition-none">
                        <div style={share(done - unsaved)} className="bg-green-500 dark:bg-green-600" />
                        <div style={share(unsaved)} className="bg-primary" />
                    </div>
                </div>
                <Input type="search" value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search a subject" aria-label="Search a subject" className="max-lg:h-11" />
            </div>

            <nav ref={list} aria-label="Subjects" className="flex-1 space-y-4 overflow-y-auto p-2">
                {years.map((year) => (
                    <section key={year} className="space-y-1">
                        <h3 className="px-3 pt-1 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">{YEARS[year]}</h3>
                        <ul className="space-y-0.5">{found.filter((subject) => subject.year === year).map(item)}</ul>
                    </section>
                ))}
                {found.length === 0 && <p className="px-3 py-6 text-center text-sm text-muted-foreground">No subject found.</p>}
            </nav>
        </Card>
    );
}
