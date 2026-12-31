import React, { useLayoutEffect, useRef, useState } from 'react'
import {
    Bell, BookOpen, CalendarDays, ClipboardCheck, GraduationCap, LayoutDashboard, MoreHorizontal, PanelLeft, Settings, Users,
} from 'lucide-react'

import AppLogo from '@/Components/AppLogo'
import { cn } from '@/Lib/Utils'
import { SPOT_NUMBERS, seasonGreeting, seasonSpot } from '@/Components/Season/season'
import { SeasonLogoBadge, SeasonRibbon, avatarRingStyle } from '@/Components/Season/SeasonDecor'
import { SeasonScene, SpotBand, SpotCorner, SpotHat, SpotScene, useThemeColor, wallpaperStyle } from '@/Components/Season/SeasonArt'

// A season on a made-up page, drawn at a real screen's size and scaled down
// to fit: the sidebar, the header and the page, with the season's pictures
// (uploaded ones too) where and as big as they'd really be. The spots can be
// numbered, as on the editor's rows.

// The screens it's drawn at, in CSS px.
const SCREENS = { desktop: { width: 1280, height: 720 }, phone: { width: 390, height: 844 } }

const MENUS = {
    instructors: [[LayoutDashboard, 'Dashboard'], [BookOpen, 'Classes'], [CalendarDays, 'Schedule'], [Users, 'Students'], [Settings, 'Settings']],
    students: [[LayoutDashboard, 'Dashboard'], [BookOpen, 'Classes'], [CalendarDays, 'Schedule'], [GraduationCap, 'Grades'], [Settings, 'Settings']],
    staff: [[LayoutDashboard, 'Dashboard'], [Users, 'Students'], [ClipboardCheck, 'Enrollment'], [CalendarDays, 'School years'], [Settings, 'Settings']],
}

const CLASSES = [
    ['CC 101', 'Introduction to Computing', '8:00 – 9:30 AM', 'Room 204'],
    ['IT 202', 'Data Structures and Algorithms', '10:00 – 11:30 AM', 'Lab 2'],
    ['GE 5', 'Purposive Communication', '1:00 – 2:30 PM', 'Room 105'],
]

const longDate = () => new Intl.DateTimeFormat('en-US', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }).format(new Date())

// Sizes that stay the same on screen however small the preview: --k undoes the scale.
const k = (px) => `calc(${px}px * var(--k))`

const BADGES = {
    header: { right: k(8), top: k(4) },
    greeting: { left: '100%', top: k(-4), marginLeft: k(4) },
    sidebar: { left: k(8), top: k(8) },
    background: { left: k(8), bottom: k(8) },
    pages: { left: k(8), bottom: k(8) },
    card: { right: '100%', top: 0, marginRight: k(4) },
}

/**
 * Where a spot is: an outline and its number. state: on (a picture shows
 * there), off (nothing does now), active (its row is pointed at), dim (another's is).
 */
function Mark({ spot, marks, className }) {
    const state = marks[spot]
    if (!state) return null
    return (
        <span
            className={cn('pointer-events-none absolute z-20', className)}
            style={{ opacity: state === 'dim' ? 0.3 : state === 'off' ? 0.6 : 1 }}
        >
            <span
                className="absolute inset-0 border-fuchsia-600"
                style={{ borderWidth: k(state === 'active' ? 3 : 2), borderStyle: state === 'off' ? 'dotted' : state === 'active' ? 'solid' : 'dashed', borderRadius: k(4) }}
            />
            <span
                className="absolute flex items-center justify-center rounded-full bg-fuchsia-600 font-semibold leading-none text-white"
                style={{ width: k(18), height: k(18), fontSize: k(11), boxShadow: `0 0 0 ${k(1.5)} white`, ...BADGES[spot] }}
            >
                {SPOT_NUMBERS[spot]}
            </span>
        </span>
    )
}

