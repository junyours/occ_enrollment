import React, { useEffect, useId, useSyncExternalStore } from 'react'

import { cn } from '@/Lib/Utils'

import { seasonSpot, useSeason } from './season'

// The season's pictures. The built-in sets (ART_SETS in season.js) are drawn
// here: big shapes take the colour of where they sit (the theme colour on the
// page, the sidebar's text colour in the sidebar), so they suit every colour
// theme and dark mode; small ones take the season's colours. The super admin
// can put their own picture in any spot instead (the Spot* components), and
// download a built-in one as a sample to draw over (sampleSvg).
// All of them are only for looks: hidden from screen readers, never in the
// way of a click, never printed.

const APPLE_RED = '#dc2626'
const LEAF_GREEN = '#16a34a'
const STEM = '#78350f'
const STRAW = '#c69c5d'
const STRAW_DARK = '#8a6433'
const WOOD = '#f5d0a9'
const LEAD = '#334155'
const WHITE = '#ffffff'
const OUTLINE = 'rgba(15, 23, 42, 0.18)'

const n = (value) => Math.round(value * 100) / 100
const rad = (deg) => (deg * Math.PI) / 180
const pick = (colors, index) => colors[index % colors.length]
// Palette colours can be CSS variables (the Theme colour palette): only a style can read them.
const paint = (color, opacity) => (opacity === undefined ? { fill: color } : { fill: color, fillOpacity: opacity })
const line = (color) => ({ stroke: color })

function safeId(id) {
    return id.replace(/[^a-zA-Z0-9_-]/g, '')
}

// ---------------------------------------------------------------- shapes

function starPoints(cx, cy, outer, inner = outer * 0.45, points = 5) {
    return Array.from({ length: points * 2 }, (_, index) => {
        const radius = index % 2 === 0 ? outer : inner
        const angle = rad(-90 + (index * 180) / points)
        return `${n(cx + radius * Math.cos(angle))},${n(cy + radius * Math.sin(angle))}`
    }).join(' ')
}

const Star = ({ cx, cy, r, inner, points, style }) => <polygon points={starPoints(cx, cy, r, inner, points)} style={style} />

const Sparkle = ({ cx, cy, r, style }) => <Star cx={cx} cy={cy} r={r} inner={r * 0.3} points={4} style={style} />

function snowflakePath(cx, cy, r) {
    let d = ''
    for (let deg = 0; deg < 360; deg += 60) {
        const a = rad(deg)
        d += `M${n(cx)} ${n(cy)}L${n(cx + r * Math.cos(a))} ${n(cy + r * Math.sin(a))}`
        const bx = cx + r * 0.58 * Math.cos(a)
        const by = cy + r * 0.58 * Math.sin(a)
        for (const side of [-1, 1]) {
            const t = a + side * rad(40)
            d += `M${n(bx)} ${n(by)}L${n(bx + r * 0.32 * Math.cos(t))} ${n(by + r * 0.32 * Math.sin(t))}`
        }
    }
    return d
}

function Snowflake({ cx, cy, r, opacity = 1, width = 1.2 }) {
    return <path d={snowflakePath(cx, cy, r)} fill="none" stroke="currentColor" strokeOpacity={opacity} strokeWidth={width} strokeLinecap="round" />
}

// A pine tree of three tiers and a trunk, standing on `base`.
function treePath(x, base, h) {
    const w = h * 0.62
    const tier = (top, bottom, half) => `M${n(x)} ${n(base - h * top)}L${n(x + w * half)} ${n(base - h * bottom)}L${n(x - w * half)} ${n(base - h * bottom)}Z`
    return tier(1, 0.6, 0.27) + tier(0.8, 0.34, 0.39) + tier(0.58, 0.1, 0.5)
        + `M${n(x - w * 0.07)} ${n(base - h * 0.1)}h${n(w * 0.14)}v${n(h * 0.1)}h${n(-w * 0.14)}Z`
}

function Burst({ cx, cy, r, color, opacity = 1, rays = 12 }) {
    let d = ''
    const tips = []
    for (let index = 0; index < rays; index++) {
        const a = (index / rays) * Math.PI * 2
        d += `M${n(cx + Math.cos(a) * r * 0.35)} ${n(cy + Math.sin(a) * r * 0.35)}L${n(cx + Math.cos(a) * r * 0.8)} ${n(cy + Math.sin(a) * r * 0.8)}`
        tips.push([cx + Math.cos(a) * r, cy + Math.sin(a) * r])
    }
    return (
        <g opacity={opacity}>
            <path d={d} fill="none" style={line(color)} strokeWidth={n(Math.max(1, r / 11))} strokeLinecap="round" />
            {tips.map(([x, y], index) => <circle key={index} cx={n(x)} cy={n(y)} r={n(Math.max(0.8, r / 13))} style={paint(color)} />)}
        </g>
    )
}

