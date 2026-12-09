import { useSyncExternalStore } from 'react'
import { usePage } from '@inertiajs/react'
import {
    Apple, BookOpen, Flag, Gift, Heart, PartyPopper, Snowflake, Sparkles, Star, TreePine,
} from 'lucide-react'

// What a season (App\Models\Season) can look like. The super admin picks
// from these on the Seasons page; the server checks the same lists.

/** The colours of the ribbon, the logo badge and the avatar ring. */
export const PALETTES = {
    christmas: { name: 'Christmas', colors: ['#b91c1c', '#15803d', '#eab308'] },
    gold: { name: 'Gold', colors: ['#a16207', '#eab308', '#fde68a'] },
    flag: { name: 'Philippine flag', colors: ['#0038a8', '#ce1126', '#fcd116'] },
    confetti: { name: 'Confetti', colors: ['#ef4444', '#f59e0b', '#22c55e', '#3b82f6', '#a855f7'] },
    school: { name: 'Theme colour', colors: ['hsl(var(--primary))', 'hsl(var(--primary) / 0.55)', 'hsl(var(--primary) / 0.25)'] },
}

/** The badge by the logo in the sidebar. */
export const LOGOS = {
    tree: { name: 'Tree', icon: TreePine },
    star: { name: 'Star', icon: Star },
    snowflake: { name: 'Snowflake', icon: Snowflake },
    gift: { name: 'Gift', icon: Gift },
    party: { name: 'Party popper', icon: PartyPopper },
    flag: { name: 'Flag', icon: Flag },
    sparkles: { name: 'Sparkles', icon: Sparkles },
    heart: { name: 'Heart', icon: Heart },
    apple: { name: 'Apple', icon: Apple },
    book: { name: 'Book', icon: BookOpen },
}

export const EFFECTS = { none: 'None', snow: 'Snowfall', confetti: 'Confetti' }
export const FREQUENCIES = { daily: 'Once a day', visit: 'Every visit' }

/** The built-in pictures (SeasonArt.jsx), in the season's colours and the theme colour. */
export const ART_SETS = {
    none: 'None',
    christmas: 'Christmas',
    party: 'Party and fireworks',
    teachers: 'School and teachers',
    fiesta: 'Fiesta (banderitas)',
}

/**
 * Where the pictures go: the dashboard, the sidebar (every page), and the
 * background of the other pages (never attendance, where colours mean something).
 * The editor and its preview number them in this order.
 */
export const ART_SPOTS = {
    header: 'Top of the dashboard',
    greeting: 'On the greeting',
    sidebar: 'Bottom of the sidebar',
    background: 'Dashboard background',
    pages: 'Background on other pages',
    card: 'Corner of the first card',
}

const ALL_SPOTS = Object.keys(ART_SPOTS)

/** Each spot's number in the editor and its preview. */
export const SPOT_NUMBERS = Object.fromEntries(ALL_SPOTS.map((spot, index) => [spot, index + 1]))

/** The spots that can have the super admin's own picture (the other pages use the background's). */
export const IMAGE_SPOTS = ['header', 'greeting', 'sidebar', 'background', 'card']

/** An own background picture repeats, or fills the screen behind a veil of the page colour. */
export const BACKGROUND_FITS = { pattern: 'Repeat', fill: 'Fill the screen' }
export const BACKGROUND_STRENGTHS = { faint: 'Faint', soft: 'Soft', full: 'Full' }

/** What the server takes (SeasonController). */
export const PICTURE_TYPES = ['image/png', 'image/jpeg', 'image/webp']
export const PICTURE_MAX_BYTES = 2048 * 1024

/**
 * How each spot shows on the page and what to upload for it: twice the size
 * it shows, so it's sharp on phones. sample: the size of its sample picture.
 */
