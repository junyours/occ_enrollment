import { useSyncExternalStore } from 'react'

// Short sounds for the student tools, made in the browser with the Web
// Audio API, so there are no sound files to load.

const KEY = 'student-tools:sound'
let context = null
let noise = null

// One setting for all the tools, read once and shared.
let enabled = null
const listeners = new Set()
// Alarms still ringing (their stop functions), so turning sound off stops them.
const alarms = new Set()

function soundOn() {
    if (enabled === null) {
        try {
            enabled = window.localStorage.getItem(KEY) !== 'off'
        } catch {
            enabled = true
        }
    }
    return enabled
}

function subscribe(listener) {
    listeners.add(listener)
    return () => listeners.delete(listener)
}

/** Whether the tools play sounds, remembered on this device. On at first. */
export function useSoundSetting() {
    const on = useSyncExternalStore(subscribe, soundOn)

    // Returns the new setting.
    function toggle() {
        enabled = !soundOn()
        try {
            window.localStorage.setItem(KEY, enabled ? 'on' : 'off')
        } catch {
            // Private mode: the choice lasts until reload.
        }
        if (!enabled) alarms.forEach((stop) => stop())
        listeners.forEach((listener) => listener())
        return enabled
    }

    return [on, toggle]
}

// Null while sound is off, so every sound below goes quiet at once.
// Browsers start sound only from a click or key press. A draw's or deal's
// first sound comes from one (wake), and that lets the rest of it play.
function audio() {
    if (!soundOn()) return null
    const Context = window.AudioContext ?? window.webkitAudioContext
    if (!Context) return null

    try {
        context ??= new Context()
        // Older Safari's resume() returns nothing, not a promise.
        if (context.state === 'suspended') Promise.resolve(context.resume()).catch(() => {})
        return context
    } catch {
        return null
    }
}

// out: where the note goes (the speakers unless given), so a group of notes
// can be silenced together.
function note(ctx, { freq, at = 0, length, volume, type = 'triangle', glideTo = null, out = null }) {
    const start = ctx.currentTime + at
    const oscillator = ctx.createOscillator()
    const gain = ctx.createGain()

    oscillator.type = type
    oscillator.frequency.setValueAtTime(freq, start)
    if (glideTo) oscillator.frequency.exponentialRampToValueAtTime(glideTo, start + length)
    // A quick start and a fade out, so notes don't click.
    gain.gain.setValueAtTime(0.0001, start)
    gain.gain.exponentialRampToValueAtTime(volume, start + 0.006)
    gain.gain.exponentialRampToValueAtTime(0.0001, start + length)

    oscillator.connect(gain)
    gain.connect(out ?? ctx.destination)
    oscillator.start(start)
    oscillator.stop(start + length + 0.05)
}

// A school bell's ding-dong, twice, starting `at` seconds from now: about
// two and a half seconds long.
function bell(ctx, at, out) {
    ;[[1318.51, 0], [1046.5, 0.4], [1318.51, 1.1], [1046.5, 1.5]].forEach(([freq, offset]) => {
        note(ctx, { freq, at: at + offset, length: 1, volume: 0.15, type: 'sine', out })
        // A quieter, higher partial makes it ring like a bell.
        note(ctx, { freq: freq * 2.76, at: at + offset, length: 0.4, volume: 0.025, type: 'sine', out })
    })
}

// A drum hit: a short burst of noise, filtered to sound like a snare.
function hit(ctx, { length, volume }) {
    if (!noise) {
        noise = ctx.createBuffer(1, Math.round(ctx.sampleRate / 2), ctx.sampleRate)
        const samples = noise.getChannelData(0)
        for (let index = 0; index < samples.length; index++) samples[index] = Math.random() * 2 - 1
    }

    const start = ctx.currentTime
    const source = ctx.createBufferSource()
    const filter = ctx.createBiquadFilter()
    const gain = ctx.createGain()

    source.buffer = noise
    filter.type = 'bandpass'
    filter.frequency.value = 1800
    filter.Q.value = 0.8
    gain.gain.setValueAtTime(0.0001, start)
    gain.gain.exponentialRampToValueAtTime(volume, start + 0.003)
    gain.gain.exponentialRampToValueAtTime(0.0001, start + length)

    source.connect(filter)
    filter.connect(gain)
    gain.connect(ctx.destination)
    // From a different stretch of the noise each time, so no two hits match.
    source.start(start, Math.random() * 0.4)
    source.stop(start + length + 0.02)
}

