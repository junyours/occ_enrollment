import React, { useEffect, useRef, useState, useSyncExternalStore } from 'react'
import { Bell, BellOff, ChevronDown, ChevronUp, Pause, PictureInPicture2, Play, Plus, RotateCcw, Timer as TimerIcon } from 'lucide-react'

import { Button } from '@/Components/ui/button'
import { Input } from '@/Components/ui/input'
import { Label } from '@/Components/ui/label'
import { cn } from '@/Lib/Utils'

import { FullScreen, SoundButton } from './shared'
import { FloatingFace, canFloat, useFloatingWindow } from './FloatingTimer'
import { notify, useNotifySetting } from './notify'
import { sounds } from './sounds'
import {
    HOUR,
    LONGEST,
    MINUTE,
    PRESETS,
    SECOND,
    WARNINGS,
    addMinute,
    formatLeft,
    formatOver,
    idleTimer,
    joinDuration,
    pauseTimer,
    rememberRecent,
    resetTimer,
    restoreRecent,
    restoreTimer,
    resumeTimer,
    splitDuration,
    spokenDuration,
    startTimer,
    stepDuration,
    timerEvent,
    timerState,
} from './timer'

// Whether the timer fills the screen. Shared, so the Tools card on the
// Students tab can open the timer, which lives on the class page itself
// and keeps running on every tab.
let shown = false
const listeners = new Set()

function subscribe(listener) {
    listeners.add(listener)
    return () => listeners.delete(listener)
}

function setShown(value) {
    shown = value
    listeners.forEach((listener) => listener())
}

/** Opens the class timer, from the Tools card. */
export function openClassTimer() {
    setShown(true)
}

const storageKey = (classId) => `student-tools:timer:${classId}`
// How long the alarm rings at 0:00 if nobody stops it, in seconds.
const ALARM_SECONDS = 60

/** The class's timer, kept on this device so a reload doesn't lose it. */
function useSavedTimer(classId) {
    const [timer, setTimer] = useState(() => {
        try {
            return restoreTimer(JSON.parse(window.localStorage.getItem(storageKey(classId))), Date.now())
        } catch {
            return idleTimer()
        }
    })

    useEffect(() => {
        try {
            window.localStorage.setItem(storageKey(classId), JSON.stringify(timer))
        } catch {
            // Private mode: the timer lasts until reload.
        }
    }, [classId, timer])

    return [timer, setTimer]
}

const RECENT_KEY = 'student-tools:timer-recent'

/** The last few custom times started, on this device for every class. */
function useRecentTimes() {
    const [recent, setRecent] = useState(() => {
        try {
            return restoreRecent(JSON.parse(window.localStorage.getItem(RECENT_KEY)))
        } catch {
            return []
        }
    })

    function remember(duration) {
        setRecent((current) => {
            const next = rememberRecent(current, duration)
            try {
                window.localStorage.setItem(RECENT_KEY, JSON.stringify(next))
            } catch {
                // Private mode: they last until reload.
            }
            return next
        })
    }

    return [recent, remember]
}

// Colors for the warning time and the last ten seconds (and time's up).
const LOOK = {
    normal: { text: 'text-foreground', bar: 'bg-primary', pill: 'bg-primary text-primary-foreground hover:bg-primary/90' },
    warning: { text: 'text-amber-600 dark:text-amber-400', bar: 'bg-amber-500', pill: 'bg-amber-500 text-white hover:bg-amber-500/90' },
    final: { text: 'text-destructive', bar: 'bg-destructive', pill: 'bg-destructive text-destructive-foreground hover:bg-destructive/90' },
}

// The time of day it ends, as the computer's clock shows it: 10:45 AM.
const timeOfDay = new Intl.DateTimeFormat(undefined, { hour: 'numeric', minute: '2-digit' })
const clockTime = (ms) => timeOfDay.format(new Date(ms))

const NOTIFY_TITLES = {
    on: 'You’ll get a notification when time’s up while you’re in another tab or app',
    off: 'Get a notification when time’s up while you’re in another tab or app',
    blocked: 'Notifications are blocked for this site. Allow them in your browser’s site settings.',
}

