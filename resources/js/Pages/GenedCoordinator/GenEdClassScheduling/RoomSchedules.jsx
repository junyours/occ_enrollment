import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card'
import { Table, TableBody, TableCell, TableRow } from '@/Components/ui/table'
import { useSchoolYearStore } from '@/Components/useSchoolYearStore';
import { detectTwoScheduleConflict } from '@/Lib/ConflictUtilities';
import { convertToAMPM } from '@/Lib/Utils';
import axios from 'axios'
import React, { useEffect, useState } from 'react'
import useScheduleStore from './useClassScheduleStore';

function RoomSchedules({ roomId, roomName }) {

    const selectedSubject = useScheduleStore(state => state.selectedSubject);
    const setRoomConflict = useScheduleStore(state => state.setRoomConflict);

    const { selectedSchoolYearEntry } = useSchoolYearStore();

    const [mainRooms, setMainRooms] = useState([]);
    const [secondRooms, setSecondRooms] = useState([]);

    useEffect(() => {
        // Another one may be chosen before the answer comes: only the last one counts.
        let chosen = true;
        axios.post(route('gened-coordinator.roomSchedules'), { roomID: roomId, schoolYearID: selectedSchoolYearEntry.id })
            .then(response => {
                if (!chosen) return;
                setMainRooms(response.data.main);
                setSecondRooms(response.data.second);
            })

        return () => {
            chosen = false;
        }
    }, [roomId])

    const hasConflict = [...mainRooms, ...secondRooms].some(room =>
        detectTwoScheduleConflict(selectedSubject, room) && selectedSubject.id != room.id
    );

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
                            <TableRow key={`${room.id}-main`} className={`${(detectTwoScheduleConflict(room, selectedSubject) && selectedSubject.id != room.id) ? 'bg-red-500 hover:bg-red-500' : (selectedSubject.id == room.id) ? 'bg-green-500 hover:bg-green-500' : ''}`}>
                                <TableCell>{room.day}</TableCell>
                                <TableCell>
                                    {room.start_time !== "TBA"
                                        ? convertToAMPM(room.start_time) + ' - ' + convertToAMPM(room.end_time)
                                        : "TBA"}
                                </TableCell>
                            </TableRow>
                        ))}
                        {secondRooms.map(room => (
                            <TableRow key={`${room.id}-second`} className={`${(detectTwoScheduleConflict(room, selectedSubject) && selectedSubject.id != room.id) ? 'bg-red-500 hover:bg-red-500' : (selectedSubject.id == room.id) ? 'bg-green-500 hover:bg-green-500' : ''}`}>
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
