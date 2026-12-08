// The class timer's logic: setting a time, the clock face, and starting,
// pausing and adding time. No React here, so it can be checked on
// its own. Times are in ms; "now" is Date.now(), so a running timer
// survives a reload.
//
// A timer is { duration, label, warnAt, endsAt, left }:
//   idle:    endsAt and left are null (duration and label are kept for next time)
//   running: endsAt is when it reaches 0:00 (it keeps going past it, counting over)
//   paused:  left is the time that was left
// warnAt is when the warning comes (ms left; 0 for none).

export const SECOND = 1000
export const MINUTE = 60_000
export const HOUR = 60 * MINUTE
export const PRESETS = [1, 3, 5, 10, 15, 30]
export const LONGEST = 3 * HOUR
// When the warning can come, in minutes left (0: no warning).
export const WARNINGS = [0, 1, 2, 5, 10]
const DEFAULT_WARN = MINUTE
// How many recent custom times to keep.
const RECENT = 3
// Past this, a timer that ran out while the page was closed is forgotten.
const FORGET_AFTER = 60 * MINUTE

export const idleTimer = (duration = 5 * MINUTE, label = '', warnAt = DEFAULT_WARN) => ({ duration, label, warnAt, endsAt: null, left: null })

/** A set time, kept between 0 and three hours. */
export const clampDuration = (ms) => Math.min(LONGEST, Math.max(0, ms))

/** A time's hours, minutes and seconds, for the time picker. */
export function splitDuration(ms) {
    const total = Math.round(clampDuration(ms) / SECOND)

    return { hours: Math.floor(total / 3600), minutes: Math.floor((total % 3600) / 60), seconds: total % 60 }
}

/** Hours, minutes and seconds back to a time (at most three hours). */
export const joinDuration = ({ hours, minutes, seconds }) =>
    clampDuration(hours * HOUR + minutes * MINUTE + seconds * SECOND)

/**
 * One step up (1) or down (-1) of a unit (SECOND, MINUTE or HOUR), carrying
 * over like a clock: 0:00:59 and a second up is 0:01:00.
 */
export const stepDuration = (ms, unit, direction) => clampDuration(ms + unit * direction)

const pad = (number) => String(number).padStart(2, '0')

function clock(totalSeconds) {
    const hours = Math.floor(totalSeconds / 3600)
    const minutes = Math.floor((totalSeconds % 3600) / 60)
    const seconds = totalSeconds % 60

    return hours ? `${hours}:${pad(minutes)}:${pad(seconds)}` : `${minutes}:${pad(seconds)}`
}

/** Time left as the clock shows it: 5:00 at the start, 0:01 in the last second, 0:00 at the end. */
export const formatLeft = (ms) => clock(Math.max(0, Math.ceil(ms / 1000)))

/** Time past the end: +0:12. */
export const formatOver = (ms) => '+' + clock(Math.max(0, Math.floor(ms / 1000)))

/** A time in words, for screen readers: 1 hour 5 minutes 30 seconds. */
export function spokenDuration(ms) {
    const { hours, minutes, seconds } = splitDuration(ms)
    const part = (count, unit) => (count ? `${count} ${unit}${count === 1 ? '' : 's'}` : null)

    return [part(hours, 'hour'), part(minutes, 'minute'), part(seconds, 'second')].filter(Boolean).join(' ') || '0 seconds'
}

/** Whether a timer gets its warning: only if it's longer than the warning time. */
export const warns = (timer) => timer.warnAt > 0 && timer.duration > timer.warnAt

/**
 * Where a timer is at a moment:
 *   stage: idle, paused, running or done (0:00 reached; still counting over)
 *   left: ms left (0 once done), over: ms past the end
 *   fraction: how much is left, 1 to 0, for the bar
 *   warning: from the warning time on (warnAt; see warns)
 *   final: the last ten seconds
 */
