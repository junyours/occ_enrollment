import React, { useEffect, useId, useRef, useState } from 'react'
import { Head, router, useForm } from '@inertiajs/react'
import { CalendarDays, Copy, Maximize2, MoreHorizontal, PartyPopper, Pencil, Play, Plus, Power, Trash2 } from 'lucide-react'

import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout'
import DateRangePicker from '@/Components/DateRangePicker'
import { cn } from '@/Lib/Utils'
import { useToast } from '@/hooks/use-toast'
import { Badge } from '@/Components/ui/badge'
import { Button } from '@/Components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card'
import { Checkbox } from '@/Components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog'
import {
    AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription,
    AlertDialogFooter, AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu'
import { Input } from '@/Components/ui/input'
import { Label } from '@/Components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select'
import { Switch } from '@/Components/ui/switch'
import {
    ART_SETS, ART_SPOTS, AUDIENCES, EFFECTS, FREQUENCIES, IMAGE_SPOTS, LOGOS, PALETTES, PICTURE_MAX_BYTES, PICTURE_TYPES, TEMPLATES,
    fromTemplate, paletteColors, seasonGreeting,
} from '@/Components/Season/season'
import { SeasonEffect } from '@/Components/Season/SeasonDecor'
import { downloadSample } from '@/Components/Season/seasonSamples'
import LayoutPreview from './Partials/LayoutPreview'
import PictureSpots from './Partials/PictureSpots'

const STATUS = {
    live: { label: 'Live', className: 'border-transparent bg-emerald-600 text-white hover:bg-emerald-600' },
    scheduled: { label: 'Scheduled', className: 'border-transparent bg-sky-600 text-white hover:bg-sky-600' },
    draft: { label: 'Draft', className: 'border-transparent bg-secondary text-secondary-foreground hover:bg-secondary' },
    ended: { label: 'Ended', className: 'text-muted-foreground' },
}

const day = (iso, withYear = false) => new Intl.DateTimeFormat('en-US', {
    month: 'short', day: 'numeric', ...(withYear ? { year: 'numeric' } : {}), timeZone: 'UTC',
}).format(new Date(`${iso}T00:00:00Z`))

function dateRange(start, end) {
    if (start === end) return day(start, true)
    const sameYear = start.slice(0, 4) === end.slice(0, 4)
    return `${day(start, !sameYear)} – ${day(end, true)}`
}

const audienceText = (audience) => (audience.length === 3
    ? 'Everyone'
    : audience.map((group) => AUDIENCES[group].replace(' (everyone else)', '')).join(', '))

function addYear(iso) {
    const [y, m, d] = iso.split('-').map(Number)
    // Feb 29 becomes Feb 28.
    const date = new Date(Date.UTC(y + 1, m - 1, d))
    if (date.getUTCMonth() !== m - 1) date.setUTCDate(0)
    return date.toISOString().slice(0, 10)
}

const TemplateIcon = ({ decorations, className }) => {
    const Icon = LOGOS[decorations?.logo]?.icon ?? PartyPopper
    return (
        <span
            aria-hidden="true"
            className={cn('flex size-10 shrink-0 items-center justify-center rounded-xl text-white', className)}
            style={{ background: paletteColors(decorations)[0] }}
        >
            <Icon className="size-5" />
        </span>
    )
}

const VIEWERS = { instructors: 'Instructor', students: 'Student', staff: 'Staff' }
const PAGES = { dashboard: 'Dashboard', other: 'Other page' }
const SCREEN_NAMES = { desktop: 'Desktop', phone: 'Phone' }

function Toggles({ label, value, options, onChange }) {
    return (
        <div role="group" aria-label={label} className="flex rounded-lg bg-muted p-0.5">
            {Object.entries(options).map(([key, text]) => (
                <button
                    key={key}
                    type="button"
                    aria-pressed={value === key}
                    onClick={() => onChange(key)}
                    className={cn(
                        'h-8 rounded-md px-2.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                        value === key ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {text}
                </button>
            ))}
        </div>
    )
}

/**
 * How the season looks to someone, on a page drawn at a real screen's size:
 * the sidebar, the header, and a dashboard or another page, with the
 * pictures (your own too) where they go, numbered like the picture rows.
 * active: the row pointed at, whose spot stands out.
 */
function Preview({ season, active }) {
    const [viewer, setViewer] = useState('instructors')
    const [page, setPage] = useState('dashboard')
    const [screen, setScreen] = useState('desktop')
    const [numbers, setNumbers] = useState(true)
    const [large, setLarge] = useState(false)
    const [playing, setPlaying] = useState(false)
    const decorations = season.decorations
    const shown = season.audience.includes(viewer)
    const phone = screen === 'phone'

    const controls = (
        <div className="flex flex-wrap items-center gap-2">
            <Toggles label="Seen by" value={viewer} options={VIEWERS} onChange={setViewer} />
            <Toggles label="Page" value={page} options={PAGES} onChange={setPage} />
            <Toggles label="Screen" value={screen} options={SCREEN_NAMES} onChange={setScreen} />
            <label className="flex min-h-8 items-center gap-2 text-xs font-medium">
                <Switch checked={numbers} onCheckedChange={setNumbers} />
                Number the spots
            </label>
        </div>
    )
    const drawing = (maxHeight) => (
        <LayoutPreview season={season} viewer={viewer} page={page} phone={phone} marks={{ all: numbers, active }} maxHeight={maxHeight} />
    )

    let hint = 'The dashboard gets the greeting, ribbon and effect, and pictures 1, 2, 4 and 6; every page the logo badge, the avatar ring and picture 3; the other pages picture 5. Never behind attendance, and nothing prints.'
    if (!shown) hint = `Not shown to ${AUDIENCES[viewer].replace(' (everyone else)', '').toLowerCase()}: they’re not in Show to.`
    else if (viewer === 'staff') hint = 'The registrar’s Dashboard is decorated like an instructor’s. Other staff get the logo badge, the avatar ring, picture 3 in the sidebar and picture 5 behind every page.'
    if (shown && phone) hint += ' On phones the sidebar, with picture 3, opens from the menu.'

    return (
        <section aria-labelledby="season-preview" className="flex min-w-0 flex-col gap-3">
            <div className="flex items-center justify-between gap-2">
                <h3 id="season-preview" className="text-sm font-semibold">Preview</h3>
                <Button type="button" variant="ghost" size="sm" onClick={() => setLarge(true)}>
                    <Maximize2 aria-hidden="true" className="size-4" />
                    Bigger
                </Button>
            </div>
            {controls}
            <div className="rounded-xl border bg-muted/40 p-3">{drawing(phone ? 440 : 400)}</div>
            <p className="text-xs leading-relaxed text-muted-foreground">{hint}</p>

            {decorations.effect !== 'none' && (
                <Button type="button" variant="outline" size="sm" className="self-start" onClick={() => setPlaying(true)} disabled={playing}>
                    <Play aria-hidden="true" className="size-4" />
                    Play the {EFFECTS[decorations.effect].toLowerCase()}
                </Button>
            )}
            {playing && (
                <SeasonEffect effect={decorations.effect} colors={paletteColors(decorations)} onDone={() => setPlaying(false)} />
            )}

            <Dialog open={large} onOpenChange={setLarge}>
                <DialogContent className="max-h-[96svh] w-[96vw] max-w-[96vw] overflow-y-auto 2xl:max-w-[100rem]">
                    <DialogHeader>
                        <DialogTitle>Preview</DialogTitle>
                        <DialogDescription>
                            {phone ? 'A phone screen' : 'A 1280 × 720 laptop screen'}, with your changes. Nothing is saved until you save the season.
                        </DialogDescription>
                    </DialogHeader>
                    {controls}
                    {drawing(Math.max(320, window.innerHeight - 240))}
                </DialogContent>
            </Dialog>
        </section>
    )
}

function Field({ id, label, hint, error, className, children }) {
    return (
        <div className={cn('space-y-1.5', className)}>
            <Label id={`${id}-label`} htmlFor={id}>{label}</Label>
            {children}
            {hint && !error && <p id={`${id}-hint`} className="text-xs text-muted-foreground">{hint}</p>}
            {error && <p id={`${id}-error`} className="text-xs font-medium text-destructive">{error}</p>}
        </div>
    )
}

function Editor({ season, copyFrom: copiedFrom = null, today, onClose }) {
    const id = useId()
    const { toast } = useToast()
    const editing = Boolean(season?.id)
    const form = useForm(season ?? fromTemplate('christmas', today))
    const { data, setData, errors, processing, progress } = form
    const set = (key, value) => setData((current) => ({ ...current, [key]: value }))
    const setDecoration = (key, value) => setData((current) => ({ ...current, decorations: { ...current.decorations, [key]: value } }))

    // Own pictures: files picked here (shown from object URLs until saved),
    // saved ones put back to the built-in picture, and the season copied from
    // (Copy for next year), whose pictures come along.
    const [uploads, setUploads] = useState({})
    const [removed, setRemoved] = useState([])
    const [copyFrom, setCopyFrom] = useState(copiedFrom)
    const [pickErrors, setPickErrors] = useState({})
    // The picture row pointed at: its spot stands out in the preview.
    const [activeSpot, setActiveSpot] = useState(null)
    const objectUrls = useRef(new Set())

    useEffect(() => {
        const urls = objectUrls.current
        return () => urls.forEach((url) => URL.revokeObjectURL(url))
    }, [])

    // A new season takes all of a template's settings; an existing one keeps its own.
    const pickTemplate = (template) => {
        if (editing) {
            set('template', template)
            return
        }
        setData(fromTemplate(template, today))
        // A fresh start, without the copied season's pictures. Files picked here stay.
        setCopyFrom(null)
        setRemoved([])
    }

    const spots = data.decorations.art_spots ?? []
    const toggleSpot = (spot, checked) => setDecoration('art_spots', checked
        ? Object.keys(ART_SPOTS).filter((key) => key === spot || spots.includes(key))
        : spots.filter((key) => key !== spot))

    // A season from before pictures has no spots ticked: picking a set ticks them all.
    const pickArt = (art) => setData((current) => ({
        ...current,
        decorations: {
            ...current.decorations,
            art,
            art_spots: art !== 'none' && !(current.decorations.art_spots ?? []).length ? Object.keys(ART_SPOTS) : (current.decorations.art_spots ?? []),
        },
    }))

    const toggleAudience = (group, checked) => set('audience', checked
        ? Object.keys(AUDIENCES).filter((key) => key === group || data.audience.includes(key))
        : data.audience.filter((key) => key !== group))

    // Each spot's picture now: a file picked here, or the saved one.
    const saved = data.decorations.images ?? {}
    const images = Object.fromEntries(IMAGE_SPOTS.flatMap((spot) => {
        if (uploads[spot]) return [[spot, uploads[spot].url]]
        if (saved[spot] && !removed.includes(spot)) return [[spot, saved[spot]]]
        return []
    }))

    const forgetUrl = (url) => {
        if (!url) return
        URL.revokeObjectURL(url)
        objectUrls.current.delete(url)
    }

    const pickPicture = (spot, file) => {
        let problem = null
        if (!PICTURE_TYPES.includes(file.type)) problem = 'Use a PNG, JPG or WebP picture.'
        else if (file.size > PICTURE_MAX_BYTES) problem = 'Pictures can be up to 2 MB.'
        setPickErrors((current) => ({ ...current, [spot]: problem }))
        form.clearErrors(`uploads.${spot}`)
        if (problem) return

        const url = URL.createObjectURL(file)
        objectUrls.current.add(url)
        forgetUrl(uploads[spot]?.url)
        setUploads((current) => ({ ...current, [spot]: { file, url } }))
        if (!spots.includes(spot)) toggleSpot(spot, true)

        // A screen-sized background fills the screen; a small one repeats.
        if (spot === 'background') {
            const image = new Image()
            image.src = url
            image.decode()
                .then(() => setDecoration('background_fit', image.naturalWidth >= 1000 ? 'fill' : 'pattern'))
                .catch(() => {})
        }
    }

    const removePicture = (spot) => {
        forgetUrl(uploads[spot]?.url)
        setUploads((current) => {
            const next = { ...current }
            delete next[spot]
            return next
        })
        if (saved[spot]) setRemoved((current) => (current.includes(spot) ? current : [...current, spot]))
        setPickErrors((current) => ({ ...current, [spot]: null }))
        form.clearErrors(`uploads.${spot}`)
    }

    const downloadSampleFor = async (spot, fit) => {
        try {
            await downloadSample(spot, { art: data.decorations.art, colors: paletteColors(data.decorations), fit })
        } catch {
            toast({ variant: 'destructive', title: 'The sample couldn’t be made.', description: 'Try again, or in another browser.' })
        }
    }

    const spotErrors = Object.fromEntries(Object.keys(ART_SPOTS).map((spot) => [spot, pickErrors[spot] || errors[`uploads.${spot}`]]))

    const submit = (event) => {
        event.preventDefault()
        // Pictures go as files (so the form is sent as multipart, and an
        // edit as a POST that says PUT); the saved ones stay on the server.
        form.transform((current) => {
            const decorations = { ...current.decorations }
            delete decorations.images
            return {
                ...current,
                decorations,
                uploads: Object.fromEntries(Object.entries(uploads).map(([spot, { file }]) => [spot, file])),
                remove_images: removed,
                ...(!editing && copyFrom ? { copy_images_from: copyFrom } : {}),
                ...(editing ? { _method: 'put' } : {}),
            }
        })
        form.post(editing ? route('super-admin.seasons.update', season.id) : route('super-admin.seasons.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                toast({ title: editing ? `${data.name} is saved.` : `${data.name} is saved as a draft.`, description: editing ? undefined : 'Publish it from the list when it’s ready.' })
                onClose()
            },
        })
    }

    // One field for both dates: the server's message for either.
    const dateError = errors.starts_on || errors.ends_on

    const describe = (name) => ({
        'aria-invalid': errors[name] ? true : undefined,
        'aria-describedby': errors[name] ? `${id}-${name}-error` : `${id}-${name}-hint`,
    })

    return (
        <form onSubmit={submit} className="grid min-h-0 gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,26rem)]">
            <div className="min-w-0 space-y-5">
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field id={`${id}-template`} label="Template" hint={editing ? 'Its look. Your settings stay.' : 'Fills in everything below.'}>
                        <Select value={data.template} onValueChange={pickTemplate}>
                            <SelectTrigger id={`${id}-template`} className="h-10"><SelectValue /></SelectTrigger>
                            <SelectContent className="z-[80]">
                                {Object.entries(TEMPLATES).map(([value, template]) => (
                                    <SelectItem key={value} value={value}>{template.name}</SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </Field>
                    <Field id={`${id}-name`} label="Name" error={errors.name}>
                        <Input id={`${id}-name`} value={data.name} maxLength={60} onChange={(event) => set('name', event.target.value)} className="h-10" {...describe('name')} />
                    </Field>
                    <Field
                        id={`${id}-dates`}
                        label="Dates"
                        hint="It shows from the first day to the last, school time (Philippines)."
                        error={dateError}
                        className="sm:col-span-2"
                    >
                        <DateRangePicker
                            id={`${id}-dates`}
                            labelledBy={`${id}-dates-label`}
                            from={data.starts_on}
                            to={data.ends_on}
                            onChange={({ from, to }) => setData((current) => ({ ...current, starts_on: from, ends_on: to }))}
                            invalid={Boolean(dateError)}
                            aria-describedby={dateError ? `${id}-dates-error` : `${id}-dates-hint`}
                            className="h-10 min-w-0"
                        />
                    </Field>
                </div>

                <fieldset className="space-y-2">
                    <legend className="text-sm font-medium">Show to</legend>
                    <div className="flex flex-wrap gap-x-5 gap-y-2">
                        {Object.entries(AUDIENCES).map(([group, label]) => (
                            <label key={group} className="flex min-h-9 items-center gap-2 text-sm">
                                <Checkbox checked={data.audience.includes(group)} onCheckedChange={(checked) => toggleAudience(group, checked === true)} />
                                {label}
                            </label>
                        ))}
                    </div>
                    {errors.audience && <p className="text-xs font-medium text-destructive">{errors.audience}</p>}
                </fieldset>

                <div className="grid gap-4 sm:grid-cols-2">
                    <Field id={`${id}-greeting`} label="Greeting" hint="Replaces “Good morning” on the dashboard. {name} is the first name." error={errors.greeting}>
                        <Input id={`${id}-greeting`} value={data.greeting ?? ''} maxLength={80} onChange={(event) => set('greeting', event.target.value)} className="h-10" {...describe('greeting')} />
                    </Field>
                    <Field id={`${id}-student_greeting`} label="For students (optional)" hint="Empty: students get the greeting too." error={errors.student_greeting}>
                        <Input id={`${id}-student_greeting`} value={data.student_greeting ?? ''} maxLength={80} onChange={(event) => set('student_greeting', event.target.value)} className="h-10" {...describe('student_greeting')} />
                    </Field>
                </div>

                <fieldset className="space-y-3 rounded-xl border p-4">
                    <legend className="px-1 text-sm font-medium">Decorations</legend>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field id={`${id}-palette`} label="Colours">
                            <Select value={data.decorations.palette} onValueChange={(value) => setDecoration('palette', value)}>
                                <SelectTrigger id={`${id}-palette`} className="h-10"><SelectValue /></SelectTrigger>
                                <SelectContent className="z-[80]">
                                    {Object.entries(PALETTES).map(([value, palette]) => (
                                        <SelectItem key={value} value={value}>
                                            <span className="flex items-center gap-2">
                                                <span aria-hidden="true" className="flex">
                                                    {palette.colors.slice(0, 3).map((color) => <span key={color} className="-mr-1 size-3 rounded-full ring-1 ring-background" style={{ background: color }} />)}
                                                </span>
                                                <span className="ml-1">{palette.name}</span>
                                            </span>
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>
                        <Field id={`${id}-logo`} label="Logo badge" hint="On the logo in the sidebar.">
                            <Select value={data.decorations.logo ?? 'none'} onValueChange={(value) => setDecoration('logo', value === 'none' ? null : value)}>
                                <SelectTrigger id={`${id}-logo`} className="h-10"><SelectValue /></SelectTrigger>
                                <SelectContent className="z-[80]">
                                    <SelectItem value="none">None</SelectItem>
                                    {Object.entries(LOGOS).map(([value, logo]) => (
                                        <SelectItem key={value} value={value}>
                                            <span className="flex items-center gap-2"><logo.icon aria-hidden="true" className="size-4" />{logo.name}</span>
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>
                        <Field id={`${id}-effect`} label="Effect" hint="On the dashboard, for a few seconds.">
                            <Select value={data.decorations.effect} onValueChange={(value) => setDecoration('effect', value)}>
                                <SelectTrigger id={`${id}-effect`} className="h-10"><SelectValue /></SelectTrigger>
                                <SelectContent className="z-[80]">
                                    {Object.entries(EFFECTS).map(([value, label]) => <SelectItem key={value} value={value}>{label}</SelectItem>)}
                                </SelectContent>
                            </Select>
                        </Field>
                        <Field id={`${id}-frequency`} label="How often">
                            <Select value={data.decorations.effect_frequency} onValueChange={(value) => setDecoration('effect_frequency', value)} disabled={data.decorations.effect === 'none'}>
                                <SelectTrigger id={`${id}-frequency`} className="h-10"><SelectValue /></SelectTrigger>
                                <SelectContent className="z-[80]">
                                    {Object.entries(FREQUENCIES).map(([value, label]) => <SelectItem key={value} value={value}>{label}</SelectItem>)}
                                </SelectContent>
                            </Select>
                        </Field>
                    </div>
                    <div className="flex flex-wrap gap-x-6 gap-y-2 pt-1">
                        <label className="flex min-h-9 items-center gap-2 text-sm">
                            <Switch checked={data.decorations.ribbon} onCheckedChange={(checked) => setDecoration('ribbon', checked)} />
                            Ribbon under the greeting
                        </label>
                        <label className="flex min-h-9 items-center gap-2 text-sm">
                            <Switch checked={data.decorations.avatar} onCheckedChange={(checked) => setDecoration('avatar', checked)} />
                            Ring round the avatar
                        </label>
                    </div>
                </fieldset>

                <fieldset className="space-y-3 rounded-xl border p-4">
                    <legend className="px-1 text-sm font-medium">Pictures</legend>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field id={`${id}-art`} label="Built-in pictures" hint="Drawn in the season’s colours and the theme colour, wherever you don’t put your own." error={errors['decorations.art']}>
                            <Select value={data.decorations.art ?? 'none'} onValueChange={pickArt}>
                                <SelectTrigger id={`${id}-art`} className="h-10"><SelectValue /></SelectTrigger>
                                <SelectContent className="z-[80]">
                                    {Object.entries(ART_SETS).map(([value, label]) => <SelectItem key={value} value={value}>{label}</SelectItem>)}
                                </SelectContent>
                            </Select>
                        </Field>
                    </div>
                    <div role="group" aria-labelledby={`${id}-spots`} className="space-y-1">
                        <p id={`${id}-spots`} className="text-sm font-medium">Where they go</p>
                        <p className="text-xs leading-relaxed text-muted-foreground">
                            Tick a spot to show a picture there; the numbers match the preview. To make your own, download a spot’s sample to see the size and draw over it, then upload a PNG, JPG or WebP up to 2 MB (PNG keeps a see-through background).
                        </p>
                        <PictureSpots
                            decorations={data.decorations}
                            images={images}
                            uploads={uploads}
                            errors={spotErrors}
                            onToggle={toggleSpot}
                            onPick={pickPicture}
                            onRemove={removePicture}
                            onSample={downloadSampleFor}
                            onActive={setActiveSpot}
                            setDecoration={setDecoration}
                        />
                    </div>
                </fieldset>
            </div>

            {/* Stays in view while the pictures are picked. */}
            <div className="min-w-0 lg:sticky lg:top-0 lg:self-start">
                <Preview season={{ ...data, decorations: { ...data.decorations, images } }} active={activeSpot} />
            </div>

            <DialogFooter className="gap-2 lg:col-span-2">
                <Button type="button" variant="outline" onClick={onClose}>Cancel</Button>
                <Button type="submit" disabled={processing}>
                    {processing ? `Saving…${progress?.percentage ? ` ${progress.percentage}%` : ''}` : editing ? 'Save' : 'Save as draft'}
                </Button>
            </DialogFooter>
        </form>
    )
}

/**
 * Holiday and school seasons (super admin): set one up from a template,
 * preview it, publish it for its dates, turn it off early, copy it for next
 * year. Only one published season runs at a time.
 */
export default function Index({ seasons = [], today }) {
    const { toast } = useToast()
    const [editing, setEditing] = useState(null)
    const [confirm, setConfirm] = useState(null)

    const openNew = () => setEditing({ season: null })
    const openEdit = (season) => setEditing({ season })
    // The copy shares the season's own pictures (the server copies them over).
    const copyForNextYear = (season) => setEditing({
        season: {
            ...season,
            id: undefined,
            starts_on: addYear(season.starts_on),
            ends_on: addYear(season.ends_on),
        },
        copyFrom: season.id,
    })

    const run = () => {
        const { kind, season } = confirm
        const options = {
            preserveScroll: true,
            onSuccess: () => toast({
                title: kind === 'publish' ? `${season.name} is published.` : kind === 'off' ? `${season.name} is turned off.` : `${season.name} is deleted.`,
            }),
            onError: (errors) => toast({ variant: 'destructive', title: 'Couldn’t do that', description: Object.values(errors)[0] }),
            onFinish: () => setConfirm(null),
        }
        if (kind === 'delete') router.delete(route('super-admin.seasons.destroy', season.id), options)
        else router.patch(route('super-admin.seasons.publish', season.id), { published: kind === 'publish' }, options)
    }

    const live = seasons.find((season) => season.status === 'live')

    return (
        <div className="mx-auto w-full max-w-5xl space-y-6 py-2 sm:py-4">
            <Head title="Seasons" />

            <Card className="overflow-hidden rounded-2xl shadow-sm">
                <CardHeader className="flex flex-col gap-4 border-b bg-muted/20 p-5 sm:flex-row sm:items-start sm:justify-between sm:p-6">
                    <div className="flex items-start gap-3">
                        <div className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <PartyPopper aria-hidden="true" className="size-5" />
                        </div>
                        <div className="space-y-1">
                            <CardTitle className="text-lg font-semibold tracking-tight">Seasons</CardTitle>
                            <CardDescription className="max-w-xl text-sm leading-relaxed">
                                Holiday and school greetings and decorations. A published season shows on its dates; one at a time. Anyone can turn them off for themselves in Settings, Appearance.
                            </CardDescription>
                        </div>
                    </div>
                    <Button onClick={openNew} className="shrink-0">
                        <Plus aria-hidden="true" className="size-4" />
                        New season
                    </Button>
                </CardHeader>
                <CardContent className="p-0">
                    {live && (
                        <p className="border-b bg-emerald-500/10 px-5 py-3 text-sm sm:px-6">
                            <span className="font-medium">{live.name}</span> is showing now, until {day(live.ends_on, true)}.
                        </p>
                    )}
                    {seasons.length === 0 ? (
                        <div className="flex flex-col items-center gap-2 px-6 py-14 text-center">
                            <CalendarDays aria-hidden="true" className="size-8 text-muted-foreground" />
                            <p className="font-medium">No seasons yet</p>
                            <p className="max-w-sm text-sm text-muted-foreground">Start with a template, like Christmas or Teachers’ Day, and pick its dates.</p>
                            <Button variant="outline" className="mt-2" onClick={openNew}>
                                <Plus aria-hidden="true" className="size-4" />
                                New season
                            </Button>
                        </div>
                    ) : (
                        <ul className="divide-y">
                            {seasons.map((season) => {
                                const status = STATUS[season.status]
                                return (
                                    <li key={season.id} className="flex flex-wrap items-center gap-x-4 gap-y-3 px-5 py-4 sm:px-6">
                                        <TemplateIcon decorations={season.decorations} />
                                        <div className="min-w-0 flex-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <p className="truncate font-medium">{season.name}</p>
                                                <Badge variant="outline" className={status.className}>{status.label}</Badge>
                                            </div>
                                            <p className="text-sm text-muted-foreground">
                                                {dateRange(season.starts_on, season.ends_on)} · {audienceText(season.audience)}
                                            </p>
                                            {season.greeting && <p className="truncate text-sm">{seasonGreeting(season.greeting, 'Barry')}</p>}
                                        </div>
                                        <div className="flex items-center gap-2">
                                            {season.published ? (
                                                season.status !== 'ended' && (
                                                    <Button variant="outline" size="sm" onClick={() => setConfirm({ kind: 'off', season })}>
                                                        <Power aria-hidden="true" className="size-4" />
                                                        Turn off
                                                    </Button>
                                                )
                                            ) : (
                                                season.ends_on >= today && (
                                                    <Button size="sm" onClick={() => setConfirm({ kind: 'publish', season })}>Publish</Button>
                                                )
                                            )}
                                            <DropdownMenu>
                                                <DropdownMenuTrigger asChild>
                                                    <Button variant="ghost" size="icon" aria-label={`More for ${season.name}`}>
                                                        <MoreHorizontal aria-hidden="true" className="size-4" />
                                                    </Button>
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent align="end">
                                                    <DropdownMenuItem onSelect={() => openEdit(season)}>
                                                        <Pencil aria-hidden="true" />Edit
                                                    </DropdownMenuItem>
                                                    <DropdownMenuItem onSelect={() => copyForNextYear(season)}>
                                                        <Copy aria-hidden="true" />Copy for next year
                                                    </DropdownMenuItem>
                                                    <DropdownMenuSeparator />
                                                    <DropdownMenuItem
                                                        disabled={season.status === 'live'}
                                                        onSelect={() => setConfirm({ kind: 'delete', season })}
                                                        className="text-destructive focus:bg-destructive/10 focus:text-destructive"
                                                    >
                                                        <Trash2 aria-hidden="true" />Delete
                                                    </DropdownMenuItem>
                                                </DropdownMenuContent>
                                            </DropdownMenu>
                                        </div>
                                    </li>
                                )
                            })}
                        </ul>
                    )}
                </CardContent>
            </Card>

            <Dialog open={editing !== null} onOpenChange={(open) => { if (!open) setEditing(null) }}>
                <DialogContent className="max-h-[92svh] max-w-6xl overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>{editing?.season?.id ? `Edit ${editing.season.name}` : 'New season'}</DialogTitle>
                        <DialogDescription>It’s saved as a draft; nobody sees it until it’s published.</DialogDescription>
                    </DialogHeader>
                    {editing && (
                        <Editor
                            key={editing.season?.id ?? `new-${editing.season?.starts_on ?? ''}`}
                            season={editing.season}
                            copyFrom={editing.copyFrom}
                            today={today}
                            onClose={() => setEditing(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>

            <AlertDialog open={confirm !== null} onOpenChange={(open) => { if (!open) setConfirm(null) }}>
                <AlertDialogContent>
                    {confirm && (
                        <>
                            <AlertDialogHeader>
                                <AlertDialogTitle>
                                    {confirm.kind === 'publish' ? `Publish ${confirm.season.name}?` : confirm.kind === 'off' ? `Turn off ${confirm.season.name}?` : `Delete ${confirm.season.name}?`}
                                </AlertDialogTitle>
                                <AlertDialogDescription>
                                    {confirm.kind === 'publish'
                                        ? `It shows to ${audienceText(confirm.season.audience).toLowerCase()} from ${dateRange(confirm.season.starts_on, confirm.season.ends_on)}.`
                                        : confirm.kind === 'off'
                                            ? 'It stops showing on everyone’s next page. You can publish it again.'
                                            : 'It’s removed from this list. This can’t be undone here.'}
                                </AlertDialogDescription>
                            </AlertDialogHeader>
                            <AlertDialogFooter>
                                <AlertDialogCancel>Cancel</AlertDialogCancel>
                                <AlertDialogAction
                                    onClick={(event) => { event.preventDefault(); run() }}
                                    className={confirm.kind === 'delete' ? 'bg-destructive text-destructive-foreground hover:bg-destructive/90' : undefined}
                                >
                                    {confirm.kind === 'publish' ? 'Publish' : confirm.kind === 'off' ? 'Turn off' : 'Delete'}
                                </AlertDialogAction>
                            </AlertDialogFooter>
                        </>
                    )}
                </AlertDialogContent>
            </AlertDialog>
        </div>
    )
}

Index.layout = (page) => <AuthenticatedLayout title="Seasons">{page}</AuthenticatedLayout>
