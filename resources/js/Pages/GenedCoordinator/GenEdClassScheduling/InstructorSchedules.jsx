import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card'
import { Table, TableBody, TableCell, TableRow } from '@/Components/ui/table'
import { detectTwoScheduleConflict } from '@/Lib/ConflictUtilities'
import { convertToAMPM } from '@/Lib/Utils'
import axios from 'axios'
import React, { useEffect, useState } from 'react'
import useScheduleStore from './useClassScheduleStore'
import { useSchoolYearStore } from '@/Components/useSchoolYearStore'

function InstructorSchedules({ instructorId, instructorName }) {

    const selectedSubject = useScheduleStore(state => state.selectedSubject);
    const setInstructorConflict = useScheduleStore(state => state.setInstructorConflict);

    const { selectedSchoolYearEntry } = useSchoolYearStore();

    const [facultySchedules, setFacultySchedules] = useState([])

    useEffect(() => {
        // Another one may be chosen before the answer comes: only the last one counts.
        let chosen = true;
        axios.post(route('gened-coordinator.instructorSchedules'), { instructorId: instructorId, schoolYearID: selectedSchoolYearEntry.id })
            .then(response => {
                if (!chosen) return;
                setFacultySchedules(response.data);
            })

        return () => {
            chosen = false;
        }
    }, [instructorId])

    const hasConflict = facultySchedules
        .flatMap(faculty => [faculty, faculty.secondary_schedule])
        .some(schedule => schedule && detectTwoScheduleConflict(selectedSubject, schedule) && selectedSubject.id != schedule.id);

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
                                <TableRow className={`${(detectTwoScheduleConflict(faculty, selectedSubject) && selectedSubject.id != faculty.id) ? 'bg-red-500 hover:bg-red-500' : (selectedSubject.id == faculty.id) ? 'bg-green-500 hover:bg-green-500' : ''}`}>
                                    <TableCell>{faculty.day}</TableCell>
                                    <TableCell>
                                        {faculty.start_time !== "TBA"
                                            ? convertToAMPM(faculty.start_time) + ' - ' + convertToAMPM(faculty.end_time)
                                            : "TBA"}
                                    </TableCell>
                                </TableRow>
                                {faculty.secondary_schedule ? (
                                    <TableRow className={`${(detectTwoScheduleConflict(faculty.secondary_schedule, selectedSubject) && selectedSubject.id != faculty.secondary_schedule.id) ? 'bg-red-500 hover:bg-red-500' : (selectedSubject.id == faculty.secondary_schedule.id) ? 'bg-green-500 hover:bg-green-500' : ''}`}>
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

export default InstructorSchedules
