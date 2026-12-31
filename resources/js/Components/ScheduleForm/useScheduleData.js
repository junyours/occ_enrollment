import { useQuery } from '@tanstack/react-query';
import axios from 'axios';
import { readBusyTimes } from '@/Lib/scheduleForm';

const load = (url) => axios.post(url).then((response) => response.data);

export const useInstructors = (url) => useQuery({ queryKey: [url], queryFn: () => load(url) });

/** When the sections, rooms and instructors of a semester are busy. */
export const useBusyTimes = (schoolYearId, nstp = false) => useQuery({
    queryKey: ['schedule-busy-times', schoolYearId],
    queryFn: () => axios.get(route('schedules.busy-times', schoolYearId)).then((response) => readBusyTimes(response.data, nstp)),
    // Always asked again: someone else may have saved since.
    gcTime: 0,
});

/** The rooms and instructors to choose from, and when all of the semester is busy. */
export function useScheduleData({ schoolYearId, roomsUrl, instructorsUrl, nstp = false }) {
    const { data: rooms, isLoading: loadingRooms } = useQuery({ queryKey: [roomsUrl], queryFn: () => load(roomsUrl) });
    const { data: instructors, isLoading: loadingInstructors } = useInstructors(instructorsUrl);
    const { data: busy, isError, refetch } = useBusyTimes(schoolYearId, nstp);

    return { rooms, loadingRooms, instructors, loadingInstructors, busy, isError, refetch };
}
