import React from 'react'
import axios from 'axios'
import { usePage } from '@inertiajs/react'
import { useQuery } from '@tanstack/react-query'
import { UsersRound } from 'lucide-react'

import { Skeleton } from '@/Components/ui/skeleton'
import { ErrorNotice } from '@/Pages/InstructorClasses/ClassComponents/Classwork/Shared/api'
import { studentName } from '@/Pages/InstructorClasses/ClassComponents/StudentTools/groups'

/** The signed-in student's groups in one class, in sets shown to students. */
export function useMyGroups(classId) {
    const { auth } = usePage().props

    return useQuery({
        queryKey: ['class-groups', String(auth.user.id), String(classId), 'mine'],
        queryFn: async ({ signal }) => (
            await axios.get(`/classes/${encodeURIComponent(classId)}/groups/mine`, {
                headers: { Accept: 'application/json' },
                signal,
            })
        ).data,
        staleTime: 60_000,
        retry: (count, error) => count < 2 && (!error.response || error.response.status >= 500),
    })
}

export default function StudentGroups({ query }) {
    if (query.isPending) {
        return (
            <div role="status" aria-label="Loading groups" className="grid gap-3 sm:grid-cols-2">
                <Skeleton className="h-40 w-full rounded-xl" />
            </div>
        )
    }

    if (query.isError) return <ErrorNotice error={query.error} />

    const sets = query.data?.sets ?? []

    if (!sets.length) {
        return <p className="text-sm text-muted-foreground">Your instructor hasn’t shared any groups yet.</p>
    }

    return (
        <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            {sets.map((set) => (
                <li key={set.id} className="rounded-xl border bg-card p-4">
                    <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">{set.name}</p>

                    {set.group ? (
                        <>
                            <h3 className="mt-1 flex items-center gap-2 text-lg font-semibold">
                                <UsersRound aria-hidden="true" className="size-5 text-primary" />
                                {set.group.name}
                            </h3>
                            <ol className="mt-3 space-y-1.5">
                                {set.group.members.map((member, index) => (
                                    <li key={index} className="flex items-center gap-2 text-sm">
                                        <span className="w-5 text-right text-xs tabular-nums text-muted-foreground">{index + 1}.</span>
                                        <span className={member.is_me ? 'font-semibold' : undefined}>
                                            {studentName(member)}
                                        </span>
                                        {member.is_me && (
                                            <span className="rounded-full bg-primary/10 px-2 py-px text-xs font-medium text-primary">You</span>
                                        )}
                                    </li>
                                ))}
                            </ol>
                        </>
                    ) : (
                        <p className="mt-2 text-sm text-muted-foreground">
                            You’re not in a group in this set yet. Ask your instructor.
                        </p>
                    )}
                </li>
            ))}
        </ul>
    )
}
