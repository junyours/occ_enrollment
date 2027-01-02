import React, { useState, useEffect, useCallback } from 'react';
import { useForm } from '@inertiajs/react';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from '@/Components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Input } from '@/Components/ui/input';
import DatePicker, { todayValue } from '@/Components/DatePicker';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Alert, AlertDescription, AlertTitle } from '@/Components/ui/alert';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import { AlertCircle, Edit2, Save, X, User, Shield, Phone } from 'lucide-react';
import { toast } from 'sonner';
import UserRoleBadge from '@/Components/ui/UserRoleBadge';

// The tab each field sits on, so a refused save can open the one with the problem.
const TAB_FIELDS = {
    details: ['user_id_no'],
    personal: ['first_name', 'middle_name', 'last_name', 'post_nominals', 'gender', 'birthday', 'civil_status'],
    contact: ['email', 'contact_number', 'present_address', 'zip_code'],
};

function FieldError({ message }) {
    return message ? <p className="text-xs text-destructive">{message}</p> : null;
}

export default function UserDetailsDialog({ selectedUser, setSelectedUser }) {
    const [isEditing, setIsEditing] = useState(false);
    const [activeTab, setActiveTab] = useState('details');

    const { data, setData, put, processing, errors, reset, clearErrors, transform } = useForm({
        user_id_no: '',
        first_name: '',
        last_name: '',
        middle_name: '',
        post_nominals: '',
        gender: '',
        birthday: '',
        civil_status: '',
        contact_number: '',
        email: '',
        present_address: '',
        zip_code: '',
    });

    const mapUserData = useCallback((user) => {
        if (!user) return;
        setData({
            user_id_no: user.user_id_no ?? '',
            first_name: user.first_name ?? '',
            last_name: user.last_name ?? '',
            middle_name: user.middle_name ?? '',
            post_nominals: user.post_nominals ?? '',
            gender: user.gender ?? '',
            birthday: user.birthday ?? '',
            civil_status: user.civil_status ?? '',
            contact_number: user.contact_number ?? '',
            email: user.email ?? '',
            present_address: user.present_address ?? '',
            zip_code: user.zip_code ?? '',
        });
    }, [setData]);

    useEffect(() => {
        if (selectedUser) {
            mapUserData(selectedUser);
            setIsEditing(false);
        }
    }, [selectedUser, mapUserData]);

    useEffect(() => {
        setActiveTab('details');
    }, [selectedUser?.id]);

    const handleSubmit = (e) => {
        e.preventDefault();
        // Send the email only when it was edited here, so a list that has been open for a while
        // cannot undo a change the person made to it themselves.
        transform(({ email, ...rest }) => email === (selectedUser.email ?? '') ? rest : { ...rest, email });
        put(route('mis-users.update', selectedUser.id), {
            preserveScroll: true,
            onSuccess: (page) => {
                toast.success("User details updated successfully.");
                // Keep showing what was saved, also when the person no longer matches the search.
                setSelectedUser(page.props.users.data.find(user => user.id === selectedUser.id)
                    ?? { ...selectedUser, ...data });
            },
            onError: (refused) => {
                toast.error("The changes were not saved. Please check the form.");
                const tab = Object.keys(TAB_FIELDS).find(name => TAB_FIELDS[name].some(field => refused[field]));
                if (tab) setActiveTab(tab);
            },
        });
    };

    const handleCancel = () => {
        mapUserData(selectedUser);
        clearErrors();
        setIsEditing(false);
    };

    const handleClose = () => {
        setSelectedUser(null);
        setIsEditing(false);
        reset();
        clearErrors();
    };

    const hasPersonalInfo = selectedUser?.first_name || selectedUser?.last_name;
    const displayName = hasPersonalInfo
        ? `${data.first_name} ${data.last_name}`.trim()
        : (data.user_id_no || 'Unknown User');

    return (
        <Dialog open={!!selectedUser} onOpenChange={handleClose}>
            {/* While editing, a click beside the form must not throw away the changes. */}
            <DialogContent
                className="sm:max-w-[700px] max-h-[90vh] h-[28rem] overflow-y-auto flex flex-col p-0 gap-2"
                onInteractOutside={(e) => isEditing && e.preventDefault()}
            >
                {/* STICKY HEADER */}
                <DialogHeader className="sticky top-0 bg-background/95 backdrop-blur z-20 p-6 border-b">
                    <div className="flex items-start justify-between">
                        <div className="flex items-center gap-4">
                            <div className="h-12 w-12 rounded-full bg-primary/10 flex items-center justify-center text-primary">
                                <User className="h-6 w-6" />
                            </div>
                            <div>
                                <DialogTitle className="text-xl">{displayName}</DialogTitle>
                                <p className="text-sm text-muted-foreground mt-1">
                                    {data.email || 'No email provided'}
                                </p>
                            </div>
                        </div>

                        {/* EDIT BUTTON (Only shows when NOT editing) */}
                        {!isEditing && (
                            <Button variant="outline" size="sm" onClick={() => setIsEditing(true)}>
                                <Edit2 className="h-4 w-4 mr-2" /> Edit Profile
                            </Button>
                        )}
                    </div>
                </DialogHeader>

                <div className="p-6 pt-2 space-y-6 flex-grow">
                    {/* GLOBAL WARNING ALERT */}
                    {!hasPersonalInfo && !isEditing && selectedUser && (
                        <Alert variant="warning" className="bg-amber-50 border-amber-200 mt-4">
                            <AlertCircle className="h-4 w-4 text-amber-600" />
                            <AlertTitle className="text-amber-800">Incomplete Profile</AlertTitle>
                            <AlertDescription className="text-amber-700">
                                This account profile is missing personal information. Please edit the profile to update these details.
                            </AlertDescription>
                        </Alert>
                    )}

                    {selectedUser && (
                        <Tabs value={activeTab} onValueChange={setActiveTab} className="w-full">
                            <TabsList className="grid w-full grid-cols-3 mb-4">
                                <TabsTrigger value="details" className="flex gap-2">
                                    <Shield className="h-4 w-4" /> Account
                                </TabsTrigger>
                                <TabsTrigger value="personal" className="flex gap-2">
                                    <User className="h-4 w-4" /> Personal
                                </TabsTrigger>
                                <TabsTrigger value="contact" className="flex gap-2">
                                    <Phone className="h-4 w-4" /> Contact
                                </TabsTrigger>
                            </TabsList>

                            {/* ACCOUNT TAB */}
                            <TabsContent value="details" className="space-y-4">
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-6 p-1">
                                    <div className="space-y-2">
                                        <Label>User ID No.</Label>
                                        <Input
                                            value={data.user_id_no}
                                            disabled={!isEditing}
                                            onChange={e => setData('user_id_no', e.target.value)}
                                            className={errors.user_id_no ? 'border-destructive' : 'disabled:opacity-80 disabled:bg-muted/50'}
                                        />
                                        <FieldError message={errors.user_id_no} />
                                    </div>
                                    <div className="space-y-2">
                                        <Label>User Role</Label>
                                        {/* ROLE IS NOW ALWAYS READ-ONLY */}
                                        <div className="h-10 flex items-center">
                                            <UserRoleBadge role={selectedUser.user_role} />
                                        </div>
                                    </div>
                                </div>
                            </TabsContent>

                            {/* PERSONAL TAB */}
                            <TabsContent value="personal" className="space-y-4">
                                {/* Students have no post-nominals, so their three names fill one row. */}
                                <div className={`grid grid-cols-1 gap-4 p-1 ${selectedUser.user_role === 'student' ? 'md:grid-cols-3' : 'md:grid-cols-2'}`}>
                                    <div className="space-y-2">
                                        <Label>First Name</Label>
                                        <Input
                                            disabled={!isEditing}
                                            value={data.first_name}
                                            onChange={e => setData('first_name', e.target.value)}
                                            className={errors.first_name ? 'border-destructive' : 'disabled:opacity-80 disabled:bg-muted/50'}
                                        />
                                        <FieldError message={errors.first_name} />
                                    </div>
                                    <div className="space-y-2">
                                        <Label>Middle Name</Label>
                                        <Input
                                            disabled={!isEditing}
                                            value={data.middle_name}
                                            onChange={e => setData('middle_name', e.target.value)}
                                            className={errors.middle_name ? 'border-destructive' : 'disabled:opacity-80 disabled:bg-muted/50'}
                                        />
                                        <FieldError message={errors.middle_name} />
                                    </div>
                                    <div className="space-y-2">
                                        <Label>Last Name</Label>
                                        <Input
                                            disabled={!isEditing}
                                            value={data.last_name}
                                            onChange={e => setData('last_name', e.target.value)}
                                            className={errors.last_name ? 'border-destructive' : 'disabled:opacity-80 disabled:bg-muted/50'}
                                        />
                                        <FieldError message={errors.last_name} />
                                    </div>
                                    {selectedUser.user_role !== 'student' && (
                                        <div className="space-y-2">
                                            <Label htmlFor="mis-user-post-nominals">Post-nominals</Label>
                                            <Input
                                                id="mis-user-post-nominals"
                                                disabled={!isEditing}
                                                value={data.post_nominals}
                                                onChange={e => setData('post_nominals', e.target.value)}
                                                placeholder="Such as LPT, MIT"
                                                maxLength={100}
                                                className={errors.post_nominals ? 'border-destructive' : 'disabled:opacity-80 disabled:bg-muted/50'}
                                            />
                                            <FieldError message={errors.post_nominals} />
                                        </div>
                                    )}
                                </div>

                                <div className="grid grid-cols-1 md:grid-cols-3 gap-4 p-1 mt-2">
                                    <div className="space-y-2">
                                        <Label>Gender</Label>
                                        <Select
                                            disabled={!isEditing}
                                            value={data.gender}
                                            onValueChange={val => setData('gender', val)}
                                        >
                                            <SelectTrigger className="disabled:opacity-80 disabled:bg-muted/50">
                                                <SelectValue placeholder="Select gender" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="Male">Male</SelectItem>
                                                <SelectItem value="Female">Female</SelectItem>
                                            </SelectContent>
                                        </Select>
                                        <FieldError message={errors.gender} />
                                    </div>
                                    <div className="space-y-2">
                                        <Label id="mis-user-birthday-label" htmlFor="mis-user-birthday">Birthday</Label>
                                        <DatePicker
                                            id="mis-user-birthday"
                                            labelledBy="mis-user-birthday-label"
                                            disabled={!isEditing}
                                            value={data.birthday ?? ''}
                                            onChange={value => setData('birthday', value)}
                                            max={todayValue()}
                                            startMonth={new Date(1940, 0)}
                                            className="disabled:opacity-80 disabled:bg-muted/50"
                                        />
                                        <FieldError message={errors.birthday} />
                                    </div>
                                    <div className="space-y-2">
                                        <Label>Civil Status</Label>
                                        <Select
                                            disabled={!isEditing}
                                            value={data.civil_status}
                                            onValueChange={val => setData('civil_status', val)}
                                        >
                                            <SelectTrigger className="disabled:opacity-80 disabled:bg-muted/50">
                                                <SelectValue placeholder="Select status" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="single">Single</SelectItem>
                                                <SelectItem value="married">Married</SelectItem>
                                                <SelectItem value="widowed">Widowed</SelectItem>
                                                <SelectItem value="divorced">Divorced</SelectItem>
                                            </SelectContent>
                                        </Select>
                                        <FieldError message={errors.civil_status} />
                                    </div>
                                </div>
                            </TabsContent>

                            {/* CONTACT TAB */}
                            <TabsContent value="contact" className="space-y-4">
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4 p-1">
                                    <div className="space-y-2">
                                        <Label>Login Email</Label>
                                        <Input
                                            type="email"
                                            disabled={!isEditing}
                                            value={data.email}
                                            onChange={e => setData('email', e.target.value)}
                                            className={errors.email ? 'border-destructive' : 'disabled:opacity-80 disabled:bg-muted/50'}
                                        />
                                        <FieldError message={errors.email} />
                                        {selectedUser.profile_email && selectedUser.profile_email !== selectedUser.email && (
                                            <p className="text-xs text-muted-foreground">
                                                Their profile lists {selectedUser.profile_email}. Changing the email here updates both.
                                            </p>
                                        )}
                                    </div>
                                    <div className="space-y-2">
                                        <Label>Contact Number</Label>
                                        <Input
                                            type="tel"
                                            disabled={!isEditing}
                                            value={data.contact_number}
                                            onChange={e => setData('contact_number', e.target.value)}
                                            className={errors.contact_number ? 'border-destructive' : 'disabled:opacity-80 disabled:bg-muted/50'}
                                            placeholder="09XX XXX XXXX"
                                        />
                                        <FieldError message={errors.contact_number} />
                                    </div>
                                </div>

                                <div className="grid grid-cols-1 md:grid-cols-4 gap-4 p-1 mt-2">
                                    <div className="space-y-2 md:col-span-3">
                                        <Label>Present Address</Label>
                                        <Input
                                            disabled={!isEditing}
                                            value={data.present_address}
                                            onChange={e => setData('present_address', e.target.value)}
                                            className={errors.present_address ? 'border-destructive' : 'disabled:opacity-80 disabled:bg-muted/50'}
                                        />
                                        <FieldError message={errors.present_address} />
                                    </div>
                                    <div className="space-y-2 md:col-span-1">
                                        <Label>Zip Code</Label>
                                        <Input
                                            disabled={!isEditing}
                                            value={data.zip_code}
                                            onChange={e => setData('zip_code', e.target.value)}
                                            className={errors.zip_code ? 'border-destructive' : 'disabled:opacity-80 disabled:bg-muted/50'}
                                        />
                                        <FieldError message={errors.zip_code} />
                                    </div>
                                </div>
                            </TabsContent>
                        </Tabs>
                    )}
                </div>

                {/* STICKY FOOTER FOR ACTIONS */}
                {isEditing && (
                    <DialogFooter className="sticky bottom-0 bg-background/95 backdrop-blur border-t p-6 py-4 z-20">
                        <div className="flex justify-end gap-3 w-full">
                            <Button variant="outline" onClick={handleCancel} disabled={processing}>
                                <X className="h-4 w-4 mr-2" /> Cancel
                            </Button>
                            <Button onClick={handleSubmit} disabled={processing}>
                                <Save className="h-4 w-4 mr-2" />
                                {processing ? 'Saving...' : 'Save Changes'}
                            </Button>
                        </div>
                    </DialogFooter>
                )}
            </DialogContent>
        </Dialog>
    );
}