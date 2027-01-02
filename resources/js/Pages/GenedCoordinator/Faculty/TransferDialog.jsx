import { useState } from 'react';
import axios from 'axios';
import { useMutation } from '@tanstack/react-query';
import { ArrowRight, History, Info, Search } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { beforeText, findTeachers, groupTeachers, jobsText, loadText, teachersText } from '@/Lib/genedFaculty';
import { formatName } from '@/Lib/InfoUtils';
import { errorText } from '@/Pages/Grades/gradeUpload';

function Teacher({ teacher, checked, onToggle }) {
    const before = teacher.suggested && beforeText(teacher.before);

    return (
        <li>
            <label className="flex cursor-pointer items-start gap-3 rounded-md px-2 py-2 text-sm hover:bg-muted">
                <Checkbox className="mt-0.5" checked={checked} onCheckedChange={onToggle} />
                <span className="min-w-0 flex-1">
                    <span className="flex flex-wrap items-baseline justify-between gap-x-3">
                        <span className="font-medium">{formatName(teacher, { format: 'LFM' })}</span>
                        <span className="text-[13px] text-muted-foreground">{loadText(teacher)}</span>
                    </span>
                    <span className="block text-[13px] text-muted-foreground">
                        {[teacher.department, teacher.user_id_no, !teacher.active && 'Inactive'].filter(Boolean).join(' · ')}
                    </span>
                    {before && (
                        <span className="mt-0.5 flex items-start gap-1.5 text-[13px] text-amber-700 dark:text-amber-400">
                            <History aria-hidden="true" className="mt-0.5 size-3.5 shrink-0" />{before}
                        </span>
                    )}
                </span>
            </label>
        </li>
    );
}

function Group({ group, chosen, onChange }) {
    const ids = group.teachers.map(({ id }) => id);
    const picked = ids.filter((id) => chosen.has(id)).length;

    return (
        <section className="border-t first:border-t-0">
            {/* Solid, and above the checkboxes that scroll under it. */}
            <div className="sticky top-0 z-10 flex items-center gap-3 bg-muted px-3 py-2 text-sm">
                <Checkbox
                    aria-label={`Everyone in “${group.name}”`}
                    checked={picked === ids.length ? true : picked > 0 ? 'indeterminate' : false}
                    onCheckedChange={() => onChange(ids, picked < ids.length)}
                />
                <h3 className="font-semibold">{group.name}</h3>
                <span className="ml-auto tabular-nums text-muted-foreground">{picked > 0 ? `${picked} of ${ids.length}` : ids.length}</span>
            </div>
            <ul className="p-1">
                {group.teachers.map((teacher) => (
                    <Teacher key={teacher.id} teacher={teacher} checked={chosen.has(teacher.id)} onToggle={() => onChange([teacher.id], !chosen.has(teacher.id))} />
                ))}
            </ul>
        </section>
    );
}

function TransferForm({ others, staying, onClose, onSaved }) {
    const [search, setSearch] = useState('');
    const [chosen, setChosen] = useState(() => new Set());
    const [showRest, setShowRest] = useState(false);

    const groups = groupTeachers(findTeachers(others, search)).filter(({ teachers }) => teachers.length > 0);
    const rest = groups.find(({ id }) => id === 'none');
    // Most of the school: only when asked for, or when someone is searched.
    const hideRest = rest && !showRest && search.trim() === '' && groups.length > 1;
    const shown = hideRest ? groups.filter((group) => group !== rest) : groups;

    const change = (ids, add) => setChosen((current) => {
        const next = new Set(current);
        ids.forEach((id) => (add ? next.add(id) : next.delete(id)));
        return next;
    });

    const save = useMutation({
        mutationFn: () => axios.post(route('gened-coordinator.faculty.transfer'), { teachers: [...chosen] }),
        onSuccess: () => {
            toast.success(`${teachersText(chosen.size)} moved to the GenEd faculty`);
            onSaved();
            onClose();
        },
    });

    return (
        <>
            <DialogHeader className="text-left">
                <DialogTitle>Move teachers to the GenEd faculty</DialogTitle>
                <DialogDescription>
                    You then check the grades of all their classes instead of their program head, also the ones already submitted. They keep their account, classes and pages.
                </DialogDescription>
            </DialogHeader>

            <div className="flex min-h-0 flex-1 flex-col overflow-hidden rounded-lg border">
                <div className="relative border-b">
                    <Search aria-hidden="true" className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        type="search"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Search a teacher"
                        aria-label="Search a teacher"
                        className="h-11 border-0 pl-9 shadow-none focus-visible:ring-0 sm:h-10"
                    />
                </div>
                {/* relative: the checkboxes have a hidden part that would make the whole window scroll. */}
                <div className="relative min-h-0 flex-1 overflow-y-auto sm:h-[22rem] sm:flex-none">
                    {shown.map((group) => <Group key={group.id} group={group} chosen={chosen} onChange={change} />)}
                    {groups.length === 0 && (
                        <p className="p-10 text-center text-sm text-muted-foreground">
                            {search.trim() ? `No one matches “${search.trim()}”.` : 'There is no one left to move.'}
                        </p>
                    )}
                    {hideRest && (
                        <div className="border-t p-2 text-center">
                            <Button type="button" variant="ghost" size="sm" className="h-11 sm:h-9" onClick={() => setShowRest(true)}>
                                Show the other {teachersText(rest.teachers.length)}
                            </Button>
                        </div>
                    )}
                </div>
            </div>

            {staying.length > 0 && (
                <p className="flex items-start gap-2 text-[13px] text-muted-foreground">
                    <Info aria-hidden="true" className="mt-0.5 size-3.5 shrink-0" />
                    <span>
                        {jobsText(staying)} also only {staying.length === 1 ? 'teaches' : 'teach'} GenEd. They can’t be moved, because they would lose the pages of that job. Their program head keeps checking their grades.
                    </span>
                </p>
            )}
            {save.isError && <p role="alert" className="text-sm text-destructive">{errorText(save.error)}</p>}

            <DialogFooter className="flex-col-reverse gap-2 sm:flex-row sm:space-x-0">
                <Button type="button" variant="ghost" className="h-11 sm:h-9" disabled={save.isPending} onClick={onClose}>Cancel</Button>
                <Button type="button" className="h-11 sm:h-9" disabled={save.isPending || chosen.size === 0} onClick={() => save.mutate()}>
                    {chosen.size === 0 ? 'Pick who to move' : <>Move {teachersText(chosen.size)}<ArrowRight aria-hidden="true" /></>}
                </Button>
            </DialogFooter>
        </>
    );
}

/** Picks who belongs to the GenEd coordinator from now on. */
export function TransferDialog({ open, onOpenChange, ...form }) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="flex max-h-[calc(100svh-2rem)] w-[calc(100%-2rem)] max-w-xl flex-col rounded-xl">
                <TransferForm {...form} onClose={() => onOpenChange(false)} />
            </DialogContent>
        </Dialog>
    );
}
