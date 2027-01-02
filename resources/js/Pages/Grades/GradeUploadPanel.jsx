import React, { useEffect, useId, useState } from 'react'
import axios from 'axios'
import { formatDistanceToNowStrict } from 'date-fns'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { Loader2 } from 'lucide-react'

import { Badge } from '@/Components/ui/badge'
import { Button } from '@/Components/ui/button'
import {
    Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle,
} from '@/Components/ui/dialog'
import { cn } from '@/Lib/Utils'
import { Input } from '@/Components/ui/input'
import { Label } from '@/Components/ui/label'
import DateTimeField from './DateTimeField'
import { LABEL, errorText, formatWhen, toParts } from './gradeUpload'
import { MoreTimeDialog, MoreTimeList } from './MoreTime'

const BADGE = { open: 'Open', scheduled: 'Scheduled', closed: 'Closed', not_set: 'Not open' }
const TONE = {
    open: 'border-emerald-600/30 bg-emerald-600/10 text-emerald-700 dark:border-emerald-400/30 dark:bg-emerald-400/10 dark:text-emerald-300',
    scheduled: 'border-sky-600/30 bg-sky-600/10 text-sky-700 dark:border-sky-400/30 dark:bg-sky-400/10 dark:text-sky-300',
    closed: 'border-border bg-muted text-foreground',
    not_set: 'border-border bg-muted text-foreground',
}

/** The selected school year's grade upload windows, shared by the page. */
export function useGradeUpload(schoolYearId) {
    return useQuery({
        queryKey: ['grade-upload', schoolYearId],
        queryFn: async ({ signal }) => (await axios.get(`/grade-upload/${schoolYearId}`, { signal })).data,
        enabled: Boolean(schoolYearId),
    })
}

const toValue = ({ date, time }) => (date ? `${date}T${time || '00:00'}` : null)

/** Where a period's upload stands, in a sentence. */
export function uploadDetail(upload, timeZone) {
    const when = (iso) => formatWhen(iso, timeZone)

    switch (upload.status) {
        case 'open':
            return upload.closes_at
                ? `Closes ${when(upload.closes_at)} · ${formatDistanceToNowStrict(new Date(upload.closes_at), { addSuffix: true })}`
                : 'Open with no closing time'
        case 'scheduled':
            return upload.closes_at
                ? `Opens ${when(upload.opens_at)} · closes ${when(upload.closes_at)}`
                : `Opens ${when(upload.opens_at)}`
        case 'closed':
            return `Closed ${when(upload.closes_at)}. Teachers can still submit; those show as late.`
        default:
            return 'Teachers can’t upload grades yet.'
    }
}

export function UploadDialog({ open, onOpenChange, schoolYearId, period, upload, timeZone }) {
    const client = useQueryClient()
    const formId = useId()
    const label = LABEL[period]
    const [opens, setOpens] = useState(() => toParts(upload.opens_at, timeZone))
    const [closes, setCloses] = useState(() => toParts(upload.closes_at, timeZone))

    const save = useMutation({
        mutationFn: async (body) => (await axios.patch(`/grade-upload/${schoolYearId}`, { period, ...body })).data,
        onSuccess: (data, body) => {
            client.setQueryData(['grade-upload', schoolYearId], data)
            toast.success(
                body.action === 'open_now' ? `${label} grade upload is open`
                    : body.action === 'close_now' ? `${label} grade upload is closed`
                        : `${label} grade upload dates saved`
            )
            onOpenChange(false)
        },
    })

    // Start from the saved times each time it opens.
    useEffect(() => {
        if (!open) return
        setOpens(toParts(upload.opens_at, timeZone))
        setCloses(toParts(upload.closes_at, timeZone))
        save.reset()
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open])

    const busy = save.isPending
    const saved = { opens: toParts(upload.opens_at, timeZone), closes: toParts(upload.closes_at, timeZone) }
    const changed = toValue(opens) !== toValue(saved.opens) || toValue(closes) !== toValue(saved.closes)
    const error = save.isError ? errorText(save.error) : ''
    const fieldErrors = save.error?.response?.data?.errors ?? {}

    return (
        <Dialog open={open} onOpenChange={(next) => !busy && onOpenChange(next)}>
            <DialogContent className="w-[calc(100%-2rem)] max-w-md rounded-xl">
                <DialogHeader className="text-left">
                    <DialogTitle>{label} grade upload</DialogTitle>
                    <DialogDescription>{uploadDetail(upload, timeZone)} Times are in Philippine time.</DialogDescription>
                </DialogHeader>

                <form
                    id={formId}
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault()
                        save.mutate({ opens_at: toValue(opens), closes_at: toValue(closes) })
                    }}
                >
                    <DateTimeField label="Opens" value={opens} onChange={setOpens} defaultTime="08:00" disabled={busy}
                        invalid={Boolean(fieldErrors.opens_at)} />
                    <DateTimeField label="Closes" optional value={closes} onChange={setCloses} defaultTime="23:59" disabled={busy}
                        invalid={Boolean(fieldErrors.closes_at)} hint="Leave empty to keep it open until you close it." />
                    {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
                </form>

                <DialogFooter className="flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-between sm:space-x-0">
                    <Button type="button" variant="outline" disabled={busy}
                        onClick={() => save.mutate({ action: upload.status === 'open' ? 'close_now' : 'open_now' })}>
                        {upload.status === 'open' ? 'Close now' : 'Open now'}
                    </Button>
                    <div className="flex flex-col-reverse gap-2 sm:flex-row">
                        <Button type="button" variant="ghost" disabled={busy} onClick={() => onOpenChange(false)}>Cancel</Button>
                        <Button type="submit" form={formId} disabled={busy || !changed} className="gap-2">
                            {busy && <Loader2 className="size-4 animate-spin" aria-hidden="true" />}
                            Save
                        </Button>
                    </div>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    )
}

