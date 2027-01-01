import React, { useState } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import axios from "axios";
import { Head } from "@inertiajs/react";
import { Card, CardContent, CardHeader, CardTitle } from "@/Components/ui/card";
import { ShownAsList } from "@/Components/NeverFull";
import ScheduleBar from "@/Components/ScheduleBar";
import TimeTable from "@/Pages/ScheduleFormats/TimeTable";
import { Check } from "lucide-react";
import { cn, expandAlternatingDays, expandConsecutiveDays, hasEveryWord, identifyDayType } from "@/Lib/Utils";
import TabularSchedule from "@/Pages/ScheduleFormats/TabularSchedule";
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { Input } from '@/Components/ui/input';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { useSchoolYearStore } from "@/Components/useSchoolYearStore";
import { useQuery } from "@tanstack/react-query";
import TimetableSkeleton from "@/Components/Skeletons/TimTableSckeleton";

export default function Index() {
    const { selectedSchoolYearEntry } = useSchoolYearStore();

    const [selectedRoom, setSelectedRoom] = useState("All");
    const [scheduleType, setScheduleType] = useState('timetable');
    const [openRoomPopover, setOpenRoomPopover] = useState(false);

    const getEnrollmentRoomSchedules = async () => {
        const response = await axios.post(
            route('nstp-director.rooms-schedules'),
            { schoolYearID: selectedSchoolYearEntry.id }
        );

        const yearSectionSubjectsScheds = response.data.yearSectionSubjectsSched;
        const nstpSched = response.data.nstpSched;

        const nstpByRoom = nstpSched.reduce((acc, sched) => {
            if (!sched.room_id) return acc; // TBA rooms stay homeless

            acc[sched.room_id] ??= [];
            acc[sched.room_id].push({
                ...sched,
                class_code: `SECTION ${sched.section ?? ''}`,
                descriptive_title: `NSTP-${sched.component_name.toUpperCase()}`,
                is_nstp: true,
            });

            return acc;
        }, {});

        const mergedRooms = yearSectionSubjectsScheds.map(room => ({
            ...room,
            schedules: [
                ...(room.schedules ?? []),
                ...(nstpByRoom[room.id] ?? []),
            ],
        }));

        const sortedRooms = mergedRooms.map(room => {
            let schedLength = 0;

            const sortedSchedules = [...room.schedules].sort((a, b) => {
                const daysOrder = ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"];

                const dayComparison =
                    daysOrder.indexOf(a.day) - daysOrder.indexOf(b.day);
                if (dayComparison !== 0) return dayComparison;

                const titleComparison =
                    a.descriptive_title.localeCompare(b.descriptive_title);
                if (titleComparison !== 0) return titleComparison;

                return a.start_time.localeCompare(b.start_time);
            });

            sortedSchedules.forEach(sched => {
                const day = sched.day?.trim() ?? "TBA";
                const dayType = identifyDayType(day);

                if (day !== "TBA") {
                    schedLength += countDays(dayType, day);
                } else {
                    schedLength++;
                }
            });

            return {
                ...room,
                schedules: sortedSchedules,
                schedLength,
            };
        });

        return sortedRooms; // ✅ React Query finally gets data
    };

    const { data, error, isLoading, refetch } = useQuery({
        queryKey: ['nstp-director.rooms-schedules', selectedSchoolYearEntry?.id],
        queryFn: getEnrollmentRoomSchedules,
        staleTime: 60 * 60 * 1000,
    });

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

    if (isLoading) return <TimetableSkeleton />

    return (
        <div className="space-y-4">
            <Head title="Room Schedules" />
            <ScheduleBar scheduleType={scheduleType} setScheduleType={setScheduleType}>
                <Popover open={openRoomPopover} onOpenChange={setOpenRoomPopover}>
                    <PopoverTrigger asChild>
                        {(() => {
                            const selectedRoomObj = data.find(room => room.id === selectedRoom);
                            return (
                                <Input
                                    placeholder=""
                                    readOnly
                                    value={selectedRoomObj
                                        ? `${selectedRoomObj.room_name} (${selectedRoomObj.schedLength})`
                                        : "All"}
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
                                    <CommandItem
                                        key="all-rooms"
                                        value="All"
                                        keywords={["All"]}
                                        onSelect={() => {
                                            setSelectedRoom("All");
                                            setOpenRoomPopover(false);
                                        }}
                                    >
                                        All
                                    </CommandItem>
                                    {data.map(room => (
                                        <CommandItem
                                            key={`room-${room.id}`}
                                            value={String(room.id)}
                                            keywords={[room.room_name]}
                                            onSelect={() => {
                                                setSelectedRoom(room.id);
                                                setOpenRoomPopover(false);
                                            }}
                                        >
                                            {room.room_name} ({room.schedLength})
                                            <Check
                                                className={cn(
                                                    "ml-auto",
                                                    selectedRoom == room.id ? "opacity-100" : "opacity-0"
                                                )}
                                            />
                                        </CommandItem>
                                    ))}
                                </CommandGroup>
                            </CommandList>
                        </Command>
                    </PopoverContent>
                </Popover>
            </ScheduleBar>

            {data.length > 0 ? (
                <div className="space-y-4">
                    {data
                        .filter((room) => room.id == selectedRoom || selectedRoom == "All")
                        .map((room) => (
                            <Card id={room.id} className="w-full" key={room.id}>
                                <CardHeader>
                                    <CardTitle className="text-4xl">{room.room_name} <span className="italic font-thin">({room.schedLength})</span></CardTitle>
                                    {room.is_online && <ShownAsList />}
                                </CardHeader>
                                <CardContent>
                                    {scheduleType == "timetable" && !room.is_online ? (
                                        <TimeTable data={room.schedules} />
                                    ) : (
                                        <TabularSchedule data={room.schedules} type="room" />
                                    )}
                                </CardContent>
                            </Card>
                        ))
                    }
                </div>
            ) : (
                <p className="text-center text-gray-500">No room schedules available.</p>
            )}
        </div>
    );
}

Index.layout = (page) => <AuthenticatedLayout>{page}</AuthenticatedLayout>;
