import React, { useEffect, useState } from 'react';
import { Head } from '@inertiajs/react';
import { ChevronRight, History, KeyRound, Mail, Palette, UserCircle } from 'lucide-react';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import ProfileInformation from './Partials/ProfileInformation';
import ChangePassword from './Partials/ChangePassword';
import ChangeEmail from './Partials/ChangeEmail';
import Appearance from './Partials/Appearance';
import Activity from './Partials/Activity';

const tabs = [
    {
        value: 'profile',
        label: 'Profile',
        title: 'Profile information',
        description: 'Name, contact & address',
        icon: UserCircle,
    },
    {
        value: 'email',
        label: 'Email',
        title: 'Email address',
        description: 'Change your sign-in email',
        icon: Mail,
    },
    {
        value: 'password',
        label: 'Password',
        title: 'Password',
        description: 'Keep your account secure',
        icon: KeyRound,
    },
    {
        value: 'appearance',
        label: 'Appearance',
        title: 'Appearance',
        description: 'Dark mode & colour theme',
        icon: Palette,
    },
    {
        value: 'activity',
        label: 'Activity',
        title: 'Activity',
        description: 'Your sign-ins & changes',
        icon: History,
    },
];

const DESKTOP_QUERY = '(min-width: 1024px)';

// The tab named in the address (#password), or Profile.
function tabFromHash() {
    if (typeof window === 'undefined') return 'profile';
    const hash = window.location.hash.slice(1);
    return tabs.some((tab) => tab.value === hash) ? hash : 'profile';
}

export default function Index({ user = {} }) {
    // The open tab is kept in the address (#appearance), so a reload or
    // coming Back here opens the same one.
    const [activeTab, setActiveTab] = useState(tabFromHash);

    const openTab = (value) => {
        setActiveTab(value);
        // Replaced, not added: Back still leaves Settings. Inertia's state is kept.
        window.history.replaceState(window.history.state, '', `#${value}`);
        // The tabs stay in view while scrolling, so start the next one from its top.
        window.scrollTo({ top: 0 });
    };

    // A link or typed address with another #tab.
    useEffect(() => {
        const follow = () => setActiveTab(tabFromHash());
        window.addEventListener('hashchange', follow);
        return () => window.removeEventListener('hashchange', follow);
    }, []);
    const [desktop, setDesktop] = useState(
        () => typeof window !== 'undefined' && window.matchMedia(DESKTOP_QUERY).matches
    );

    useEffect(() => {
        const media = window.matchMedia(DESKTOP_QUERY);
        const update = () => setDesktop(media.matches);
        update();
        media.addEventListener('change', update);
        return () => media.removeEventListener('change', update);
    }, []);

    const userInfo = {
        user_id_no: user.user_id_no ?? '',
        user_id: user.user_id ?? '',
        first_name: user.first_name ?? '',
        last_name: user.last_name ?? '',
        middle_name: user.middle_name ?? '',
        email: user.email ?? '',
        contact_number: user.contact_number ?? '',
        gender: user.gender ?? '',
        birthday: user.birthday ?? '',
        present_address: user.present_address ?? '',
        zip_code: user.zip_code ?? '',
    };

    return (
        <div className="mx-auto w-full max-w-6xl space-y-6 pb-6 sm:pb-10 lg:pt-10">
            {/* <Head title="Profile Settings" /> */}

            {/* <header className="space-y-1 border-b pb-6">
                <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">Settings</h1>
                <p className="text-sm text-muted-foreground">
                    Manage your personal information and account security.
                </p>
            </header> */}

            <Tabs
                value={activeTab}
                onValueChange={openTab}
                orientation={desktop ? 'vertical' : 'horizontal'}
                className="flex w-full min-w-0 flex-col gap-6 lg:flex-row lg:items-start lg:gap-8"
            >
                {/* Nav: segmented control on mobile, card on desktop. Sticks where it starts, so it
                    never moves: right under the app's top bar (h-14), or on desktop in line with the card (pt-10 + main's p-4). */}
                <aside className="sticky top-14 z-30 -mx-4 -mb-2 -mt-4 shrink-0 bg-background/95 px-4 py-2 backdrop-blur-sm lg:top-28 lg:z-auto lg:m-0 lg:w-72 lg:bg-transparent lg:p-0 lg:backdrop-blur-none">
                    <TabsList
                        aria-label="Settings"
                        className="grid h-auto w-full grid-cols-5 gap-1 rounded-xl bg-muted/50 p-1 lg:grid-cols-1 lg:gap-1.5 lg:rounded-2xl lg:border lg:bg-card lg:p-2"
                    >
                        {tabs.map(({ value, label, title, description, icon: Icon }) => (
                            <TabsTrigger
                                key={value}
                                value={value}
                                className="group relative min-h-14 min-w-0 flex-col gap-1 whitespace-normal rounded-lg px-2 py-2.5 text-xs text-muted-foreground transition-colors data-[state=active]:bg-background data-[state=active]:text-primary data-[state=active]:shadow-sm sm:text-sm lg:min-h-0 lg:flex-row lg:justify-start lg:gap-3 lg:px-3 lg:py-3 lg:text-left lg:hover:bg-muted/60 lg:data-[state=active]:bg-primary/10 lg:data-[state=active]:shadow-none"
                            >
                                {/* Active indicator (desktop) */}
                                <span
                                    aria-hidden="true"
                                    className="absolute inset-y-2.5 left-0 hidden w-1 rounded-full bg-primary opacity-0 transition-opacity group-data-[state=active]:opacity-100 lg:block"
                                />

                                <span className="flex shrink-0 items-center justify-center transition-colors lg:h-9 lg:w-9 lg:rounded-lg lg:bg-muted lg:group-data-[state=active]:bg-primary/15">
                                    <Icon aria-hidden="true" className="h-4 w-4" />
                                </span>

                                <span className="min-w-0 lg:flex-1">
                                    <span className="block font-medium lg:hidden">{label}</span>
                                    <span className="hidden text-sm font-medium lg:block">{title}</span>
                                    <span className="hidden truncate text-xs font-normal text-muted-foreground lg:block">
                                        {description}
                                    </span>
                                </span>

                                <ChevronRight
                                    aria-hidden="true"
                                    className="hidden h-4 w-4 shrink-0 opacity-0 transition-opacity group-data-[state=active]:opacity-100 lg:block"
                                />
                            </TabsTrigger>
                        ))}
                    </TabsList>
                </aside>

                <div className="min-w-0 flex-1">
                    <TabsContent value="profile" className="m-0 animate-in fade-in-0 duration-200">
                        <ProfileInformation userInfo={userInfo} />
                    </TabsContent>
                    <TabsContent value="email" className="m-0 animate-in fade-in-0 duration-200">
                        <ChangeEmail currentEmail={userInfo.email} />
                    </TabsContent>
                    <TabsContent value="password" className="m-0 animate-in fade-in-0 duration-200">
                        <ChangePassword />
                    </TabsContent>
                    <TabsContent value="appearance" className="m-0 animate-in fade-in-0 duration-200">
                        <Appearance />
                    </TabsContent>
                    <TabsContent value="activity" className="m-0 animate-in fade-in-0 duration-200">
                        <Activity onChangePassword={() => openTab('password')} />
                    </TabsContent>
                </div>
            </Tabs>
        </div>
    );
}

Index.layout = (page) => <AuthenticatedLayout children={page} title="Settings" stickyContent />