import React, { useEffect, useMemo, useRef, useState } from 'react'
import { ArrowLeft, ArrowRight, Check, CheckCircle2, LockKeyhole, RotateCcw } from 'lucide-react'

import { Button } from '@/Components/ui/button'
import { Label } from '@/Components/ui/label'
import { Switch } from '@/Components/ui/switch'
import { cn } from '@/Lib/Utils'

import { Key } from './attendanceGuide'
import { RemarksCell, TermAttendance } from './AttendanceRowDetails'
import { STATUSES, studentName, typingIn } from './attendanceUtils'
import RosterFullScreen from './RosterFullScreen'

const KEYS = new Map([['p', 'present'], ['1', 'present'], ['a', 'absent'], ['2', 'absent'], ['e', 'excused'], ['3', 'excused'], ['l', 'late'], ['4', 'late']])
// After a mark, clicks and keys wait this long, so a double-click can't mark
// the next student too.
const PAUSE = 300
// How many marks Undo can take back, newest first.
const HISTORY = 20
const label = (status) => STATUSES.find((item) => item.value === status)?.label ?? 'Unmarked'
const id = (row) => String(row.student_subject_id)

/**
 * Roll call: one student at a time, filling the screen. Mark them with a click
 * or P, A, E, L and the next student comes up. The previous and next students
 * show faded on either side. Marks save exactly like the list (offline too).
 */
