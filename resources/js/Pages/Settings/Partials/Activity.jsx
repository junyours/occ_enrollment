import React, { useState } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import axios from 'axios';
import { format, isToday, isYesterday } from 'date-fns';
import { Download, History, KeyRound, LogIn, LogOut, Mail, PencilLine, Plus, ShieldAlert, Trash2, UserCircle } from 'lucide-react';

import Pagination from '@/Components/UseQueryTable/Pagination';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Skeleton } from '@/Components/ui/skeleton';
import { cn } from '@/Lib/Utils';

const FILTERS = [
    { value: false, label: 'Everything' },
    { value: true, label: 'Sign-ins & security' },
];

const ICONS = [
    [/signed_in$|sign_in_allowed$/, LogIn],
    [/signed_out$/, LogOut],
    [/sign_in_blocked$/, ShieldAlert],
    [/password_changed$/, KeyRound],
    [/email_changed$/, Mail],
    [/information_updated$/, UserCircle],
    [/downloaded$/, Download],
    [/created$|enrolled$|added$|uploaded$/, Plus],
    [/deleted$|removed$|unenrolled$/, Trash2],
];

const iconOf = (action) => ICONS.find(([pattern]) => pattern.test(action))?.[1] ?? PencilLine;

function dayOf(date) {
    if (isToday(date)) return 'Today';
    if (isYesterday(date)) return 'Yesterday';
    return format(date, 'MMM d, yyyy');
}

/** What the signed-in person did, newest first, under the day they did it. */
export default function Activity({ onChangePassword }) {
    const [securityOnly, setSecurityOnly] = useState(false);
    const [page, setPage] = useState(1);

    const { data, isPending, isError, refetch } = useQuery({
        queryKey: ['settings.activity', securityOnly, page],
        queryFn: async () => (await axios.get(route('settings.activity'), {
            params: { page, security: securityOnly ? 1 : 0 },
        })).data,
        placeholderData: keepPreviousData,
    });

    const days = [];
    (data?.data ?? []).forEach((entry) => {
        const date = new Date(entry.created_at);
        const day = dayOf(date);
        if (days.at(-1)?.day !== day) days.push({ day, entries: [] });
        days.at(-1).entries.push({ ...entry, time: format(date, 'h:mm a') });
    });

    return (
        <Card className="w-full min-w-0 gap-0 overflow-hidden rounded-2xl py-0 shadow-sm">
            <CardHeader className="mt-0 border-b bg-muted/20 p-5 sm:p-6">
                <div className="flex items-start gap-3">
                    <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <History aria-hidden="true" className="h-5 w-5" />
                    </div>
                    <div className="min-w-0 space-y-1">
                        <CardTitle className="text-lg font-semibold tracking-tight">Your activity</CardTitle>
                        <CardDescription className="text-sm leading-relaxed">
                            Your sign-ins, and the changes the SIS keeps a record of. See a sign-in that wasn’t you?{' '}
                            <button type="button" onClick={onChangePassword} className="font-medium text-primary underline-offset-4 hover:underline">
                                Change your password
                            </button>
                            .
                        </CardDescription>
                    </div>
                </div>
            </CardHeader>

            <CardContent className="space-y-6 p-5 sm:p-6">
                <div role="group" aria-label="Show" className="flex flex-wrap gap-2">
                    {FILTERS.map(({ value, label }) => (
                        <Button
                            key={label}
                            type="button"
                            size="sm"
                            variant={securityOnly === value ? 'default' : 'outline'}
                            aria-pressed={securityOnly === value}
                            onClick={() => { setSecurityOnly(value); setPage(1); }}
                        >
                            {label}
                        </Button>
                    ))}
                </div>

                {isPending ? (
                    <div className="space-y-4" role="status" aria-label="Loading your activity">
                        {[...Array(5)].map((_, index) => <Skeleton key={index} className="h-10 w-full" />)}
                    </div>
                ) : isError ? (
                    <div className="space-y-3" role="alert">
                        <p className="text-sm text-destructive">Your activity couldn’t be loaded.</p>
                        <Button type="button" variant="outline" size="sm" onClick={() => refetch()}>Try again</Button>
                    </div>
                ) : days.length === 0 ? (
                    <p className="py-8 text-center text-sm text-muted-foreground">Nothing here yet.</p>
                ) : (
                    days.map(({ day, entries }) => (
                        <section key={day} className="space-y-1">
                            <h3 className="text-sm font-semibold">{day}</h3>
                            <ul className="divide-y">
                                {entries.map(({ id, action, text, device, time }) => {
                                    const Icon = iconOf(action);
                                    return (
                                        <li key={id} className="flex items-start gap-3 py-3">
                                            <Icon
                                                aria-hidden="true"
                                                className={cn('mt-0.5 size-4 shrink-0', Icon === ShieldAlert ? 'text-destructive' : 'text-muted-foreground')}
                                            />
                                            <div className="min-w-0 flex-1">
                                                <p className="break-words text-sm">{text}</p>
                                                {device && <p className="text-xs text-muted-foreground">{device}</p>}
                                            </div>
                                            <time className="shrink-0 text-xs tabular-nums leading-5 text-muted-foreground">{time}</time>
                                        </li>
                                    );
                                })}
                            </ul>
                        </section>
                    ))
                )}

                {data && data.last_page > 1 && (
                    <Pagination page={page} setPage={(next) => { setPage(next); window.scrollTo({ top: 0 }); }} totalPages={data.last_page} data={data} />
                )}
            </CardContent>
        </Card>
    );
}
