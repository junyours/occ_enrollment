import { useEffect, useId, useRef, useState } from 'react';
import { useForm } from '@inertiajs/react';
import DatePicker, { todayValue } from '@/Components/DatePicker';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { cn } from '@/Lib/Utils';
import PanelFooter from './PanelFooter';

const FIELDS = [
    'user_id_no', 'email', 'first_name', 'middle_name', 'last_name', 'post_nominals', 'gender', 'birthday',
    'civil_status', 'contact_number', 'present_address', 'zip_code',
];

function Field({ id, label, problem, note, className, children }) {
    return (
        <div className={cn('space-y-1.5', className)}>
            <Label id={`${id}-label`} htmlFor={id}>{label}</Label>
            {children}
            {note && <p className="text-xs text-muted-foreground">{note}</p>}
            {problem && <p id={`${id}-problem`} role="alert" className="text-xs text-destructive">{problem}</p>}
        </div>
    );
}

const Group = ({ title, children }) => (
    <fieldset>
        <legend className="mb-3 text-sm font-semibold">{title}</legend>
        <div className="grid gap-4 sm:grid-cols-2">{children}</div>
    </fieldset>
);

/** Changes the ID number, the email and the personal details. `focusOn` is the field to start in. */
export default function UserForm({ person, focusOn, onDirty, onSaved, onCancel }) {
    const id = useId();
    const form = useRef(null);
    const { data, setData, put, processing, errors, isDirty, transform } = useForm(
        Object.fromEntries(FIELDS.map((field) => [field, person[field] ?? ''])),
    );
    const [message, setMessage] = useState(null);
    const isStudent = person.user_role === 'student';

    useEffect(() => onDirty(isDirty), [isDirty, onDirty]);
    useEffect(() => {
        if (focusOn) form.current.elements[focusOn]?.focus();
    }, [focusOn]);
    useEffect(() => {
        form.current.querySelector('[aria-invalid="true"]')?.focus();
    }, [errors]);

    const save = (event) => {
        event.preventDefault();
        // Send the email only when it was edited here, so a list that has been open for a while
        // cannot undo a change the person made to it themselves.
        transform(({ email, ...rest }) => (email === (person.email ?? '') ? rest : { ...rest, email }));
        setMessage(null);
        put(route('mis-users.update', person.id), {
            preserveScroll: true,
            onSuccess: ({ props }) => {
                // Keep showing what was saved, also when the person no longer matches the search.
                onSaved(props.users.data.find((user) => user.id === person.id) ?? { ...person, ...data });
            },
            onError: () => setMessage({ text: 'Nothing was saved. Please check the form.', failed: true }),
        });
    };

    const field = (name) => ({ id: `${id}-${name}`, problem: errors[name] });
    const control = (name) => ({
        id: `${id}-${name}`,
        name,
        'aria-invalid': Boolean(errors[name]),
        'aria-describedby': errors[name] ? `${id}-${name}-problem` : undefined,
        className: errors[name] && 'border-destructive',
    });
    const text = (name) => ({ ...control(name), value: data[name], onChange: ({ target }) => setData(name, target.value) });

    const choice = (name, placeholder, options) => (
        <Select value={data[name]} onValueChange={(value) => setData(name, value)}>
            <SelectTrigger {...control(name)}><SelectValue placeholder={placeholder} /></SelectTrigger>
            <SelectContent>
                {options.map(([value, label]) => <SelectItem key={value} value={value}>{label}</SelectItem>)}
            </SelectContent>
        </Select>
    );

    return (
        <form ref={form} onSubmit={save} className="flex min-h-0 flex-1 flex-col">
            <div className="min-h-0 flex-1 space-y-7 overflow-y-auto overscroll-contain px-5 py-5 sm:px-6">
                <Group title="Account">
                    <Field label="ID number" {...field('user_id_no')}><Input {...text('user_id_no')} autoComplete="off" /></Field>
                    <Field
                        label="Email"
                        note={person.profile_email && person.profile_email !== person.email && `Their profile has ${person.profile_email}. Changing it here updates both.`}
                        {...field('email')}
                    >
                        <Input {...text('email')} type="email" autoComplete="off" />
                    </Field>
                </Group>
                <Group title="Personal">
                    <Field label="First name" {...field('first_name')}><Input {...text('first_name')} /></Field>
                    <Field label="Middle name" {...field('middle_name')}><Input {...text('middle_name')} /></Field>
                    <Field label="Last name" className={cn(isStudent && 'sm:col-span-2')} {...field('last_name')}><Input {...text('last_name')} /></Field>
                    {!isStudent && (
                        <Field label="Post-nominals" {...field('post_nominals')}>
                            <Input {...text('post_nominals')} placeholder="Such as LPT, MIT" maxLength={100} />
                        </Field>
                    )}
                    <Field label="Gender" {...field('gender')}>{choice('gender', 'Select gender', [['Male', 'Male'], ['Female', 'Female']])}</Field>
                    <Field label="Birthday" {...field('birthday')}>
                        <DatePicker
                            id={`${id}-birthday`}
                            labelledBy={`${id}-birthday-label`}
                            value={data.birthday}
                            onChange={(value) => setData('birthday', value)}
                            max={todayValue()}
                            startMonth={new Date(1940, 0)}
                        />
                    </Field>
                    <Field label="Civil status" {...field('civil_status')}>
                        {choice('civil_status', 'Select status', [['single', 'Single'], ['married', 'Married'], ['widowed', 'Widowed'], ['divorced', 'Divorced']])}
                    </Field>
                </Group>
                <Group title="Contact">
                    <Field label="Contact number" {...field('contact_number')}><Input {...text('contact_number')} type="tel" placeholder="09XX XXX XXXX" /></Field>
                    <Field label="Zip code" {...field('zip_code')}><Input {...text('zip_code')} inputMode="numeric" /></Field>
                    <Field label="Present address" className="sm:col-span-2" {...field('present_address')}><Input {...text('present_address')} /></Field>
                </Group>
            </div>
            <PanelFooter message={message}>
                <Button type="button" variant="outline" onClick={onCancel} disabled={processing}>Cancel</Button>
                <Button type="submit" disabled={processing || !isDirty}>{processing ? 'Saving…' : 'Save changes'}</Button>
            </PanelFooter>
        </form>
    );
}
