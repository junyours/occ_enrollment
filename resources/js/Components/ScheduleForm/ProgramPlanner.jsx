import { useEffect, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { nextSection, sectionName, sectionsOf } from '@/Lib/scheduleProgress';
import PlannerSkeleton from './PlannerSkeleton';
import SectionPlanner from './SectionPlanner';
import { classesOf, useSections } from './useSections';

/**
 * Plans the sections of a program, one after another without leaving the planner: it knows all
 * of them, what they still need and which unfinished one comes next. It opens with the section
 * `start`: { id, year_level_id, section }.
 */
export default function ProgramPlanner({ course, courseName, schoolYearId, start, onClose }) {
    const queryClient = useQueryClient();
    const [section, setSection] = useState(start);
    const { data: program, refetch: refetchProgram } = useSections(course, schoolYearId);
    const { data: schedule, isError, refetch } = useQuery(classesOf(section.id));

    const heading = `${courseName} - ${sectionName(section)}`;
    const next = nextSection(sectionsOf(program?.year_levels), section.id);

    // Loaded ahead, so the next section opens at once.
    useEffect(() => {
        if (next) queryClient.prefetchQuery(classesOf(next.id));
    }, [next?.id]);

    // The button that opened it gets the focus back, once the page can be used again.
    const [opener] = useState(() => document.activeElement);
    useEffect(() => () => setTimeout(() => opener.focus({ preventScroll: true })), []);

    if (!schedule) return <PlannerSkeleton heading={heading} failed={isError} onRetry={refetch} onClose={onClose} />;

    return (
        <SectionPlanner
            // What is picked and planned belongs to one section.
            key={section.id}
            heading={heading}
            classes={schedule.classes}
            section={section.id}
            schoolYearId={schoolYearId}
            roomsUrl={route('get.own.department.rooms')}
            instructorsUrl={route('get.instructors')}
            saveUrl={route('enrollment.update.section', { yearSectionId: section.id })}
            locked={schedule.locked_parts}
            yearLevels={program?.year_levels}
            next={next}
            onOpen={setSection}
            onSaved={() => {
                refetchProgram();
                return refetch();
            }}
            onClose={onClose}
        />
    );
}