// Two octaves of a pentatonic scale from G4: any run of these sounds good.
const SCALE = [392, 440, 523.25, 587.33, 659.25, 783.99, 880, 1046.5, 1174.66, 1318.51]

export const sounds = {
    /** Gets sound ready. Call it from the click or key press that starts a draw or deal. */
    wake() {
        audio()
    },

    /** A name drops out: a tick, higher as the draw goes on (progress 0 to 1). */
    tick(progress = 0) {
        const ctx = audio()
        if (ctx) note(ctx, { freq: 420 + 680 * progress, length: 0.045, volume: 0.1 })
    },

    /** One of the last few drops out: a deeper knock. */
    knock() {
        const ctx = audio()
        if (ctx) note(ctx, { freq: 196, glideTo: 98, length: 0.22, volume: 0.28 })
    },

    /** The student is picked, or the groups are done: a short rising fanfare. */
    win() {
        const ctx = audio()
        if (!ctx) return
        ;[523.25, 659.25, 783.99].forEach((freq, index) => note(ctx, { freq, at: index * 0.08, length: 0.16, volume: 0.14 }))
        note(ctx, { freq: 1046.5, at: 0.24, length: 0.8, volume: 0.16 })
    },

    /**
     * A name lands in its group: a soft pluck, a step up the scale for each
     * name in a run (index 0 to length - 1). Long runs climb more slowly.
     */
    place(index = 0, length = 1) {
        const ctx = audio()
        if (!ctx) return
        const step = length > SCALE.length ? Math.floor((index * SCALE.length) / length) : index
        note(ctx, { freq: SCALE[Math.min(Math.max(0, step), SCALE.length - 1)], length: 0.2, volume: 0.12 })
    },

    /** One beat of a drum roll, louder as it builds (progress 0 to 1). */
    roll(progress = 0) {
        const ctx = audio()
        if (ctx) hit(ctx, { length: 0.07, volume: 0.05 + 0.15 * Math.min(1, Math.max(0, progress)) })
    },

    /** The timer reaches its warning time: one soft ding. */
    warn() {
        const ctx = audio()
        if (!ctx) return
        note(ctx, { freq: 880, length: 0.7, volume: 0.13, type: 'sine' })
        note(ctx, { freq: 1760, length: 0.35, volume: 0.03, type: 'sine' })
    },

    /**
     * Time's up: the bell, again every 3 seconds, for a minute (seconds) or
     * until the stop function it returns is called. Null while sound is off.
     * It's all set up front on the sound card's own clock, so it rings on
     * time even in a background tab, and stops at once. onStop is called
     * once it ends, however that happens (stopped, rung out, or sound
     * turned off).
     */
    alarm(seconds = 60, onStop = null) {
        const ctx = audio()
        if (!ctx) return null

        // Every note goes through this, so turning it down silences the rest.
        const out = ctx.createGain()
        out.connect(ctx.destination)
        // The last bell starts 3 seconds before the end and has rung out by it.
        for (let at = 0; at < seconds - 2; at += 3) bell(ctx, at, out)

        let stopped = false
        let ends = null
        function stop() {
            if (stopped) return
            stopped = true
            clearTimeout(ends)
            alarms.delete(stop)
            // A quick fade rather than a cut, so it doesn't click.
            const now = ctx.currentTime
            out.gain.cancelScheduledValues(now)
            out.gain.setValueAtTime(1, now)
            out.gain.linearRampToValueAtTime(0, now + 0.05)
            setTimeout(() => out.disconnect(), 200)
            onStop?.()
        }

        alarms.add(stop)
        ends = setTimeout(stop, seconds * 1000)
        return stop
    },
}
