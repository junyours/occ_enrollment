import { useId, useState } from 'react'
import axios from 'axios'
import { addDays, format, parse } from 'date-fns'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Search } from 'lucide-react'
import { toast } from 'sonner'

import DatePicker from '@/Components/DatePicker'
import { Badge } from '@/Components/ui/badge'
import { Button } from '@/Components/ui/button'
import { Checkbox } from '@/Components/ui/checkbox'
import {
    Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle,
} from '@/Components/ui/dialog'
import { Input } from '@/Components/ui/input'
import { Label } from '@/Components/ui/label'
import { Skeleton } from '@/Components/ui/skeleton'
import { formatFullName } from '@/Lib/Utils'
import { errorText, toParts } from './gradeUpload'

const daysAfter = (date, days) => format(addDays(parse(date, 'yyyy-MM-dd', new Date()), days), 'yyyy-MM-dd')
const shortDay = (date) => format(parse(date, 'yyyy-MM-dd', new Date()), 'EEE, MMM d')
const countOf = (count, one, many) => `${count} ${count === 1 ? one : many}`

/** The first day that can be chosen: today, or the day after upload closes for everyone. */
function firstDay(upload, timeZone) {
    const today = toParts(new Date().toISOString(), timeZone).date
    return upload.status === 'open' ? daysAfter(toParts(upload.closes_at, timeZone).date, 1) : today
}

/** Who still has classes to submit and has no more time yet, to choose from. */
function TeacherList({ query, teachers, chosen, onToggle }) {
    const [search, setSearch] = useState('')
    const words = search.toLowerCase().split(/\s+/)
    const shown = teachers.filter((teacher) => words.every((word) => formatFullName(teacher).toLowerCase().includes(word)))

    return (
        <div className="rounded-lg border">
            <div className="relative border-b">
                <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                <Input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search instructors" aria-label="Search instructors"
                    className="border-0 pl-9 shadow-none focus-visible:ring-0" />
            </div>
            {/* relative: the checkboxes have a hidden part that would make the whole window scroll. */}
            <div className="relative h-60 overflow-y-auto p-1">
                {query.isPending ? (
                    <div role="status" aria-label="Loading instructors" className="space-y-2 p-2">
                        {[0, 1, 2, 3, 4].map((index) => <Skeleton key={index} className="h-7 w-full" />)}
                    </div>
                ) : query.isError ? (
                    <div className="space-y-3 p-6 text-center">
                        <p role="alert" className="text-sm text-destructive">Couldn’t load the instructors.</p>
                        <Button type="button" size="sm" variant="outline" onClick={() => query.refetch()}>Try again</Button>
                    </div>
                ) : shown.length === 0 ? (
                    <p className="p-6 text-center text-sm text-muted-foreground">
                        {teachers.length ? 'No instructor found.' : 'Nobody else has classes to submit.'}
                    </p>
                ) : shown.map((teacher) => {
                    const left = teacher.classes - teacher.submitted

                    return (
                        <label key={teacher.faculty_id} className="flex cursor-pointer items-center gap-3 rounded-md px-2 py-2 text-sm hover:bg-muted">
                            <Checkbox checked={chosen.includes(teacher.faculty_id)} onCheckedChange={() => onToggle(teacher.faculty_id)} />
                            <span className="min-w-0 flex-1 truncate">{formatFullName(teacher)}</span>
                            <span className="shrink-0 text-xs text-muted-foreground">{countOf(left, 'class', 'classes')} left</span>
                        </label>
                    )
                })}
            </div>
        </div>
    )
}