// The sun of the Philippine flag: eight rays.
function sunRays(cx, cy, r) {
    const point = (angle, radius) => `${n(cx + Math.cos(angle) * radius)},${n(cy + Math.sin(angle) * radius)}`
    return Array.from({ length: 8 }, (_, index) => {
        const a = rad(index * 45 - 90)
        return `${point(a - rad(10), r * 1.3)} ${point(a, r * 2.05)} ${point(a + rad(10), r * 1.3)}`
    })
}

function Sun({ cx, cy, r, color, opacity = 1 }) {
    return (
        <g opacity={opacity} style={paint(color)}>
            <circle cx={cx} cy={cy} r={r} />
            {sunRays(cx, cy, r).map((points, index) => <polygon key={index} points={points} />)}
        </g>
    )
}

// An apple drawn in a 40×40 box with its top-left at x, y.
function Apple({ x = 0, y = 0, size = 40 }) {
    return (
        <g transform={`translate(${n(x)} ${n(y)}) scale(${n(size / 40)})`}>
            <path d="M20 13C14 9 6 12 7 22C8 31 14 36 20 33C26 36 32 31 33 22C34 12 26 9 20 13Z" style={paint(APPLE_RED)} />
            <ellipse cx="13.5" cy="19.5" rx="2" ry="3.6" transform="rotate(20 13.5 19.5)" style={paint(WHITE, 0.35)} />
            <path d="M20 13Q19.5 8 22 4.5" fill="none" stroke={STEM} strokeWidth="2" strokeLinecap="round" />
            <path d="M21.5 9Q26 3 31.5 5.5Q27.5 11 21.5 9Z" style={paint(LEAF_GREEN)} />
        </g>
    )
}

function Palm({ x, base, h, lean = 1, opacity }) {
    const topX = x + lean * h * 0.2
    const topY = base - h
    const fronds = [-172, -140, -108, -72, -40, -8].map((deg) => {
        const a = rad(deg)
        const length = h * 0.46
        const ex = topX + Math.cos(a) * length
        // They droop.
        const ey = topY + Math.sin(a) * length + length * 0.35
        const mx = (topX + ex) / 2
        const my = (topY + ey) / 2
        const size = Math.hypot(ex - topX, ey - topY)
        const nx = -(ey - topY) / size
        const ny = (ex - topX) / size
        const w = length * 0.2
        return `M${n(topX)} ${n(topY)}Q${n(mx + nx * w)} ${n(my + ny * w)} ${n(ex)} ${n(ey)}Q${n(mx - nx * w * 0.3)} ${n(my - ny * w * 0.3)} ${n(topX)} ${n(topY)}Z`
    })
    return (
        <g opacity={opacity} fill="currentColor">
            <path d={`M${n(x)} ${n(base)}Q${n(x + lean * h * 0.02)} ${n(base - h * 0.55)} ${n(topX)} ${n(topY)}`} fill="none" stroke="currentColor" strokeWidth={n(h * 0.07)} strokeLinecap="round" />
            {fronds.map((d, index) => <path key={index} d={d} />)}
            <circle cx={n(topX - h * 0.03)} cy={n(topY + h * 0.05)} r={n(h * 0.035)} />
            <circle cx={n(topX + h * 0.035)} cy={n(topY + h * 0.06)} r={n(h * 0.035)} />
        </g>
    )
}

// A bahay kubo on stilts.
function Hut({ x, base, opacity }) {
    return (
        <>
            <g opacity={opacity} fill="currentColor">
                <rect x={x - 16} y={base - 10} width="3" height="10" />
                <rect x={x - 1.5} y={base - 10} width="3" height="10" />
                <rect x={x + 13} y={base - 10} width="3" height="10" />
                <rect x={x - 18} y={base - 30} width="36" height="21" />
                <polygon points={`${x - 27},${base - 27} ${x},${base - 50} ${x + 27},${base - 27}`} />
            </g>
            <rect x={x - 12} y={base - 24} width="8" height="7" fill="currentColor" opacity={opacity * 1.6} />
            <rect x={x + 4} y={base - 24} width="7" height="15" fill="currentColor" opacity={opacity * 1.6} />
        </>
    )
}

function Book({ x, y, w, h, opacity, color }) {
    return (
        <>
            <rect x={x} y={y} width={w} height={h} rx="2" fill="currentColor" opacity={opacity} />
            <rect x={x + 8} y={n(y + h * 0.3)} width={n(w * 0.22)} height={n(h * 0.4)} rx="1" style={paint(color, 0.8)} />
        </>
    )
}

function Pencil({ x, y, length, angle, color }) {
    return (
        <g transform={`translate(${x} ${y}) rotate(${angle})`}>
            <rect x="-3" y={-length} width="6" height={length} style={paint(color)} />
            <polygon points={`-3,${-length} 3,${-length} 0,${-length - 8}`} style={paint(WOOD)} />
            <polygon points={`-1.1,${-length - 5} 1.1,${-length - 5} 0,${-length - 8}`} style={paint(LEAD)} />
        </g>
    )
}

