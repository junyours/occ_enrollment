import React, { useEffect, useMemo, useRef, useState } from 'react'
import { Dices, RotateCcw, Undo2, UserX, X } from 'lucide-react'

import { Button } from '@/Components/ui/button'
import { cn } from '@/Lib/Utils'

import { byName, drawTimes, pickNext, shuffle, studentKey, studentName } from './groups'
import { FullScreen, SoundButton, WhoToInclude, prefersReducedMotion } from './shared'
import { sounds } from './sounds'

// How often the draw updates, and how long the last student left stays lit
// before the board shows who's left for the next pick.
const TICK_MS = 40
const HOLD_MS = 1500

// Who's been picked, per class on this device, so a reload keeps the round.
function useRound(classId) {
    const key = `student-picker:${classId}`
    const [round, setRound] = useState(() => {
        try {
            const saved = JSON.parse(window.localStorage.getItem(key) || '{}')
            return {
                picked: Array.isArray(saved.picked) ? saved.picked : [],
                skipped: Array.isArray(saved.skipped) ? saved.skipped : [],
            }
        } catch {
            return { picked: [], skipped: [] }
        }
    })

    useEffect(() => {
        try {
            window.localStorage.setItem(key, JSON.stringify(round))
        } catch {
            // Private mode or full storage: the round lasts until reload.
        }
    }, [key, round])

    return [round, setRound]
}

const isControl = (target) =>
    target instanceof Element && Boolean(target.closest('button, input, textarea, select, [role="switch"], a'))

// One name on the board: in the draw, out of it, one of the final three,
// or the one left standing. Between draws, × takes the student out.
function Tile({ student, state, onTakeOut }) {
    return (
        <li
            className={cn(
                'flex items-center rounded-lg border py-0.5 pl-2.5 pr-0.5 text-sm transition-all duration-300 ease-out motion-reduce:transition-none',
                state === 'in' && 'bg-card',
                state === 'out' && 'scale-90 border-transparent text-muted-foreground line-through opacity-30',
                state === 'final' && 'bg-card font-medium ring-2 ring-primary/60 motion-safe:animate-pulse',
                state === 'winner' && 'scale-110 border-primary bg-primary font-semibold text-primary-foreground shadow-lg',
            )}
        >
            {studentName(student)}
            {/* Always there, hidden during a draw, so names don't shift when one starts. */}
            <button
                type="button"
                data-list="draw"
                onClick={onTakeOut}
                disabled={!onTakeOut}
                title="Take out of the draw"
                className={cn(
                    'ml-0.5 flex size-6 shrink-0 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                    !onTakeOut && 'invisible',
                )}
            >
                <X aria-hidden="true" className="size-3.5" />
                <span className="sr-only">Take {studentName(student)} out of the draw</span>
            </button>
        </li>
    )
}

// A name in Picked so far or Out of the draw: clicking it puts the student
// back in the draw.
function PutBack({ student, list, onPutBack, disabled, dashed = false }) {
    return (
        <button
            type="button"
            data-list={list}
            onClick={onPutBack}
            disabled={disabled}
            title="Put back in the draw"
            className={cn(
                'inline-flex items-center gap-1.5 rounded-md border px-2 py-1 text-sm hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50',
                dashed ? 'border-dashed text-muted-foreground' : 'bg-card',
            )}
        >
            {studentName(student)}
            <Undo2 aria-hidden="true" className="size-3.5 shrink-0 text-muted-foreground" />
            <span className="sr-only">, put back in the draw</span>
        </button>
    )
}

/**
 * Picks a student as "last one standing": every name in the draw is on the
 * board, and they drop out at random, quickly at first and then slower,
 * until one is left. The student is chosen fairly before the board starts;
 * the board only shows it.
 */
