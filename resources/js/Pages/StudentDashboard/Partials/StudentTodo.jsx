import React from 'react'
import axios from 'axios'
import { Link } from '@inertiajs/react'
import { useQuery } from '@tanstack/react-query'
import { CheckCircle2, ChevronRight } from 'lucide-react'

import { Skeleton } from '@/Components/ui/skeleton'
import Section, { useShowMore } from '@/Pages/InstructorDashboard/Partials/Section'
import StatusBadge from '@/Pages/InstructorClasses/ClassComponents/Classwork/Shared/StatusBadge'
import { formatDateTime, formatTime, parseServerDate } from '@/Pages/InstructorClasses/ClassComponents/Classwork/Shared/api'

// How many items show before "Show N more".
const SHOWN = 5

function dayDifference(from, to) {
    const start = new Date(from.getFullYear(), from.getMonth(), from.getDate())
    const end = new Date(to.getFullYear(), to.getMonth(), to.getDate())
    return Math.round((end - start) / 86_400_000)
}

// The badge for one item; colour always comes with words.
function badge(item, now) {
    const due = parseServerDate(item.due_at)

    if (item.status === 'missing') return { tone: 'danger', label: 'Missing · late work accepted' }
    if (item.status === 'closed') return { tone: 'danger', label: 'Missing · closed' }
    if (!due) return { tone: 'neutral', label: item.started ? 'In progress' : 'No deadline' }

    const days = dayDifference(now, due)
    if (days === 0) return { tone: 'warning', label: `Due today · ${formatTime(due)}` }
    if (days === 1) return { tone: 'warning', label: `Due tomorrow · ${formatTime(due)}` }

    return { tone: item.started ? 'neutral' : 'info', label: `Due in ${days} days` }
}

function TodoRow({ item, now }) {
    const status = badge(item, now)
    const href = `/classes/classroom/${item.class.key}/assignments/${item.assignment_id}`

    return (
        <li>
            <Link
                href={href}
                className="group grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 px-4 py-3 transition-colors hover:bg-muted/50 focus-visible:bg-muted/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring"
            >
                <div className="min-w-0 space-y-1">
                    <p className="truncate text-sm font-medium text-foreground">{item.title}</p>
                    {/* On phones the due date gets its own line, so it's never cut off. */}
                    <p className="text-xs text-muted-foreground sm:truncate">
                        <span className="block truncate sm:inline">{item.class.code} · {item.class.title}</span>
                        {item.due_at && (
                            <span className="block sm:inline">
                                <span className="hidden sm:inline" aria-hidden="true"> · </span>
                                Due {formatDateTime(item.due_at)}
                            </span>
                        )}
                    </p>
                    <StatusBadge tone={status.tone}>{status.label}</StatusBadge>
                </div>
                <ChevronRight className="size-4 text-muted-foreground transition-transform group-hover:translate-x-0.5" aria-hidden="true" />
            </Link>
        </li>
    )
}

/**
 * Classwork the student hasn't turned in yet, across all their classes in
 * the school year: missing work first, then what's due next.
 */
export default function StudentTodo({ schoolYearId, className }) {
    const { data, isLoading, isError, refetch } = useQuery({
        queryKey: ['studentTodo', schoolYearId],
        queryFn: async () => (await axios.post(route('student.todo'), { schoolYearId })).data,
        enabled: Boolean(schoolYearId),
        staleTime: 30_000,
    })

    const items = data?.items ?? []
    const { visible, toggle } = useShowMore(items, SHOWN)
    const missing = items.filter((item) => item.status === 'missing' || item.status === 'closed').length
    const now = new Date()

    let meta = null
    if (items.length > 0) {
        meta = `${items.length} ${items.length === 1 ? 'assignment' : 'assignments'}`
        if (missing > 0) meta += ` · ${missing} missing`
    }

    return (
        <Section id="student-todo" title="To do" meta={meta} className={className}>
            {isLoading && (
                <div className="space-y-3 px-4 py-3" aria-label="Loading your to-do list">
                    <Skeleton className="h-12 w-full" />
                    <Skeleton className="h-12 w-full" />
                </div>
            )}

            {isError && (
                <p className="px-4 py-4 text-sm text-muted-foreground">
                    Your to-do list couldn't load.{' '}
                    <button type="button" onClick={() => refetch()} className="font-medium text-primary underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                        Try again
                    </button>
                </p>
            )}

            {data && items.length === 0 && (
                <p className="flex items-center gap-2 px-4 py-6 text-sm text-muted-foreground">
                    <CheckCircle2 aria-hidden="true" className="size-4 text-emerald-600 dark:text-emerald-400" />
                    All caught up. No assignments left to turn in.
                </p>
            )}

            {items.length > 0 && (
                <ul className="divide-y">
                    {visible.map((item) => <TodoRow key={item.assignment_id} item={item} now={now} />)}
                </ul>
            )}
            {toggle}
        </Section>
    )
}