function Bow({ x, y, color }) {
    return (
        <g style={paint(color)}>
            <ellipse cx={x - 4.2} cy={y - 0.5} rx="4.5" ry="2.8" transform={`rotate(-18 ${x - 4.2} ${y - 0.5})`} />
            <ellipse cx={x + 4.2} cy={y - 0.5} rx="4.5" ry="2.8" transform={`rotate(18 ${x + 4.2} ${y - 0.5})`} />
            <polygon points={`${x - 1},${y} ${x - 4.5},${y + 8.5} ${x - 2},${y + 7.5}`} />
            <polygon points={`${x + 1},${y} ${x + 4.5},${y + 8.5} ${x + 2},${y + 7.5}`} />
            <circle cx={x} cy={y} r="2" />
        </g>
    )
}

const FAR_HILL = 'M0 112Q64 90 128 106T256 100V150H0Z'
const NEAR_HILL = 'M0 132Q80 112 160 128T256 124V150H0Z'

// ---------------------------------------------------------------- scenes
// 256×150: the bottom of the sidebar, and (mirrored) the top-right of the dashboard.

const SCENES = {
    christmas: (colors) => (
        <>
            <path d={FAR_HILL} fill="currentColor" opacity="0.06" />
            <path d={treePath(84, 120, 44) + treePath(160, 118, 38) + treePath(236, 116, 52)} fill="currentColor" opacity="0.1" />
            <path d={NEAR_HILL} fill="currentColor" opacity="0.1" />
            <path d={treePath(42, 138, 76) + treePath(198, 136, 90)} fill="currentColor" opacity="0.17" />
            <Star cx={198} cy={43} r={6.5} style={paint(pick(colors, 2))} />
            {[[192, 80], [206, 90], [188, 106], [214, 112], [198, 64], [36, 98], [50, 110], [42, 84], [30, 118], [56, 124]].map(([cx, cy], index) => (
                <circle key={index} cx={cx} cy={cy} r="2.3" style={paint(pick(colors, index), 0.9)} />
            ))}
            {[[22, 30, 6], [118, 18, 5], [146, 66, 7], [238, 18, 4.5], [92, 56, 4]].map(([cx, cy, r], index) => (
                <Snowflake key={index} cx={cx} cy={cy} r={r} opacity={0.28} width={1.1} />
            ))}
        </>
    ),
    party: (colors) => (
        <>
            <path d={FAR_HILL} fill="currentColor" opacity="0.06" />
            <path d="M64 136Q60 112 64 88" fill="none" style={line(pick(colors, 0))} strokeOpacity="0.35" strokeWidth="1.4" strokeDasharray="2 4" strokeLinecap="round" />
            <path d="M178 136Q182 100 178 60" fill="none" style={line(pick(colors, 1))} strokeOpacity="0.35" strokeWidth="1.4" strokeDasharray="2 4" strokeLinecap="round" />
            <path d={NEAR_HILL} fill="currentColor" opacity="0.1" />
            <Burst cx={64} cy={54} r={30} color={pick(colors, 0)} opacity={0.75} />
            <Burst cx={178} cy={34} r={22} color={pick(colors, 1)} opacity={0.7} />
            <Burst cx={220} cy={86} r={15} color={pick(colors, 2)} opacity={0.65} />
            <Burst cx={116} cy={92} r={12} color={pick(colors, 3)} opacity={0.6} />
            {[[24, 22, 5], [140, 66, 4], [242, 22, 4], [28, 100, 3.5], [100, 24, 3]].map(([cx, cy, r], index) => (
                <Sparkle key={index} cx={cx} cy={cy} r={r} style={paint('currentColor', 0.3)} />
            ))}
        </>
    ),
    teachers: (colors) => (
        <>
            <path d={FAR_HILL} fill="currentColor" opacity="0.06" />
            <path d={NEAR_HILL} fill="currentColor" opacity="0.1" />
            <Pencil x={199} y={104} length={30} angle={-14} color={pick(colors, 0)} />
            <Pencil x={209} y={104} length={40} angle={0} color={pick(colors, 1)} />
            <Pencil x={219} y={104} length={34} angle={12} color={pick(colors, 2)} />
            <path d="M188 100h42l-3 36h-36z" fill="currentColor" opacity="0.22" />
            <Book x={14} y={120} w={80} h={14} opacity={0.2} color={pick(colors, 0)} />
            <Book x={22} y={106} w={66} h={14} opacity={0.14} color={pick(colors, 1)} />
            <Book x={10} y={92} w={74} h={14} opacity={0.22} color={pick(colors, 2)} />
            <Apple x={30} y={55} />
            {[[150, 30, 5], [236, 34, 4], [120, 72, 3.5]].map(([cx, cy, r], index) => (
                <Star key={index} cx={cx} cy={cy} r={r} style={paint(pick(colors, index + 1), 0.7)} />
            ))}
            {[[110, 20, 4], [170, 70, 3], [250, 70, 3]].map(([cx, cy, r], index) => (
                <Sparkle key={index} cx={cx} cy={cy} r={r} style={paint('currentColor', 0.3)} />
            ))}
        </>
    ),
    fiesta: (colors) => (
        <>
            <path d={FAR_HILL} fill="currentColor" opacity="0.06" />
            <Sun cx={198} cy={42} r={10} color={pick(colors, 2)} opacity={0.75} />
            {[[160, 20, 4], [236, 20, 4], [150, 60, 3.5]].map(([cx, cy, r], index) => (
                <Star key={index} cx={cx} cy={cy} r={r} style={paint(pick(colors, 2), 0.75)} />
            ))}
            <Hut x={204} base={134} opacity={0.18} />
            <path d={NEAR_HILL} fill="currentColor" opacity="0.1" />
            <Palm x={34} base={140} h={94} lean={1} opacity={0.18} />
            <Palm x={86} base={142} h={62} lean={-1} opacity={0.12} />
        </>
    ),
}

