import React, { useEffect, useRef, useState } from 'react'

import { cn } from '@/Lib/Utils'

import { LOGOS, paletteColors } from './season'

// The season's decorations (season.js has what they can be). All of them
// are only for looks: hidden from screen readers and never in the way.

/** The badge on the logo's corner. Its parent needs `relative`. */
export function SeasonLogoBadge({ decorations, className }) {
    const logo = LOGOS[decorations?.logo]
    if (!logo) return null
    const [main] = paletteColors(decorations)
    const Icon = logo.icon

    return (
        <span
            aria-hidden="true"
            className={cn('pointer-events-none absolute -bottom-1 -right-1 flex size-4 items-center justify-center rounded-full text-white shadow ring-2 ring-sidebar', className)}
            style={{ background: main }}
        >
            <Icon className="size-2.5" strokeWidth={2.5} />
        </span>
    )
}

/** The ring of the season's colours round an avatar, as a style for its wrapper. */
export function avatarRingStyle(decorations) {
    const colors = paletteColors(decorations)
    return { background: `conic-gradient(${[...colors, colors[0]].join(', ')})` }
}

/** A thin striped ribbon in the season's colours, under the dashboard greeting. */
export function SeasonRibbon({ decorations, className }) {
    const colors = paletteColors(decorations)
    const stripes = colors.flatMap((color, index) => [`${color} ${index * 12}px`, `${color} ${(index + 1) * 12}px`])

    return (
        <span
            aria-hidden="true"
            className={cn('block h-1.5 w-36 rounded-full', className)}
            style={{ background: `repeating-linear-gradient(135deg, ${stripes.join(', ')})` }}
        />
    )
}

// Canvas can't read CSS variables (the Theme colour palette): the colour as the page shows it.
export function resolveColor(color) {
    if (!color.includes('var(')) return color
    const probe = document.createElement('span')
    probe.style.color = color
    document.body.appendChild(probe)
    const resolved = getComputedStyle(probe).color
    probe.remove()
    return resolved
}

const prefersReducedMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches

const DURATION = 5000

/**
 * Snow or confetti falling over the page for a few seconds, then gone.
 * Nothing for those who'd rather have less motion. onDone runs at the end.
 */
export function SeasonEffect({ effect, colors, onDone }) {
    const canvasRef = useRef(null)

    useEffect(() => {
        const canvas = canvasRef.current
        if (!canvas || prefersReducedMotion()) {
            onDone?.()
            return undefined
        }

        const context = canvas.getContext('2d')
        const ratio = window.devicePixelRatio || 1
        const width = window.innerWidth
        const height = window.innerHeight
        canvas.width = width * ratio
        canvas.height = height * ratio
        context.scale(ratio, ratio)

        const palette = colors.map(resolveColor)
        const dark = document.documentElement.classList.contains('dark')
        const snowColor = dark ? 'rgba(255,255,255,0.85)' : 'rgba(148,163,184,0.75)'
        // Fewer on small screens.
        const count = Math.round(Math.min(140, Math.max(50, width / 10)))
        const pieces = Array.from({ length: count }, () => ({
            x: Math.random() * width,
            y: -20 - Math.random() * height * 0.6,
            size: effect === 'snow' ? 1.5 + Math.random() * 3 : 5 + Math.random() * 5,
            speed: effect === 'snow' ? 0.6 + Math.random() * 1.2 : 2 + Math.random() * 3,
            drift: (Math.random() - 0.5) * (effect === 'snow' ? 0.8 : 1.6),
            spin: Math.random() * Math.PI,
            spinSpeed: (Math.random() - 0.5) * 0.2,
            color: effect === 'snow' ? snowColor : palette[Math.floor(Math.random() * palette.length)],
        }))

        let frame = 0
        const started = performance.now()
        const draw = (time) => {
            const elapsed = time - started
            // Fade out over the last second.
            context.globalAlpha = Math.max(0, Math.min(1, (DURATION - elapsed) / 1000))
            context.clearRect(0, 0, width, height)
            pieces.forEach((piece) => {
                piece.y += piece.speed
                piece.x += piece.drift + (effect === 'snow' ? Math.sin((piece.y + piece.spin * 100) / 40) * 0.4 : 0)
                piece.spin += piece.spinSpeed
                context.fillStyle = piece.color
                if (effect === 'snow') {
                    context.beginPath()
                    context.arc(piece.x, piece.y, piece.size, 0, Math.PI * 2)
                    context.fill()
                } else {
                    context.save()
                    context.translate(piece.x, piece.y)
                    context.rotate(piece.spin)
                    context.fillRect(-piece.size / 2, -piece.size / 4, piece.size, piece.size / 2)
                    context.restore()
                }
            })
            if (elapsed < DURATION) frame = requestAnimationFrame(draw)
            else onDone?.()
        }
        frame = requestAnimationFrame(draw)
        return () => cancelAnimationFrame(frame)
        // Runs once per showing.
    }, [])

    return (
        <canvas
            ref={canvasRef}
            aria-hidden="true"
            className="pointer-events-none fixed inset-0 z-[60] h-screen w-screen print:hidden"
        />
    )
}

const effectKey = (id) => `season-effect:${id}`

/**
 * The season's effect on a dashboard: on every visit, or the first visit of
 * the day (school time) on this device.
 */
export function SeasonCelebration({ season }) {
    const [playing, setPlaying] = useState(false)
    const effect = season?.decorations?.effect

    useEffect(() => {
        if (!season || !effect || effect === 'none') return
        if (season.decorations.effect_frequency === 'daily') {
            const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Manila' }).format(new Date())
            try {
                if (window.localStorage.getItem(effectKey(season.id)) === today) return
                window.localStorage.setItem(effectKey(season.id), today)
            } catch {
                // Can't remember: it plays each visit.
            }
        }
        setPlaying(true)
    }, [season?.id, effect])

    if (!playing) return null
    return <SeasonEffect effect={effect} colors={paletteColors(season.decorations)} onDone={() => setPlaying(false)} />
}