function Card({ title, meta, children }) {
    return (
        <div className="overflow-hidden rounded-xl border bg-card text-card-foreground">
            <div className="flex items-baseline justify-between gap-3 border-b px-4 py-3">
                <span className="text-sm font-semibold">{title}</span>
                {meta && <span className="truncate text-xs text-muted-foreground">{meta}</span>}
            </div>
            {children}
        </div>
    )
}

const Lines = ({ count }) => Array.from({ length: count }, (_, index) => (
    <div key={index} className="flex items-center gap-3 border-b px-4 py-3 last:border-0">
        <span className="block flex-1 space-y-1.5">
            <span className="block h-2.5 rounded-full bg-foreground/15" style={{ width: `${70 - index * 12}%` }} />
            <span className="block h-2 w-1/3 rounded-full bg-muted-foreground/20" />
        </span>
    </div>
))

function Dashboard({ found, greeting, decorations, ribbon, phone, marks }) {
    return (
        <div className="space-y-6">
            <div>
                <p className={cn('relative text-2xl font-semibold tracking-tight', found.greeting && 'mt-3.5')}>
                    {found.greeting && <SpotHat found={found.greeting} className="absolute -left-1 -top-3.5 size-8" />}
                    {greeting}
                    <Mark spot="greeting" marks={marks} className="-left-1 -top-3.5 size-8" />
                </p>
                {ribbon && <SeasonRibbon decorations={decorations} className="my-1.5" />}
                <p className="text-sm text-muted-foreground">{longDate()} · 1st Semester 2026–2027</p>
            </div>
            <div className={cn('grid gap-6', !phone && 'grid-cols-[minmax(0,1fr)_minmax(0,24rem)] items-start')}>
                <div className="relative">
                    <Card title="Today" meta={`${CLASSES.length} classes`}>
                        {CLASSES.map(([code, name, time, room]) => (
                            <div key={code} className="flex items-center gap-3 border-b px-4 py-3 last:border-0">
                                <span className="h-9 w-1 shrink-0 rounded-full bg-primary/70" />
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate text-sm font-medium">{code} · {name}</span>
                                    <span className="block truncate text-xs text-muted-foreground">{time} · {room}</span>
                                </span>
                            </div>
                        ))}
                    </Card>
                    {found.card && <SpotCorner found={found.card} className="absolute -right-3 -top-4 h-9 w-11" />}
                    <Mark spot="card" marks={marks} className="-right-3 -top-4 h-9 w-11" />
                </div>
                {!phone && <Card title="Students to watch" meta="4 students"><Lines count={4} /></Card>}
                <Card title="To do" meta="2 left"><Lines count={2} /></Card>
            </div>
        </div>
    )
}

function OtherPage({ phone }) {
    return (
        <div className="space-y-4">
            <div>
                <p className="text-2xl font-semibold tracking-tight">Classes</p>
                <p className="text-sm text-muted-foreground">1st Semester 2026–2027</p>
            </div>
            <div className={cn('grid gap-4', phone ? 'grid-cols-1' : 'grid-cols-3')}>
                {CLASSES.map(([code, name, time, room]) => (
                    <div key={code} className="space-y-2 rounded-xl border bg-card p-4 text-card-foreground">
                        <span className="inline-flex rounded-md bg-primary/10 px-2 py-0.5 text-xs font-semibold text-primary">{code}</span>
                        <span className="block truncate text-sm font-medium">{name}</span>
                        <span className="block truncate text-xs text-muted-foreground">{time} · {room}</span>
                        <span className="block h-2 w-1/3 rounded-full bg-muted-foreground/20" />
                    </div>
                ))}
            </div>
        </div>
    )
}