export function SeasonScene({ art, colors, mirrored = false, className }) {
    const draw = SCENES[art]
    if (!draw) return null
    return (
        <svg viewBox="0 0 256 150" aria-hidden="true" focusable="false" className={cn('pointer-events-none print:hidden', className)}>
            <g transform={mirrored ? 'translate(256 0) scale(-1 1)' : undefined}>{draw(colors)}</g>
        </svg>
    )
}

// ---------------------------------------------------------------- bands
// A strip that repeats across the top of the dashboard: tiles 40 high.

const BANDS = {
    christmas: {
        width: 120,
        draw: (colors) => (
            <>
                <path d="M-4 4Q60 30 124 4" fill="none" style={line(pick(colors, 1))} strokeWidth="7" strokeLinecap="round" />
                <path d="M-4 4Q60 30 124 4" fill="none" stroke={WHITE} strokeOpacity="0.25" strokeWidth="6" strokeDasharray="1.5 3.5" />
                {[[30, pick(colors, 0)], [90, pick(colors, 2)]].map(([x, color]) => (
                    <g key={x}>
                        <rect x={x - 1.5} y="15.5" width="3" height="3" fill="currentColor" opacity="0.5" />
                        <circle cx={x} cy="21" r="3" style={paint(color)} />
                    </g>
                ))}
                <path d="M60 19V25" fill="none" stroke="currentColor" strokeOpacity="0.5" strokeWidth="1" />
                {/* A parol. */}
                <Star cx={60} cy={31} r={7} inner={3.2} style={paint(pick(colors, 2))} />
                <circle cx="60" cy="31.5" r="1.6" style={paint(pick(colors, 0))} />
                <Bow x={0} y={5} color={pick(colors, 0)} />
                <Bow x={120} y={5} color={pick(colors, 0)} />
            </>
        ),
    },
    party: {
        width: 120,
        draw: (colors) => (
            <>
                <path d="M-4 3Q60 22 124 3" fill="none" stroke="currentColor" strokeOpacity="0.45" strokeWidth="1.2" />
                <path d="M29 10V16M91 10V16M60 12.5V14" fill="none" stroke="currentColor" strokeOpacity="0.45" strokeWidth="1" />
                <Star cx={29} cy={21} r={5.5} style={paint(pick(colors, 0))} />
                <rect x="58.5" y="13.5" width="3" height="2.5" fill="currentColor" opacity="0.5" />
                <circle cx="60" cy="19" r="3.2" style={paint(pick(colors, 1))} />
                <Star cx={91} cy={21} r={5.5} style={paint(pick(colors, 2))} />
                <Sparkle cx={45} cy={27} r={2.6} style={paint('currentColor', 0.4)} />
                <Sparkle cx={76} cy={30} r={2} style={paint('currentColor', 0.35)} />
                <Sparkle cx={110} cy={24} r={2.2} style={paint('currentColor', 0.35)} />
            </>
        ),
    },
    teachers: {
        width: 120,
        draw: (colors) => {
            const pennant = (x, y, color) => (
                <polygon key={x} points={`${x - 7},${y} ${x + 7},${y} ${x + 7},${n(y + 17)} ${x},${n(y + 12)} ${x - 7},${n(y + 17)}`} style={paint(color)} />
            )
            return (
                <>
                    <path d="M-4 6Q60 18 124 6" fill="none" stroke="currentColor" strokeOpacity="0.45" strokeWidth="1.2" />
                    {pennant(20, 9.3, pick(colors, 0))}
                    {pennant(60, 12, pick(colors, 1))}
                    {pennant(100, 9.3, pick(colors, 2))}
                    <Star cx={60} cy={18.5} r={3} style={paint(WHITE, 0.9)} />
                </>
            )
        },
    },
    fiesta: {
        width: 72,
        draw: (colors) => (
            <>
                <path d="M-4 5Q36 13 76 5" fill="none" stroke="currentColor" strokeOpacity="0.45" strokeWidth="1.2" />
                {[[12, 7.2], [36, 9], [60, 7.2]].map(([x, y], index) => (
                    <polygon key={x} points={`${x - 8},${y} ${x + 8},${y} ${x},${y + 16}`} style={paint(pick(colors, index))} />
                ))}
            </>
        ),
    },
}