export default function RollCall({ open, onExit, attendance: a, onMark, title, description, lockHint, onLock }) {
    const rows = a.rows
    const [skipMarked, setSkipMarked] = useState(true)
    // The student on screen; null once everyone has been called.
    const [currentId, setCurrentId] = useState(null)
    // Which way the card slides in: back to an earlier student comes from the left.
    const [back, setBack] = useState(false)
    // Marks made here, oldest first; Undo takes back the newest each time.
    const [history, setHistory] = useState([])
    const last = history[history.length - 1] ?? null
    const pausedUntil = useRef(0)
    const panel = useRef(null)

    const index = rows.findIndex((row) => id(row) === currentId)
    const current = index >= 0 ? rows[index] : null

    // The next student to call after `from`: the next unmarked one (going round
    // to the start), or simply the next one when marked students aren't skipped.
    function nextAfter(from, skip = skipMarked) {
        if (!skip) return rows[from + 1] ?? null
        const order = [...rows.slice(from + 1), ...rows.slice(0, Math.max(from, 0))]
        return order.find((row) => !row.status && id(row) !== id(rows[from] ?? {})) ?? null
    }

    // Opening starts on the first unmarked student (or the first one).
    useEffect(() => {
        if (!open) return
        setHistory([])
        setCurrentId(id(rows.find((row) => !row.status) ?? rows[0] ?? { student_subject_id: '' }) || null)
        // Only when it opens.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, a.session?.id])

    // The next student: the next unmarked one while "Skip students already
    // marked" is on, otherwise simply the next in the list. Marking, Skip and
    // → all go there.
    const upcoming = current ? nextAfter(index) : null
    const previous = index > 0 ? rows[index - 1] : null

    // Moves to a student (null: the finish screen), sliding the way the list goes.
    function show(targetId) {
        const target = rows.findIndex((row) => id(row) === targetId)
        setBack(target >= 0 && target < index)
        setCurrentId(targetId)
    }

    function go(row) {
        show(row ? id(row) : null)
    }

    function remember(row, from, to) {
        setHistory((current) => [...current, { id: id(row), studentId: row.student_subject_id, name: studentName(row), from, to }].slice(-HISTORY))
    }

    function mark(status) {
        if (!current || !a.editable || Date.now() < pausedUntil.current) return
        pausedUntil.current = Date.now() + PAUSE
        const from = current.status ?? null
        if (from !== status) onMark(current.student_subject_id, { status })
        remember(current, from, status)
        go(upcoming)
    }

    function clear() {
        if (!current?.status || !a.editable) return
        remember(current, current.status, null)
        onMark(current.student_subject_id, { status: null })
    }

    // Takes back the newest mark and shows that student again; pressing it
    // again takes back the one before.
    function undo() {
        if (!last || !a.editable) return
        onMark(last.studentId, { status: last.from })
        show(last.id)
        setHistory((current) => current.slice(0, -1))
    }

    function keys(event) {
        if (event.ctrlKey || event.metaKey || event.altKey || event.nativeEvent.isComposing || typingIn(event.target)) return
        const key = event.key.length === 1 ? event.key.toLowerCase() : event.key
        if (KEYS.has(key)) {
            event.preventDefault()
            // Holding a key down mustn't run through the whole class.
            if (!event.repeat) mark(KEYS.get(key))
        } else if (key === 'ArrowLeft' && previous) {
            event.preventDefault()
            go(previous)
        } else if (key === 'ArrowRight' && upcoming) {
            event.preventDefault()
            go(upcoming)
        } else if ((key === 'Backspace' || key === 'Delete') && current?.status && a.editable) {
            event.preventDefault()
            clear()
        } else if (key === 'r' && current && a.editable) {
            event.preventDefault()
            panel.current?.querySelector('[data-remarks-trigger]')?.click()
        } else if ((key === 'z' || key === 'u') && last) {
            event.preventDefault()
            undo()
        }
    }

    const marked = a.stats.marked
    const total = a.stats.total
    const progress = total ? Math.round(marked / total * 100) : 0
    const firstUnmarked = useMemo(() => rows.find((row) => !row.status) ?? null, [rows])

    return (
        <RosterFullScreen
            open={open}
            onExit={onExit}
            title={`Roll call · ${title}`}
            description={description}
            offline={!a.online}
            exitLabel="Exit roll call"
            onOpenAutoFocus={(event) => { event.preventDefault(); panel.current?.focus({ preventScroll: true }) }}
        >
            <div ref={panel} tabIndex={-1} onKeyDown={keys} className="flex flex-1 flex-col gap-4 outline-none">
                <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                    <div className="flex min-w-0 flex-wrap items-center gap-3">
                        <p className="text-sm tabular-nums">{marked} of {total} marked</p>
                        <div role="progressbar" aria-label="Students marked" aria-valuemin={0} aria-valuemax={total} aria-valuenow={marked}
                            className="h-1.5 w-32 overflow-hidden rounded-full bg-muted sm:w-56">
                            <div className="h-full rounded-full bg-primary motion-safe:transition-[width]" style={{ width: `${progress}%` }} />
                        </div>
                    </div>
                    <div className="flex items-center gap-2">
                        <Switch id="roll-call-skip" checked={skipMarked} onCheckedChange={setSkipMarked} />
                        <Label htmlFor="roll-call-skip" className="text-sm font-normal">Skip students already marked</Label>
                    </div>
                </div>

                {current ? (
                    <div className="flex flex-1 flex-col items-center justify-center gap-6">
                        {/* Previous · current · next, like the list turned sideways. */}
                        <div className="grid w-full max-w-5xl grid-cols-2 items-center gap-3 sm:grid-cols-[1fr_minmax(0,2.4fr)_1fr] sm:gap-6">
                            <Neighbour row={previous} side="previous" onClick={() => go(previous)} />
                            <div
                                key={id(current)}
                                aria-live="polite"
                                className={cn(
                                    "order-first col-span-2 rounded-2xl border-2 border-primary bg-primary/5 px-4 py-6 sm:order-none sm:col-span-1 text-center shadow-sm motion-safe:animate-in motion-safe:fade-in sm:px-8 sm:py-10",
                                    back ? 'motion-safe:slide-in-from-left-4' : 'motion-safe:slide-in-from-right-4',
                                )}
                            >
                                <p className="text-xs text-muted-foreground">Student {index + 1} of {rows.length}</p>
                                <p className="mt-2 break-words text-2xl font-semibold leading-tight sm:text-4xl">{studentName(current)}</p>
                                <p className="mt-1 text-sm text-muted-foreground">{current.user_id_no || 'No student number'}</p>
                                <div className="mt-3 flex flex-wrap items-center justify-center gap-2 text-sm">
                                    <TermAttendance row={current} />
                                    {current.status && <span className={cn('rounded-full border px-2 py-0.5 text-xs font-medium', STATUSES.find((item) => item.value === current.status)?.tone)}>
                                        Marked {label(current.status)}
                                    </span>}
                                </div>
                            </div>
                            <Neighbour row={upcoming} side="next" onClick={() => go(upcoming)} />
                        </div>

                        {/* Present and Absent are the call-time answers, so they're big and
                            side by side; Excused and Late sit smaller underneath. */}
                        <div role="group" aria-label={`Attendance status for ${studentName(current)}`} className="grid w-full max-w-3xl grid-cols-2 gap-2 sm:gap-3">
                            {STATUSES.map((status) => {
                                const chosen = current.status === status.value
                                const main = status.value === 'present' || status.value === 'absent'
                                return <Button key={status.value} type="button" variant="outline" disabled={!a.editable}
                                    aria-pressed={chosen}
                                    className={cn(main ? 'h-20 flex-col gap-1 text-lg sm:h-24' : 'h-11 gap-2 text-sm', chosen
                                        ? cn(status.tone, 'font-semibold')
                                        : cn('border-border font-medium text-foreground/80', status.hover))}
                                    onClick={() => mark(status.value)}>
                                    <span className="flex items-center gap-1.5">{chosen && <Check aria-hidden="true" className="size-4" />}{status.label}</span>
                                    <span aria-hidden="true" className="hidden [@media(pointer:fine)]:inline"><Key>{status.short}</Key></span>
                                </Button>
                            })}
                        </div>

                        <div className="flex w-full max-w-3xl items-center gap-2">
                            <span className="shrink-0 text-xs text-muted-foreground">Remarks</span>
                            <div className="min-w-0 flex-1"><RemarksCell key={`${a.session?.id}:${id(current)}`} row={current} editable={a.editable}
                                onChange={(remarks) => onMark(current.student_subject_id, { remarks })} /></div>
                        </div>

                        <div className="flex w-full max-w-3xl flex-wrap items-center justify-between gap-2">
                            <Button type="button" variant="ghost" disabled={!previous} onClick={() => go(previous)}>
                                <ArrowLeft aria-hidden="true" className="size-4" />Previous
                            </Button>
                            {last && <LastMark last={last} count={history.length} editable={a.editable} onUndo={undo} />}
                            <Button type="button" variant="ghost" disabled={!upcoming} onClick={() => go(upcoming)}
                                title={skipMarked ? 'Next unmarked student' : 'Next student'}>
                                Skip<ArrowRight aria-hidden="true" className="size-4" />
                            </Button>
                        </div>
                    </div>
                ) : (
                    <Finished attendance={a} firstUnmarked={firstUnmarked} last={last} count={history.length} onUndo={undo}
                        onGo={go} onExit={onExit} lockHint={lockHint} onLock={onLock} />
                )}

                <p className="hidden flex-wrap items-center justify-center gap-x-3 gap-y-1 text-xs text-foreground/70 [@media(pointer:fine)]:flex">
                    {STATUSES.map((status) => <span key={status.value} className="flex items-center gap-1"><Key>{status.short}</Key>{status.label}</span>)}
                    <span className="flex items-center gap-1"><Key>←</Key><Key>→</Key>Previous / skip</span>
                    <span className="flex items-center gap-1"><Key>⌫</Key>Clear</span>
                    <span className="flex items-center gap-1"><Key>R</Key>Remarks</span>
                    <span className="flex items-center gap-1"><Key>U</Key>Undo</span>
                </p>
            </div>
        </RosterFullScreen>
    )
}

// The newest mark, with Undo; the count says how many more Undo can take back.
function LastMark({ last, count, editable, onUndo }) {
    return (
        <p role="status" className="flex flex-wrap items-center justify-center gap-2 text-sm text-muted-foreground">
            <span>
                <span className="font-medium text-foreground">{last.name}</span>{' '}
                {last.to ? `marked ${label(last.to)}` : 'cleared'}
            </span>
            <Button type="button" variant="link" className="h-auto p-0" disabled={!editable} onClick={onUndo}
                title={count > 1 ? `${count} marks can be undone, newest first` : undefined}>
                <RotateCcw aria-hidden="true" className="size-3.5" />Undo
                {count > 1 && <span className="tabular-nums text-muted-foreground">({count})</span>}
            </Button>
        </p>
    )
}

// The faded student beside the current one; choosing it jumps there.
function Neighbour({ row, side, onClick }) {
    if (!row) return <div aria-hidden="true" />
    return (
        <button type="button" onClick={onClick} tabIndex={-1}
            aria-label={`${side === 'next' ? 'Next' : 'Previous'}: ${studentName(row)}`}
            className={cn('min-w-0 rounded-xl px-2 py-3 text-muted-foreground/70 transition-colors dark:text-muted-foreground hover:bg-muted hover:text-foreground',
                side === 'next' ? 'text-left' : 'text-right')}>
            <span className="block text-[11px] uppercase tracking-wide">{side === 'next' ? 'Next' : 'Previous'}</span>
            <span className="block truncate text-sm font-medium sm:text-base">{studentName(row)}</span>
            {row.status && <span className="block text-xs">{label(row.status)}</span>}
        </button>
    )
}

// Shown once there's no one left to call.
function Finished({ attendance: a, firstUnmarked, last, count, onUndo, onGo, onExit, lockHint, onLock }) {
    const left = a.stats.unmarked
    return (
        <div className="flex flex-1 flex-col items-center justify-center gap-5 text-center">
            {left === 0 ? <CheckCircle2 aria-hidden="true" className="size-12 text-emerald-600 dark:text-emerald-400" /> : null}
            <div>
                <p className="text-2xl font-semibold">{left === 0 ? 'Everyone is marked' : `${left} still unmarked`}</p>
                <p className="mt-1 text-sm text-muted-foreground">
                    {STATUSES.map((status) => `${a.stats[status.value]} ${status.label.toLowerCase()}`).join(' · ')}
                </p>
            </div>
            {last && <LastMark last={last} count={count} editable={a.editable} onUndo={onUndo} />}
            <div className="flex flex-wrap justify-center gap-2">
                {firstUnmarked && <Button type="button" onClick={() => onGo(firstUnmarked)}>Go to the first unmarked</Button>}
                {left === 0 && !lockHint && <Button type="button" variant="outline" onClick={onLock}>
                    <LockKeyhole aria-hidden="true" className="size-4" />Lock meeting
                </Button>}
                <Button type="button" variant={left === 0 ? 'default' : 'outline'} onClick={onExit}>Back to list</Button>
            </div>
            {left === 0 && lockHint && <p className="text-xs text-muted-foreground">{lockHint}</p>}
        </div>
    )
}
