import React from 'react'
import { BellOff, Timer as TimerIcon } from 'lucide-react'

import { cn } from '@/Lib/Utils'

import { formatLeft, formatOver } from './timer'

// Colors for the warning time and the last ten seconds (and time's up).
export const LOOK = {
    normal: { text: 'text-foreground', bar: 'bg-primary', pill: 'bg-primary text-primary-foreground hover:bg-primary/90' },
    warning: { text: 'text-amber-600 dark:text-amber-400', bar: 'bg-amber-500', pill: 'bg-amber-500 text-white hover:bg-amber-500/90' },
    final: { text: 'text-destructive', bar: 'bg-destructive', pill: 'bg-destructive text-destructive-foreground hover:bg-destructive/90' },
}

/** The colors for where a timer is (from timerState). */
export const lookOf = (state) => (state.final || state.stage === 'done' ? LOOK.final : state.warning ? LOOK.warning : LOOK.normal)

/** What a timer's pill (and the browser tab) says: 4:12, Paused 4:12 or Time's up +0:30. */
export function pillText(state) {
    if (state.stage === 'done') return `Time’s up ${formatOver(state.over)}`
    return state.stage === 'paused' ? `Paused ${formatLeft(state.left)}` : formatLeft(state.left)
}

const RING = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2'

/**
 * A running timer's pill, for the corner of the page: the time (and the
 * class, on other pages), opening the timer when clicked, with a Stop alarm
 * button beside it while the alarm rings. onDone, if given, adds a Done
 * button once time's up, to put the timer away from here.
 */
export function TimerPill({ state, label, classLabel = '', ringing, onOpen, onStopAlarm, onDone = null, className }) {
    const text = pillText(state)
    const look = lookOf(state)
    const name = [classLabel, label].filter(Boolean).join(', ')

    return (
        <div className={cn('flex max-w-full items-center gap-2', className)}>
            {/* Silences the alarm without opening the timer. */}
            {ringing && (
                <button
                    type="button"
                    onClick={onStopAlarm}
                    aria-label={classLabel ? `Stop the alarm for ${classLabel}` : undefined}
                    className={cn('flex shrink-0 items-center gap-2 rounded-full border bg-background px-4 py-2.5 text-sm font-semibold text-foreground shadow-lg transition-colors hover:bg-muted', RING)}
                >
                    <BellOff aria-hidden="true" className="size-4" />
                    Stop alarm
                </button>
            )}
            <button
                type="button"
                onClick={onOpen}
                aria-label={`Timer${name ? `, ${name}` : ''}: ${text}. Open the timer.`}
                className={cn(
                    'flex min-w-0 items-center gap-2 rounded-full px-4 py-2.5 text-sm font-semibold shadow-lg transition-colors',
                    RING,
                    state.stage === 'paused' ? 'border bg-background text-foreground hover:bg-muted' : look.pill,
                    state.stage === 'done' && 'motion-safe:animate-pulse',
                )}
            >
                <TimerIcon aria-hidden="true" className="size-4 shrink-0" />
                {classLabel && <span className="shrink-0 font-semibold">{classLabel}</span>}
                {label && <span className="min-w-0 truncate font-medium">{label}</span>}
                <span className="shrink-0 tabular-nums">{text}</span>
            </button>
            {onDone && state.stage === 'done' && !ringing && (
                <button
                    type="button"
                    onClick={onDone}
                    aria-label={`Done with the timer${name ? ` for ${name}` : ''}`}
                    className={cn('shrink-0 rounded-full border bg-background px-4 py-2.5 text-sm font-semibold text-foreground shadow-lg transition-colors hover:bg-muted', RING)}
                >
                    Done
                </button>
            )}
        </div>
    )
}