/** "Automatic, 14 working days after verifying (default)" */
export function midtermDeployText({ days, is_default: isDefault }) {
    const when = days === 0 ? 'Right away when verified' : `Automatic, ${days} working day${days === 1 ? '' : 's'} after verifying`

    return isDefault ? `${when} (default)` : when
}

function MidtermDeployDialog({ open, onOpenChange, schoolYearId, setting }) {
    const client = useQueryClient()
    const id = useId()
    const [days, setDays] = useState(String(setting.days))

    const save = useMutation({
        mutationFn: async (value) => (await axios.patch(`/grade-upload/${schoolYearId}/midterm-deploy`, { days: value })).data,
        onSuccess: (data) => {
            client.setQueryData(['grade-upload', schoolYearId], data)
            toast.success('Midterm deployment saved')
            onOpenChange(false)
        },
    })

    // Start from the saved number each time it opens.
    useEffect(() => {
        if (!open) return
        setDays(String(setting.days))
        save.reset()
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open])

    const busy = save.isPending
    const number = /^\d{1,3}$/.test(days.trim()) ? Number(days) : null
    const valid = number !== null && number <= setting.max

    return (
        <Dialog open={open} onOpenChange={(next) => !busy && onOpenChange(next)}>
            <DialogContent className="w-[calc(100%-2rem)] max-w-md rounded-xl">
                <DialogHeader className="text-left">
                    <DialogTitle>Midterm deployment</DialogTitle>
                    <DialogDescription>How long verified midterm grades wait before they’re deployed to the students by themselves. For this school year and semester only.</DialogDescription>
                </DialogHeader>

                <form id={`${id}-form`} className="space-y-3" onSubmit={(event) => { event.preventDefault(); if (valid) save.mutate(number) }}>
                    <div className="space-y-2">
                        <Label htmlFor={`${id}-days`}>Working days after verifying</Label>
                        <Input id={`${id}-days`} inputMode="numeric" autoComplete="off" maxLength={3} value={days} disabled={busy} className="w-28 tabular-nums"
                            aria-invalid={!valid} aria-describedby={`${id}-hint`} onChange={(event) => setDays(event.target.value)} />
                    </div>
                    <p id={`${id}-hint`} className={cn('text-sm', valid ? 'text-muted-foreground' : 'text-destructive')}>
                        {!valid ? `Enter a whole number from 0 to ${setting.max}.`
                            : number === 0 ? 'They’re deployed the moment they’re verified.'
                                : 'Monday to Friday. Holidays count as working days. They go out at 8:00 AM.'}
                    </p>
                    <p className="text-sm text-muted-foreground">Grades already verified keep their date. You can still deploy or hold each class yourself.</p>
                    {save.isError && <p role="alert" className="text-sm text-destructive">{errorText(save.error)}</p>}
                </form>

                <DialogFooter className="flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-between sm:space-x-0">
                    <Button type="button" variant="outline" disabled={busy || setting.is_default} onClick={() => save.mutate(null)}>
                        Use default ({setting.default})
                    </Button>
                    <div className="flex flex-col-reverse gap-2 sm:flex-row">
                        <Button type="button" variant="ghost" disabled={busy} onClick={() => onOpenChange(false)}>Cancel</Button>
                        <Button type="submit" form={`${id}-form`} disabled={busy || !valid || number === setting.days}>Save</Button>
                    </div>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    )
}

