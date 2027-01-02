import React, { useState } from 'react';
import { Plus, Search } from 'lucide-react';
import { router } from '@inertiajs/react';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import { Input } from '@/Components/ui/input';
import { Button } from '@/Components/ui/button';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import UserPanel from './UserPanel';
import UsersTable from './UsersTable';
import AddUserDialog from './AddUserDialog';
import { userRoles } from '@/Lib/Utils';
import PaginationPages from '@/Components/ui/PaginationPages';
import SearchBar from '@/Components/ui/SearchBar';

export default function Index({ users, filters }) {
    // The person in the panel. They stay in it while it slides out.
    const [shown, setShown] = useState({ person: null, open: false, count: 0 });
    const [showAddDialog, setShowAddDialog] = useState(false);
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

    const handleSearch = (changed = {}) => {
        router.get(route('mis-users'), {
            search: search,
            searchField: searchField,
            role: roleFilter,
            ...changed,
        }, {
            preserveState: true,
            replace: true,
        });
    };

    const handleRoleChange = (role) => {
        setRoleFilter(role);
        handleSearch({ role });
    };

    const handleSearchFieldChange = (field) => {
        setSearchField(field);
        // With nothing typed, the field alone changes nothing in the list.
        if (search) handleSearch({ searchField: field });
    };

    const handleClearSearch = () => {
        setSearch('');
        setSearchField('all');
        setRoleFilter('all');
        router.get(route('mis-users'), {}, {
            preserveState: true,
            replace: true,
        });
    };

    return (
        <div className="p-6 space-y-6">
            <div className="flex flex-col gap-4">

                <div className="flex items-center justify-between">
                    {/* <h1 className="text-3xl font-bold">User Management</h1> */}
                    <Button onClick={() => setShowAddDialog(true)}>
                        <Plus className="h-4 w-4 mr-2" />
                        Add User
                    </Button>
                </div>

                {/* <h1 className="text-3xl font-bold">User Management</h1> */}

                <div className="flex gap-4 justify-between">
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

            {/* Users */}
            <UsersTable users={users} onShow={(person) => setShown(({ count }) => ({ person, open: true, count: count + 1 }))} />

            <PaginationPages data={users} />

            {shown.person && (
                <UserPanel key={shown.count} person={shown.person} open={shown.open} onClose={() => setShown((current) => ({ ...current, open: false }))} />
            )}
            <AddUserDialog open={showAddDialog} onOpenChange={setShowAddDialog} />
        </div>
    );
}
Index.layout = (page) => <AuthenticatedLayout>{page}</AuthenticatedLayout>;