/** Gives more time to some instructors, or with `teacher` changes what one of them has. */
function MoreTimeForm({ schoolYearId, period, upload, timeZone, given, teacher, onClose }) {
    const client = useQueryClient()
    const id = useId()
    const first = firstDay(upload, timeZone)
    const saved = teacher && toParts(teacher.until, timeZone).date
    const [chosen, setChosen] = useState([])
    const [until, setUntil] = useState(saved ?? daysAfter(first, 7))

    const waiting = useQuery({
        queryKey: ['grade-upload-waiting', schoolYearId, period],
        queryFn: async ({ signal }) => (await axios.get(route('grade-upload.waiting', [schoolYearId, period]), { signal })).data,
        enabled: !teacher,
        // Somebody may have submitted since it was last open.
        gcTime: 0,
    })
    const teachers = (waiting.data ?? []).filter((one) => !given.some((other) => other.faculty_id === one.faculty_id))

    const save = useMutation({
        mutationFn: async ({ end }) => (await (end
            ? axios.delete(route('grade-upload.end-more-time', [schoolYearId, period, teacher.faculty_id]))
            : axios.post(route('grade-upload.more-time', [schoolYearId, period]), { teachers: teacher ? [teacher.faculty_id] : chosen, until }))).data,
        onSuccess: (data, { end }) => {
            client.setQueryData(['grade-upload', schoolYearId], data)
            // Grades that came in during that time are not late.
            client.invalidateQueries({ queryKey: ['grade-submission-overview', schoolYearId] })
            toast.success(end ? `Closed for ${formatFullName(teacher)}`
                : teacher ? `${formatFullName(teacher)} has until ${shortDay(until)}`
                    : `${countOf(chosen.length, 'instructor has', 'instructors have')} until ${shortDay(until)}`)
            onClose()
        },
    })
    const busy = save.isPending

    return (
        <>
            <DialogHeader className="text-left">
                <DialogTitle>{teacher ? formatFullName(teacher) : `Give more time for ${period} grades`}</DialogTitle>
                <DialogDescription>
                    {teacher ? `More time for ${period} grades. ${teacher.submitted} of ${countOf(teacher.classes, 'class', 'classes')} submitted.`
                        : 'They can enter and submit the grades of all their classes, and they’re told about it.'}
                </DialogDescription>
            </DialogHeader>

            <form id={`${id}-form`} className="space-y-4" onSubmit={(event) => { event.preventDefault(); save.mutate({}) }}>
                {!teacher && (
                    <TeacherList
                        query={waiting}
                        teachers={teachers}
                        chosen={chosen}
                        onToggle={(one) => setChosen((current) => (current.includes(one) ? current.filter((other) => other !== one) : [...current, one]))}
                    />
                )}
                <div className="space-y-2">
                    <Label id={`${id}-label`} htmlFor={`${id}-until`}>Until</Label>
                    <DatePicker id={`${id}-until`} labelledBy={`${id}-label`} value={until} onChange={setUntil} min={first} endMonth={new Date(new Date().getFullYear() + 1, 11)} required disabled={busy} />
                    <p className="text-sm text-muted-foreground">It closes at 11:59 PM that day. Grades submitted by then aren’t marked late.</p>
                </div>
                {save.isError && <p role="alert" className="text-sm text-destructive">{errorText(save.error)}</p>}
            </form>

            <DialogFooter className="flex-col-reverse gap-2 sm:flex-row sm:items-center sm:space-x-0">
                {teacher && (
                    <Button type="button" variant="outline" className="sm:mr-auto" disabled={busy} onClick={() => save.mutate({ end: true })}>End now</Button>
                )}
                <Button type="button" variant="ghost" disabled={busy} onClick={onClose}>Cancel</Button>
                <Button type="submit" form={`${id}-form`} disabled={busy || (teacher ? until === saved : chosen.length === 0)}>
                    {teacher ? 'Save' : chosen.length === 0 ? 'Give more time' : `Give ${countOf(chosen.length, 'instructor', 'instructors')} more time`}
                </Button>
            </DialogFooter>
        </>
    )
}

export function MoreTimeDialog({ open, onOpenChange, ...form }) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[calc(100svh-2rem)] w-[calc(100%-2rem)] max-w-md overflow-y-auto rounded-xl">
                <MoreTimeForm {...form} onClose={() => onOpenChange(false)} />
            </DialogContent>
        </Dialog>
    )
}

/** Who was given more time for this period, each with until when and a button to change it. */
export function MoreTimeList({ given, timeZone, ...form }) {
    const [changing, setChanging] = useState(null)
    const [open, setOpen] = useState(false)

    return (
        <div className="w-full border-t pt-3">
            <h3 className="text-sm font-semibold">More time given <span className="font-normal text-muted-foreground">({given.length})</span></h3>
            <ul className="mt-1 max-h-36 divide-y overflow-y-auto">
                {given.map((teacher) => (
                    <li key={teacher.faculty_id} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-1.5 text-sm">
                        <span className="font-medium">{formatFullName(teacher)}</span>
                        <span className="text-muted-foreground">{teacher.submitted} of {countOf(teacher.classes, 'class', 'classes')} submitted</span>
                        <Badge variant="outline" className="ml-auto border-emerald-600/30 bg-emerald-600/10 font-medium text-emerald-700 dark:border-emerald-400/30 dark:bg-emerald-400/10 dark:text-emerald-300">
                            Open until {shortDay(toParts(teacher.until, timeZone).date)}
                        </Badge>
                        <Button type="button" size="sm" variant="ghost" aria-label={`Change the time of ${formatFullName(teacher)}`}
                            onClick={() => { setChanging(teacher); setOpen(true) }}>
                            Change
                        </Button>
                    </li>
                ))}
            </ul>
            {/* The teacher stays while the window fades out. */}
            {changing && <MoreTimeDialog open={open} onOpenChange={setOpen} teacher={changing} given={given} timeZone={timeZone} {...form} />}
        </div>
    )
}