/** "Set days", for when verified midterm grades deploy themselves. */
export function MidtermDeployButton({ schoolYearId, setting }) {
    const [editing, setEditing] = useState(false)

    return (
        <>
            <Button type="button" size="sm" variant="outline" className="ml-auto" onClick={() => setEditing(true)}>Set days</Button>
            <MidtermDeployDialog open={editing} onOpenChange={setEditing} schoolYearId={schoolYearId} setting={setting} />
        </>
    )
}

/** The buttons for one period, and under them who was given more time. `data` is from useGradeUpload. */
export function GradeUploadControls({ schoolYearId, period, data }) {
    const [editing, setEditing] = useState(false)
    const [giving, setGiving] = useState(false)
    const upload = data.periods[period]
    const shared = { schoolYearId, period, upload, timeZone: data.time_zone }
    const given = data.more_time?.[period] ?? []
    // Before there is a closing date, nobody needs more time.
    const canGive = Boolean(upload.closes_at) && ['open', 'closed'].includes(upload.status)

    return (
        <>
            <div className="ml-auto flex gap-2">
                {canGive && <Button type="button" size="sm" variant="outline" onClick={() => setGiving(true)}>Give more time</Button>}
                <Button type="button" size="sm" variant="outline" onClick={() => setEditing(true)}>Set dates</Button>
            </div>
            <MoreTimeDialog open={giving} onOpenChange={setGiving} given={given} {...shared} />
            <UploadDialog open={editing} onOpenChange={setEditing} {...shared} />
            {given.length > 0 && <MoreTimeList key={period} given={given} {...shared} />}
        </>
    )
}

/**
 * One line for the selected period's grade upload: its status and times,
 * and "Set dates" to change them. Teachers can enter and submit grades
 * while it's open; there are no switches. Some of them can be given more time.
 */
export default function GradeUploadPanel({ schoolYearId, period, query }) {
    const upload = query.data?.periods?.[period]
    const deploy = period === 'midterm' && query.data?.midterm_deploy

    return (
        <div className="flex min-h-14 flex-wrap items-center gap-x-3 gap-y-2 rounded-xl border bg-card px-4 py-3">
            <span className="text-sm font-semibold">{LABEL[period]} grade upload</span>

            {query.isPending ? (
                <span className="flex items-center gap-2 text-sm text-muted-foreground" role="status">
                    <Loader2 className="size-4 animate-spin" aria-hidden="true" />
                    Loading…
                </span>
            ) : query.isError ? (
                <>
                    <span role="alert" className="text-sm text-destructive">{errorText(query.error)}</span>
                    <Button type="button" size="sm" variant="outline" className="ml-auto" onClick={() => query.refetch()}>Try again</Button>
                </>
            ) : (
                <>
                    <Badge variant="outline" className={cn('font-medium', TONE[upload.status])}>{BADGE[upload.status]}</Badge>
                    <span className="min-w-0 text-sm text-muted-foreground">{uploadDetail(upload, query.data.time_zone)}</span>
                    <GradeUploadControls schoolYearId={schoolYearId} period={period} data={query.data} />
                    {deploy && (
                        <div className="flex w-full flex-wrap items-center gap-x-3 gap-y-2 border-t pt-3">
                            <span className="text-sm font-semibold">Midterm deployment</span>
                            <span className="min-w-0 text-sm text-muted-foreground">{midtermDeployText(deploy)}</span>
                            <MidtermDeployButton schoolYearId={schoolYearId} setting={deploy} />
                        </div>
                    )}
                </>
            )}
        </div>
    )
}
