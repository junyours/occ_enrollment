import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/Components/ui/alert-dialog'
import { Button } from '@/Components/ui/button'
import axios from 'axios'
import React, { useState } from 'react'
import { toast } from 'sonner'

function RemoveHead({ open, setOpen, department, head, getDepartmentsAndPrograms }) {

    const [removing, setRemoving] = useState(false);

    const removeHead = async () => {
        setRemoving(true);

        await axios.delete(route('remove.department.head', { deptID: department.id, facID: head.id }))
            .then(async () => {
                // The card behind changes first, so it never shows the old head after this closes.
                await getDepartmentsAndPrograms().catch(() => { });
                setOpen(false);
                toast.success(`${head.full_name} is no longer the program head of ${department.department_name_abbreviation}.`)
            })
            .catch(error => {
                // Already removed or replaced by someone else: show who it is now.
                if (error.response?.status === 409) {
                    setOpen(false);
                    getDepartmentsAndPrograms();
                    toast.error(error.response.data.message)
                    return;
                }
                toast.error('The program head was not removed. Please try again.')
            })
            .finally(() => {
                setRemoving(false);
            })
    }

    return (
        <AlertDialog open={open} onOpenChange={(value) => { if (!removing) setOpen(value) }}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>Remove {head?.full_name} as program head?</AlertDialogTitle>
                    <AlertDialogDescription>
                        {head?.full_name} will no longer be the program head of {department.department_name} ({department.department_name_abbreviation}).
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <ul className="list-disc space-y-2 pl-5 text-sm">
                    <li>They lose access to the program head pages, including curriculum, class schedules, the faculty list and checking submitted grades.</li>
                    <li>They go back to being an instructor. Their account, classes and records stay.</li>
                    {department.heads?.length === 1 && (
                        <li>Grades submitted in {department.department_name_abbreviation} wait until you assign a new program head to check them.</li>
                    )}
                </ul>
                <AlertDialogFooter>
                    <AlertDialogCancel disabled={removing}>Cancel</AlertDialogCancel>
                    <Button variant="destructive" disabled={removing} onClick={removeHead}>
                        {removing ? 'Removing' : 'Remove'}
                    </Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    )
}

export default RemoveHead
