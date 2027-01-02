import { useEffect, useId, useRef, useState } from 'react';
import axios from 'axios';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { userRoles } from '@/Lib/Utils';
import { Field, Group } from './FormParts';
import PanelFooter from './PanelFooter';
import { IN_DEPARTMENT } from './roleChanges';

const EMPTY = { user_id_no: '', user_role: '', department_id: '', first_name: '', middle_name: '', last_name: '', email: '' };

/** Makes an account. `onCreated` gets the person and their temporary password. */
export default function NewUserForm({ departments, onDirty, onCreated, onCancel }) {
    const id = useId();
    const form = useRef(null);
    const [data, setData] = useState(EMPTY);
    const [problems, setProblems] = useState({});
    const [message, setMessage] = useState(null);
    const [isBusy, setIsBusy] = useState(false);
    const hasDepartment = IN_DEPARTMENT.includes(data.user_role);

    useEffect(() => onDirty(Object.values(data).some((value) => value.trim() !== '')), [data, onDirty]);
    useEffect(() => form.current.elements.user_id_no.focus(), []);
    useEffect(() => {
        form.current.querySelector('[aria-invalid="true"]')?.focus();
    }, [problems]);

    const change = (name, value) => setData((current) => ({ ...current, [name]: value }));

    const create = async (event) => {
        event.preventDefault();
        setIsBusy(true);
        setMessage(null);
        try {
            const { data: made } = await axios.post(route('mis-users.store'), { ...data, department_id: hasDepartment ? data.department_id : '' });
            onCreated(made.user, made.password);
        } catch (error) {
            const wrong = error.response?.data?.errors;
            setProblems(Object.fromEntries(Object.entries(wrong ?? {}).map(([name, [text]]) => [name, text])));
            setMessage({ text: wrong ? 'No account was made. Please check the form.' : 'No account was made. Please try again.', failed: true });
            setIsBusy(false);
        }
    };

    const field = (name) => ({ id: `${id}-${name}`, problem: problems[name] });
    const control = (name) => ({
        id: `${id}-${name}`,
        name,
        'aria-invalid': Boolean(problems[name]),
        'aria-describedby': problems[name] ? `${id}-${name}-problem` : undefined,
        className: problems[name] && 'border-destructive',
    });
    const text = (name) => ({ ...control(name), value: data[name], autoComplete: 'off', onChange: ({ target }) => change(name, target.value) });

    return (
        <form ref={form} onSubmit={create} noValidate className="flex min-h-0 flex-1 flex-col">
            <div className="min-h-0 flex-1 space-y-7 overflow-y-auto overscroll-contain px-5 py-5 sm:px-6">
                <Group title="Account">
                    <Field label="ID number" {...field('user_id_no')}>
                        <Input {...text('user_id_no')} placeholder={data.user_role === 'student' ? 'Such as 2026-1-12345' : 'Such as FAC-12345'} />
                    </Field>
                    <Field label="Role" {...field('user_role')}>
                        <Select value={data.user_role} onValueChange={(value) => change('user_role', value)}>
                            <SelectTrigger {...control('user_role')}><SelectValue placeholder="Select a role" /></SelectTrigger>
                            <SelectContent>
                                {userRoles({ exclude: ['super_admin', 'mis', 'gened_faculty'] }).map((role) => (
                                    <SelectItem key={role.value} value={role.value}>{role.label}</SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </Field>
                    {hasDepartment && (
                        <Field label="Department" className="sm:col-span-2" {...field('department_id')}>
                            <Select value={data.department_id} onValueChange={(value) => change('department_id', value)}>
                                <SelectTrigger {...control('department_id')}><SelectValue placeholder="Select a department" /></SelectTrigger>
                                <SelectContent>
                                    {departments.map((department) => (
                                        <SelectItem key={department.id} value={String(department.id)}>{department.department_name}</SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>
                    )}
                </Group>
                <Group title="Person">
                    <Field label="First name" {...field('first_name')}><Input {...text('first_name')} /></Field>
                    <Field label="Middle name (optional)" {...field('middle_name')}><Input {...text('middle_name')} /></Field>
                    <Field label="Last name" className="sm:col-span-2" {...field('last_name')}><Input {...text('last_name')} /></Field>
                    <Field
                        label="Email (optional)"
                        className="sm:col-span-2"
                        note="Without one they cannot use “Forgot password”, and would have to ask you."
                        {...field('email')}
                    >
                        <Input {...text('email')} type="email" />
                    </Field>
                </Group>
            </div>
            <PanelFooter message={message}>
                <Button type="button" variant="outline" onClick={onCancel} disabled={isBusy}>Cancel</Button>
                <Button type="submit" disabled={isBusy}>{isBusy ? 'Creating…' : 'Create account'}</Button>
            </PanelFooter>
        </form>
    );
}