/**
 * Notifications on or off, beside Sound. Turning them on asks the browser.
 * Left out where the browser can't show them (e.g. without HTTPS).
 */
function NotifyButton() {
    const [state, toggle] = useNotifySetting()
    if (state === 'unsupported') return null

    const on = state === 'on'

    return (
        <Button
            type="button"
            variant="ghost"
            aria-pressed={on}
            aria-disabled={state === 'blocked'}
            title={NOTIFY_TITLES[state]}
            className={cn(!on && 'text-muted-foreground')}
            onClick={toggle}
        >
            {on ? <Bell aria-hidden="true" className="size-4" /> : <BellOff aria-hidden="true" className="size-4" />}
            {state === 'blocked' ? 'Notify (blocked)' : 'Notify'}
        </Button>
    )
}

/**
 * An up or down arrow for the time picker. Holding it down keeps stepping,
 * faster after a moment. It isn't a tab stop: the arrow keys do the same
 * in the field.
 */
function StepButton({ label, onStep, children }) {
    const repeat = useRef({ wait: null, every: null })

    function stop() {
        clearTimeout(repeat.current.wait)
        clearInterval(repeat.current.every)
    }

    useEffect(() => stop, [])

    return (
        <button
            type="button"
            tabIndex={-1}
            aria-label={label}
            onPointerDown={(event) => {
                if (event.button !== 0) return
                // Keep the focus (and the text selection) where it is.
                event.preventDefault()
                stop()
                onStep()
                repeat.current.wait = setTimeout(() => {
                    repeat.current.every = setInterval(onStep, 70)
                }, 400)
            }}
            onPointerUp={stop}
            onPointerLeave={stop}
            onPointerCancel={stop}
            // A click with no pointer: a screen reader or the keyboard.
            onClick={(event) => {
                if (event.detail === 0) onStep()
            }}
            className="flex h-9 w-full items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground active:bg-muted"
        >
            {children}
        </button>
    )
}

const UNITS = [
    { key: 'hours', name: 'hours', unit: HOUR, max: LONGEST / HOUR },
    { key: 'minutes', name: 'minutes', unit: MINUTE, max: 59 },
    { key: 'seconds', name: 'seconds', unit: SECOND, max: 59 },
]

/**
 * Hours : minutes : seconds. Type in each (it moves on to the next once a
 * number is complete), or step with the arrows above and below, or the
 * arrow keys. Steps carry over like a clock, from 0 up to three hours.
 */
function DurationPicker({ id, labelledBy, value, onChange, nextRef }) {
    const parts = splitDuration(value)
    const fields = [useRef(null), useRef(null), useRef(null)]
    // What's typed in a field before it's a whole number (e.g. empty).
    const [draft, setDraft] = useState({ key: null, text: '' })

    function setPart(key, number) {
        onChange((current) => joinDuration({ ...splitDuration(current), [key]: number }))
    }

    return (
        <div id={id} role="group" aria-labelledby={labelledBy} className="flex w-fit items-stretch rounded-xl border bg-background px-2 shadow-sm">
            {UNITS.map(({ key, name, unit, max }, index) => (
                <React.Fragment key={key}>
                    {index > 0 && (
                        <span aria-hidden="true" className="flex items-center px-0.5 text-4xl font-semibold text-muted-foreground sm:text-5xl">
                            :
                        </span>
                    )}
                    <div className="flex w-16 flex-col items-center py-1 sm:w-20">
                        <StepButton label={`More ${name}`} onStep={() => onChange((current) => stepDuration(current, unit, 1))}>
                            <ChevronUp aria-hidden="true" className="size-5" />
                        </StepButton>
                        <input
                            ref={fields[index]}
                            type="text"
                            inputMode="numeric"
                            autoComplete="off"
                            role="spinbutton"
                            aria-label={name[0].toUpperCase() + name.slice(1)}
                            aria-valuenow={parts[key]}
                            aria-valuemin={0}
                            aria-valuemax={max}
                            value={draft.key === key ? draft.text : String(parts[key]).padStart(2, '0')}
                            onFocus={(event) => {
                                setDraft({ key: null, text: '' })
                                event.target.select()
                            }}
                            onBlur={() => setDraft({ key: null, text: '' })}
                            onChange={(event) => {
                                // The last two digits typed, so typing on shifts the old ones out.
                                const digits = event.target.value.replace(/\D/g, '').slice(-2)
                                // A letter or other key: ignored, the number stays.
                                if (!digits && event.target.value !== '') return
                                if (!digits) {
                                    setDraft({ key, text: '' })
                                    return
                                }

                                const number = Math.min(max, Number(digits))
                                setPart(key, number)
                                // Done once no other digit could follow (6 minutes, 45, or any hour).
                                if (digits.length === 2 || number * 10 > max) {
                                    setDraft({ key: null, text: '' })
                                    ;(fields[index + 1] ?? nextRef)?.current?.focus()
                                } else {
                                    setDraft({ key, text: digits })
                                }
                            }}
                            onKeyDown={(event) => {
                                if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') return
                                event.preventDefault()
                                setDraft({ key: null, text: '' })
                                onChange((current) => stepDuration(current, unit, event.key === 'ArrowUp' ? 1 : -1))
                            }}
                            className="h-14 w-full rounded-md bg-transparent text-center text-4xl font-semibold tabular-nums outline-none transition-colors focus:bg-primary/10 focus:text-primary sm:text-5xl"
                        />
                        <StepButton label={`Fewer ${name}`} onStep={() => onChange((current) => stepDuration(current, unit, -1))}>
                            <ChevronDown aria-hidden="true" className="size-5" />
                        </StepButton>
                    </div>
                </React.Fragment>
            ))}
        </div>
    )
}

