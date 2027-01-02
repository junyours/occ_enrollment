import { useId, useState } from 'react';
import { Check, Clock, Copy, IdCard, KeyRound, LogIn, Mail } from 'lucide-react';
import axios from 'axios';
import {
    AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter,
    AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Button, buttonVariants } from '@/Components/ui/button';
import { Switch } from '@/Components/ui/switch';
import { cn, copyText, userRoles } from '@/Lib/Utils';
import { emailNote, lastSeen, passwordNote } from './accountNotes';

function Row({ id, icon: Icon, title, text, warns, below, children }) {
    return (
        <li className="px-4 py-3.5">
            <div className="flex items-center gap-3.5">
                <span aria-hidden="true" className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary dark:bg-primary/20">
                    <Icon className="size-5" />
                </span>
                <div className="min-w-0 flex-1">
                    <p id={id} className="text-[15px] font-semibold leading-6">{title}</p>
                    <p id={id && `${id}-text`} className={cn('break-words text-[13px] leading-5', warns ? 'text-amber-700 dark:text-amber-400' : 'text-muted-foreground')}>{text}</p>
                </div>
                {children}
            </div>
            {below}
        </li>
    );
}

/** The only place and the only time that the temporary password can be read. */
function TemporaryPassword({ password, isOff, onSay }) {
    const [copied, setCopied] = useState(false);

    const copy = async () => {
        if (await copyText(password)) setCopied(true);
        else onSay({ text: 'It could not be copied. Please write it down.', failed: true });
    };

    return (
        <div role="status" className="mt-3 rounded-lg border border-amber-300 bg-amber-50 p-4 text-amber-950 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-100 sm:ml-[3.375rem]">
            <p className="text-[13px] font-medium">Temporary password</p>
            <div className="mt-1 flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                <p className="select-all font-mono text-xl font-semibold tracking-wide sm:text-[22px]">{password}</p>
                <Button type="button" size="sm" variant="outline" onClick={copy} className="border-amber-300 bg-white text-amber-950 hover:bg-amber-100 hover:text-amber-950 dark:border-amber-700 dark:bg-amber-900 dark:text-amber-50 dark:hover:bg-amber-800">
                    {copied ? <Check aria-hidden="true" /> : <Copy aria-hidden="true" />}
                    {copied ? 'Copied' : 'Copy'}
                </Button>
            </div>
            <p className="mt-2 text-[13px] leading-5">
                You can read it only now, so give it to them before you close this. They choose their own when they sign in.
                {isOff && ' They can sign in only after you switch the account on.'}
            </p>
        </div>
    );
}

const failure = (error) => ({ text: error.response?.data?.message || 'It was not saved. Please try again.', failed: true });

/**
 * The role, how the person signs in, and what the MIS can do when they can't. `password` is the temporary one that
 * was just given, and `onSay` shows how it went.
 */
export default function SigningIn({ person, name, password, onPassword, onChanged, onChangeEmail, onChangeRole, onSay }) {
    const switchId = useId();
    const [asking, setAsking] = useState(null);
    const [isBusy, setIsBusy] = useState(false);
    const isOff = !person.can_sign_in;
    const email = emailNote(person);
    const note = passwordNote(person);

    const reset = async () => {
        setIsBusy(true);
        onSay(null);
        try {
            const { data } = await axios.post(route('mis-users.temporary-password', person.id));
            onPassword(data.password);
            onChanged({ must_change_password: true, temporary_password_at: data.temporary_password_at });
        } catch (error) {
            onSay(failure(error));
        } finally {
            setIsBusy(false);
            setAsking(null);
        }
    };

    const turn = async (on) => {
        setIsBusy(true);
        try {
            const { data } = await axios.patch(route('mis-users.sign-in', person.id), { can_sign_in: on });
            onChanged(data);
            onSay({ text: data.can_sign_in ? 'They can sign in again.' : 'They are signed out and can no longer sign in.' });
        } catch (error) {
            onSay(failure(error));
        } finally {
            setIsBusy(false);
            setAsking(null);
        }
    };

    const questions = {
        reset: {
            title: `Reset the password of ${name}?`,
            text: 'Their old password stops working and they are signed out everywhere. First make sure that it is really them who asks, for example by their school ID.',
            action: 'Reset password',
            go: reset,
        },
        off: {
            title: `Stop ${name} from signing in?`,
            text: 'They are signed out everywhere, and cannot sign in until you turn this on again. Their classes and grades stay.',
            action: 'Switch off',
            go: () => turn(false),
        },
    };
    // Its words stay while the window fades out.
    const [question, setQuestion] = useState(questions.reset);
    const ask = (key) => { setQuestion({ ...questions[key], key }); setAsking(key); };

    return (
        <>
            <ul className="divide-y rounded-xl border bg-card">
                {person.can_change_role && (
                    <Row icon={IdCard} title="Role" text={[userRoles({ include: [person.user_role] })[0]?.label, person.department].filter(Boolean).join(', ')}>
                        <Button type="button" variant="outline" size="sm" onClick={onChangeRole} aria-label="Change the role">Change</Button>
                    </Row>
                )}
                <Row icon={Mail} title="Email" text={email.text} warns={email.warns}>
                    <Button type="button" variant="outline" size="sm" onClick={onChangeEmail} aria-label={person.email ? 'Change the email' : 'Add an email'}>{person.email ? 'Change' : 'Add'}</Button>
                </Row>
                <Row
                    icon={KeyRound}
                    title="Password"
                    text={note.text}
                    warns={note.waiting && !password}
                    below={password && <TemporaryPassword key={password} password={password} isOff={isOff} onSay={onSay} />}
                >
                    <Button type="button" variant="outline" size="sm" onClick={() => ask('reset')} aria-label="Reset the password">Reset</Button>
                </Row>
                <Row
                    id={switchId}
                    icon={LogIn}
                    title="Can sign in"
                    text={isOff ? 'Off on the website, the phone app and connected apps' : 'On the website, the phone app and connected apps'}
                    warns={isOff}
                >
                    <Switch
                        aria-labelledby={switchId}
                        aria-describedby={`${switchId}-text`}
                        checked={!isOff}
                        disabled={isBusy}
                        onCheckedChange={(on) => (on ? turn(true) : ask('off'))}
                    />
                </Row>
                <Row icon={Clock} title="Last seen" text={lastSeen(person)} />
            </ul>

            <AlertDialog open={asking !== null} onOpenChange={(open) => !open && !isBusy && setAsking(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>{question.title}</AlertDialogTitle>
                        <AlertDialogDescription>{question.text}</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={isBusy}>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            disabled={isBusy}
                            className={question.key === 'off' ? buttonVariants({ variant: 'destructive' }) : undefined}
                            onClick={(event) => { event.preventDefault(); question.go(); }}
                        >
                            {isBusy ? 'Please wait…' : question.action}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}
