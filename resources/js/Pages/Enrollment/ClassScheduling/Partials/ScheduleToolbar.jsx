import React from 'react'
import { usePage } from '@inertiajs/react';
import { toast } from 'sonner';
import ScheduleBar from '@/Components/ScheduleBar';
import { saveExcel } from '@/Lib/saveExcel';
import { savePicture } from '@/Lib/savePicture';
import { convertToAMPM, formatFullName } from '@/Lib/Utils';

function ScheduleToolbar({ classes, scheduleType, isDownloading, colorful, setColorful, setScheduleType, setIsDownloading }) {
    const { courseName, yearlevel, section } = usePage().props;
    const fileName = `${courseName} - ${yearlevel}${section} classes`;

    // The same as the list on the page, with a row for each schedule.
    const downloadExcel = () => saveExcel(
        fileName,
        'Classes',
        { 'Subject Code': 14, 'Descriptive Title': 50, Day: 14, Time: 22, Room: 14, Instructor: 28 },
        classes.flatMap((cls) => [cls, cls.secondary_schedule].filter(Boolean).map((schedule) => ({
            'Subject Code': cls.subject.subject_code,
            'Descriptive Title': `${cls.subject.descriptive_title}${schedule === cls ? '' : ' (2nd schedule)'}`,
            Day: schedule.day,
            Time: schedule.start_time === 'TBA' ? 'TBA' : `${convertToAMPM(schedule.start_time)} - ${convertToAMPM(schedule.end_time)}`,
            Room: schedule.room?.room_name ?? 'TBA',
            Instructor: cls.instructor ? formatFullName(cls.instructor.instructor_info) : 'TBA',
        }))),
    );

    const downloadImage = async () => {
        setIsDownloading(true);

        try {
            // Small delay to let the UI update and show the spinner
            await new Promise(resolve => setTimeout(resolve, 100));

            const element = document.getElementById(`section-schedule`);

            if (element) {
                await savePicture(element, fileName, 5);
            }
        } catch (error) {
            console.error('Error downloading image:', error);
            toast.error('The picture could not be made. Please try again.');
        } finally {
            setIsDownloading(false);
        }
    };

    return (
        <ScheduleBar
            scheduleType={scheduleType}
            setScheduleType={setScheduleType}
            colorful={colorful}
            setColorful={setColorful}
            onExcel={downloadExcel}
            onImage={downloadImage}
            imageProgress={isDownloading && 'Image'}
        />
    )
}

export default ScheduleToolbar
