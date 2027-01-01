import { useQuery } from '@tanstack/react-query';
import axios from 'axios';

/** The sections of a program in a semester, by year level, with what the schedule of each still needs. */
export const useSections = (course, schoolYearId) => useQuery({
    queryKey: ['enrollment.course.section', course, schoolYearId],
    queryFn: () => axios.post(route('get.enrollment.course.section', [course, schoolYearId])).then((response) => response.data),
});

/** The query for the classes of a section, which also says what is locked and where its program is. */
export const classesOf = (yearSectionId) => ({
    queryKey: ['/api/enrollment/get-classes', yearSectionId],
    queryFn: () => axios.post(route('enrollment.get.classes'), { yearSectionId }).then((response) => response.data),
});
