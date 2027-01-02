import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table'
import React from 'react'
import { Badge } from '@/Components/ui/badge'
import { Button } from '@/Components/ui/button'
import UserRoleBadge from '@/Components/ui/UserRoleBadge'
import SwitchedOffBadge from './SwitchedOffBadge'

const EmailBadge = ({ children }) => (
    <Badge variant="outline" className="whitespace-nowrap border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-300">{children}</Badge>
)

function UsersTable({ users, onShow }) {
    return (
        <div className="border rounded-lg">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>User ID</TableHead>
                        <TableHead>Name</TableHead>
                        <TableHead>Email</TableHead>
                        <TableHead>Role</TableHead>
                        <TableHead>Contact</TableHead>
                        <TableHead className="text-right">Actions</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {users.data.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={6} className="text-center py-8 text-gray-500">
                                No users found
                            </TableCell>
                        </TableRow>
                    ) : (
                        users.data.map((user) => (
                            <TableRow key={user.id}>
                                <TableCell className="font-medium">{user.user_id_no}</TableCell>
                                <TableCell>
                                    {user.first_name && user.last_name
                                        ? `${user.first_name} ${user.last_name}`
                                        : <span className="text-gray-400 italic">No information</span>
                                    }
                                </TableCell>
                                <TableCell>
                                    {user.email
                                        ? <span className="flex flex-wrap items-center gap-x-2 gap-y-1">{user.email}{(!user.email_works || user.shares_email) && <EmailBadge>{user.email_works ? 'Shared' : 'Not working'}</EmailBadge>}</span>
                                        : <span className="text-gray-400 italic">No email</span>}
                                </TableCell>
                                <TableCell>
                                    <span className="flex items-center gap-2">
                                        <UserRoleBadge role={user.user_role}/>
                                        {!user.can_sign_in && <SwitchedOffBadge />}
                                    </span>
                                </TableCell>
                                <TableCell>
                                    {user.contact_number || <span className="text-gray-400 italic">No contact</span>}
                                </TableCell>
                                <TableCell className="text-right">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => onShow(user)}
                                    >
                                        View Details
                                    </Button>
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
        </div>
    )
}

export default UsersTable