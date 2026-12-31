import React, { useState } from 'react'
import axios from 'axios'
import { Link } from '@inertiajs/react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Bell, CalendarClock, Hand, Rocket, TriangleAlert, Undo2, Users } from 'lucide-react'
import { toast } from 'sonner'

import { Button } from '@/Components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog'
import { Progress } from '@/Components/ui/progress'
import { cn } from '@/Lib/Utils'
import { Fact, count } from './MidtermDeployDialogs'

// Classes sent at a time: every student gets a notice, so a whole semester
// in one request could take longer than the server allows.
const BATCH = 15

const batches = (ids, name) => Array.from({ length: Math.ceil(ids.length / BATCH) }, (_, index) => ({
    classes: [], sections: [], [name]: ids.slice(index * BATCH, (index + 1) * BATCH),
}))

function Skipped({ skipped, schoolYear }) {
    return (
        <section className="space-y-2">
            <h3 className="text-sm font-semibold">Left out: {skipped.length}</h3>
            <ul className="max-h-48 divide-y overflow-y-auto rounded-lg border text-sm">
                {skipped.map((item) => {
                    const name = <>{item.title}, {item.section}</>

                    return (
                        <li key={item.key} className="flex items-start justify-between gap-3 px-3 py-2">
                            <div className="min-w-0">
                                {item.page ? (
                                    <Link className="font-medium hover:underline" href={route('verified.faculty.subject.students', {
                                        schoolYear: `${schoolYear.start_year}-${schoolYear.end_year}`,
                                        semester: schoolYear.semester_name ?? schoolYear.semester?.semester_name,
                                        facultyId: item.page.teacher,
                                        yearSectionSubjectsId: item.page.class,
                                    })}>{name}</Link>
                                ) : <span className="font-medium">{name}</span>}
                                {item.teacher && <p className="text-xs text-muted-foreground">{item.teacher}</p>}
                            </div>
                            <span className="mt-0.5 flex shrink-0 items-center gap-1.5 text-xs text-amber-700 dark:text-amber-400">
                                {item.reason === 'held' ? <Hand aria-hidden="true" className="size-3.5" /> : <TriangleAlert aria-hidden="true" className="size-3.5" />}
                                {item.reason === 'held' ? 'On hold' : `${count(item.missing, 'student')} without a grade`}
                            </span>
                        </li>
                    )
                })}
            </ul>
        </section>
    )
}

/**
 * Deploys every verified class of a period at once, after asking: the whole
 * school year's, or one teacher's (`teacher`: their id and name). Shows
 * nothing while there's nothing to deploy or to say, and `placeholder` until
 * it knows. `onDeployed` runs after a run that deployed any, also one that stopped halfway.
 */
