import React, { useId, useState } from 'react';
import { Loader2 } from 'lucide-react';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Checkbox } from '@/Components/ui/checkbox';
import { useSchoolYearStore } from '@/Components/useSchoolYearStore';

/**
 * The terms the NSTP director agrees to before each download of a student list.
 * The server refuses the director's download without them (requireAgreement in ComponentController).
 *
 * @param {string} list What is downloaded: "the ROTC students"
 * @param {string} includes The personal information in the file's columns: "names, ID numbers and courses"
 */
export default function DownloadTerms({ open, onOpenChange, list, includes, downloading, onAgree }) {
    return (
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            <AlertDialogContent className="max-h-[90dvh] overflow-y-auto">
                <Terms list={list} includes={includes} downloading={downloading} onAgree={onAgree} />
            </AlertDialogContent>
        </AlertDialog>
    );
}

// Only there while the dialog is open, so the box starts unticked for every download.
function Terms({ list, includes, downloading, onAgree }) {
    const { selectedSchoolYearEntry: schoolYear } = useSchoolYearStore();
    const [agreed, setAgreed] = useState(false);
    const id = useId();

    return (
        <>
            <AlertDialogHeader className="text-left">
                <AlertDialogTitle>Terms and agreement</AlertDialogTitle>
                <AlertDialogDescription asChild>
                    <div className="space-y-3">
                        <p>
                            You’re downloading {list} for{' '}
                            <strong className="text-foreground">
                                {schoolYear?.start_year}–{schoolYear?.end_year}, {schoolYear?.semester?.semester_name} Semester
                            </strong>
                            . The file includes their {includes}, which are protected by the Data Privacy Act of 2012
                            (RA 10173).
                        </p>
                        <p>By downloading it, you agree that you will:</p>
                        <ul className="list-disc space-y-1.5 pl-5 marker:text-muted-foreground [&_strong]:font-medium [&_strong]:text-foreground">
                            <li>
                                <strong>Never upload or paste it into an AI tool</strong>, like ChatGPT, Gemini or
                                Claude, not even part of it.
                            </li>
                            <li>
                                <strong>Never share it with anyone who isn’t allowed to see it</strong>, and never send
                                it through Messenger, group chats or personal email.
                            </li>
                            <li>
                                <strong>Use it only for your official work</strong>, like submitting the list to CHED.
                            </li>
                            <li>
                                <strong>Keep it off shared computers</strong>, and delete it when you’re done. You can
                                always download it again.
                            </li>
                            {/* <li>
                                <strong>Tell the data protection officer right away</strong> if the file is lost or seen
                                by someone else.
                            </li> */}
                        </ul>
                        <p>
                            These rules also cover copies, screenshots and printouts. Breaking them can lead to
                            disciplinary action and penalties under the Data Privacy Act.
                        </p>
                        <p className="text-xs">Your name, the date and what you downloaded are recorded.</p>
                    </div>
                </AlertDialogDescription>
            </AlertDialogHeader>

            <div className="flex items-start gap-3 rounded-md border p-3">
                <Checkbox
                    id={id}
                    checked={agreed}
                    onCheckedChange={(checked) => setAgreed(checked === true)}
                    disabled={downloading}
                    className="mt-0.5"
                />
                <label htmlFor={id} className="flex-1 cursor-pointer text-sm font-medium">
                    I have read and agree to these terms.
                </label>
            </div>

            <AlertDialogFooter>
                <AlertDialogCancel disabled={downloading}>Cancel</AlertDialogCancel>
                <AlertDialogAction
                    onClick={(e) => {
                        e.preventDefault(); // Stays open until the file is ready.
                        onAgree();
                    }}
                    disabled={!agreed || downloading}
                >
                    {downloading ? (
                        <>
                            <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                            Generating...
                        </>
                    ) : (
                        'Agree and download'
                    )}
                </AlertDialogAction>
            </AlertDialogFooter>
        </>
    );
}
