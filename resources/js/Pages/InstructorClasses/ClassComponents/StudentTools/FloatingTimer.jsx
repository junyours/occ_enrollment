import React, { useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { BellOff, Pause, Play, Plus } from 'lucide-react'

import { Button } from '@/Components/ui/button'
import { cn } from '@/Lib/Utils'

import { formatLeft, formatOver } from './timer'

// The timer in a small window that stays on top of everything, even a
// full-screen slideshow, so the class sees it while the instructor
// presents. Chrome and Edge on computers (Document Picture-in-Picture);
// elsewhere the button isn't shown.

export const canFloat = () => typeof window !== 'undefined' && 'documentPictureInPicture' in window

// The window is a new, empty page: give it this page's styles and theme.
function copyLook(win) {
    for (const sheet of document.styleSheets) {
        try {
            const style = win.document.createElement('style')
            style.textContent = [...sheet.cssRules].map((rule) => rule.cssText).join('\n')
            win.document.head.appendChild(style)
        } catch {
            // A stylesheet from another site can't be read: link it instead.
            if (!sheet.href) continue
            const link = win.document.createElement('link')
            link.rel = 'stylesheet'
            link.href = sheet.href
            win.document.head.appendChild(link)
        }
    }
    win.document.documentElement.className = document.documentElement.className
    win.document.body.className = 'bg-background text-foreground antialiased'
}

/**
 * The floating window: [win, open, close]. open must come from a click.
 * It closes with the page, and when the instructor closes it themselves
 * win goes back to null.
 */
export function useFloatingWindow() {
    const [win, setWin] = useState(null)
    const current = useRef(null)

    async function open() {
        if (current.current) {
            current.current.focus()
            return true
        }
        try {
            const next = await window.documentPictureInPicture.requestWindow({ width: 360, height: 240 })
            copyLook(next)
            next.document.title = 'Timer'
            next.addEventListener('pagehide', () => {
                if (current.current === next) current.current = null
                setWin((shown) => (shown === next ? null : shown))
            }, { once: true })
            current.current = next
            setWin(next)
            return true
        } catch {
            // Refused (e.g. not from a click), or the browser said no.
            return false
        }
    }

    function close() {
        current.current?.close()
        current.current = null
        setWin(null)
    }

    // Keep its light or dark theme in step with the page.
    useEffect(() => {
        if (!win) return undefined
        const observer = new MutationObserver(() => {
            win.document.documentElement.className = document.documentElement.className
        })
        observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] })
        return () => observer.disconnect()
    }, [win])

    // Leaving the class page closes it.
    useEffect(() => () => current.current?.close(), [])

    return [win, open, close]
}

/** What the floating window shows: the time, how much is left, and a few controls. */
export function FloatingFace({ win, timer, state, look, ringing, endsAt, onPause, onResume, onMinute, onStopAlarm }) {
    if (!win) return null
    const done = state.stage === 'done'

    return createPortal(
        <div className="flex h-screen flex-col items-center justify-center gap-2 overflow-hidden p-3 text-center">
            {timer.label && (
                <p className="max-w-full truncate text-sm font-semibold text-muted-foreground">{timer.label}</p>
            )}
            <div
                role="timer"
                className={cn(
                    'font-semibold tracking-tight tabular-nums transition-colors',
                    // The line height after the size: cn drops it if it comes first.
                    'text-[min(28vw,40vh)] leading-none',
                    look.text,
                )}
            >
                {formatLeft(state.left)}
            </div>
            <p className={cn('text-sm font-medium', done ? 'font-bold text-destructive' : 'text-muted-foreground')}>
                {done ? `Time’s up ${formatOver(state.over)}` : state.stage === 'paused' ? 'Paused' : `Ends at ${endsAt}`}
            </p>
            <div className="h-1.5 w-full shrink-0 overflow-hidden rounded-full bg-muted" aria-hidden="true">
                <div
                    className={cn('h-full rounded-full transition-[width] duration-300 ease-linear', look.bar)}
                    style={{ width: `${state.fraction * 100}%` }}
                />
            </div>
            <div className="flex flex-wrap justify-center gap-2 pt-1">
                {ringing && (
                    <Button type="button" size="sm" variant="destructive" onClick={onStopAlarm}>
                        <BellOff aria-hidden="true" className="size-4" />
                        Stop alarm
                    </Button>
                )}
                {state.stage === 'running' && (
                    <Button type="button" size="sm" variant="outline" onClick={onPause}>
                        <Pause aria-hidden="true" className="size-4" />
                        Pause
                    </Button>
                )}
                {state.stage === 'paused' && (
                    <Button type="button" size="sm" onClick={onResume}>
                        <Play aria-hidden="true" className="size-4" />
                        Resume
                    </Button>
                )}
                <Button type="button" size="sm" variant="outline" onClick={onMinute}>
                    <Plus aria-hidden="true" className="size-4" />
                    1 min
                </Button>
            </div>
        </div>,
        win.document.body,
    )
}