export function SeasonBand({ art, colors, height = 40, className }) {
    const id = `season-band-${safeId(useId())}`
    const band = BANDS[art]
    if (!band) return null
    const scale = height / 40
    return (
        <svg aria-hidden="true" focusable="false" height={height} className={cn('pointer-events-none block w-full print:hidden', className)}>
            <defs>
                <pattern id={id} width={n(band.width * scale)} height={height} patternUnits="userSpaceOnUse">
                    <g transform={`scale(${n(scale)})`}>{band.draw(colors)}</g>
                </pattern>
            </defs>
            <rect width="100%" height="100%" fill={`url(#${id})`} />
        </svg>
    )
}

// ---------------------------------------------------------------- hats
// 40×40, worn on the greeting's first letter.

const HATS = {
    christmas: (colors) => (
        <>
            <path d="M8 28C9 17 16 8 26 6.5C31 6 34.5 9.5 35 15.5C32.5 12.5 29.5 12.5 27.5 14.5C26 18.5 27.5 23.5 30 28Z" style={paint(pick(colors, 0))} />
            <circle cx="35" cy="17" r="3.6" style={paint(WHITE)} stroke={OUTLINE} strokeWidth="0.8" />
            <rect x="4.5" y="26" width="29" height="8" rx="4" style={paint(WHITE)} stroke={OUTLINE} strokeWidth="0.8" />
        </>
    ),
    party: (colors) => (
        <>
            <polygon points="8,34 30,34 19,5" style={paint(pick(colors, 0))} />
            <polygon points="15.97,13 22.03,13 23.55,17 14.45,17" style={paint(pick(colors, 1))} />
            <polygon points="12.17,23 25.83,23 27.34,27 10.66,27" style={paint(pick(colors, 1))} />
            <circle cx="19" cy="5" r="3.3" style={paint(pick(colors, 2))} />
            <circle cx="17" cy="20" r="1" style={paint(WHITE, 0.85)} />
            <circle cx="22" cy="31" r="1" style={paint(WHITE, 0.85)} />
        </>
    ),
    // A graduation cap, in the text's colour.
    teachers: (colors) => (
        <>
            <path d="M10 17V25Q20 31 30 25V17L20 21.5Z" fill="currentColor" opacity="0.75" />
            <polygon points="1,14 20,6 39,14 20,22" fill="currentColor" />
            <path d="M20 14L32 17V26" fill="none" style={line(pick(colors, 1))} strokeWidth="1.4" strokeLinecap="round" strokeLinejoin="round" />
            <rect x="30.6" y="25" width="2.8" height="6" rx="1" style={paint(pick(colors, 1))} />
            <circle cx="20" cy="14" r="1.6" style={paint(pick(colors, 1))} />
        </>
    ),
    // A salakot.
    fiesta: (colors) => (
        <>
            <path d="M2 27L17.5 9.5Q20 7 22.5 9.5L38 27Q20 32 2 27Z" style={paint(STRAW)} />
            <path d="M7.7 21Q20 24 32.3 21M13.4 15Q20 17 26.6 15" fill="none" stroke={STRAW_DARK} strokeOpacity="0.7" strokeWidth="1" />
            <path d="M3 27Q20 31 37 27" fill="none" style={line(pick(colors, 1))} strokeWidth="2" strokeLinecap="round" />
            <circle cx="20" cy="8" r="1.8" style={paint(STRAW_DARK)} />
        </>
    ),
}

export function SeasonHat({ art, colors, className }) {
    const draw = HATS[art]
    if (!draw) return null
    return (
        <svg viewBox="0 0 40 40" aria-hidden="true" focusable="false" className={cn('pointer-events-none print:hidden', className)}>
            {draw(colors)}
        </svg>
    )
}

// ---------------------------------------------------------------- card corners
// 48×40, on the first card's top-right corner.

const HOLLY_LEAF = 'M0 7Q3 3 5 1Q6 4 8 4Q11 2 13 0Q14 3 16 4Q19 2 21 1Q22 3 24 4Q28 4 30 7Q28 10 24 10Q22 11 21 13Q19 12 16 10Q14 11 13 14Q11 12 8 10Q6 10 5 13Q3 11 0 7Z'

