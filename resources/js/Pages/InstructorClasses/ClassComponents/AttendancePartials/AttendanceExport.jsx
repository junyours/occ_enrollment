import React, { useEffect, useId, useRef, useState } from 'react'
import { Download, FileSpreadsheet, LoaderCircle } from 'lucide-react'
import { Button } from '@/Components/ui/button'
import { Label } from '@/Components/ui/label'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select'
import { apiError } from './attendanceApi'

const PERIOD_OPTIONS = [
    { value: 'all', label: 'All periods' },
    { value: 'midterm', label: 'Midterm' },
    { value: 'final', label: 'Final' },
]

// Exports every meeting in the chosen grading period. (The server also accepts a single
// date, `exportData(date, period)`, if a "By date" option is ever wanted again.)
export default function AttendanceExport({ attendance: a, section, defaultPeriod }) {
    const id = useId()
    const [open, setOpen] = useState(false)
    const [period, setPeriod] = useState('all')
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const inFlight = useRef(false)
    const mounted = useRef(true)
    useEffect(() => { mounted.current = true; return () => { mounted.current = false } }, [])
    const exportPeriod = period
    const meetings = a.sessions.filter((session) =>
        exportPeriod === 'all' || session.period === exportPeriod
    )
    const blocked = !a.online ? 'Connect to the internet to download saved attendance.'
        : a.exportPending ? 'Wait for this class’s pending changes to sync. Resolve any sync errors first.'
            : a.busy || a.loading ? 'Wait for attendance to finish loading.'
                : !meetings.length ? 'There are no meetings in this selection.' : ''

    async function download() {
        if (blocked || inFlight.current) return
        inFlight.current = true
        setBusy(true)
        setError('')
        try {
            const { createAttendanceWorkbook, downloadAttendanceWorkbook } = await import('./exportAttendance.js')
            const data = await a.exportData(null, exportPeriod)
            const workbook = await createAttendanceWorkbook(data)
            const bytes = await workbook.xlsx.writeBuffer()
            if (!mounted.current) return
            downloadAttendanceWorkbook(bytes, data, section)
            setOpen(false)
        } catch (failure) {
            if (mounted.current) setError(apiError(failure))
        } finally {
            inFlight.current = false
            if (mounted.current) setBusy(false)
        }
    }

    return (
        <>
            <Button type="button" variant="outline" onClick={() => {
                // Starts on the period a new meeting would be added to.
                const start = typeof defaultPeriod === 'function' ? defaultPeriod() : defaultPeriod
                setPeriod(PERIOD_OPTIONS.some((option) => option.value === start) ? start : 'all')
                setError('')
                setOpen(true)
            }}>
                <Download className="size-4" />Export Excel
            </Button>
            <Dialog open={open} onOpenChange={(next) => { if (!busy) setOpen(next) }}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Export attendance</DialogTitle>
                        <DialogDescription>Download student totals and attendance records, including remarks, plus points earned if this class uses attendance points.</DialogDescription>
                    </DialogHeader>
                    <div className="space-y-2">
                        <Label htmlFor={`${id}-period`}>Grading period</Label>
                        <Select value={period} disabled={busy} onValueChange={(next) => {
                            if (next) { setPeriod(next); setError('') }
                        }}>
                            <SelectTrigger id={`${id}-period`} aria-label="Grading period" className="w-full">
                                <SelectValue>{PERIOD_OPTIONS.find((option) => option.value === period)?.label}</SelectValue>
                            </SelectTrigger>
                            <SelectContent>
                                {PERIOD_OPTIONS.map((option) => <SelectItem key={option.value} value={option.value}>
                                    {option.label}
                                </SelectItem>)}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="rounded-lg border bg-muted/30 p-3 text-sm">
                        <p className="font-medium">{meetings.length} {meetings.length === 1 ? 'meeting' : 'meetings'} included</p>
                        <p className="mt-1 text-muted-foreground">Includes every student in the selected {exportPeriod === 'all' ? 'grading periods' : `${exportPeriod} period`}. Every sheet uses this selection, including the Points and Points by meeting sheets when this class uses attendance points. Search and status filters do not limit the export. Cancelled meetings remain in the records sheet and are excluded from totals.</p>
                    </div>
                    {(blocked || error) && <p role="alert" className="text-sm text-destructive">{error || blocked}</p>}
                    <DialogFooter>
                        <Button type="button" variant="outline" disabled={busy} onClick={() => setOpen(false)}>Cancel</Button>
                        <Button type="button" disabled={busy || Boolean(blocked)} onClick={download}>
                            {busy ? <LoaderCircle className="size-4 animate-spin" /> : <FileSpreadsheet className="size-4" />}
                            {busy ? 'Preparing Excel…' : 'Download Excel'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    )
}
