import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card'
import { Table, TableBody, TableCell, TableRow } from '@/Components/ui/table'
import { detectTwoScheduleConflict } from '@/Lib/ConflictUtilities'
import { convertToAMPM } from '@/Lib/Utils'
import axios from 'axios'
import React, { useEffect, useState } from 'react'

function Instructor({ data, instructorId, yearSectionId, instructorName, setInstructorConflict, setLoadingInstructors }) {

    const [facultySchedules, setFacultySchedules] = useState([])

    useEffect(() => {
        // Another one may be chosen before the answer comes: only the last one counts.
        let chosen = true;
        setLoadingInstructors(true)
        axios.post(route('faculty.schedules', { instructorId, yearSectionId }))
            .then(response => {
                if (!chosen) return;
                setFacultySchedules(response.data);
            })
            .finally(() => {
                if (chosen) setLoadingInstructors(false)
            })

        return () => {
            chosen = false;
            setLoadingInstructors(false)
        }
    }, [instructorId])

    const hasConflict = facultySchedules
        .flatMap(faculty => [faculty, faculty.secondary_schedule])
        .some(schedule => schedule && detectTwoScheduleConflict(data, schedule) && data.id != schedule.id);

    useEffect(() => {
        setInstructorConflict(hasConflict)
        // Set to TBA or closed: there is nothing to clash with anymore.
        return () => setInstructorConflict(false)
    }, [hasConflict])

    return (
        <Card className='w-full'>
            <CardHeader>
                <CardTitle className="text-2xl">{instructorName} schedules</CardTitle>
            </CardHeader>
            <CardContent>
                <Table>
                    <TableBody>
                        {facultySchedules.map(faculty => (
                            <React.Fragment key={`${faculty.id}-faculty`} >
                                <TableRow className={`${(detectTwoScheduleConflict(faculty, data) && data.id != faculty.id) ? 'bg-red-500 hover:bg-red-500' : (data.id == faculty.id) ? 'bg-green-500 hover:bg-green-500' : ''}`}>
                                    <TableCell>{faculty.day}</TableCell>
                                    <TableCell>
                                        {faculty.start_time !== "TBA"
                                            ? convertToAMPM(faculty.start_time) + ' - ' + convertToAMPM(faculty.end_time)
                                            : "TBA"}
                                    </TableCell>
                                </TableRow>
                                {faculty.secondary_schedule ? (
                                    <TableRow className={`${(detectTwoScheduleConflict(faculty.secondary_schedule, data) && data.id != faculty.secondary_schedule.id) ? 'bg-red-500 hover:bg-red-500' : (data.id == faculty.secondary_schedule.id) ? 'bg-green-500 hover:bg-green-500' : ''}`}>
                                        <TableCell>{faculty.secondary_schedule.day}</TableCell>
                                        <TableCell>
                                            {faculty.secondary_schedule.start_time !== "TBA"
                                                ? convertToAMPM(faculty.secondary_schedule.start_time) + ' - ' + convertToAMPM(faculty.secondary_schedule.end_time)
                                                : "TBA"}
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    <></>
                                )}
                            </React.Fragment>
                        ))}
                    </TableBody>
                </Table>
            </CardContent>
        </Card>
    )
}

export default Instructor