const CORNERS = {
    christmas: (colors) => {
        const leaf = pick(colors, 1)
        const berry = pick(colors, 0)
        return (
            <>
                {[-158, -22].map((deg) => (
                    <g key={deg} transform={`translate(24 24) rotate(${deg}) scale(0.75) translate(0 -7)`}>
                        <path d={HOLLY_LEAF} style={paint(leaf)} />
                        <path d="M2 7H27" fill="none" stroke={WHITE} strokeOpacity="0.4" strokeWidth="0.9" />
                    </g>
                ))}
                {[[20.5, 25], [27.5, 25], [24, 19.5]].map(([cx, cy]) => (
                    <g key={`${cx}-${cy}`}>
                        <circle cx={cx} cy={cy} r="3.4" style={paint(berry)} />
                        <circle cx={cx - 1} cy={cy - 1.1} r="0.9" style={paint(WHITE, 0.6)} />
                    </g>
                ))}
            </>
        )
    },
    party: (colors) => (
        <>
            <Burst cx={24} cy={20} r={15} color={pick(colors, 0)} />
            <Star cx={24} cy={20} r={5} style={paint(pick(colors, 2))} />
            <Sparkle cx={41} cy={7} r={3} style={paint(pick(colors, 1))} />
            <Sparkle cx={7} cy={34} r={2.5} style={paint(pick(colors, 1))} />
        </>
    ),
    teachers: () => <Apple x={4} y={0} />,
    fiesta: (colors) => (
        <>
            <Sun cx={24} cy={20} r={7.5} color={pick(colors, 2)} />
            {[[6, 7], [42, 7], [24, 36.5]].map(([cx, cy]) => (
                <Star key={`${cx}-${cy}`} cx={cx} cy={cy} r={3.2} style={paint(pick(colors, 2))} />
            ))}
        </>
    ),
}

export function SeasonCorner({ art, colors, className }) {
    const draw = CORNERS[art]
    if (!draw) return null
    return (
        <svg viewBox="0 0 48 40" aria-hidden="true" focusable="false" className={cn('pointer-events-none print:hidden', className)}>
            {draw(colors)}
        </svg>
    )
}

// ---------------------------------------------------------------- background
// Small shapes scattered behind a page, fading out down it. Drawn as the
// page's own background image (no layer to stack under the page), so the
// theme colour is read off the page and the image redrawn when it changes.

// 180×180 tiles; the shapes take the fill of the tile.
const SCATTER_TILES = {
    christmas: (color) => [[28, 36, 8], [118, 22, 6], [84, 104, 9], [158, 132, 6], [24, 150, 5], [150, 70, 4]]
        .map(([cx, cy, r]) => `<path d="${snowflakePath(cx, cy, r)}" fill="none" stroke="${color}" stroke-opacity="0.16" stroke-width="1.3" stroke-linecap="round"/>`)
        .join(''),
    party: () => [[30, 30, 7], [130, 40, 5], [84, 108, 8], [160, 150, 5], [20, 140, 4], [150, 92, 3]]
        .map(([cx, cy, r]) => `<polygon points="${starPoints(cx, cy, r, r * 0.3, 4)}" fill-opacity="0.13"/>`)
        .join(''),
    teachers: () => [[30, 30, 6], [130, 40, 4], [84, 108, 7], [160, 150, 4], [20, 140, 3.5], [150, 92, 3]]
        .map(([cx, cy, r]) => `<polygon points="${starPoints(cx, cy, r)}" fill-opacity="0.11"/>`)
        .join(''),
    fiesta: () => [[30, 30, 5], [130, 40, 4], [160, 150, 4], [20, 140, 3.5]]
        .map(([cx, cy, r]) => `<polygon points="${starPoints(cx, cy, r)}" fill-opacity="0.12"/>`)
        .join('')
        + `<g opacity="0.1"><circle cx="84" cy="104" r="4"/>${sunRays(84, 104, 4).map((points) => `<polygon points="${points}"/>`).join('')}</g>`,
}

/**
 * A style that scatters the set's shapes over an element's background, in
 * `color`, fading into the page colour by `fade`. Undefined when there's nothing to show.
 */
export function scatterStyle(art, color, { scale = 1, fade = '44rem' } = {}) {
    const tile = SCATTER_TILES[art]
    if (!tile || !color) return undefined
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="180" height="180" viewBox="0 0 180 180"><g fill="${color}">${tile(color)}</g></svg>`
    const size = n(180 * scale)
    return {
        backgroundImage: `linear-gradient(to bottom, transparent calc(${fade} * 0.25), hsl(var(--background)) ${fade}), url("data:image/svg+xml,${encodeURIComponent(svg)}")`,
        backgroundRepeat: 'no-repeat, repeat',
        backgroundSize: `100% 100%, ${size}px ${size}px`,
    }
}

// The theme colour (text-primary) as the page shows it now.
let themeColor = { key: null, value: null }

function readThemeColor() {
    const root = document.documentElement
    const key = `${root.className}|${root.getAttribute('style') ?? ''}`
    if (themeColor.key !== key) {
        const probe = document.createElement('span')
        probe.className = 'text-primary'
        probe.hidden = true
        document.body.appendChild(probe)
        themeColor = { key, value: getComputedStyle(probe).color }
        probe.remove()
    }
    return themeColor.value
}

// The colour themes and dark mode are classes on <html>.
function subscribeThemeColor(listener) {
    const observer = new MutationObserver(listener)
    observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class', 'style'] })
    return () => observer.disconnect()
}

export function useThemeColor() {
    return useSyncExternalStore(subscribeThemeColor, readThemeColor, () => null)
}

/** The scattered shapes as a box of their own (the Seasons page preview). */
export function SeasonScatter({ art, scale, fade, className }) {
    const style = scatterStyle(art, useThemeColor(), { scale, fade })
    if (!style) return null
    return <div aria-hidden="true" className={cn('pointer-events-none print:hidden', className)} style={style} />
}

// Pages where the background stays off while they're open (attendance: its
// colours mean present, absent and so on).
let hiders = 0
const hideListeners = new Set()

function subscribeHidden(listener) {
    hideListeners.add(listener)
    return () => hideListeners.delete(listener)
}

const readHidden = () => hiders > 0

/** Keeps the season's background off while the calling component is on screen. */
export function useNoSeasonBackground() {
    useEffect(() => {
        hiders += 1
        hideListeners.forEach((listener) => listener())
        return () => {
            hiders -= 1
            hideListeners.forEach((listener) => listener())
        }
    }, [])
}

// ---------------------------------------------------------------- a spot's picture
// `found` is what seasonSpot (season.js) gives: the season's own picture, or
// else the built-in one. The caller places and sizes it.

const cssUrl = (url) => `url("${String(url).replace(/["\\\n]/g, encodeURIComponent)}")`