function Header({ title, phone, initial, ring, decorations }) {
    return (
        <div className="relative z-10 flex h-14 shrink-0 items-center gap-2 border-b bg-background/95 px-4">
            <PanelLeft className="size-4" />
            <span className="h-4 w-px bg-border" />
            <span className={cn('min-w-0 flex-1 truncate font-medium', phone ? 'text-sm' : 'text-base')}>{title}</span>
            <Bell className="size-5 text-muted-foreground" />
            <span className={cn('flex size-9 shrink-0 rounded-full', ring && 'p-[2px]')} style={ring ? avatarRingStyle(decorations) : undefined}>
                <span className="flex size-full items-center justify-center rounded-full bg-primary text-sm font-semibold text-primary-foreground ring-2 ring-background">
                    {initial}
                </span>
            </span>
        </div>
    )
}

function Sidebar({ found, shown, decorations, viewer, page, marks }) {
    return (
        <div className="relative flex w-60 shrink-0 flex-col border-r bg-sidebar text-sidebar-foreground">
            {found && (
                <div className="absolute inset-x-0 bottom-0">
                    <SpotScene found={found} className="block h-auto max-h-72 w-full" />
                </div>
            )}
            <div className="relative flex items-center gap-2 p-3">
                <span className="relative flex size-8 shrink-0 items-center justify-center">
                    <AppLogo className="size-8" />
                    {shown && <SeasonLogoBadge decorations={decorations} />}
                </span>
                <span className="grid min-w-0 leading-tight">
                    <span className="truncate text-sm font-bold tracking-tight">SIS - OCC</span>
                    <span className="truncate text-[11px] font-medium uppercase tracking-wider text-muted-foreground">Opol Community College</span>
                </span>
            </div>
            <div className="relative space-y-1 px-2 pt-2">
                {MENUS[viewer].map(([Icon, label], index) => (
                    <span key={label} className={cn('flex h-8 items-center gap-2 rounded-md px-2 text-sm', index === (page === 'dashboard' ? 0 : 1) && 'bg-sidebar-accent font-medium text-sidebar-accent-foreground')}>
                        <Icon className="size-4" />
                        {label}
                    </span>
                ))}
            </div>
            <Mark spot="sidebar" marks={marks} className="inset-x-0 bottom-0 h-[140px]" />
        </div>
    )
}

function TabBar() {
    return (
        <div className="relative z-10 grid h-16 shrink-0 grid-cols-5 border-t bg-background/95">
            {[[LayoutDashboard, 'Home'], [BookOpen, 'Classes'], [CalendarDays, 'Schedule'], [Users, 'Students'], [MoreHorizontal, 'More']].map(([Icon, label], index) => (
                <span key={label} className={cn('flex flex-col items-center justify-center gap-0.5 text-[11px] font-medium', index === 0 ? 'text-primary' : 'text-muted-foreground')}>
                    <span className={cn('flex h-7 w-12 items-center justify-center rounded-full', index === 0 && 'bg-primary/10')}>
                        <Icon className="size-5" />
                    </span>
                    {label}
                </span>
            ))}
        </div>
    )
}

/**
 * The season (the editor's data, with its pictures as URLs) as `viewer`
 * sees it on a dashboard or another page, on a desktop or a phone.
 * marks: { all: number every spot, active: the spot whose row is pointed at }.
 * The drawing fits the width it's given, and maxHeight.
 */
