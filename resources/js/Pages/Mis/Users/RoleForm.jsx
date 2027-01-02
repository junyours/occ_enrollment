import { useEffect, useId, useState } from 'react';
import { Ban, Check, TriangleAlert } from 'lucide-react';
import axios from 'axios';
import { Button } from '@/Components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import { userRoles } from '@/Lib/Utils';
import { Field } from './FormParts';
import PanelFooter from './PanelFooter';
import { IN_DEPARTMENT, whatChanges } from './roleChanges';

const labelOf = (role) => userRoles({ include: [role] })[0]?.label ?? role;

const Line = ({ icon: Icon, color, children }) => (
    <li className="flex gap-2.5">
        <Icon aria-hidden="true" className={`mt-0.5 size-4 shrink-0 ${color}`} />
        <span className="min-w-0">{children}</span>
    </li>
);

/** Gives the person another role. Before that, it shows what they gain and lose. */
export default function RoleForm({ person, departments, onDirty, onSaved, onCancel }) {
    const id = useId();
    const [details, setDetails] = useState(null);
    const [attempt, setAttempt] = useState(0);
    const [role, setRole] = useState('');
    const [departmentId, setDepartmentId] = useState('');
    const [message, setMessage] = useState(null);
    const [isBusy, setIsBusy] = useState(false);

    useEffect(() => {
        let isHere = true;
        setMessage(null);
        axios.get(route('mis-users.role', person.id))
            .then(({ data }) => {
                if (!isHere) return;
                setDetails(data);
                setRole(person.user_role);
                setDepartmentId(data.department_id ? String(data.department_id) : '');
            })
            .catch(() => isHere && setMessage({ text: 'This could not be loaded.', failed: true }));

        return () => { isHere = false; };
    }, [person.id, person.user_role, attempt]);

    const needsDepartment = IN_DEPARTMENT.includes(role);
    const shortName = (wanted) => departments.find(({ id: one }) => String(one) === String(wanted))?.department_name_abbreviation;
    const hasChanged = Boolean(details) && (
        role !== person.user_role || (needsDepartment && departmentId !== '' && departmentId !== String(details.department_id ?? ''))
    );
    const isComplete = hasChanged && (!needsDepartment || departmentId !== '');
    const outcome = isComplete && whatChanges({
        from: { role: person.user_role, label: labelOf(person.user_role), department: person.department },
        to: { role, label: labelOf(role), department: needsDepartment ? shortName(departmentId) : null },
        classes: details.classes,
        isOnlyOne: details.is_only_one,
        headOfDepartment: details.heads[departmentId],
    });

    useEffect(() => onDirty(hasChanged), [hasChanged, onDirty]);

    const save = async (event) => {
        event.preventDefault();
        setIsBusy(true);
        setMessage(null);
        try {
            const { data } = await axios.put(route('mis-users.role.change', person.id), { user_role: role, department_id: needsDepartment ? departmentId : '' });
            onSaved(data.user);
        } catch (error) {
            setMessage({ text: Object.values(error.response?.data?.errors ?? {})[0]?.[0] ?? 'The role was not changed. Please try again.', failed: true });
            setIsBusy(false);
        }
    };

    return (
        <form onSubmit={save} className="flex min-h-0 flex-1 flex-col">
            <div className="min-h-0 flex-1 space-y-6 overflow-y-auto overscroll-contain px-5 py-5 sm:px-6">
                <div>
                    <h3 className="text-sm font-semibold">Change role</h3>
                    <p className="mt-1 text-[13px] leading-5 text-muted-foreground">The role decides which pages they can open. It works right away, also where they are already signed in.</p>
                </div>

                {details ? (
                    <>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field id={`${id}-role`} label="Role">
                                <Select value={role} onValueChange={setRole}>
                                    <SelectTrigger id={`${id}-role`}><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        {userRoles({ include: details.roles }).map(({ value, label }) => (
                                            <SelectItem key={value} value={value}>{label}{value === person.user_role && ' (now)'}</SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </Field>
                            {needsDepartment && (
                                <Field id={`${id}-department`} label="Department">
                                    <Select value={departmentId} onValueChange={setDepartmentId}>
                                        <SelectTrigger id={`${id}-department`}><SelectValue placeholder="Select a department" /></SelectTrigger>
                                        <SelectContent>
                                            {departments.map((department) => (
                                                <SelectItem key={department.id} value={String(department.id)}>{department.department_name}</SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </Field>
                            )}
                        </div>

                        <section aria-live="polite" className="rounded-xl border bg-card p-4">
                            <h4 className="text-sm font-semibold">What changes</h4>
                            {outcome ? (
                                <ul className="mt-3 space-y-2.5 text-sm leading-5">
                                    {outcome.blocked && <Line icon={Ban} color="text-destructive dark:text-red-400">{outcome.blocked}</Line>}
                                    {outcome.changes.map(({ text, warns }) => (
                                        <Line key={text} icon={warns ? TriangleAlert : Check} color={warns ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400'}>{text}</Line>
                                    ))}
                                </ul>
                            ) : (
                                <p className="mt-1.5 text-[13px] leading-5 text-muted-foreground">
                                    {hasChanged || (needsDepartment && departmentId === '') ? 'Choose the department too.' : 'Nothing yet. Choose another role to see what they gain and lose.'}
                                </p>
                            )}
                        </section>
                    </>
                ) : message ? (
                    <Button type="button" variant="outline" onClick={() => setAttempt((count) => count + 1)}>Try again</Button>
                ) : (
                    <div aria-busy="true" className="space-y-6">
                        <div className="grid gap-4 sm:grid-cols-2">
                            {[0, 1].map((key) => <div key={key} className="space-y-2"><Skeleton className="h-4 w-20" /><Skeleton className="h-9 w-full" /></div>)}
                        </div>
                        <Skeleton className="h-24 w-full rounded-xl" />
                    </div>
                )}
            </div>
            <PanelFooter message={message}>
                <Button type="button" variant="outline" onClick={onCancel} disabled={isBusy}>Cancel</Button>
                <Button type="submit" disabled={isBusy || !outcome || Boolean(outcome.blocked)}>{isBusy ? 'Changing…' : 'Change role'}</Button>
            </PanelFooter>
        </form>
    );
}