// An uploaded picture shows as it is. A missing file shows nothing.
function OwnPicture({ src, className, style }) {
    return (
        <img
            // A new picture gets a new element: one that failed before is hidden.
            key={src}
            src={src}
            alt=""
            draggable={false}
            decoding="async"
            onError={(event) => { event.currentTarget.style.display = 'none' }}
            className={cn('pointer-events-none select-none print:hidden', className)}
            style={style}
        />
    )
}

/** The strip across the top of a dashboard: tiles repeating across, `height` tall. */
export function SpotBand({ found, height = 40, className }) {
    if (found?.image) {
        return (
            <div
                aria-hidden="true"
                className={cn('pointer-events-none block w-full print:hidden', className)}
                style={{ height, backgroundImage: cssUrl(found.image), backgroundRepeat: 'repeat-x', backgroundSize: `auto ${height}px` }}
            />
        )
    }
    return found?.art ? <SeasonBand art={found.art} colors={found.colors} height={height} className={className} /> : null
}

/** On the greeting's first letter. The built-in hats are tipped; an own picture is drawn as it should show. */
export function SpotHat({ found, className }) {
    if (found?.image) return <OwnPicture src={found.image} className={cn('object-contain', className)} />
    return found?.art ? <SeasonHat art={found.art} colors={found.colors} className={cn('-rotate-[14deg]', className)} /> : null
}

/** Along the bottom of the sidebar (or, mirrored, the top right of a dashboard). */
export function SpotScene({ found, mirrored = false, className }) {
    if (found?.image) return <OwnPicture src={found.image} className={cn('object-contain object-bottom', className)} />
    return found?.art ? <SeasonScene art={found.art} colors={found.colors} mirrored={mirrored} className={className} /> : null
}

/** On a card's top-right corner. */
export function SpotCorner({ found, className }) {
    if (found?.image) return <OwnPicture src={found.image} className={cn('object-contain', className)} />
    return found?.art ? <SeasonCorner art={found.art} colors={found.colors} className={className} /> : null
}

// How much of the page colour lies over a filling picture.
const VEILS = { faint: 0.8, soft: 0.55, full: 0 }

/**
 * The style for a page's background: the spot's picture behind it, or
 * undefined. The built-in shapes and an own repeating picture fade out down
 * the page; an own filling picture covers the screen behind a veil of the
 * page colour (its strength) and stays put while the page scrolls (fixed:
 * false for a preview, which doesn't scroll).
 */
export function wallpaperStyle(found, color, { scale = 1, fade = '44rem', fixed = true } = {}) {
    if (!found) return undefined
    if (!found.image) return scatterStyle(found.art, color, { scale, fade })

    if (found.fit === 'fill') {
        const veil = VEILS[found.strength] ?? VEILS.soft
        const cover = `hsl(var(--background) / ${veil})`
        return {
            backgroundImage: `linear-gradient(${cover}, ${cover}), ${cssUrl(found.image)}`,
            backgroundRepeat: 'no-repeat, no-repeat',
            backgroundSize: '100% 100%, cover',
            backgroundPosition: '0 0, center',
            backgroundAttachment: fixed ? 'scroll, fixed' : 'scroll, scroll',
        }
    }

    const size = n(180 * scale)
    return {
        backgroundImage: `linear-gradient(to bottom, transparent calc(${fade} * 0.25), hsl(var(--background)) ${fade}), ${cssUrl(found.image)}`,
        backgroundRepeat: 'no-repeat, repeat',
        backgroundSize: `100% 100%, ${size}px auto`,
    }
}

// ---------------------------------------------------------------- samples
// A spot's built-in picture at the size to upload (SPOT_GUIDES in season.js),
// to see the size and draw over. Concrete colours only: a picture file can't
// read the page's CSS variables. seasonSamples.js turns it into a PNG.

