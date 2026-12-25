import React, { useState } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import axios from "axios";
import { Head } from "@inertiajs/react";
import { Card, CardContent, CardHeader, CardTitle } from "@/Components/ui/card";
import ScheduleBar from "@/Components/ScheduleBar";
import TimeTable from "@/Pages/ScheduleFormats/TimeTable";
import { Check } from "lucide-react";
import { toast } from "sonner";
import { cn, convertToAMPM, expandAlternatingDays, expandConsecutiveDays, formatFullName, hasEveryWord, identifyDayType } from "@/Lib/Utils";
import { saveExcel } from "@/Lib/saveExcel";
import { savePicture } from "@/Lib/savePicture";
import TabularSchedule from "@/Pages/ScheduleFormats/TabularSchedule";
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { Input } from '@/Components/ui/input';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { useQuery } from "@tanstack/react-query";
import TimetableSkeleton from "@/Components/Skeletons/TimTableSckeleton";

export default function RoomSchedules({ schoolYearId, departmentId }) {
    const [colorful, setColorful] = useState(true);
    const [scheduleType, setScheduleType] = useState('timetable');
    const [openRoomPopover, setOpenRoomPopover] = useState(false);
    const [isDownloadingAll, setIsDownloadingAll] = useState(false);
    const [downloadProgress, setDownloadProgress] = useState({ current: 0, total: 0 });
    const [selectedRooms, setSelectedRooms] = useState([]);

    const getEnrollmentRoomSchedules = async () => {
        const response = await axios.post(route('enrollment.get.enrollment.rooms.schedules', { schoolYearId, departmentId }));

        const processedRooms = response.data.map(room => {
            let schedLength = 0;

            const sortedSchedules = room.schedules.sort((a, b) => {
                const daysOrder = ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"];
                const dayComparison = daysOrder.indexOf(a.day) - daysOrder.indexOf(b.day);
                if (dayComparison !== 0) return dayComparison;
                const titleComparison = a.descriptive_title.localeCompare(b.descriptive_title);
                if (titleComparison !== 0) return titleComparison;
                return a.start_time.localeCompare(b.start_time);
            });

            sortedSchedules.forEach(sched => {
                const dayType = identifyDayType(sched.day);
                if (sched.day !== "TBA") {
                    schedLength = schedLength + countDays(dayType, sched.day);
                } else {
                    schedLength++;
                }
            });

            return {
                ...room,
                schedules: sortedSchedules,
                schedLength
            };
        });

        // Sort: Rooms with schedLength > 0 first, then alphabetically
        const sortedAndGroupedRooms = processedRooms.sort((a, b) => {
            const aHasClasses = a.schedLength > 0;
            const bHasClasses = b.schedLength > 0;

            // Grouping
            if (aHasClasses && !bHasClasses) return -1;
            if (!aHasClasses && bHasClasses) return 1;

            // Alphabetical sort (adjust 'room_name' to match your DB if needed)
            const nameA = (a.room_name || "").toLowerCase();
            const nameB = (b.room_name || "").toLowerCase();

            return nameA.localeCompare(nameB);
        });

        return sortedAndGroupedRooms;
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

    const { data: rooms, isLoading } = useQuery({
        queryKey: ['room-schedules', schoolYearId, departmentId],
        queryFn: getEnrollmentRoomSchedules,
        enabled: !!schoolYearId && !!departmentId,
    });

    if (isLoading) return (
        Array.from({ length: 12 }).map((_, i) => (
            <TimetableSkeleton key={i} />
        ))
    )

    // The chosen rooms, or all of them.
    const shown = rooms.filter((room) => selectedRooms.length === 0 || selectedRooms.includes(room.id));

    const downloadExcel = () => saveExcel(
        "RoomSchedules",
        "RoomSchedules",
        { Name: 25, ClassCode: 12, Subject: 50, Day: 12, StartTime: 10, EndTime: 10, Room: 12 },
        shown.flatMap((room) => room.schedules.map((sched) => ({
            Name: sched.last_name ? formatFullName(sched) : "TBA",
            ClassCode: sched.class_code,
            Subject: sched.descriptive_title,
            Day: sched.day,
            StartTime: convertToAMPM(sched.start_time),
            EndTime: convertToAMPM(sched.end_time),
            Room: room.room_name,
        }))),
    );

    const downloadAllRoomImagesWithProgress = async () => {
        setIsDownloadingAll(true);

        try {
            await new Promise(resolve => setTimeout(resolve, 100));

            for (let i = 0; i < shown.length; i++) {
                const room = shown[i];
                setDownloadProgress({ current: i + 1, total: shown.length });

                const element = document.getElementById(room.id);

                if (element) {
                    await savePicture(element, `${room.room_name} - Schedule`, 3);

                    if (i < shown.length - 1) {
                        await new Promise(resolve => setTimeout(resolve, 500));
                    }
                }
            }
        } catch (error) {
            console.error('Error downloading room images:', error);
            toast.error('The pictures could not be made. Please try again.');
        } finally {
            setIsDownloadingAll(false);
            setDownloadProgress({ current: 0, total: 0 });
        }
    };

    return (
        <div className="space-y-4">
            <Head title="Room Schedules" />
            <ScheduleBar
                scheduleType={scheduleType}
                setScheduleType={setScheduleType}
                colorful={colorful}
                setColorful={setColorful}
                onExcel={downloadExcel}
                onImage={downloadAllRoomImagesWithProgress}
                imageProgress={isDownloadingAll && `${downloadProgress.current}/${downloadProgress.total}`}
            >
                <Popover open={openRoomPopover} onOpenChange={setOpenRoomPopover}>
                    <PopoverTrigger asChild>
                        {(() => {
                            // Determine the display text based on the selection array length
                            let displayText = "All";
                            if (selectedRooms.length > 0) {
                                if (selectedRooms.length === 1) {
                                    const selectedRoomObj = rooms.find(room => room.id === selectedRooms[0]);
                                    displayText = selectedRoomObj
                                        ? `${selectedRoomObj.room_name} (${selectedRoomObj.schedLength})`
                                        : "1 selected";
                                } else {
                                    displayText = `${selectedRooms.length} rooms selected`;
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
                            <CommandInput placeholder="Search room..." className="h-9 border-0 outline-none p-0" />
                            <CommandList>
                                <CommandEmpty>No room found.</CommandEmpty>
                                <CommandGroup>
                                    {/* "All" Option */}
                                    <CommandItem
                                        key="all-rooms"
                                        value="All"
                                        keywords={["All"]}
                                        onSelect={() => {
                                            setSelectedRooms([]); // Clear the array to represent "All"
                                        }}
                                    >
                                        <Check
                                            className={cn(
                                                "mr-2 h-4 w-4",
                                                selectedRooms.length === 0 ? "opacity-100" : "opacity-0"
                                            )}
                                        />
                                        All
                                    </CommandItem>

                                    {/* Individual Room Options */}
                                    {rooms.map(room => {
                                        const isSelected = selectedRooms.includes(room.id);
                                        const hasClasses = room.schedLength > 0;

                                        return (
                                            <CommandItem
                                                key={`room-${room.id}`}
                                                value={String(room.id)}
                                                keywords={[room.room_name]}
                                                onSelect={() => {
                                                    // Toggle logic: add if missing, remove if present
                                                    setSelectedRooms((prev) =>
                                                        prev.includes(room.id)
                                                            ? prev.filter((id) => id !== room.id)
                                                            : [...prev, room.id]
                                                    );
                                                }}
                                            >
                                                <Check
                                                    className={cn(
                                                        "mr-2 h-4 w-4",
                                                        isSelected ? "opacity-100" : "opacity-0"
                                                    )}
                                                />
                                                {/* Gray out text if the room has 0 schedule entries */}
                                                <span className={hasClasses ? "self-start" : "text-gray-500"}>
                                                    {room.room_name} ({room.schedLength})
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

            {rooms.length > 0 ? (
                <div className="space-y-4">
                    {shown.map((room) => (
                        <Card id={room.id} className="w-full" key={room.id}>
                            <CardHeader>
                                <CardTitle className="text-4xl">
                                    {room.room_name} <span className="italic font-thin">({room.schedLength})</span>
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                {scheduleType == "timetable" ? (
                                    <TimeTable data={room.schedules} colorful={colorful} />
                                ) : (
                                    <TabularSchedule data={room.schedules} type="room" />
                                )}
                            </CardContent>
                        </Card>
                    ))}
                </div>
            ) : (
                <p className="text-center text-gray-500">No room schedules available.</p>
            )}
        </div>
    );
}

RoomSchedules.layout = (page) => <AuthenticatedLayout>{page}</AuthenticatedLayout>;
