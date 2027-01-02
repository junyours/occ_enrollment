import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Pencil, UserRound, UserRoundPlus } from 'lucide-react';
import { SidePanel } from '@/Components/SidePanel';
import {
    AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter,
    AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Button, buttonVariants } from '@/Components/ui/button';
import UserRoleBadge from '@/Components/ui/UserRoleBadge';
import { formatName } from '@/Lib/InfoUtils';
import { plainDate } from './accountNotes';
import NewUserForm from './NewUserForm';
import PanelFooter from './PanelFooter';
import RoleForm from './RoleForm';
import SigningIn from './SigningIn';
import SwitchedOffBadge from './SwitchedOffBadge';
import UserForm from './UserForm';

const Detail = ({ label, wide, children }) => (
    <div className={wide ? 'col-span-2' : undefined}>
        <dt className="text-xs text-muted-foreground">{label}</dt>
        <dd className={`mt-0.5 break-words text-sm ${children ? 'font-medium' : 'text-muted-foreground'}`}>{children || 'Not set'}</dd>
    </div>
);

function Details({ person }) {
    const status = person.civil_status;

    return (
        <dl className="grid grid-cols-2 gap-x-6 gap-y-4 rounded-xl border bg-card p-4">
            <Detail label="First name">{person.first_name}</Detail>
            <Detail label="Middle name">{person.middle_name}</Detail>
            <Detail label="Last name">{person.last_name}</Detail>
            {person.user_role === 'student'
                ? <Detail label="Gender">{person.gender}</Detail>
                : <><Detail label="Post-nominals">{person.post_nominals}</Detail><Detail label="Gender">{person.gender}</Detail></>}
            <Detail label="Birthday">{person.birthday && plainDate(person.birthday)}</Detail>
            <Detail label="Civil status">{status && status[0].toUpperCase() + status.slice(1)}</Detail>
            <Detail label="Contact number">{person.contact_number}</Detail>
            <Detail label="Zip code">{person.zip_code}</Detail>
            <Detail label="Present address" wide>{person.present_address}</Detail>
        </dl>
    );
}

/** One person's account, for the MIS: how they sign in, and their details. Without a person it makes a new one. */
export default function UserPanel({ person: listed, departments, open, onClose }) {
    const [person, setPerson] = useState(listed);
    // The temporary password, for as long as this is open: it can't be read again later.
    const [password, setPassword] = useState(null);
    // The field to start in, '' for the first look at all of them, 'role', or null while not editing.
    const [editing, setEditing] = useState(null);
    const [isDirty, setIsDirty] = useState(false);
    const [asksToClose, setAsksToClose] = useState(false);
    const [message, setMessage] = useState(null);
    const name = person && formatName(person, { defaultValue: person.user_id_no });
    const initials = `${person?.first_name?.trim()[0] ?? ''}${person?.last_name?.trim()[0] ?? ''}`.toUpperCase();
    const Icon = person ? UserRound : UserRoundPlus;

    const edit = (field) => { setEditing(field); setMessage(null); };
    const stopEditing = () => { setEditing(null); setIsDirty(false); };

    const refreshList = () => router.reload({ only: ['users', 'toFix'] });
    const change = (changes) => {
        setPerson((current) => ({ ...current, ...changes }));
        refreshList();
    };

    const showNew = (made, itsPassword) => {
        setPerson(made);
        setPassword(itsPassword);
        setIsDirty(false);
        setMessage({ text: 'Account created' });
        refreshList();
    };

    return (
        <SidePanel
            open={open}
            onOpenChange={(next) => {
                if (next) return true;
                if (isDirty) {
                    setAsksToClose(true);
                    return false;
                }
                onClose();
                return true;
            }}
            start={(
                <span aria-hidden="true" className="flex size-12 shrink-0 items-center justify-center rounded-full bg-primary/10 text-base font-semibold text-primary dark:bg-primary/20">
                    {initials || <Icon className="size-5" />}
                </span>
            )}
            title={person ? (initials ? name : 'No name yet') : 'Add user'}
            badge={person && !person.can_sign_in && <SwitchedOffBadge />}
            description={person
                ? <span className="mt-1 flex flex-wrap items-center gap-2">{person.user_id_no}<UserRoleBadge role={person.user_role} /></span>
                : 'You get a temporary password to give them.'}
            className="data-[swipe-axis=x]:sm:w-[37.5rem]"
        >
            {!person ? (
                <NewUserForm departments={departments} onDirty={setIsDirty} onCreated={showNew} onCancel={() => (isDirty ? setAsksToClose(true) : onClose())} />
            ) : editing === 'role' ? (
                <RoleForm
                    person={person}
                    departments={departments}
                    onDirty={setIsDirty}
                    onCancel={stopEditing}
                    onSaved={(changed) => { change(changed); stopEditing(); setMessage({ text: 'Role changed' }); }}
                />
            ) : editing !== null ? (
                <UserForm
                    person={person}
                    focusOn={editing}
                    onDirty={setIsDirty}
                    onCancel={stopEditing}
                    onSaved={(saved) => { setPerson(saved); stopEditing(); setMessage({ text: 'Saved' }); }}
                />
            ) : (
                <>
                    <div className="min-h-0 flex-1 space-y-7 overflow-y-auto overscroll-contain px-5 py-5 sm:px-6">
                        <section aria-labelledby="mis-account">
                            <h3 id="mis-account" className="mb-2.5 flex h-8 items-center text-sm font-semibold">Account</h3>
                            <SigningIn person={person} name={name} password={password} onPassword={setPassword} onChanged={change} onChangeEmail={() => edit('email')} onChangeRole={() => edit('role')} onSay={setMessage} />
                        </section>
                        <section aria-labelledby="mis-details">
                            <div className="mb-2.5 flex h-8 items-center justify-between">
                                <h3 id="mis-details" className="text-sm font-semibold">Details</h3>
                                <Button type="button" variant="outline" size="sm" onClick={() => edit('')}><Pencil aria-hidden="true" />Edit</Button>
                            </div>
                            <Details person={person} />
                        </section>
                    </div>
                    <PanelFooter message={message}>
                        <Button type="button" variant="outline" onClick={onClose}>Done</Button>
                    </PanelFooter>
                </>
            )}

            <AlertDialog open={asksToClose} onOpenChange={setAsksToClose}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Close without saving?</AlertDialogTitle>
                        <AlertDialogDescription>{person ? `What you changed for ${name} is not saved yet.` : 'The account is not made yet.'}</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Keep editing</AlertDialogCancel>
                        <AlertDialogAction className={buttonVariants({ variant: 'destructive' })} onClick={onClose}>Close without saving</AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </SidePanel>
    );
}