export function timerState(timer, now) {
    const { duration, endsAt, left: pausedLeft } = timer
    const raw = endsAt !== null ? endsAt - now : pausedLeft
    const stage = endsAt !== null ? (raw > 0 ? 'running' : 'done') : pausedLeft !== null ? 'paused' : 'idle'
    const left = stage === 'idle' ? duration : Math.max(0, raw)

    return {
        stage,
        left,
        over: stage === 'done' ? -raw : 0,
        fraction: stage === 'idle' ? 1 : Math.min(1, Math.max(0, left / Math.max(1, duration))),
        warning: (stage === 'running' || stage === 'paused') && warns(timer) && left <= timer.warnAt,
        final: (stage === 'running' || stage === 'paused') && left <= 10_000,
    }
}

/**
 * What to sound as the clock moves from prevLeft to left (ms; below 0 is
 * over time): 'end' as it reaches 0:00, a tick as it shows each of the last
 * ten seconds, or 'warn' as it reaches the warning time (see warns). At
 * most one, the most important, so a clock that jumped (a sleeping tab)
 * doesn't play a burst.
 */
export function timerEvent(prevLeft, left, timer) {
    if (prevLeft === null || left >= prevLeft) return null
    if (prevLeft > 0 && left <= 0) return 'end'

    const shown = Math.ceil(left / 1000)
    if (shown >= 1 && shown <= 10 && shown < Math.ceil(prevLeft / 1000)) return { tick: shown }
    if (warns(timer) && prevLeft > timer.warnAt && left <= timer.warnAt) return 'warn'

    return null
}

export const startTimer = (timer, duration, label, now) => ({ ...timer, duration, label, endsAt: now + duration, left: null })

export function pauseTimer(timer, now) {
    if (timer.endsAt === null || timer.endsAt <= now) return timer
    return { ...timer, endsAt: null, left: timer.endsAt - now }
}

export function resumeTimer(timer, now) {
    if (timer.left === null) return timer
    return { ...timer, endsAt: now + timer.left, left: null }
}

/** A minute more. Once done, that's a minute from now, and the bar starts over. */
export function addMinute(timer, now) {
    if (timer.left !== null) return { ...timer, left: timer.left + MINUTE, duration: timer.duration + MINUTE }
    if (timer.endsAt === null) return timer
    if (timer.endsAt <= now) return { ...timer, endsAt: now + MINUTE, duration: MINUTE }

    return { ...timer, endsAt: timer.endsAt + MINUTE, duration: timer.duration + MINUTE }
}

/** Back to the setup, keeping the time and label for next time. */
export const resetTimer = (timer) => idleTimer(timer.duration, timer.label, timer.warnAt)

/** A saved timer, checked, or an idle one if it's missing, broken or long over. */
export function restoreTimer(saved, now) {
    const number = (value) => typeof value === 'number' && Number.isFinite(value)
    if (!saved || typeof saved !== 'object' || !number(saved.duration) || saved.duration <= 0 || saved.duration > 4 * LONGEST) {
        return idleTimer()
    }

    const label = typeof saved.label === 'string' ? saved.label.slice(0, 40) : ''
    // Saved before there was a choice: the old one minute.
    const warnAt = WARNINGS.includes(saved.warnAt / MINUTE) ? saved.warnAt : DEFAULT_WARN
    if (number(saved.endsAt) && now - saved.endsAt < FORGET_AFTER) {
        return { duration: saved.duration, label, warnAt, endsAt: saved.endsAt, left: null }
    }
    if (number(saved.left) && saved.left > 0) {
        return { duration: saved.duration, label, warnAt, endsAt: null, left: saved.left }
    }

    return idleTimer(Math.min(saved.duration, LONGEST), label, warnAt)
}

/**
 * The recent custom times, newest first, after starting one: a preset's
 * time isn't kept (it has its own button), nor the same time twice.
 */
export function rememberRecent(recent, duration) {
    if (PRESETS.includes(duration / MINUTE)) return recent
    return [duration, ...recent.filter((time) => time !== duration)].slice(0, RECENT)
}

/** Saved recent times, checked. */
export function restoreRecent(saved) {
    if (!Array.isArray(saved)) return []
    const valid = saved.filter((time) => Number.isInteger(time) && time > 0 && time <= LONGEST && time % SECOND === 0)
    return [...new Set(valid)].slice(0, RECENT)
}