export const SPOT_GUIDES = {
    header: { shows: 'A strip 40 px tall that repeats across.', upload: 'Upload 80 px tall, any width.', sample: [2560, 80] },
    greeting: { shows: '32 × 32 on the first letter.', upload: 'Upload a square, 128 × 128, see-through.', sample: [128, 128] },
    sidebar: { shows: '240 px wide under the menu, on every page.', upload: 'Upload 480 × 280, see-through.', sample: [480, 280] },
    background: { shows: 'Repeats in 180 px tiles, fading out down the page.', upload: 'Upload a 360 × 360 tile.', sample: [360, 360] },
    background_fill: { shows: 'Fills the screen behind the page and stays put.', upload: 'Upload 1920 × 1080 or bigger.', sample: [1920, 1080] },
    pages: { shows: 'Uses the dashboard background’s picture. Never on attendance.' },
    card: { shows: '44 × 36 on its top-right corner.', upload: 'Upload 176 × 144, see-through.', sample: [176, 144] },
}

/**
 * What shows in a spot, or null: the season's own picture (image, a URL),
 * or else its built-in set (art), with the season's colours. The other pages
 * use the background's picture.
 */
export function seasonSpot(season, spot) {
    const decorations = season?.decorations
    if (!decorations?.art_spots?.includes(spot)) return null
    const image = decorations.images?.[spot === 'pages' ? 'background' : spot] || null
    const art = decorations.art !== 'none' && ART_SETS[decorations.art] ? decorations.art : null
    if (!image && !art) return null
    return {
        image,
        art: image ? null : art,
        colors: paletteColors(decorations),
        fit: BACKGROUND_FITS[decorations.background_fit] ? decorations.background_fit : 'pattern',
        strength: BACKGROUND_STRENGTHS[decorations.background_strength] ? decorations.background_strength : 'soft',
    }
}

export const AUDIENCES = {
    instructors: 'Instructors',
    students: 'Students',
    staff: 'Staff (everyone else)',
}

// The next time a month-day comes round, from today: this year's, or next
// year's if it's passed. Months are 1–12.
function upcoming(today, month, day, lengthDays = 0) {
    const [year] = today.split('-').map(Number)
    const pad = (n) => String(n).padStart(2, '0')
    const make = (y) => `${y}-${pad(month)}-${pad(day)}`
    let start = make(year)
    const endOf = (s) => {
        const date = new Date(`${s}T00:00:00Z`)
        date.setUTCDate(date.getUTCDate() + lengthDays)
        return date.toISOString().slice(0, 10)
    }
    if (endOf(start) < today) start = make(year + 1)
    return { starts_on: start, ends_on: endOf(start) }
}

const ALL = ['instructors', 'students', 'staff']

/**
 * The templates: everything filled in, so most of the time only the dates
 * need a look. Christmas ends on the 31st so New Year can follow.
 */