export default function DeployAllButton({ schoolYear, period, teacher, label = 'Deploy all', size = 'default', placeholder = null, onDeployed }) {
    const client = useQueryClient()
    const [open, setOpen] = useState(false)
    // While deploying: what was confirmed, and how far it is.
    const [run, setRun] = useState(null)

    const preview = useQuery({
        queryKey: ['deploy-all', schoolYear.id, period, teacher?.id ?? null],
        queryFn: async ({ signal }) => (await axios.get(route('deploy-all.preview', schoolYear.id), { params: { period, teacher: teacher?.id }, signal })).data,
        staleTime: 0,
    })
    const data = preview.data
    const total = data ? data.classes.length + data.sections.length : 0

    if (!data) return preview.isError ? null : placeholder
    if (total === 0 && data.skipped.length === 0 && !run) return null

    const semester = schoolYear.semester_name ?? schoolYear.semester?.semester_name
    const running = run !== null && !run.failed

    const send = async (left, done, deployed, all) => {
        for (let index = 0; index < left.length; index++) {
            setRun({ done, all })
            try {
                const { data: answer } = await axios.post(route('deploy-all'), { period, ...left[index] })
                done += left[index].classes.length + left[index].sections.length
                deployed += answer.deployed
            } catch (error) {
                setRun({ done, all, failed: { left: left.slice(index), deployed, message: error.response?.status === 422 ? error.response.data.message : null } })
                refresh()
                if (deployed > 0) onDeployed?.()
                return
            }
        }

        setRun({ done, all })
        await refresh()
        setRun(null)
        setOpen(false)
        onDeployed?.()
        toast.success(`${period === 'final' ? 'Final' : 'Midterm'} grades of ${count(deployed, 'class', 'classes')} deployed`, {
            description: deployed < all ? `${count(all - deployed, 'class was', 'classes were')} already deployed or changed in the meantime.` : undefined,
        })
    }

    const refresh = () => Promise.all([
        client.invalidateQueries({ queryKey: ['deploy-all'] }),
        client.invalidateQueries({ queryKey: ['grade-submission-overview'] }),
        client.invalidateQueries({ queryKey: ['verified.faculty.subjects'] }),
    ])

    const openWindow = () => {
        setRun(null)
        setOpen(true)
        // It may be a while since the page counted them.
        preview.refetch()
    }

    const close = (next) => {
        if (running) return
        setOpen(next)
        if (!next) setRun(null)
    }

    return (
        <>
            {/* Nothing to deploy, but some were left out: a quiet way to see which. */}
            <Button type="button" size={size} variant={total > 0 ? 'default' : 'outline'} onClick={openWindow} className="gap-2">
                {total > 0 ? <Rocket aria-hidden="true" className="size-4" /> : <Hand aria-hidden="true" className="size-4" />}
                {total > 0 ? `${label} (${total})` : `${count(data.skipped.length, period)} left out`}
            </Button>

            <Dialog open={open} onOpenChange={close}>
                <DialogContent className={cn('max-h-[85dvh] w-[calc(100%-2rem)] max-w-lg overflow-y-auto rounded-xl', running && '[&>button]:hidden')}>
                    <DialogHeader className="text-left">
                        <DialogTitle>
                            {run ? (running ? `Deploying ${period} grades…` : 'Not all of them were deployed')
                                : total > 0 ? `Deploy ${period} grades of ${count(total, 'class', 'classes')}?` : `No ${period} grades to deploy`}
                        </DialogTitle>
                        <DialogDescription>
                            {teacher ? `${teacher.name}, ` : ''}{schoolYear.start_year}–{schoolYear.end_year}, {semester} semester
                        </DialogDescription>
                    </DialogHeader>

                    {run ? (
                        <div className="space-y-3" role="status">
                            <Progress value={run.all ? (run.done / run.all) * 100 : 0} aria-label="Classes deployed" />
                            <p className="text-sm">{run.done} of {count(run.all, 'class', 'classes')} done</p>
                            {running ? (
                                <p className="text-sm text-muted-foreground">Keep this page open until it’s finished.</p>
                            ) : (
                                <p role="alert" className="text-sm text-destructive">
                                    {run.failed.message ?? 'The connection or the server stopped.'} {run.done > 0 && `The ${count(run.done, 'class', 'classes')} done so far ${run.done === 1 ? 'is' : 'are'} out. `}You can continue with the rest.
                                </p>
                            )}
                        </div>
                    ) : (
                        <>
                            <ul className="space-y-3 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm dark:border-amber-900 dark:bg-amber-950/30">
                                {total > 0 && (
                                    <>
                                        <Fact icon={Users}>
                                            <strong className="font-semibold">{count(data.students, `${period} grade`)}</strong>
                                            {!teacher && ` from ${count(data.teachers, 'teacher')}`}
                                            {data.sections.length > 0 && `, including ${count(data.sections.length, 'NSTP class', 'NSTP classes')}`}
                                        </Fact>
                                        <Fact icon={Bell}>The students are notified right away.{semester !== 'Summer' && ' They still evaluate their instructor before they can see a grade, except in NSTP.'}</Fact>
                                        <Fact icon={Undo2}>There’s no “undo all”. You can take back one class at a time{data.sections.length > 0 ? ', and the NSTP director can take back NSTP' : ''}.</Fact>
                                    </>
                                )}
                                {data.dated > 0 && (
                                    <Fact icon={CalendarClock}>{count(data.dated, 'more class', 'more classes')} will go out automatically on {data.dated === 1 ? 'its' : 'their'} own date.</Fact>
                                )}
                                {total === 0 && data.dated === 0 && <Fact icon={Hand}>Open a class below to deploy it yourself.</Fact>}
                            </ul>
                            {data.skipped.length > 0 && <Skipped skipped={data.skipped} schoolYear={schoolYear} />}
                        </>
                    )}

                    {!running && (
                        <DialogFooter className="gap-2 sm:space-x-0">
                            <Button type="button" variant="outline" onClick={() => close(false)}>{run || total === 0 ? 'Close' : 'Go back'}</Button>
                            {run ? (
                                <Button type="button" onClick={() => send(run.failed.left, run.done, run.failed.deployed, run.all)}>Continue</Button>
                            ) : total > 0 && (
                                <Button type="button" disabled={preview.isFetching}
                                    onClick={() => send([...batches(data.classes, 'classes'), ...batches(data.sections, 'sections')], 0, 0, total)}>
                                    Deploy {count(total, 'class', 'classes')}
                                </Button>
                            )}
                        </DialogFooter>
                    )}
                </DialogContent>
            </Dialog>
        </>
    )
}
