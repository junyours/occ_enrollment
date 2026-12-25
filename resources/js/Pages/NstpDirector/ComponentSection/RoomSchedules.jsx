import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card'
import { Table, TableBody, TableCell, TableRow } from '@/Components/ui/table'
import { useSchoolYearStore } from '@/Components/useSchoolYearStore';
import { detectTwoScheduleConflict } from '@/Lib/ConflictUtilities';
import { convertToAMPM } from '@/Lib/Utils';
import axios from 'axios'
import React, { useEffect, useState } from 'react'
import { useSection } from './useSection';

function RoomSchedules({ roomId, roomName }) {

    const selectedSection = useSection(state => state.selectedSection);
    const setRoomConflict = useSection(state => state.setRoomConflict);

    const { selectedSchoolYearEntry } = useSchoolYearStore();

    const [mainRooms, setMainRooms] = useState([]);
    const [secondRooms, setSecondRooms] = useState([]);
    const [nstpRooms, setNstpRooms] = useState([]);

    const setLoadingRoomSchedules = useSection(state => state.setLoadingRoomSchedules);

    useEffect(() => {
        // Another one may be chosen before the answer comes: only the last one counts.
        let chosen = true;
        setLoadingRoomSchedules(true)
        axios.post(route('nstp-director.roomSchedules'), { roomID: roomId, schoolYearID: selectedSchoolYearEntry.id })
            .then(response => {
                if (!chosen) return;
                setMainRooms(response.data.main);
                setSecondRooms(response.data.second);
                setNstpRooms(response.data.nstp);
            })
            .finally(() => {
                if (chosen) setLoadingRoomSchedules(false)
            })

        return () => {
            chosen = false;
            setLoadingRoomSchedules(false)
        }
    }, [roomId])

    const hasConflict = [...mainRooms, ...secondRooms, ...nstpRooms.filter(room => room.id !== selectedSection.id)]
        .some(room => detectTwoScheduleConflict(selectedSection, room));

    useEffect(() => {
        setRoomConflict(hasConflict)
        // Set to TBA or closed: there is nothing to clash with anymore.
        return () => setRoomConflict(false)
    }, [hasConflict])

    return (
        <Card className='w-full'>
            <CardHeader>
                <CardTitle className="text-2xl">{roomName} schedules</CardTitle>
            </CardHeader>
            <CardContent>
                <Table>
                    <TableBody>
                        {mainRooms.map(room => (
                            <TableRow key={`${room.id}-main`} className={`${(detectTwoScheduleConflict(room, selectedSection) && selectedSection.id != room.id) ? 'bg-red-500 hover:bg-red-500' : (selectedSection.id == room.id) ? 'bg-green-500 hover:bg-green-500' : ''}`}>
                                <TableCell>{room.day}</TableCell>
                                <TableCell>
                                    {room.start_time !== "TBA"
                                        ? convertToAMPM(room.start_time) + ' - ' + convertToAMPM(room.end_time)
                                        : "TBA"}
                                </TableCell>
                            </TableRow>
                        ))}
                        {secondRooms.map(room => (
                            <TableRow key={`${room.id}-second`} className={`${(detectTwoScheduleConflict(room, selectedSection) && selectedSection.id != room.id) ? 'bg-red-500 hover:bg-red-500' : (selectedSection.id == room.id) ? 'bg-green-500 hover:bg-green-500' : ''}`}>
                                <TableCell>{room.day}</TableCell>
                                <TableCell>
                                    {room.start_time !== "TBA"
                                        ? convertToAMPM(room.start_time) + ' - ' + convertToAMPM(room.end_time)
                                        : "TBA"}
                                </TableCell>
                            </TableRow>
                        ))}
                        {nstpRooms.map(room => (
                            <TableRow key={`${room.id}-second`} className={`${(detectTwoScheduleConflict(room, selectedSection) && selectedSection.id != room.id) ? 'bg-red-500 hover:bg-red-500' : (selectedSection.id == room.id) ? 'bg-green-500 hover:bg-green-500' : ''}`}>
                                <TableCell>{room.day}</TableCell>
                                <TableCell>
                                    {room.start_time !== "TBA"
                                        ? convertToAMPM(room.start_time) + ' - ' + convertToAMPM(room.end_time)
                                        : "TBA"}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </CardContent>
        </Card>
    )
}

export default RoomSchedules
