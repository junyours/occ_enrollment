import React, { useState } from 'react';
import axios from 'axios';
import { usePage } from '@inertiajs/react';
import { FileDown } from "lucide-react";
import { Button } from "@/Components/ui/button";
import { useSchoolYearStore } from '@/Components/useSchoolYearStore';
import { toast } from 'sonner';
import DownloadTerms from '../DownloadTerms';

const LISTS = {
    'nstp-director.all-students.download': {
        list: 'the list of all students',
        includes: 'names, ID numbers, courses and enrollment dates',
    },
    'nstp-director.enrolled-students.download': {
        list: 'the students enrolled in NSTP',
        includes: 'names, ID numbers, courses and NSTP sections',
    },
    'nstp-director.not-enrolled-students.download': {
        list: 'the students not yet enrolled in NSTP',
        includes: 'names, ID numbers, courses and phone numbers',
    },
};

/** Downloads the selected school year's list: the tab's, or the one at `downloadRoute` when given. */
export function DownloadButton({ selectedTab, downloadRoute }) {
    const { selectedSchoolYearEntry } = useSchoolYearStore();
    const isDirector = usePage().props.auth.user.user_role === 'nstp_director';

    const [isDownloading, setIsDownloading] = useState(false);
    const [open, setOpen] = useState(false);

    const routeName = downloadRoute ?? (selectedTab === 'enrolled'
        ? 'nstp-director.enrolled-students.download'
        : 'nstp-director.not-enrolled-students.download');

    const handleDownload = async () => {
        setIsDownloading(true);

        try {
            const response = await axios.post(route(routeName),
                { schoolYearId: selectedSchoolYearEntry.id, agreedToTerms: true },
                { responseType: 'blob' }
            );

            // 1. Extract filename from Content-Disposition header
            const contentDisposition = response.headers['content-disposition'];
            let fileName = 'Downloaded_Report.xlsx'; // Fallback name

            if (contentDisposition) {
                const fileNameMatch = contentDisposition.match(/filename="(.+)"/);
                if (fileNameMatch && fileNameMatch.length === 2) {
                    fileName = fileNameMatch[1];
                }
            }

            // 2. Create the download link
            const url = window.URL.createObjectURL(new Blob([response.data]));
            const link = document.createElement('a');
            link.href = url;

            // 3. Set the dynamic filename from backend
            link.setAttribute('download', fileName);

            document.body.appendChild(link);
            link.click();

            // Cleanup
            link.remove();
            window.URL.revokeObjectURL(url);
            setOpen(false);
        } catch (error) {
            console.error("Download failed", error);
            toast.error('Couldn’t download the list. Please try again.');
        } finally {
            setIsDownloading(false);
        }
    };

    // Evaluators open the Students page too, but only the director can download these lists.
    if (!isDirector || !selectedSchoolYearEntry?.id) return <></>

    return (
        <>
            <Button variant="outline" onClick={() => setOpen(true)}>
                <FileDown className="mr-2 h-4 w-4" />
                <span>Download</span>
            </Button>
            <DownloadTerms
                open={open}
                onOpenChange={setOpen}
                {...LISTS[routeName]}
                downloading={isDownloading}
                onAgree={handleDownload}
            />
        </>
    );
}