/** When the warning ding comes: Off, 1, 2, 5 or 10 minutes left. */
function WarningChoice({ value, onChange }) {
    return (
        <div className="flex flex-col gap-1.5">
            <span id="class-timer-warning" className="text-sm font-medium">Warn me at</span>
            <div role="radiogroup" aria-labelledby="class-timer-warning" aria-describedby="class-timer-warning-hint" className="inline-flex h-11 w-fit items-center rounded-lg border bg-background p-0.5">
                {WARNINGS.map((minutes) => (
                    <button
                        key={minutes}
                        type="button"
                        role="radio"
                        aria-checked={value === minutes * MINUTE}
                        onClick={() => onChange(minutes * MINUTE)}
                        className={cn(
                            'h-full rounded-md px-3 text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                            value === minutes * MINUTE ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {minutes ? `${minutes} min` : 'Off'}
                    </button>
                ))}
            </div>
            <p id="class-timer-warning-hint" className="text-xs text-muted-foreground">A ding when this much time is left.</p>
        </div>
    )
}

function Setup({ label, onLabel, warnAt, onWarnAt, recent, onStart, lastDuration }) {
    // The picker starts at the last time used.
    const [custom, setCustom] = useState(lastDuration)
    const startRef = useRef(null)

    return (
        <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col justify-center gap-8 py-4">
            <div className="flex flex-wrap items-start gap-x-8 gap-y-6">
                <div className="flex min-w-[min(100%,16rem)] flex-1 flex-col gap-1.5">
                    <Label htmlFor="class-timer-label">
                        What’s it for? <span className="font-normal text-muted-foreground">(optional)</span>
                    </Label>
                    <Input
                        id="class-timer-label"
                        value={label}
                        maxLength={40}
                        placeholder="Group work"
                        autoComplete="off"
                        onChange={(event) => onLabel(event.target.value)}
                        className="h-11 max-w-sm"
                    />
                </div>
                <WarningChoice value={warnAt} onChange={onWarnAt} />
            </div>

            <div className="flex flex-col gap-2">
                <p id="class-timer-presets" className="text-sm font-medium">Start a timer</p>
                <div role="group" aria-labelledby="class-timer-presets" className="grid grid-cols-3 gap-3 sm:grid-cols-6">
                    {PRESETS.map((minutes) => (
                        <Button
                            key={minutes}
                            type="button"
                            variant="outline"
                            aria-label={`${minutes} minute${minutes === 1 ? '' : 's'}`}
                            onClick={() => onStart(minutes * MINUTE)}
                            className="h-20 flex-col gap-0 text-3xl font-semibold tabular-nums"
                        >
                            {minutes}
                            <span className="text-xs font-normal text-muted-foreground">min</span>
                        </Button>
                    ))}
                </div>
                {recent.length > 0 && (
                    <div role="group" aria-labelledby="class-timer-recent" className="flex flex-wrap items-center gap-2 pt-1">
                        <span id="class-timer-recent" className="mr-1 text-sm text-muted-foreground">Recent</span>
                        {recent.map((duration) => (
                            <Button
                                key={duration}
                                type="button"
                                variant="outline"
                                aria-label={spokenDuration(duration)}
                                onClick={() => onStart(duration)}
                                className="h-10 text-base font-semibold tabular-nums"
                            >
                                {formatLeft(duration)}
                            </Button>
                        ))}
                    </div>
                )}
            </div>

            <form
                className="flex flex-col gap-2"
                onSubmit={(event) => {
                    event.preventDefault()
                    if (custom > 0) onStart(custom)
                }}
            >
                <p id="class-timer-custom-label" className="text-sm font-medium">Or set a time</p>
                <div className="flex flex-wrap items-center gap-x-4 gap-y-3">
                    <DurationPicker id="class-timer-custom" labelledBy="class-timer-custom-label" value={custom} onChange={setCustom} nextRef={startRef} />
                    <Button ref={startRef} type="submit" size="lg" disabled={custom <= 0}>
                        <Play aria-hidden="true" className="size-4" />
                        Start
                    </Button>
                </div>
                <p className="text-xs text-muted-foreground">
                    Hours, minutes and seconds, up to 3 hours. Type in each or use the arrows.
                </p>
            </form>
        </div>
    )
}

// onFloat: pops the timer out (or back in, while floating); null where the
// browser can't.
function Face({ timer, state, look, ringing, floating, onFloat, onStopAlarm, onPause, onResume, onMinute, onReset }) {
    const done = state.stage === 'done'

    return (
        <div className="flex flex-1 flex-col items-center justify-center gap-6 py-4 text-center">
            {timer.label && (
                <p className="max-w-full text-2xl font-semibold text-muted-foreground [overflow-wrap:anywhere] sm:text-4xl">
                    {timer.label}
                </p>
            )}

            <div
                role="timer"
                className={cn(
                    'font-semibold tracking-tight tabular-nums transition-colors',
                    // The line height after the size: cn drops it if it comes first.
                    'text-[clamp(4.5rem,22vw,20rem)] leading-none',
                    look.text,
                )}
            >
                {formatLeft(state.left)}
            </div>

            {done && (
                <p className="flex flex-wrap items-baseline justify-center gap-x-3 text-3xl font-bold text-destructive sm:text-5xl">
                    <span className="motion-safe:animate-pulse">Time’s up</span>
                    <span className="text-xl font-medium tabular-nums text-muted-foreground sm:text-3xl">
                        {formatOver(state.over)}
                    </span>
                </p>
            )}
            {state.stage === 'paused' && <p className="text-xl font-medium text-muted-foreground">Paused</p>}
            {state.stage === 'running' && (
                <p className="text-xl font-medium text-muted-foreground sm:text-2xl">Ends at {clockTime(timer.endsAt)}</p>
            )}

            {/* How much is left. */}
            <div className="h-3 w-full max-w-3xl overflow-hidden rounded-full bg-muted" aria-hidden="true">
                <div
                    className={cn('h-full rounded-full transition-[width] duration-300 ease-linear', look.bar)}
                    style={{ width: `${state.fraction * 100}%` }}
                />
            </div>

            <div className="flex flex-wrap justify-center gap-3">
                {ringing && (
                    // Focused as it starts ringing, so Space or Enter stops it.
                    <Button type="button" size="lg" variant="destructive" autoFocus onClick={onStopAlarm}>
                        <BellOff aria-hidden="true" className="size-4" />
                        Stop alarm
                    </Button>
                )}
                {state.stage === 'running' && (
                    <Button type="button" size="lg" onClick={onPause}>
                        <Pause aria-hidden="true" className="size-4" />
                        Pause
                    </Button>
                )}
                {state.stage === 'paused' && (
                    <Button type="button" size="lg" onClick={onResume}>
                        <Play aria-hidden="true" className="size-4" />
                        Resume
                    </Button>
                )}
                <Button type="button" size="lg" variant="outline" onClick={onMinute}>
                    <Plus aria-hidden="true" className="size-4" />
                    1 min
                </Button>
                {done ? (
                    <Button type="button" size="lg" variant={ringing ? 'outline' : 'default'} onClick={onReset}>
                        Done
                    </Button>
                ) : (
                    <Button type="button" size="lg" variant="outline" onClick={onReset}>
                        <RotateCcw aria-hidden="true" className="size-4" />
                        Reset
                    </Button>
                )}
                {onFloat && (
                    <Button
                        type="button"
                        size="lg"
                        variant="outline"
                        title="Keep the timer in a small window on top of everything, even your slides"
                        onClick={onFloat}
                    >
                        <PictureInPicture2 aria-hidden="true" className="size-4" />
                        {floating ? 'Close pop-out' : 'Pop out'}
                    </Button>
                )}
            </div>

            {!done && (
                <p className="text-xs text-muted-foreground">
                    Space pauses and resumes. It keeps running if you close this.
                </p>
            )}
            {ringing && (
                <p className="text-xs text-muted-foreground">
                    The alarm rings for a minute unless you stop it.
                </p>
            )}
        </div>
    )
}

/**
 * A countdown for class activities, for the whole class page: it keeps
 * running (and rings) on any tab, and a pill in the corner shows the time
 * while the full-screen view is closed. className (e.g. "IT305 · BSIT-3D")
 * goes in the notification.
 */
export default function ClassTimer({ classId, className = '' }) {
    const open = useSyncExternalStore(subscribe, () => shown)
    const [timer, setTimer] = useSavedTimer(classId)
    const [now, setNow] = useState(Date.now)
    const [announce, setAnnounce] = useState('')
    const prevLeft = useRef(null)
    // The alarm at 0:00: its stop function, and whether it's still ringing.
    const alarm = useRef(null)
    const [ringing, setRinging] = useState(false)
    // The time's-up notification, if one was shown.
    const notice = useRef(null)
    // The small window on top of everything, while it's popped out.
    const [floating, float, unfloat] = useFloatingWindow()
    const [recent, remember] = useRecentTimes()

    const state = timerState(timer, now)
    const look = state.final || state.stage === 'done' ? LOOK.final : state.warning ? LOOK.warning : LOOK.normal
    const ticking = timer.endsAt !== null
    // Below 0 once over time; null while paused or idle.
    const rawLeft = ticking ? timer.endsAt - now : null

    function closeNotice() {
        notice.current?.close()
        notice.current = null
    }

    // Also clears the notification: once it's been dealt with, it's old news.
    function stopAlarm() {
        alarm.current?.()
        alarm.current = null
        setRinging(false)
        closeNotice()
    }

    // Leaving the class page closes the view and stops the alarm.
    useEffect(() => () => {
        setShown(false)
        alarm.current?.()
        notice.current?.close()
    }, [])

    // Coming back to the page clears the notification: the timer's right here.
    useEffect(() => {
        const back = () => {
            if (document.visibilityState === 'visible' && document.hasFocus()) closeNotice()
        }
        document.addEventListener('visibilitychange', back)
        window.addEventListener('focus', back)
        return () => {
            document.removeEventListener('visibilitychange', back)
            window.removeEventListener('focus', back)
        }
    }, [])

    // The clock. It's worked out from the end time, so a slowed-down
    // background tab still shows the right time when it catches up. The
    // end also gets a one-off timeout: background tabs delay those much
    // less than a repeating one.
    useEffect(() => {
        if (!ticking) return undefined

        const update = () => setNow(Date.now())
        update()
        const interval = setInterval(update, 250)
        const untilEnd = timer.endsAt - Date.now()
        const end = untilEnd > 0 ? setTimeout(update, untilEnd + 20) : null

        return () => {
            clearInterval(interval)
            clearTimeout(end)
        }
    }, [ticking, timer.endsAt])

    // Sounds as it goes: a ding at the warning time, a tick for each of the
    // last ten seconds, and at 0:00 the alarm, which rings for a minute
    // unless it's stopped.
    useEffect(() => {
        const prev = prevLeft.current
        prevLeft.current = rawLeft
        if (rawLeft === null) return

        const event = timerEvent(prev, rawLeft, timer)
        if (event === 'end') {
            alarm.current?.()
            // Null while sound is off: nothing to stop.
            alarm.current = sounds.alarm(ALARM_SECONDS, () => setRinging(false))
            setRinging(alarm.current !== null)
            setAnnounce('Time’s up.')
            // A notification too, if they're on and the page is out of sight
            // (another tab or app). Clicking it comes back and stops the alarm.
            if (document.visibilityState === 'hidden' || !document.hasFocus()) {
                notice.current?.close()
                notice.current = notify({
                    title: timer.label ? `Time’s up: ${timer.label}` : 'Time’s up',
                    body: className ? `${className} · Click to open the timer.` : 'Click to open the timer.',
                    tag: `class-timer-${classId}`,
                    onClick: () => {
                        notice.current = null
                        stopAlarm()
                        setShown(true)
                    },
                })
            }
        } else if (event === 'warn') {
            sounds.warn()
            setAnnounce(`${spokenDuration(timer.warnAt)} left.`)
        } else if (event?.tick) {
            sounds.tick(((10 - event.tick) / 10) * 0.8)
        }
    }, [rawLeft, timer.duration, timer.warnAt])

    // After a reload, the browser won't play sound until the next click or
    // key press, so get it ready then.
    useEffect(() => {
        if (!ticking) return undefined

        const wake = () => sounds.wake()
        window.addEventListener('pointerdown', wake, { capture: true, once: true })
        window.addEventListener('keydown', wake, { capture: true, once: true })
        return () => {
            window.removeEventListener('pointerdown', wake, { capture: true })
            window.removeEventListener('keydown', wake, { capture: true })
        }
    }, [ticking])

    // The time in the browser tab too.
    const pillText = state.stage === 'done'
        ? `Time’s up ${formatOver(state.over)}`
        : state.stage === 'paused' ? `Paused ${formatLeft(state.left)}` : formatLeft(state.left)
    const title = state.stage === 'idle' ? null : `${pillText} · ${timer.label || 'Timer'}`
    useEffect(() => {
        if (!title) return undefined

        const before = document.title
        document.title = title
        // Put the page's title back, unless something else has changed it.
        return () => {
            if (document.title === title) document.title = before
        }
    }, [title])

    // Keep the screen (and the projector) from sleeping while it runs.
    const running = state.stage === 'running'
    useEffect(() => {
        if (!running || !navigator.wakeLock) return undefined

        let lock = null
        let stopped = false
        // The browser lets go when the tab is hidden, so ask again on return.
        const request = () => {
            if (document.visibilityState !== 'visible') return
            navigator.wakeLock.request('screen').then((granted) => {
                if (stopped) granted.release().catch(() => {})
                else lock = granted
            }).catch(() => {})
        }

        request()
        document.addEventListener('visibilitychange', request)
        return () => {
            stopped = true
            document.removeEventListener('visibilitychange', request)
            lock?.release().catch(() => {})
        }
    }, [running])

    // Every change works from one "now", which the face shows straight away.
    function act(change) {
        const at = Date.now()
        setNow(at)
        setTimer((current) => change(current, at))
    }

    function start(duration) {
        // From the click, so the browser lets the timer make sound.
        sounds.wake()
        stopAlarm()
        setAnnounce('')
        remember(duration)
        act((current, at) => startTimer(current, duration, current.label.trim(), at))
    }

    const pause = () => act(pauseTimer)
    const resume = () => {
        sounds.wake()
        act(resumeTimer)
    }
    const oneMinute = () => {
        sounds.wake()
        stopAlarm()
        act(addMinute)
    }
    const reset = () => {
        stopAlarm()
        act(resetTimer)
    }
    // Closing the view while it rings means it's been heard.
    const close = () => {
        stopAlarm()
        setShown(false)
    }

    // Popping out closes the full-screen view, so the slides or the page
    // show, with the timer floating on top.
    async function toggleFloat() {
        if (floating) unfloat()
        else if (await float()) setShown(false)
    }

    // Done or Reset: nothing left to show in the pop-out.
    const idle = state.stage === 'idle'
    useEffect(() => {
        if (idle && floating) unfloat()
    }, [idle, floating])

    function onKeyDown(event) {
        // Space on a button or in a field does its own thing.
        if (event.key !== ' ' || event.target.closest?.('button, input, textarea, a, [role=radio]')) return
        if (ringing) stopAlarm()
        else if (state.stage === 'running') pause()
        else if (state.stage === 'paused') resume()
        else return
        event.preventDefault()
    }

    return (
        <>
            <FullScreen
                open={open}
                onClose={close}
                title="Timer"
                description={state.stage === 'idle'
                    ? 'Pick a time to start. It keeps running if you close this.'
                    : 'Counting down for the class.'}
                actions={<><NotifyButton /><SoundButton /></>}
                onKeyDown={onKeyDown}
            >
                {state.stage === 'idle' ? (
                    <Setup
                        lastDuration={timer.duration}
                        label={timer.label}
                        onLabel={(label) => setTimer((current) => ({ ...current, label: label.slice(0, 40) }))}
                        warnAt={timer.warnAt}
                        onWarnAt={(warnAt) => setTimer((current) => ({ ...current, warnAt }))}
                        recent={recent}
                        onStart={start}
                    />
                ) : (
                    <Face
                        timer={timer}
                        state={state}
                        look={look}
                        ringing={ringing}
                        floating={floating !== null}
                        onFloat={canFloat() ? toggleFloat : null}
                        onStopAlarm={stopAlarm}
                        onPause={pause}
                        onResume={resume}
                        onMinute={oneMinute}
                        onReset={reset}
                    />
                )}
                <p className="sr-only" aria-live="assertive">{open ? announce : ''}</p>
            </FullScreen>

            {!open && state.stage !== 'idle' && (
                <div className="fixed bottom-4 right-4 z-40 flex max-w-[calc(100vw-2rem)] items-center gap-2">
                    {/* Silences the alarm without opening the timer. */}
                    {ringing && (
                        <button
                            type="button"
                            onClick={stopAlarm}
                            className={cn(
                                'flex shrink-0 items-center gap-2 rounded-full border bg-background px-4 py-2.5 text-sm font-semibold text-foreground shadow-lg transition-colors hover:bg-muted',
                                'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2',
                            )}
                        >
                            <BellOff aria-hidden="true" className="size-4" />
                            Stop alarm
                        </button>
                    )}
                    <button
                        type="button"
                        onClick={() => setShown(true)}
                        aria-label={`Timer${timer.label ? `, ${timer.label}` : ''}: ${pillText}. Open the timer.`}
                        className={cn(
                            'flex min-w-0 items-center gap-2 rounded-full px-4 py-2.5 text-sm font-semibold shadow-lg transition-colors',
                            'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2',
                            state.stage === 'paused' ? 'border bg-background text-foreground hover:bg-muted' : look.pill,
                            state.stage === 'done' && 'motion-safe:animate-pulse',
                        )}
                    >
                        <TimerIcon aria-hidden="true" className="size-4 shrink-0" />
                        {timer.label && <span className="min-w-0 truncate font-medium">{timer.label}</span>}
                        <span className="shrink-0 tabular-nums">{pillText}</span>
                    </button>
                </div>
            )}

            <FloatingFace
                win={floating}
                timer={timer}
                state={state}
                look={look}
                ringing={ringing}
                endsAt={timer.endsAt !== null ? clockTime(timer.endsAt) : ''}
                onPause={pause}
                onResume={resume}
                onMinute={oneMinute}
                onStopAlarm={stopAlarm}
            />

            {/* Said aloud while the full-screen view is closed. */}
            <p className="sr-only" aria-live="assertive">{open ? '' : announce}</p>
        </>
    )
}