function sampleFrame(width, height, viewBox, color, children) {
    return (
        <svg xmlns="http://www.w3.org/2000/svg" width={width} height={height} viewBox={viewBox} style={{ color }}>
            {children}
        </svg>
    )
}

/**
 * The sample for a spot as an <svg> element, with its size. `color`: the
 * theme colour (the sidebar's text colour for the sidebar); `page`: the page
 * colour, under a filling background.
 */
export function sampleSvg(spot, { art, colors, fit = 'pattern', color, page }) {
    switch (spot) {
        case 'header': {
            const band = BANDS[art]
            return {
                width: 2560,
                height: 80,
                element: sampleFrame(2560, 80, '0 0 1280 40', color, (
                    <>
                        <defs>
                            <pattern id="band" width={band.width} height="40" patternUnits="userSpaceOnUse">{band.draw(colors)}</pattern>
                        </defs>
                        <rect width="1280" height="40" fill="url(#band)" />
                    </>
                )),
            }
        }
        case 'greeting':
            return { width: 128, height: 128, element: sampleFrame(128, 128, '0 0 40 40', color, <g transform="rotate(-14 20 20)">{HATS[art](colors)}</g>) }
        case 'sidebar':
            return { width: 480, height: 280, element: sampleFrame(480, 280, '0 0 256 150', color, SCENES[art](colors)) }
        case 'card':
            return { width: 176, height: 144, element: sampleFrame(176, 144, '0 0 48 40', color, CORNERS[art](colors)) }
        case 'background': {
            const tile = <g fill={color} dangerouslySetInnerHTML={{ __html: SCATTER_TILES[art](color) }} />
            if (fit !== 'fill') return { width: 360, height: 360, element: sampleFrame(360, 360, '0 0 180 180', color, tile) }
            // A whole picture: the page colour, the shapes, and the scene along the bottom.
            return {
                width: 1920,
                height: 1080,
                element: sampleFrame(1920, 1080, '0 0 1920 1080', color, (
                    <>
                        <defs>
                            <pattern id="scatter" width="180" height="180" patternUnits="userSpaceOnUse">{tile}</pattern>
                        </defs>
                        <rect width="1920" height="1080" style={paint(page)} />
                        <rect width="1920" height="1080" fill="url(#scatter)" />
                        <svg width="1920" height="1080" viewBox="0 0 256 150" preserveAspectRatio="xMidYMax slice">{SCENES[art](colors)}</svg>
                    </>
                )),
            }
        }
        default:
            return null
    }
}

// ---------------------------------------------------------------- on the pages

/** What the live season shows in a spot (seasonSpot), or null. */
export function useSeasonSpot(spot) {
    return seasonSpot(useSeason(), spot)
}

/** The bottom of the sidebar, on every page; not when it's folded to icons. */
export function SidebarSeasonArt() {
    const found = useSeasonSpot('sidebar')
    if (!found) return null
    return (
        <div aria-hidden="true" className="pointer-events-none absolute inset-x-0 bottom-0 text-sidebar-foreground group-data-[collapsible=icon]:hidden print:hidden">
            <SpotScene found={found} className="block h-auto max-h-72 w-full" />
        </div>
    )
}

/** The strip across the top of a dashboard. Goes first in <main> (p-4). */
export function DashboardSeasonBand() {
    const found = useSeasonSpot('header')
    if (!found) return null
    return (
        <div aria-hidden="true" className="pointer-events-none relative -mx-4 -mt-4 mb-1 text-primary print:hidden">
            <SpotBand found={found} />
        </div>
    )
}

/**
 * The style for <main>: the season's picture behind the page, or undefined.
 * Dashboards use the dashboard background spot; every other page the
 * other-pages one, except while attendance is open.
 */
export function useSeasonWallpaper(dashboard) {
    const found = useSeasonSpot(dashboard ? 'background' : 'pages')
    const color = useThemeColor()
    const hidden = useSyncExternalStore(subscribeHidden, readHidden, () => false)
    return hidden ? undefined : wallpaperStyle(found, color)
}

/**
 * The scene of a dashboard, on wide screens, with the built-in background (an
 * own background is the whole picture). Its parent needs `relative`.
 */
export function DashboardSeasonScene({ className }) {
    const found = useSeasonSpot('background')
    if (!found?.art) return null
    return <SeasonScene art={found.art} colors={found.colors} mirrored className={cn('absolute hidden h-auto w-44 text-primary xl:block', className)} />
}

/** The scene in its usual place, the top right corner. */
export function DashboardSeasonBackdrop() {
    return (
        <div aria-hidden="true" className="pointer-events-none absolute inset-0 overflow-hidden print:hidden">
            <DashboardSeasonScene className="right-0 top-10" />
        </div>
    )
}

/** On the first dashboard card's top-right corner. Its parent needs `relative`. */
export function CardSeasonCorner() {
    return <SpotCorner found={useSeasonSpot('card')} className="absolute -right-3 -top-4 h-9 w-11" />
}