export default function StudentPicker({ open, onClose, classId, students, absences }) {
    const [round, setRound] = useRound(classId)
    const [current, setCurrent] = useState(null)
    const [hereOnly, setHereOnly] = useState(true)
    // { keys: names on the board, order: who drops out when, out: how many have, winner }
    const [draw, setDraw] = useState(null)
    const timer = useRef(null)
    const stage = useRef(null)
    const refocus = useRef(null)

    const byKey = useMemo(() => new Map(students.map((student) => [studentKey(student), student])), [students])
    const leaveOut = hereOnly && absences.available ? absences.away : new Set()
    const pool = students.filter((student) =>
        !leaveOut.has(studentKey(student)) && !round.skipped.includes(studentKey(student)))
    const left = pool.filter((student) => !round.picked.includes(studentKey(student)))
    const drawing = draw !== null && draw.out < draw.order.length

    function stop() {
        clearInterval(timer.current)
        clearTimeout(timer.current)
        timer.current = null
    }

    useEffect(() => stop, [])
    useEffect(() => {
        if (!open) {
            stop()
            setDraw(null)
        }
    }, [open])

    function pick(extraSkip = null) {
        if (drawing) return
        stop()
        // From the click or key press, so the browser lets the draw make sound.
        sounds.wake()

        const skipped = extraSkip === null ? round.skipped : [...round.skipped, extraSkip]
        if (extraSkip !== null) setRound((now) => ({ ...now, skipped }))

        const inDraw = pool
            .filter((student) => !skipped.includes(studentKey(student)) && !round.picked.includes(studentKey(student)))
            .sort(byName)
        const chosen = pickNext(inDraw, [])

        if (!chosen) {
            setDraw(null)
            setCurrent(null)
            return
        }

        const winner = studentKey(chosen)
        const reveal = () => {
            sounds.win()
            setCurrent(winner)
            setRound((now) => ({ ...now, picked: [...now.picked, winner] }))
        }

        if (prefersReducedMotion() || inDraw.length < 2) {
            setDraw(null)
            reveal()
            return
        }

        const order = shuffle(inDraw.map(studentKey).filter((key) => key !== winner))
        const times = drawTimes(order.length)
        const started = performance.now()

        setCurrent(null)
        setDraw({ keys: inDraw.map(studentKey), order, out: 0, winner })
        let heard = 0

        timer.current = setInterval(() => {
            const elapsed = performance.now() - started
            let out = 0
            while (out < times.length && times[out] <= elapsed) out++

            setDraw((now) => (now && now.out !== out ? { ...now, out } : now))

            // A tick as names drop out (a fast rattle at first, slowing down),
            // a knock once three or fewer are left, and the fanfare for the
            // last one standing (in reveal). Turning sound off quiets them at once.
            if (out > heard && out < times.length) {
                if (inDraw.length - out <= 3) sounds.knock()
                else sounds.tick(out / times.length)
            }
            heard = out

            if (out === times.length) {
                stop()
                reveal()
                timer.current = setTimeout(() => setDraw(null), HOLD_MS)
            }
        }, TICK_MS)
    }

    // The current student isn't here: take back their pick and draw again.
    function notHere() {
        if (current === null || drawing) return
        setRound((now) => ({ ...now, picked: now.picked.filter((key) => key !== current) }))
        const key = current
        setCurrent(null)
        pick(key)
    }

    // A button that takes its own name away (out of the draw, or back in)
    // leaves the keyboard in its list: on the next name, else the stage.
    function keepFocus(event) {
        const button = event?.currentTarget
        if (!button || document.activeElement !== button) return
        const items = [...document.querySelectorAll(`[data-list="${button.dataset.list}"]`)]
        refocus.current = { list: button.dataset.list, index: items.indexOf(button) }
    }

    useEffect(() => {
        if (!refocus.current) return
        const { list, index } = refocus.current
        refocus.current = null
        const items = document.querySelectorAll(`[data-list="${list}"]`)
        ;(items[index] ?? items[items.length - 1] ?? stage.current)?.focus()
    })

    // Out of this round's draw, until put back or Start over.
    function takeOut(key, event) {
        keepFocus(event)
        setRound((now) => (now.skipped.includes(key) ? now : { ...now, skipped: [...now.skipped, key] }))
    }

    // Back in the draw, whether they were picked or taken out.
    function putBack(key, event) {
        keepFocus(event)
        setRound((now) => ({
            picked: now.picked.filter((item) => item !== key),
            skipped: now.skipped.filter((item) => item !== key),
        }))
        if (key === current) setCurrent(null)
    }

    function startOver() {
        stop()
        setDraw(null)
        setCurrent(null)
        setRound({ picked: [], skipped: [] })
    }

    function onKeyDown(event) {
        if ((event.key === ' ' || event.key === 'Enter') && !isControl(event.target)) {
            event.preventDefault()
            pick()
        }
    }

    const shown = drawing ? null : byKey.get(current)
    const picked = [...round.picked].reverse().map((key) => byKey.get(key)).filter(Boolean)
    const skipped = [...round.skipped].reverse().map((key) => byKey.get(key)).filter(Boolean)
    const done = !draw && left.length === 0 && pool.length > 0

    // The board: the draw while it runs, otherwise who's left to pick.
    const board = draw ? draw.keys : [...left].sort(byName).map(studentKey)
    const gone = new Set(draw ? draw.order.slice(0, draw.out) : [])
    const standing = draw ? draw.keys.length - draw.out : left.length
    const tileState = (key) => {
        if (draw && !drawing && key === draw.winner) return 'winner'
        if (gone.has(key)) return 'out'
        if (drawing && standing <= 3) return 'final'
        return 'in'
    }

    return (
        <FullScreen
            open={open}
            onClose={onClose}
            title="Pick a student"
            description="Everyone gets a turn before anyone is picked twice."
            actions={<SoundButton />}
            onKeyDown={onKeyDown}
            // Start on the stage, not a button, so Space picks.
            onOpenAutoFocus={(event) => {
                event.preventDefault()
                stage.current?.focus()
            }}
        >
            <div className="flex flex-wrap items-start justify-between gap-3">
                <WhoToInclude
                    id="picker-include"
                    hereOnly={hereOnly}
                    onChange={setHereOnly}
                    absences={absences}
                    students={students}
                    disabled={drawing}
                />
                <p className="text-sm tabular-nums text-muted-foreground" role="status">
                    {left.length} of {pool.length} left to pick
                </p>
            </div>

            <div
                ref={stage}
                tabIndex={-1}
                className="flex min-h-[45vh] flex-auto shrink-0 flex-col items-center gap-5 rounded-2xl border bg-muted/20 p-4 text-center focus:outline-none sm:p-6"
            >
                {/* Stays on the page, so screen readers hear each pick. */}
                <p role="status" className="sr-only">
                    {drawing ? 'Picking a student…' : shown ? `Picked: ${studentName(shown)}` : ''}
                </p>

                <div className="flex min-h-[8rem] w-full flex-1 flex-col items-center justify-center sm:min-h-[10rem]">
                    {drawing ? (
                        <>
                            <p aria-hidden="true" className="text-6xl font-bold tabular-nums text-primary sm:text-8xl">
                                {standing}
                            </p>
                            <p aria-hidden="true" className="text-sm text-muted-foreground">still in the draw</p>
                        </>
                    ) : (
                        <p
                            key={shown ? current : 'idle'}
                            className={cn(
                                'max-w-full break-words',
                                shown
                                    ? 'text-4xl font-bold tracking-tight motion-safe:duration-500 motion-safe:animate-in motion-safe:fade-in motion-safe:zoom-in-75 sm:text-6xl lg:text-7xl'
                                    : 'text-2xl font-medium text-muted-foreground sm:text-3xl',
                            )}
                        >
                            {shown
                                ? studentName(shown)
                                : done
                                    ? 'Everyone has had a turn.'
                                    : pool.length
                                        ? 'Press Pick to choose a student.'
                                        : 'No students to pick from.'}
                        </p>
                    )}
                </div>

                <div className="flex flex-wrap items-center justify-center gap-2">
                    {done ? (
                        <Button type="button" size="lg" onClick={startOver}>
                            <RotateCcw aria-hidden="true" className="size-4" />
                            Start over
                        </Button>
                    ) : (
                        <Button type="button" size="lg" onClick={() => pick()} disabled={drawing || !left.length}>
                            <Dices aria-hidden="true" className="size-4" />
                            {drawing ? 'Picking…' : current === null ? 'Pick' : 'Pick next'}
                        </Button>
                    )}
                    {current !== null && !drawing && (
                        <Button type="button" size="lg" variant="outline" onClick={notHere}>
                            <UserX aria-hidden="true" className="size-4" />
                            Not here, pick another
                        </Button>
                    )}
                </div>
                <p className="text-xs text-muted-foreground">Space or Enter also picks.</p>

                {board.length > 0 && (
                    <section aria-label="In the draw" className="w-full border-t pt-4">
                        <h3 className="mb-2 text-xs font-medium uppercase tracking-wide text-muted-foreground">
                            {draw ? 'The draw' : `In the draw (${board.length})`}
                        </h3>
                        <ul className="flex max-h-[40vh] flex-wrap justify-center gap-1.5 overflow-y-auto p-1 sm:max-h-none sm:overflow-visible">
                            {board.map((key) => byKey.has(key) && (
                                <Tile
                                    key={key}
                                    student={byKey.get(key)}
                                    state={tileState(key)}
                                    onTakeOut={draw ? null : (event) => takeOut(key, event)}
                                />
                            ))}
                        </ul>
                    </section>
                )}
            </div>

            <div className="grid gap-4 md:grid-cols-[1fr_auto]">
                <section aria-labelledby="picker-picked" className="min-w-0">
                    <div className="mb-2 flex items-center gap-3">
                        <h3 id="picker-picked" className="text-sm font-semibold">
                            Picked so far <span className="font-normal text-muted-foreground">({picked.length})</span>
                        </h3>
                        {(picked.length > 0 || skipped.length > 0) && !done && (
                            <Button type="button" variant="ghost" size="sm" onClick={startOver}>
                                <RotateCcw aria-hidden="true" className="size-3.5" />
                                Start over
                            </Button>
                        )}
                    </div>
                    {picked.length ? (
                        <ol className="flex flex-wrap gap-1.5">
                            {picked.map((student) => (
                                <li key={studentKey(student)}>
                                    <PutBack
                                        student={student}
                                        list="picked"
                                        disabled={drawing}
                                        onPutBack={(event) => putBack(studentKey(student), event)}
                                    />
                                </li>
                            ))}
                        </ol>
                    ) : (
                        <p className="text-sm text-muted-foreground">Nobody yet.</p>
                    )}
                </section>

                {skipped.length > 0 && (
                    <section aria-labelledby="picker-skipped" className="min-w-0 md:max-w-xs">
                        <h3 id="picker-skipped" className="mb-2 text-sm font-semibold">
                            Out of the draw <span className="font-normal text-muted-foreground">({skipped.length})</span>
                        </h3>
                        <ul className="flex flex-wrap gap-1.5">
                            {skipped.map((student) => (
                                <li key={studentKey(student)}>
                                    <PutBack
                                        student={student}
                                        list="out"
                                        dashed
                                        disabled={drawing}
                                        onPutBack={(event) => putBack(studentKey(student), event)}
                                    />
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </FullScreen>
    )
}
