import React, { useState } from 'react'
import { AlertTriangle } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/Components/ui/alert-dialog';
import { useToast } from '@/hooks/use-toast';
import { correction } from '@/Lib/semester';
import CantDeleteDialog from '../../CantDeleteDialog';

/** Asks before a class or its second schedule is deleted. A class with students stays, so this shows them instead. */
function DeletionDialog({ open, setOpen, classInfo, type, section, getCLasses, forSchoolYear }) {
    const { toast } = useToast()
    const [deleting, setDeleting] = useState(false);

    const isSecond = type === 'second';
    const subject = classInfo?.subject.descriptive_title;

    const deleteIt = async () => {
        setDeleting(true)

        const url = isSecond
            ? route('delete-second-class', { id: classInfo.secondary_schedule.id, ...correction(forSchoolYear) })
            : route('delete-main-class', { id: classInfo.id, ...correction(forSchoolYear) });

        await axios.post(url)
            .then(async () => {
                await getCLasses();
                toast({
                    description: isSecond ? "Second schedule deleted" : "Class deleted",
                    variant: "success",
                })
            })
            .catch((error) => {
                toast({
                    description: error.response?.data?.message || "The class could not be deleted. Please try again.",
                    variant: "destructive",
                })
                getCLasses();
            })
            .finally(() => {
                setOpen(false);
                setDeleting(false)
            })
    }

    if (!isSecond && classInfo?.students_count) {
        return (
            <CantDeleteDialog
                open={open}
                setOpen={setOpen}
                refresh={getCLasses}
                url={route('enrollment.class-students', classInfo.id)}
                section={section}
                subject={subject}
                count={classInfo.students_count}
            />
        );
    }

    return (
        <AlertDialog open={open} onOpenChange={(value) => { if (!deleting) setOpen(value) }}>
            <AlertDialogContent>
                <AlertDialogHeader className="items-center gap-3 sm:items-start">
                    <AlertTriangle className="mt-1 text-red-600" size={24} aria-hidden="true" />
                    <div>
                        <AlertDialogTitle className="text-xl font-bold">{isSecond ? `Delete the second schedule of ${subject}?` : `Delete ${subject}?`}</AlertDialogTitle>
                        <AlertDialogDescription className="mt-1">
                            {isSecond
                                ? 'Only this day and time is removed. The class and its students stay.'
                                : 'No students are enrolled in this class. Its schedule and anything its instructor added to it are deleted too. This can’t be undone.'}
                        </AlertDialogDescription>
                    </div>
                </AlertDialogHeader>

                <AlertDialogFooter>
                    <AlertDialogCancel disabled={deleting}>Cancel</AlertDialogCancel>
                    <Button variant="destructive" disabled={deleting} onClick={deleteIt}>
                        {deleting ? 'Deleting' : 'Delete'}
                    </Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    )
}

export default DeletionDialog
