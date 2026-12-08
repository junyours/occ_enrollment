import React, { useId, useState } from 'react'
import { Dices, UsersRound } from 'lucide-react'

import { Button } from '@/Components/ui/button'

import GroupMaker from './GroupMaker'
import StudentPicker from './StudentPicker'
import { useClassGroups } from './shared'
import useTodayAbsences from './useTodayAbsences'

/** A class of dots with one picked out. On hover the pick grows and the rest fade. */
function PickPicture() {
    return (
        <span className="grid grid-cols-4 gap-3">
            {Array.from({ length: 8 }, (_, index) => (
                <span
                    key={index}
                    className={
                        index === 5
                            ? 'size-4 rounded-full bg-primary ring-4 ring-primary/25 transition-transform duration-300 group-hover:scale-125'
                            : 'size-4 rounded-full bg-primary/30 transition-opacity duration-300 group-hover:opacity-40'
                    }
                />
            ))}
        </span>
    )
}

/** The class split into three groups. On hover the groups move apart. */
function GroupsPicture() {
    const shades = ['bg-primary', 'bg-primary/65', 'bg-primary/40']

    return (
        <span className="flex gap-1.5 transition-[gap] duration-300 group-hover:gap-3">
            {[2, 3, 2].map((size, group) => (
                <span key={group} className="flex gap-1 rounded-full bg-background p-1 shadow-sm">
                    {Array.from({ length: size }, (_, index) => (
                        <span key={index} className={`size-3 rounded-full ${shades[group]}`} />
                    ))}
                </span>
            ))}
        </span>
    )
}

/** A square card for a tool: a picture of what it does, its name and a hint. */
function ToolTile({ title, hint, picture, onClick }) {
    const id = useId()

    return (
        <button
            type="button"
            onClick={onClick}
            aria-labelledby={`${id}-title`}
            aria-describedby={`${id}-hint`}
            className="group flex aspect-square w-full flex-col rounded-xl border bg-card p-3 text-left shadow-sm transition-[transform,box-shadow,border-color] duration-200 hover:border-primary/40 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 motion-safe:hover:-translate-y-0.5 motion-safe:active:translate-y-0"
        >
            <span aria-hidden="true" className="mb-3 flex min-h-0 w-full flex-1 items-center justify-center rounded-lg bg-primary/10">
                {picture}
            </span>
            <span id={`${id}-title`} className="text-sm font-semibold">
                {title}
            </span>
            <span id={`${id}-hint`} className="mt-0.5 text-xs leading-snug text-muted-foreground">
                {hint}
            </span>
        </button>
    )
}

/**
 * "Pick a student" and "Groups": a row of buttons above the class's student
 * list, or a Tools column of square cards to its right on wide screens.
 */
export default function StudentTools({ classId, className }) {
    const [open, setOpen] = useState(null)
    const absences = useTodayAbsences(classId, open !== null)
    const { data } = useClassGroups(classId, open === 'picker')

    return (
        <aside aria-labelledby="student-tools-heading" className="flex flex-col gap-2 xl:order-last xl:w-48 xl:shrink-0">
            <h2 id="student-tools-heading" className="hidden px-1 text-sm font-semibold xl:block">
                Tools
            </h2>

            <div className="flex flex-wrap gap-2 xl:hidden">
                <Button type="button" variant="outline" onClick={() => setOpen('picker')}>
                    <Dices aria-hidden="true" className="size-4" />
                    Pick a student
                </Button>
                <Button type="button" variant="outline" onClick={() => setOpen('groups')}>
                    <UsersRound aria-hidden="true" className="size-4" />
                    Groups
                </Button>
            </div>

            <div className="hidden gap-3 xl:grid">
                <ToolTile
                    title="Pick a student"
                    hint="Call on someone at random."
                    picture={<PickPicture />}
                    onClick={() => setOpen('picker')}
                />
                <ToolTile
                    title="Groups"
                    hint="Shuffle the class into groups."
                    picture={<GroupsPicture />}
                    onClick={() => setOpen('groups')}
                />
            </div>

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
        </aside>
    )
}
