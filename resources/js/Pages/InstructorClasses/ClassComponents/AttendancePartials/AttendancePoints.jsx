import React, { useEffect, useId, useRef, useState } from 'react'
import { Award, LoaderCircle } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/Components/ui/button'
import { Input } from '@/Components/ui/input'
import { Label } from '@/Components/ui/label'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog'
import { apiError, attendanceApi } from './attendanceApi'

// The statuses that can earn points. Absent and unmarked never do.
export const POINT_STATUSES = [
    ['present', 'Present'],
    ['late', 'Late'],
    ['excused', 'Excused'],
]

const EMPTY = { present: '', late: '', excused: '' }
const PERIOD_LABELS = { midterm: 'Midterm', final: 'Final' }
const otherPeriod = (period) => (period === 'final' ? 'midterm' : 'final')
const hasPoints = (points) => POINT_STATUSES.some(([key]) => points?.[key] != null)

const toForm = (points) => Object.fromEntries(
    POINT_STATUSES.map(([key]) => [key, points?.[key] == null ? '' : String(points[key])])
)

/** "" → null (no points); otherwise the number, or undefined when it isn't one. */
function parse(value) {
    const text = String(value).trim()
    if (text === '') return null
    if (!/^\d{1,4}(\.\d{1,2})?$/.test(text)) return undefined
    const number = Number(text)
    return number <= 1000 ? number : undefined
}

/**
 * Optional attendance points for the grading period on screen (Midterm or Final): what
 * Present, Late and Excused are worth. Empty means that status earns no points. They
 * show in the Excel export's Points sheet.
 */
export default function AttendancePoints({ attendance: a, classId }) {
    const id = useId()
    const [open, setOpen] = useState(false)
    // The period is fixed while the dialog is open.
    const [period, setPeriod] = useState(a.term ?? 'midterm')
    const [form, setForm] = useState(EMPTY)
    const [other, setOther] = useState(null)
    const [loading, setLoading] = useState(false)
    const [saving, setSaving] = useState(false)
    const [error, setError] = useState('')
    const mounted = useRef(true)
    useEffect(() => { mounted.current = true; return () => { mounted.current = false } }, [])

    useEffect(() => {
        if (!open) return undefined
        const controller = new AbortController()
        setLoading(true)
        setError('')
        attendanceApi.points(classId, controller.signal)
            .then((points) => {
                setForm(toForm(points?.[period]))
                setOther(points?.[otherPeriod(period)] ?? null)
            })
            .catch((failure) => { if (!controller.signal.aborted) setError(apiError(failure)) })
            .finally(() => { if (!controller.signal.aborted) setLoading(false) })
        return () => controller.abort()
    }, [open, classId, period])

    const parsed = Object.fromEntries(POINT_STATUSES.map(([key]) => [key, parse(form[key])]))
    const invalid = POINT_STATUSES.find(([key]) => parsed[key] === undefined)
    const blocked = !a.online ? 'Connect to the internet to change points.'
        : invalid ? `${invalid[1]}: enter a number from 0 to 1000, with up to two decimals, or leave it empty.` : ''

    async function save(event) {
        event.preventDefault()
        if (blocked || saving || loading) return
        setSaving(true)
        setError('')
        try {
            const points = await attendanceApi.savePoints(classId, period, parsed, a.userId)
            if (!mounted.current) return
            const label = PERIOD_LABELS[period]
            toast.success(hasPoints(points?.[period]) ? `${label} attendance points saved.` : `${label} attendance points turned off.`)
            setOpen(false)
        } catch (failure) {
            if (mounted.current) setError(apiError(failure))
        } finally {
            if (mounted.current) setSaving(false)
        }
    }

    const busy = loading || saving
    const label = PERIOD_LABELS[period]
    const otherLabel = PERIOD_LABELS[otherPeriod(period)]
    // Offer the other period's values when they exist and differ from the form.
    const canCopy = !loading && hasPoints(other)
        && POINT_STATUSES.some(([key]) => toForm(other)[key] !== form[key])

    return (
        <>
            <Button
                type="button"
                variant="outline"
                onClick={() => { setForm(EMPTY); setOther(null); setPeriod(a.term ?? 'midterm'); setOpen(true) }}
            >
                <Award className="size-4" />Points
            </Button>
            <Dialog open={open} onOpenChange={(next) => { if (!saving) setOpen(next) }}>
                <DialogContent className="sm:max-w-md">
                    <form onSubmit={save} className="space-y-4">
                        <DialogHeader>
                            <DialogTitle>{label} attendance points</DialogTitle>
                            <DialogDescription>
                                Optional. Set what each mark is worth in {label} meetings. Leave a status empty for no points.
                                Absent and unmarked earn none. Points appear on the Points sheet when you export to Excel.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="grid grid-cols-3 gap-3">
                            {POINT_STATUSES.map(([key, label]) => (
                                <div key={key} className="space-y-1.5">
                                    <Label htmlFor={`${id}-${key}`}>{label}</Label>
                                    <Input
                                        id={`${id}-${key}`}
                                        inputMode="decimal"
                                        autoComplete="off"
                                        placeholder="None"
                                        value={form[key]}
                                        disabled={busy}
                                        aria-invalid={parsed[key] === undefined}
                                        onChange={(event) => { setForm((current) => ({ ...current, [key]: event.target.value })); setError('') }}
                                    />
                                </div>
                            ))}
                        </div>
                        {canCopy && (
                            <Button
                                type="button"
                                variant="link"
                                className="h-auto p-0 text-sm"
                                disabled={busy}
                                onClick={() => { setForm(toForm(other)); setError('') }}
                            >
                                Use the {otherLabel} values
                            </Button>
                        )}
                        <p className="text-xs text-muted-foreground">
                            {otherLabel} meetings have their own points. Example: Present 2, Late 1, Excused empty. A student with 10 present and 2 late meetings earns 22 points.
                            Cancelled meetings never count.
                        </p>
                        {loading && <p role="status" className="flex items-center gap-2 text-sm text-muted-foreground"><LoaderCircle className="size-4 animate-spin" />Loading points…</p>}
                        {!loading && (error || blocked) && <p role="alert" className="text-sm text-destructive">{error || blocked}</p>}
                        <DialogFooter>
                            <Button type="button" variant="outline" disabled={saving} onClick={() => setOpen(false)}>Cancel</Button>
                            <Button type="submit" disabled={busy || Boolean(blocked)}>
                                {saving && <LoaderCircle className="size-4 animate-spin" />}
                                {saving ? 'Saving…' : 'Save points'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    )
}
