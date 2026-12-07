import React, { useState } from 'react'
import { Dices, UsersRound } from 'lucide-react'

import { Button } from '@/Components/ui/button'

import GroupMaker from './GroupMaker'
import StudentPicker from './StudentPicker'
import { useClassGroups } from './shared'
import useTodayAbsences from './useTodayAbsences'

/** "Pick a student" and "Groups", above the class's student list. */
export default function StudentTools({ classId, className }) {
    const [open, setOpen] = useState(null)
    const absences = useTodayAbsences(classId, open !== null)
    const { data } = useClassGroups(classId, open === 'picker')

    return (
        <div className="flex flex-wrap items-center gap-2">
            <Button type="button" variant="outline" onClick={() => setOpen('picker')}>
                <Dices aria-hidden="true" className="size-4" />
                Pick a student
            </Button>
            <Button type="button" variant="outline" onClick={() => setOpen('groups')}>
                <UsersRound aria-hidden="true" className="size-4" />
                Groups
            </Button>

            <StudentPicker
                open={open === 'picker'}
                onClose={() => setOpen(null)}
                classId={classId}
                students={data?.students ?? []}
                absences={absences}
            />
            <GroupMaker
                open={open === 'groups'}
                onClose={() => setOpen(null)}
                classId={classId}
                className={className}
                absences={absences}
            />
        </div>
    )
}
