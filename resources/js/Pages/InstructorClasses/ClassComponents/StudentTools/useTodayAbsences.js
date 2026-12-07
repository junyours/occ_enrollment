import { useQuery } from '@tanstack/react-query'

import { attendanceApi } from '../AttendancePartials/attendanceApi'

const AWAY = new Set(['absent', 'excused'])

/**
 * Who is marked Absent or Excused in today's meeting (the latest one, if the
 * class met more than once today). Late and unmarked students count as here.
 * Read only: it never starts a meeting.
 */
export default function useTodayAbsences(classId, enabled = true) {
    const query = useQuery({
        queryKey: ['student-tools', 'today-absences', classId],
        enabled: Boolean(classId) && enabled,
        staleTime: 30_000,
        retry: 1,
        queryFn: async ({ signal }) => {
            const list = await attendanceApi.list(classId, 'all', signal)
            const today = list.today
            const meeting = (list.sessions || [])
                .filter((session) =>
                    String(session.attendance_date ?? '').slice(0, 10) === today
                    && session.status !== 'cancelled')
                .sort((a, b) => Number(b.session_number) - Number(a.session_number))[0]

            if (!meeting) return { meeting: null, away: [] }

            const detail = await attendanceApi.show(classId, meeting.id, signal)
            const away = (detail.records || [])
                .filter((record) => AWAY.has(record.status))
                .map((record) => Number(record.student_subject_id))

            return { meeting, away }
        },
    })

    const away = new Set(query.data?.away ?? [])
    let note = null

    if (query.isLoading) note = 'Checking today’s attendance…'
    else if (query.isError) note = 'Couldn’t load today’s attendance, so everyone is included.'
    else if (!query.data?.meeting) note = 'No attendance taken today, so everyone is included.'
    else if (!away.size) note = 'Nobody is marked absent today.'

    return {
        available: Boolean(query.data?.meeting),
        away,
        note,
    }
}
