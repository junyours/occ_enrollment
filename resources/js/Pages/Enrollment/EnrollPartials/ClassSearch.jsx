import { useRef, useState } from 'react';
import axios from 'axios';
import { Plus } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import { isFull } from '@/Lib/classPlaces';
import { searchRows } from '@/Lib/enrollList';
import { sameSubject } from '@/Lib/sameSubject';
import { ownFirst, scheduleText } from '@/Lib/studentNeeds';
import { cn } from '@/Lib/Utils';
import { ClassPlaces, FullClassDialog } from '../ClassPlaces';
import SearchSubject from '../SearchSubject';

/** Adds a class of any section. It asks first when the class is full. */
export function ClassSearch({ schoolYearId, program, classes, onAdd }) {
    const [found, setFound] = useState(null); // null before the first search
    const [state, setState] = useState('idle');
    const [askFull, setAskFull] = useState(null);
    const last = useRef(0);

    const search = async (subjectCode, title) => {
        const request = ++last.current;
        setState('loading');
        try {
            const { data } = await axios.post(route('subject.classes', { schoolYearId, subjectCode }));
            if (request !== last.current) return;
            // The code can also be of another subject.
            setFound(data.filter((item) => sameSubject(item, { subject_code: subjectCode, descriptive_title: title })).sort(ownFirst(program)));
            setState('idle');
        } catch (error) {
            if (request !== last.current) return;
            setFound([]);
            setState(error.response?.status === 404 ? 'idle' : 'failed');
        }
    };

    return (
        <section data-tour="enroll-search" aria-labelledby="search-title" className="scroll-mt-20 rounded-xl border bg-card p-4 shadow-sm sm:px-5">
            <h2 id="search-title" className="mb-2 font-semibold">Add another class, from any section</h2>
            <SearchSubject searchSubjectClasses={search} schoolYearId={schoolYearId} />

            {state === 'loading' && (
                <div role="status" aria-label="Searching for classes" className="mt-3 space-y-3">
                    {[0, 1, 2].map((row) => <Skeleton key={row} className="h-11 w-full" />)}
                </div>
            )}
            {state === 'failed' && <p role="alert" className="mt-3 text-sm text-red-700 dark:text-red-400">Could not look for classes. Choose the subject again.</p>}
            {state === 'idle' && found?.length === 0 && <p className="mt-3 text-sm text-muted-foreground">This subject has no classes this semester.</p>}
            {state === 'idle' && found?.length > 0 && (
                <>
                    <p className="mt-3 text-sm font-medium">{found[0].descriptive_title}, {found.length} {found.length === 1 ? 'class' : 'classes'}</p>
                    <ul className="mt-2 divide-y rounded-lg border">
                        {searchRows(found, classes).map((item) => (
                            <li key={item.id} className="flex min-h-12 items-center justify-between gap-3 px-3 py-1.5 text-[13px]">
                                <div className="min-w-0">
                                    <span className="font-medium">{item.class_code}</span>
                                    <span className="block text-muted-foreground">{scheduleText(item)}</span>
                                </div>
                                <div className="flex shrink-0 items-center gap-3 text-right">
                                    {item.why
                                        ? <span className={cn('max-w-40 leading-snug', item.why.startsWith('Same time') ? 'text-red-700 dark:text-red-400' : 'text-muted-foreground')}>{item.why}</span>
                                        : (
                                            <>
                                                <ClassPlaces item={item} />
                                                <Button type="button" variant="outline" size="sm" aria-label={`Add ${item.class_code}`} onClick={() => (isFull(item) ? setAskFull(item) : onAdd(item))}><Plus aria-hidden="true" />Add</Button>
                                            </>
                                        )}
                                </div>
                            </li>
                        ))}
                    </ul>
                </>
            )}
            <FullClassDialog item={askFull} found={found ?? []} subjects={classes} onClose={() => setAskFull(null)} onAdd={onAdd} />
        </section>
    );
}
