import { useMemo } from 'react';
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';
import { readBusyTimes } from '@/Lib/scheduleForm';
import { studentClashes } from '@/Lib/studentClashes';

const load = (url) => axios.post(url).then((response) => response.data);

export const useInstructors = (url) => useQuery({ queryKey: [url], queryFn: () => load(url) });

/** When the sections, rooms and instructors of a semester are busy. */
export const useBusyTimes = (schoolYearId, nstp = false) => useQuery({
    queryKey: ['schedule-busy-times', schoolYearId],
    queryFn: () => axios.get(route('schedules.busy-times', schoolYearId)).then((response) => readBusyTimes(response.data, nstp)),
    // Always asked again: someone else may have saved since.
    gcTime: 0,
});

/** Who teaches and taught each subject, and how many hours a week everyone has in a semester. */
const useTeaching = (schoolYearId, enabled) => useQuery({
    queryKey: ['schedule-teaching-history', schoolYearId],
    queryFn: () => axios.get(route('schedules.teaching-history', schoolYearId)).then((response) => response.data),
    enabled,
    // The instructors wait for it, and they can do without.
    retry: 1,
});

/**
 * The other classes of a section's students, to see who would have two at the same time. For
 * NSTP it is the id of the schedule of its section.
 */
export const useStudentClashes = (section, busy, nstp = false) => {
    const { data, isError, refetch } = useQuery({
        queryKey: ['schedule-students', nstp, section],
        queryFn: () => axios.get(route(nstp ? 'nstp-director.schedule-students' : 'schedules.students', section)).then((response) => response.data),
        enabled: !!section,
        // Always asked again: students may have enrolled since.
        gcTime: 0,
        retry: 1,
    });
    const clashesAt = useMemo(() => data && busy && studentClashes(data, busy), [data, busy]);

    return { clashesAt, notChecked: isError && !data, refetch };
};

/**
 * The rooms and instructors to choose from, when all of the semester is busy and, except for
 * NSTP, who knows each subject. Without that last one the instructors are just from A to Z.
 */
export function useScheduleData({ schoolYearId, roomsUrl, instructorsUrl, nstp = false }) {
    const { data: rooms, isLoading: loadingRooms } = useQuery({ queryKey: [roomsUrl], queryFn: () => load(roomsUrl) });
    const { data: instructors, isLoading: loadingInstructors } = useInstructors(instructorsUrl);
    const { data: busy, isError, refetch: refetchBusy } = useBusyTimes(schoolYearId, nstp);
    const { data: teaching, isLoading: loadingTeaching, refetch: refetchTeaching } = useTeaching(schoolYearId, !nstp);

    return {
        rooms,
        loadingRooms,
        instructors,
        loadingInstructors: loadingInstructors || loadingTeaching,
        teaching,
        busy,
        isError,
        refetch: () => Promise.all([refetchBusy(), !nstp && refetchTeaching()]),
    };
}
