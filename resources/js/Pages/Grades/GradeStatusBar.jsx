import React from 'react'
import { CheckCircle, Clock, FileText, Rocket, Send, XCircle } from 'lucide-react'
import { convertToAMPM } from '@/Lib/Utils'

/*
 * The bar at the bottom of a class's grades, with midterm and final. It's
 * never wider than the page: two boxes on a computer, and one box with the
 * two under each other on phones and tablets. The page passes
 * `stickyContent` to the layout, and has this bar as its last thing.
 */

const STATUSES = {
    draft: { color: 'text-gray-500', icon: FileText },
    submitted: { color: 'text-blue-500', icon: Send },
    verified: { color: 'text-green-600', icon: CheckCircle },
    rejected: { color: 'text-red-500', icon: XCircle },
    deployed: { color: 'text-indigo-600 dark:text-indigo-400', icon: Rocket },
}

export function GradeStatusBar({ children }) {
    return (
        <div className="no-print sticky bottom-[calc(1rem+var(--bottom-bar,0px))] z-40 flex flex-col max-lg:divide-y max-lg:rounded-lg max-lg:border max-lg:bg-card max-lg:shadow lg:flex-row lg:gap-4">
            {children}
        </div>
    )
}

/** `note` goes beside the name: when they deploy, or why they were rejected. The children are the buttons. */
export function GradePeriod({ name, status, note, children }) {
    const { color, icon: Icon } = STATUSES[status] ?? {}

    return (
        <div className="flex-1 space-y-1 px-3 py-2 sm:px-4 lg:rounded-lg lg:border lg:bg-card lg:shadow xl:max-w-96 xl:space-y-2">
            <div className="flex flex-wrap items-center justify-between gap-x-2">
                <p className="text-sm underline xl:text-base">{name}</p>
                {note}
            </div>
            <div className="flex flex-wrap items-center gap-2 xl:flex-nowrap xl:gap-4">
                <p className="flex h-[37px] grow basis-28 items-center gap-1 border px-2 xl:grow-0 xl:basis-48">
                    {Icon && <Icon aria-hidden="true" className="size-4 shrink-0" />}
                    <span className="hidden xl:inline">Status:</span>
                    <span className={`font-semibold capitalize ${color ?? ''}`}>{status ?? '—'}</span>
                </p>
                {children}
            </div>
        </div>
    )
}

/** `at` is when they went out to the students, as in "2026-12-12 08:30:00". */
export function DeployedOn({ at }) {
    const [date, time] = at.split(' ')

    return (
        <p className="flex h-[37px] items-center gap-1.5 whitespace-nowrap rounded-lg border border-green-300 bg-green-50 px-2.5 text-xs leading-tight text-green-800 shadow-md dark:border-green-900 dark:bg-green-950/40 dark:text-green-300">
            <Clock aria-hidden="true" className="size-4 shrink-0 text-green-600 dark:text-green-400" />
            <span>
                Deployed on<br />
                <strong className="font-semibold">{date}</strong> at <strong className="font-semibold">{convertToAMPM(time.slice(0, 5))}</strong>
            </span>
        </p>
    )
}
