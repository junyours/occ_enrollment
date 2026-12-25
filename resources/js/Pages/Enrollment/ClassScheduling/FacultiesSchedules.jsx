import React, { useEffect, useState } from 'react'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PreLoader from '@/Components/preloader/PreLoader';
import { Head } from '@inertiajs/react';
import { convertToAMPM, expandAlternatingDays, expandConsecutiveDays, formatFullName, hasEveryWord, identifyDayType } from '@/Lib/Utils';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import ScheduleBar from '@/Components/ScheduleBar';
import { Check } from 'lucide-react';
import { toast } from 'sonner';
import { saveExcel } from '@/Lib/saveExcel';
import { savePicture } from '@/Lib/savePicture';
import TimeTable from '@/Pages/ScheduleFormats/TimeTable';
import TabularSchedule from '@/Pages/ScheduleFormats/TabularSchedule';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { Input } from '@/Components/ui/input';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';
import TimetableSkeleton from '@/Components/Skeletons/TimTableSckeleton';

export default function FacultySchedules({ schoolYearId, departmentId }) {
    const formatName = (faculty) => {
        const formatWord = (word) =>
            word.charAt(0).toUpperCase() + word.slice(1).toLowerCase();

        // Last name - fully uppercase (as requested before)
        const last = faculty.last_name
            ? faculty.last_name.toUpperCase()
            : '';

        // First name - handles multiple words like "RYAN JAY"
        const first = faculty.first_name
            ? faculty.first_name
                .split(' ')
                .map(formatWord)
                .join(' ')
            : '';

        // Middle initial
        const middle = faculty.middle_name
            ? faculty.middle_name.charAt(0).toUpperCase() + '.'
            : '';

        return `${last}, ${first} ${middle}`.trim();
    };

    const [colorful, setColorful] = useState(true);
    const [selectedFaculties, setSelectedFaculties] = useState([]);
    const [scheduleType, setScheduleType] = useState('timetable');
    const [isDownloadingAll, setIsDownloadingAll] = useState(false);
    const [openFacultyPopover, setOpenFacultyPopover] = useState(false);
    const [downloadProgress, setDownloadProgress] = useState({ current: 0, total: 0 });

    const getEnrollmentFacultiesSchedules = async () => {
        const response = await axios.post(route("enrollment.get.faculties-schedules", { schoolYearId, departmentId }));

        const processedFaculties = response.data.map(faculty => {
            let schedLength = 0;
            let totalHours = 0; // 1. Initialize totalHours counter

            const sortedSchedules = faculty.schedules.sort((a, b) => {
                const daysOrder = ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"];

                // Sort by day
                const dayComparison = daysOrder.indexOf(a.day) - daysOrder.indexOf(b.day);
                if (dayComparison !== 0) return dayComparison;

                // Sort by descriptive title
                const titleComparison = a.descriptive_title.localeCompare(b.descriptive_title);
                if (titleComparison !== 0) return titleComparison;

                // Sort by start time
                return a.start_time.localeCompare(b.start_time);
            });

            sortedSchedules.forEach(sched => {
                let initialSchedlength = 0; // Initialize counter

                const day = sched.day ? sched.day.trim() : "TBA"; // Ensure valid day value
                const dayType = identifyDayType(day);

                // Handle primary schedule
                if (day !== "TBA") {
                    initialSchedlength = initialSchedlength + countDays(dayType, day)
                } else {
                    initialSchedlength++; // Count TBA schedules
                }

                // Handle secondary schedule if it exists
                if (sched.secondary_schedule) {
                    const secDay = sched.secondary_schedule.day ? sched.secondary_schedule.day.trim() : "TBA";
                    const secDayType = identifyDayType(secDay);

                    if (secDay !== "TBA") {
                        initialSchedlength = initialSchedlength + countDays(secDayType, secDay)
                    } else {
                        initialSchedlength++;
                    }
                }

                schedLength += initialSchedlength; // Add computed value to total schedLength

                // 2. Accumulate the total hours for this schedule
                totalHours += (sched.lecture_hours || 0) + (sched.laboratory_hours || 0);
            });

            return {
                ...faculty,
                schedules: sortedSchedules,
                schedLength,
                totalHours // 3. Attach totalHours to the faculty object
            };
        });

        // 4. Sort the mapped array: First by whether they have classes, then by last name
        const sortedAndGroupedFaculties = processedFaculties.sort((a, b) => {
            const aHasClasses = a.totalHours > 0;
            const bHasClasses = b.totalHours > 0;

            // Grouping: If 'A' has classes and 'B' doesn't, 'A' comes first (and vice versa)
            if (aHasClasses && !bHasClasses) return -1;
            if (!aHasClasses && bHasClasses) return 1;

            // Alphabetical sort: If both are in the SAME group, sort by last name ascending
            const nameA = (a.last_name || "").toLowerCase();
            const nameB = (b.last_name || "").toLowerCase();

            return nameA.localeCompare(nameB);
        });

        // Update state with the perfectly formatted data
        return sortedAndGroupedFaculties
    }

    const countDays = (dayType, day) => {
        switch (dayType) {
            case "Single":
                return 1;
            case "Consecutive":
                return expandConsecutiveDays(day).length;
            case "Alternating":
                return expandAlternatingDays(day).length;
            default:
                break;
        }
    }

    const { data: faculties, isLoading } = useQuery({
        queryKey: ['faculty-schedules', schoolYearId, departmentId],
        queryFn: getEnrollmentFacultiesSchedules,
        enabled: !!schoolYearId && !!departmentId,
    });

    if (isLoading) return (
        Array.from({ length: 12 }).map((_, i) => (
            <TimetableSkeleton key={i} />
        ))
    )

    // The chosen faculty, or all of them.
    const shown = faculties.filter((faculty) => selectedFaculties.length === 0 || selectedFaculties.includes(faculty.id));

    const downloadExcel = () => saveExcel(
        'faculty_schedules',
        'Faculty Schedules',
        { Name: 25, ClassCode: 12, Subject: 50, Day: 12, StartTime: 10, EndTime: 10, Room: 12, StudentCount: 14 },
        shown.flatMap((faculty) => faculty.schedules.flatMap((schedule) => [schedule, schedule.secondary_schedule].filter(Boolean).map((one) => ({
            Name: formatName(faculty),
            ClassCode: schedule.class_code,
            Subject: `${schedule.descriptive_title}${one === schedule ? '' : ' (2nd schedule)'}`,
            Day: one.day,
            StartTime: convertToAMPM(one.start_time),
            EndTime: convertToAMPM(one.end_time),
            Room: one.room_name,
            StudentCount: schedule.student_count,
        })))),
    );

    const downloadAllFacultyImagesWithProgress = async () => {
        setIsDownloadingAll(true);

        try {
            await new Promise(resolve => setTimeout(resolve, 100));

            for (let i = 0; i < shown.length; i++) {
                const faculty = shown[i];
                setDownloadProgress({ current: i + 1, total: shown.length });

                const element = document.getElementById(faculty.id);

                if (element) {
                    await savePicture(element, `${formatFullName(faculty)} - Schedule`, 3);

                    if (i < shown.length - 1) {
                        await new Promise(resolve => setTimeout(resolve, 500));
                    }
                }
            }
        } catch (error) {
            console.error('Error downloading faculty images:', error);
            toast.error('The pictures could not be made. Please try again.');
        } finally {
            setIsDownloadingAll(false);
            setDownloadProgress({ current: 0, total: 0 });
        }
    };

    return (
        <div className='space-y-4'>
            <Head title="Faculty schedules" />
            <ScheduleBar
                scheduleType={scheduleType}
                setScheduleType={setScheduleType}
                colorful={colorful}
                setColorful={setColorful}
                onExcel={downloadExcel}
                onImage={downloadAllFacultyImagesWithProgress}
                imageProgress={isDownloadingAll && `${downloadProgress.current}/${downloadProgress.total}`}
            >
                <Popover open={openFacultyPopover} onOpenChange={setOpenFacultyPopover}>
                    <PopoverTrigger asChild>
                        {(() => {
                            // Determine what text to show in the input box
                            let displayText = "All";
                            if (selectedFaculties.length > 0) {
                                if (selectedFaculties.length === 1) {
                                    const selectedObj = faculties.find(f => f.id === selectedFaculties[0]);
                                    displayText = selectedObj ? formatFullName(selectedObj) : "1 selected";
                                } else {
                                    displayText = `${selectedFaculties.length} faculties selected`;
                                }
                            }

                            return (
                                <Input
                                    placeholder=""
                                    readOnly
                                    value={displayText}
                                    className="cursor-pointer truncate text-start max-sm:h-11 sm:w-60"
                                />
                            );
                        })()}
                    </PopoverTrigger>
                    <PopoverContent className="w-[--radix-popover-trigger-width] p-0">
                        <Command filter={hasEveryWord}>
                            <CommandInput placeholder="Search faculty..." className="h-9 border-0 outline-none p-0" />
                            <CommandList>
                                <CommandEmpty>No faculty found.</CommandEmpty>
                                <CommandGroup>
                                    {/* "All" Option */}
                                    <CommandItem
                                        key="all-faculties"
                                        value="All"
                                        keywords={["All"]}
                                        onSelect={() => {
                                            setSelectedFaculties([]); // Clear array to select "All"
                                            // Optional: setOpenFacultyPopover(false); if you want it to close when clicking All
                                        }}
                                    >
                                        <Check
                                            className={`mr-2 h-4 w-4 ${selectedFaculties.length === 0 ? "opacity-100" : "opacity-0"
                                                }`}
                                        />
                                        All
                                    </CommandItem>

                                    {/* Individual Faculty Options */}
                                    {faculties.map((faculty) => {
                                        const isSelected = selectedFaculties.includes(faculty.id);
                                        const hasClasses = faculty.schedules.reduce((acc, sched) => acc + sched.lecture_hours + sched.laboratory_hours, 0) > 0;
                                        return (
                                            <CommandItem
                                                key={`faculty-${faculty.id}`}
                                                value={String(faculty.id)}
                                                keywords={[formatFullName(faculty)]}
                                                onSelect={() => {
                                                    // Toggle selection logic
                                                    setSelectedFaculties((prev) =>
                                                        prev.includes(faculty.id)
                                                            ? prev.filter((id) => id !== faculty.id) // Remove if already selected
                                                            : [...prev, faculty.id] // Add if not selected
                                                    );
                                                    // Notice: We removed setOpenFacultyPopover(false) so the user can select multiple
                                                }}
                                            >
                                                <Check
                                                    className={`mr-2 h-4 w-4 ${isSelected ? "opacity-100" : "opacity-0"
                                                        }`}
                                                />

                                                <span className={hasClasses ? "self-start" : "text-gray-500"}>
                                                    {formatFullName(faculty)} | {faculty.schedules.reduce((acc, sched) => acc + sched.lecture_hours + sched.laboratory_hours, 0)} hr
                                                </span>
                                            </CommandItem>
                                        );
                                    })}
                                </CommandGroup>
                            </CommandList>
                        </Command>
                    </PopoverContent>
                </Popover>
            </ScheduleBar>

            {faculties.length > 0 ? (
                <div className="space-y-4">
                    {shown.map((faculty) => (
                        <Card id={faculty.id} className="w-full" key={faculty.id}>
                            <CardHeader>
                                <CardTitle className="text-4xl">
                                    {formatFullName(faculty)} | {faculty.schedules.reduce((acc, sched) => acc + sched.lecture_hours + sched.laboratory_hours, 0)} hr
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                {scheduleType == "timetable" ? (
                                    <TimeTable data={faculty.schedules} colorful={colorful} />
                                ) : (
                                    <TabularSchedule data={faculty.schedules} type="faculty" />
                                )}
                            </CardContent>
                        </Card>
                    ))}
                </div>
            ) : (
                <p className="text-center text-gray-500">No room schedules available.</p>
            )}
        </div>
    )
}

FacultySchedules.layout = (page) => <AuthenticatedLayout>{page}</AuthenticatedLayout>;
