import React, { useState } from 'react';
import { Plus } from 'lucide-react';
import { router } from '@inertiajs/react';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import { Button } from '@/Components/ui/button';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import UserPanel from './UserPanel';
import UsersTable from './UsersTable';
import AccountsToFix from './AccountsToFix';
import { cn, userRoles } from '@/Lib/Utils';
import PaginationPages from '@/Components/ui/PaginationPages';
import SearchBar from '@/Components/ui/SearchBar';

export default function Index({ users, filters, toFix, departments }) {
    // The person in the panel, or nobody for a new one. They stay in it while it slides out.
    const [shown, setShown] = useState({ person: null, open: false, count: 0 });
    const show = (person) => setShown(({ count }) => ({ person, open: true, count: count + 1 }));
    const [fix, setFix] = useState(filters.fix ?? null);
    const [isLoading, setIsLoading] = useState(false);
    const [search, setSearch] = useState(filters.search || '');
    const [searchField, setSearchField] = useState(filters.searchField || 'all');
    const [roleFilter, setRoleFilter] = useState(filters.role || 'all');

    const searchableFields = [
        { value: 'all', label: 'All Fields' },
        { value: 'user_id_no', label: 'User ID' },
        { value: 'first_name', label: 'First Name' },
        { value: 'last_name', label: 'Last Name' },
        { value: 'email', label: 'Email' },
        { value: 'user_role', label: 'Role' },
        { value: 'contact_number', label: 'Contact Number' },
    ];

    const load = (query) => router.get(route('mis-users'), query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onStart: () => setIsLoading(true),
        onFinish: ({ completed }) => completed && setIsLoading(false),
    });

    const handleSearch = (changed = {}) => load({
        search: search,
        searchField: searchField,
        role: roleFilter,
        fix: fix ?? undefined,
        ...changed,
    });

    const handleRoleChange = (role) => {
        setRoleFilter(role);
        handleSearch({ role });
    };

    const handleSearchFieldChange = (field) => {
        setSearchField(field);
        // With nothing typed, the field alone changes nothing in the list.
        if (search) handleSearch({ searchField: field });
    };

    const showOnly = (kind) => {
        setFix(kind);
        setSearch('');
        setSearchField('all');
        setRoleFilter('all');
        load(kind ? { fix: kind } : {});
    };

    const handleClearSearch = () => showOnly(fix);

    return (
        <div className="p-6 space-y-6">
            <div className="flex flex-col gap-4">

                <div className="flex items-center justify-between">
                    {/* <h1 className="text-3xl font-bold">User Management</h1> */}
                    <Button onClick={() => show(null)}>
                        <Plus className="h-4 w-4 mr-2" />
                        Add User
                    </Button>
                </div>

                <AccountsToFix counts={toFix} chosen={fix} onChoose={showOnly} />

                <div className="flex flex-col gap-4 md:flex-row md:justify-between">
                    <div className='flex gap-4 w-full'>
                        <div className="flex-1">
                            <label className="text-sm font-medium mb-2 block">Role Filter</label>
                            <Select value={roleFilter} onValueChange={handleRoleChange}>
                                <SelectTrigger className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        All roles
                                    </SelectItem>
                                    {userRoles({ exclude: ['super_admin', 'mis'] }).map((role) => (
                                        <SelectItem key={role.value} value={role.value}>
                                            {role.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="flex-1">
                            <label className="text-sm font-medium mb-2 block">Search Field</label>
                            <Select value={searchField} onValueChange={handleSearchFieldChange}>
                                <SelectTrigger className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {searchableFields.map((field) => (
                                        <SelectItem key={field.value} value={field.value}>
                                            {field.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    <div className='flex-row justify-end w-full self-end'>
                        <SearchBar
                            type="text"
                            placeholder={`Search by ${searchableFields.find(f => f.value === searchField)?.label.toLowerCase()}...`}
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            onSearch={() => handleSearch()}
                            onClear={handleClearSearch}
                        />
                    </div>
                </div>
            </div>

            {/* Until the new list is here, the old one is dimmed. */}
            <div aria-busy={isLoading} className={cn('space-y-6 transition-opacity', isLoading && 'pointer-events-none opacity-50')}>
                <UsersTable users={users} onShow={show} />

                <PaginationPages data={users} />
            </div>

            {shown.count > 0 && (
                <UserPanel key={shown.count} person={shown.person} departments={departments} open={shown.open} onClose={() => setShown((current) => ({ ...current, open: false }))} />
            )}
        </div>
    );
}
Index.layout = (page) => <AuthenticatedLayout>{page}</AuthenticatedLayout>;