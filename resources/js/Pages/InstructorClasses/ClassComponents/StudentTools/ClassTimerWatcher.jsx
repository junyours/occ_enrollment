import React, { useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { router } from '@inertiajs/react'

import { notify } from './notify'
import { sounds } from './sounds'
import { resetTimer, restoreTimer, spokenDuration, timerEvent, timerState } from './timer'
import { TimerPill } from './TimerPill'
import { OPEN_PARAM, TIMER_PREFIX, becomeWatcher, heldAnywhere, heldHere, timerDock } from './timerHub'

// As the class page's timer (ClassTimer): ring when time's up, then stop by itself.
const ALARM_SECONDS = 60

/**
 * The instructor's class timers on every other page: a pill in the corner
 * for each one still going (with its class), and the warning ding, the
 * last ticks, the alarm and the notification as it runs out. A class's own
 * page shows and sounds its timer itself, so it's left out here; and with
 * several tabs open only one of them sounds, so nothing rings twice.
 * Clicking a pill goes back to that class with its timer open.
 */
export default function ClassTimerWatcher({ userId }) {
    const [timers, setTimers] = useState([])
    const [ringing, setRinging] = useState(() => new Set())
    const [announce, setAnnounce] = useState('')
    // Whether this tab is the one that sounds.
    const sounding = useRef(false)
    // Classes whose own page is open in some tab, checked every second or so.
    const elsewhere = useRef(new Set())
    const checked = useRef(0)
    const prevLeft = useRef(new Map())
    const alarms = useRef(new Map())
    const notices = useRef(new Map())
    const user = useRef(userId)
    user.current = userId

    function quiet(classId) {
        alarms.current.get(classId)?.()
        alarms.current.delete(classId)
        notices.current.get(classId)?.close()
        notices.current.delete(classId)
        setRinging((current) => {
            if (!current.has(classId)) return current
            const next = new Set(current)
            next.delete(classId)
            return next
        })
    }

    // Done with a finished timer from here: back to its setup, as Done on
    // its page does, so its pill goes.
    function finish(item) {
        quiet(item.classId)
        const key = `${TIMER_PREFIX}${item.classId}`
        try {
            const saved = JSON.parse(window.localStorage.getItem(key))
            window.localStorage.setItem(key, JSON.stringify({ ...saved, ...resetTimer(item.timer) }))
        } catch {
            // Can't save: it goes when it's an hour over.
        }
        check()
    }

    function goTo(item) {
        quiet(item.classId)
        router.visit(`${item.href}?${OPEN_PARAM}=open`)
    }

    // The saved timers still going that are this instructor's, and not
    // shown by their own page here.
    function read() {
        const found = []
        for (let index = 0; index < window.localStorage.length; index++) {
            const key = window.localStorage.key(index)
            if (!key?.startsWith(TIMER_PREFIX)) continue
            const classId = key.slice(TIMER_PREFIX.length)
            if (heldHere(classId)) continue

            try {
                const saved = JSON.parse(window.localStorage.getItem(key))
                if (!saved || saved.userId !== user.current || typeof saved.href !== 'string') continue
                const timer = restoreTimer(saved, Date.now())
                if (timer.endsAt === null && timer.left === null) continue
                found.push({ classId, timer, classLabel: saved.classLabel || 'Class', href: saved.href })
            } catch {
                // A broken entry: skip it.
            }
        }
        return found
    }

    function sound(item, now) {
        const { classId, timer } = item
        const rawLeft = timer.endsAt !== null ? timer.endsAt - now : null
        const prev = prevLeft.current.get(classId) ?? null
        prevLeft.current.set(classId, rawLeft)
        if (rawLeft === null || !sounding.current || elsewhere.current.has(classId)) return

        const event = timerEvent(prev, rawLeft, timer)
        const name = [item.classLabel, timer.label].filter(Boolean).join(', ')
        if (event === 'end') {
            quiet(classId)
            const stop = sounds.alarm(ALARM_SECONDS, () => {
                if (alarms.current.get(classId) === stop) alarms.current.delete(classId)
                setRinging((current) => {
                    const next = new Set(current)
                    next.delete(classId)
                    return next
                })
            })
            if (stop) {
                alarms.current.set(classId, stop)
                setRinging((current) => new Set(current).add(classId))
            }
            setAnnounce(`Time’s up: ${name}.`)
            if (document.visibilityState === 'hidden' || !document.hasFocus()) {
                const notice = notify({
                    title: timer.label ? `Time’s up: ${timer.label}` : 'Time’s up',
                    body: `${item.classLabel} · Click to open the timer.`,
                    tag: `class-timer-${classId}`,
                    onClick: () => goTo(item),
                })
                if (notice) notices.current.set(classId, notice)
            }
        } else if (event === 'warn') {
            sounds.warn()
            setAnnounce(`${spokenDuration(timer.warnAt)} left: ${name}.`)
        } else if (event?.tick) {
            sounds.tick(((10 - event.tick) / 10) * 0.8)
        }
    }

    function check() {
        const now = Date.now()
        const found = read()
        // Gone (done with, or its page opened here): nothing more to sound.
        const ids = new Set(found.map((item) => item.classId))
        prevLeft.current.forEach((_, classId) => {
            if (!ids.has(classId)) prevLeft.current.delete(classId)
        })
        alarms.current.forEach((_, classId) => {
            if (!ids.has(classId)) quiet(classId)
        })
        found.forEach((item) => sound(item, now))
        // Nothing going, still: no need to draw again.
        setTimers((current) => (current.length === 0 && found.length === 0 ? current : found))

        if (found.length && now - checked.current > 1000) {
            checked.current = now
            heldAnywhere().then((held) => {
                elsewhere.current = held
            })
        }
        return found.length > 0
    }

    // One tab sounds for all of them.
    useEffect(() => becomeWatcher(() => {
        sounding.current = true
    }), [])

    // Quickly while a timer's going; otherwise just enough to notice one.
    const busy = timers.length > 0
    useEffect(() => {
        if (!userId) return undefined
        check()
        const interval = setInterval(check, busy ? 250 : 1000)
        window.addEventListener('storage', check)
        return () => {
            clearInterval(interval)
            window.removeEventListener('storage', check)
        }
    }, [busy, userId])

    // After a reload the browser won't play sound until a click or key press.
    useEffect(() => {
        if (!busy) return undefined
        const wake = () => sounds.wake()
        window.addEventListener('pointerdown', wake, { capture: true, once: true })
        window.addEventListener('keydown', wake, { capture: true, once: true })
        return () => {
            window.removeEventListener('pointerdown', wake, { capture: true })
            window.removeEventListener('keydown', wake, { capture: true })
        }
    }, [busy])

    // Leaving: no alarm or notification left behind.
    useEffect(() => () => {
        alarms.current.forEach((stop) => stop())
        notices.current.forEach((notice) => notice.close())
    }, [])

    if (!busy && !announce) return null
    const now = Date.now()

    return (
        <>
            {busy && createPortal(
                timers.map((item) => (
                    <TimerPill
                        key={item.classId}
                        state={timerState(item.timer, now)}
                        label={item.timer.label}
                        classLabel={item.classLabel}
                        ringing={ringing.has(item.classId)}
                        onOpen={() => goTo(item)}
                        onStopAlarm={() => quiet(item.classId)}
                        onDone={() => finish(item)}
                    />
                )),
                timerDock(),
            )}
            <p className="sr-only" aria-live="assertive">{announce}</p>
        </>
    )
}