export const TEMPLATES = {
    christmas: {
        name: 'Christmas',
        dates: (today) => upcoming(today, 12, 1, 30),
        audience: ALL,
        greeting: 'Merry Christmas, {name}! 🎄',
        decorations: { ribbon: true, logo: 'tree', avatar: true, effect: 'snow', effect_frequency: 'daily', palette: 'christmas', art: 'christmas', art_spots: ALL_SPOTS },
    },
    new_year: {
        name: 'New Year',
        dates: (today) => upcoming(today, 1, 1, 5),
        audience: ALL,
        greeting: 'Happy New Year, {name}! 🎉',
        decorations: { ribbon: true, logo: 'party', avatar: true, effect: 'confetti', effect_frequency: 'daily', palette: 'confetti', art: 'party', art_spots: ALL_SPOTS },
    },
    teachers_day: {
        name: 'Teachers’ Day',
        dates: (today) => upcoming(today, 10, 5),
        audience: ['instructors'],
        greeting: 'Happy Teachers’ Day, {name}! Thank you for all you do. 🍎',
        decorations: { ribbon: true, logo: 'apple', avatar: true, effect: 'confetti', effect_frequency: 'daily', palette: 'gold', art: 'teachers', art_spots: ALL_SPOTS },
    },
    independence_day: {
        name: 'Independence Day',
        dates: (today) => upcoming(today, 6, 12),
        audience: ALL,
        greeting: 'Maligayang Araw ng Kalayaan, {name}!',
        decorations: { ribbon: true, logo: 'flag', avatar: false, effect: 'none', effect_frequency: 'daily', palette: 'flag', art: 'fiesta', art_spots: ALL_SPOTS },
    },
    buwan_ng_wika: {
        name: 'Buwan ng Wika',
        dates: (today) => upcoming(today, 8, 1, 30),
        audience: ALL,
        greeting: 'Maligayang Buwan ng Wika, {name}!',
        decorations: { ribbon: true, logo: 'book', avatar: false, effect: 'none', effect_frequency: 'daily', palette: 'flag', art: 'fiesta', art_spots: ALL_SPOTS },
    },
    foundation_day: {
        name: 'Foundation Day',
        dates: (today) => ({ starts_on: today, ends_on: today }),
        audience: ALL,
        greeting: 'Happy Foundation Day, {name}! 🎉',
        decorations: { ribbon: true, logo: 'star', avatar: true, effect: 'confetti', effect_frequency: 'daily', palette: 'school', art: 'party', art_spots: ALL_SPOTS },
    },
    custom: {
        name: 'Custom',
        dates: (today) => ({ starts_on: today, ends_on: today }),
        audience: ALL,
        greeting: '',
        decorations: { ribbon: true, logo: 'sparkles', avatar: false, effect: 'none', effect_frequency: 'daily', palette: 'school', art: 'none', art_spots: ALL_SPOTS },
    },
}

/** A new season's fields from a template. */
export function fromTemplate(template, today) {
    const preset = TEMPLATES[template] ?? TEMPLATES.custom
    return {
        name: template === 'custom' ? '' : preset.name,
        template,
        ...preset.dates(today),
        audience: [...preset.audience],
        greeting: preset.greeting,
        student_greeting: '',
        decorations: { background_fit: 'pattern', background_strength: 'soft', ...preset.decorations, art_spots: [...preset.decorations.art_spots] },
    }
}

export const paletteColors = (decorations) => (PALETTES[decorations?.palette] ?? PALETTES.school).colors

/** The greeting with the first name in it, or null. */
export function seasonGreeting(text, firstName) {
    if (!text) return null
    const name = firstName?.trim() || ''
    return text
        .replace(/,?\s*\{name\}/g, (match) => (name ? match.replace('{name}', name) : ''))
        .trim()
}

// Each person can turn the seasons off on this device (Settings, Appearance).
const TOUCHES_KEY = 'seasonal-touches'
const listeners = new Set()
// This page's choice, for when the browser can't save it.
let touchesHere = null

function readTouches() {
    if (touchesHere !== null) return touchesHere
    try {
        return window.localStorage.getItem(TOUCHES_KEY) !== 'off'
    } catch {
        return true
    }
}

// Changed in another tab: that choice wins.
function onStorage(event) {
    if (event.key !== TOUCHES_KEY && event.key !== null) return
    touchesHere = null
    listeners.forEach((listener) => listener())
}

function subscribeTouches(listener) {
    if (listeners.size === 0) window.addEventListener('storage', onStorage)
    listeners.add(listener)
    return () => {
        listeners.delete(listener)
        if (listeners.size === 0) window.removeEventListener('storage', onStorage)
    }
}

/** [on, setOn] for the "Seasonal touches" switch. */
export function useSeasonalTouches() {
    const on = useSyncExternalStore(subscribeTouches, readTouches, () => true)
    const setOn = (value) => {
        touchesHere = Boolean(value)
        try {
            window.localStorage.setItem(TOUCHES_KEY, value ? 'on' : 'off')
        } catch {
            // Can't save: it lasts until the page is closed.
        }
        listeners.forEach((listener) => listener())
    }
    return [on, setOn]
}

/** The season live today for this person (shared by the server), unless they've turned it off. */
export function useSeason() {
    const { season } = usePage().props
    const [on] = useSeasonalTouches()
    return on && season ? season : null
}