export default function LayoutPreview({ season, viewer, page, phone, marks, maxHeight = 420, className }) {
    const boxRef = useRef(null)
    const [width, setWidth] = useState(0)
    const color = useThemeColor()

    useLayoutEffect(() => {
        const box = boxRef.current
        const measure = () => setWidth(box.clientWidth)
        measure()
        const observer = new ResizeObserver(measure)
        observer.observe(box)
        return () => observer.disconnect()
    }, [])

    const screen = SCREENS[phone ? 'phone' : 'desktop']
    const scale = width ? Math.min(width / screen.width, maxHeight / screen.height) : 0
    const decorations = season.decorations
    const shown = season.audience.includes(viewer)
    // Of the staff, only the registrar has a seasonal dashboard. This shows what the others get.
    const dashboard = page === 'dashboard' && viewer !== 'staff'
    const name = viewer === 'students' ? 'Maria' : 'Barry'
    const text = viewer === 'students' && season.student_greeting ? season.student_greeting : season.greeting

    const spot = (key) => (shown ? seasonSpot(season, key) : null)
    const found = {
        header: dashboard ? spot('header') : null,
        greeting: dashboard ? spot('greeting') : null,
        sidebar: phone ? null : spot('sidebar'),
        background: dashboard ? spot('background') : spot('pages'),
        card: dashboard ? spot('card') : null,
    }
    const backgroundSpot = dashboard ? 'background' : 'pages'

    // The spots on this screen, and how each is marked.
    const here = [...(dashboard ? ['header', 'greeting'] : []), ...(phone ? [] : ['sidebar']), backgroundSpot, ...(dashboard ? ['card'] : [])]
    const markOf = Object.fromEntries(here.map((key) => {
        if (marks?.active === key) return [key, 'active']
        if (!marks?.all) return [key, null]
        if (marks.active) return [key, 'dim']
        return [key, found[key === 'pages' ? 'background' : key] ? 'on' : 'off']
    }))

    return (
        <div ref={boxRef} className={cn('w-full', className)}>
            <div
                aria-hidden="true"
                className="relative mx-auto overflow-hidden rounded-lg bg-background shadow-sm ring-1 ring-border"
                style={{ width: screen.width * scale, height: screen.height * scale }}
            >
                {scale > 0 && (
                    <div
                        className="pointer-events-none absolute left-0 top-0 flex select-none bg-background text-left text-foreground"
                        style={{ width: screen.width, height: screen.height, transform: `scale(${scale})`, transformOrigin: '0 0', '--k': 1 / scale }}
                    >
                        {!phone && <Sidebar found={found.sidebar} shown={shown} decorations={decorations} viewer={viewer} page={page} marks={markOf} />}
                        <div className="flex min-w-0 flex-1 flex-col">
                            <Header
                                title={page === 'dashboard' ? 'Dashboard' : 'Classes'}
                                phone={phone}
                                initial={name[0]}
                                ring={shown && decorations.avatar}
                                decorations={decorations}
                            />
                            <div className="relative min-h-0 flex-1 overflow-hidden p-4" style={wallpaperStyle(found.background, color, { fixed: false })}>
                                {dashboard && !phone && found.background?.art && (
                                    <SeasonScene art={found.background.art} colors={found.background.colors} mirrored className="absolute right-0 top-10 h-auto w-44 text-primary" />
                                )}
                                {found.header && (
                                    <div className="relative -mx-4 -mt-4 mb-1 text-primary">
                                        <SpotBand found={found.header} />
                                    </div>
                                )}
                                <div className="relative">
                                    {dashboard ? (
                                        <Dashboard
                                            found={found}
                                            greeting={(shown && seasonGreeting(text, name)) || `Good morning, ${name}`}
                                            decorations={decorations}
                                            ribbon={shown && decorations.ribbon}
                                            phone={phone}
                                            marks={markOf}
                                        />
                                    ) : viewer === 'staff' && page === 'dashboard' ? (
                                        <div className="space-y-4">
                                            <p className="text-2xl font-semibold tracking-tight">Dashboard</p>
                                            <div className={cn('grid gap-4', phone ? 'grid-cols-1' : 'grid-cols-3')}>
                                                {['Enrolled', 'Pending', 'Sections'].map((label) => (
                                                    <Card key={label} title={label}><Lines count={2} /></Card>
                                                ))}
                                            </div>
                                        </div>
                                    ) : (
                                        <OtherPage phone={phone} />
                                    )}
                                </div>
                                <Mark spot="header" marks={markOf} className="inset-x-0 top-0 h-10" />
                                <Mark spot={backgroundSpot} marks={markOf} className="inset-0" />
                            </div>
                            {phone && viewer === 'instructors' && <TabBar />}
                        </div>
                    </div>
                )}
            </div>
        </div>
    )
}
