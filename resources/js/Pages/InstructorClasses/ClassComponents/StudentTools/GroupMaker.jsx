import React, { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react'
import { flushSync } from 'react-dom'
import { useQueryClient } from '@tanstack/react-query'
import * as XLSX from 'xlsx'
import { toast } from 'sonner'
import {
    ArrowLeft,
    ArrowRightLeft,
    Check,
    Copy,
    Download,
    Eye,
    EyeOff,
    Loader2,
    Plus,
    Shuffle,
    Trash2,
    Users,
} from 'lucide-react'

import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/Components/ui/alert-dialog'
import { Badge } from '@/Components/ui/badge'
import { Button } from '@/Components/ui/button'
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu'
import { Input } from '@/Components/ui/input'
import { Label } from '@/Components/ui/label'
import { Switch } from '@/Components/ui/switch'
import { cn } from '@/Lib/Utils'

import { byName, dealPlan, groupSizes, groupsText, makeGroups, studentKey, studentName } from './groups'
import { FullScreen, SoundButton, WhoToInclude, copyToClipboard, errorText, groupsApi, groupsKey, prefersReducedMotion, useClassGroups } from './shared'
import { sounds } from './sounds'

const UNGROUPED = 'ungrouped'

// How made groups appear. Remembered on this device.
const REVEALS = [['quick', 'Quick'], ['group', 'Group by group'], ['instant', 'Instant']]
const REVEAL_KEY = 'student-tools:group-reveal'

function useReveal() {
    const [reveal, setReveal] = useState(() => {
        try {
            const saved = window.localStorage.getItem(REVEAL_KEY)
            return REVEALS.some(([value]) => value === saved) ? saved : 'quick'
        } catch {
            return 'quick'
        }
    })

    function choose(value) {
        setReveal(value)
        try {
            window.localStorage.setItem(REVEAL_KEY, value)
        } catch {
            // Private mode: the choice lasts until reload.
        }
    }

    return [reveal, choose]
}

/** A row of buttons where one is picked, like "Reveal". */
function Choice({ id, label, value, onChange, options, hideLabel = false }) {
    return (
        <div className="flex flex-col gap-1.5">
            <span className={hideLabel ? 'sr-only' : 'text-xs text-muted-foreground'} id={id}>{label}</span>
            <div role="radiogroup" aria-labelledby={id} className="inline-flex w-fit rounded-lg border bg-background p-0.5">
                {options.map(([key, text]) => (
                    <button
                        key={key}
                        type="button"
                        role="radio"
                        aria-checked={value === key}
                        onClick={() => onChange(key)}
                        className={cn(
                            'rounded-md px-3 py-1.5 text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                            value === key ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {text}
                    </button>
                ))}
            </div>
        </div>
    )
}

// A name on its way from the deck to its slot. Same text as a row, so the
// name doesn't jump when it lands.
const GHOST = 'pointer-events-none absolute whitespace-nowrap rounded-lg border border-primary/40 bg-card px-2.5 py-1 text-sm text-foreground shadow-lg'

// The blank cards under the deck's top card, back to front: how far each
// sits behind it, in px up and to the right. Tinted backs, so they show
// against the bar when the deck is shuffled.
const DECK = [6, 5, 4, 3, 2, 1]
const CARD_BACK = 'linear-gradient(hsl(var(--primary) / 0.14), hsl(var(--primary) / 0.14))'

/**
 * Shuffles the deck's cards (a riffle) in the time given: they fan out to
 * both sides from under the top card, slip back in from alternate sides,
 * back cards first, and the deck squares up at the end.
 */
function shuffleDeck(deck, duration) {
    deck?.querySelectorAll('[data-depth]').forEach((card) => {
        const depth = Number(card.dataset.depth)
        const rest = `translate(${depth}px, ${-depth}px)`

        if (depth === 0) {
            // The top card lifts a little while the rest are out.
            const lifted = 'translate(0, -2px) scale(1.03)'
            card.animate?.([
                { offset: 0, transform: rest, easing: 'ease-out' },
                { offset: 0.15, transform: lifted },
                { offset: 0.72, transform: lifted, easing: 'ease-in' },
                { offset: 0.85, transform: rest },
                { offset: 1, transform: rest },
            ], { duration })
            return
        }

        // Up and out to the side, tilted, so the fan shows above the top card.
        const side = depth % 2 ? -1 : 1
        const out = `translate(${side * (5 + depth * 1.2)}px, ${-3 - depth}px) rotate(${side * (5 + depth * 1.3)}deg)`
        const back = 0.3 + (DECK.length - depth) * 0.08
        card.animate?.([
            { offset: 0, transform: rest, easing: 'ease-out' },
            { offset: 0.15, transform: out },
            { offset: back, transform: out, easing: 'ease-in' },
            { offset: back + 0.07, transform: rest },
            { offset: 1, transform: rest },
        ], { duration })
    })
}

const blankDraft = () => ({ id: null, name: '', visible: false, groups: [] })

const draftOf = (set) => ({
    id: set.id,
    name: set.name,
    visible: set.visible_to_students,
    groups: set.groups.map((group) => ({ name: group.name, members: [...group.members] })),
})

const payload = (draft) => ({
    name: draft.name.trim(),
    visible_to_students: draft.visible,
    groups: draft.groups.map((group, index) => ({
        name: group.name.trim() || `Group ${index + 1}`,
        members: group.members,
    })),
})

const formatDate = (value) => {
    const date = value ? new Date(value) : null

    return date && !Number.isNaN(date.getTime())
        ? date.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' })
        : ''
}

function MoveMenu({ student, groups, here, onMove }) {
    return (
        <DropdownMenu modal={false}>
            <DropdownMenuTrigger asChild>
                <Button type="button" variant="ghost" size="sm" className="h-7 shrink-0 px-2 text-xs">
                    <ArrowRightLeft aria-hidden="true" className="size-3.5" />
                    Move
                    <span className="sr-only"> {studentName(student)}</span>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="z-[60] max-h-72 overflow-y-auto">
                <DropdownMenuLabel className="text-xs">Move to</DropdownMenuLabel>
                {groups.map((group, index) => (
                    <DropdownMenuItem key={index} disabled={here === index} onSelect={() => onMove(index)}>
                        {group.name.trim() || `Group ${index + 1}`}
                        <span className="ml-auto pl-3 text-xs text-muted-foreground">{group.members.length}</span>
                    </DropdownMenuItem>
                ))}
                <DropdownMenuSeparator />
                <DropdownMenuItem disabled={here === UNGROUPED} onSelect={() => onMove(UNGROUPED)}>
                    Not in a group
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    )
}

function MemberRow({ student, groups, here, onMove, landed }) {
    const row = useRef(null)

    // A name that just landed in its slot lights up for a moment. Before
    // paint, so there's no frame between the flying name and this row.
    useLayoutEffect(() => {
        if (!landed) return
        row.current?.animate?.(
            [{ backgroundColor: 'hsl(var(--primary) / 0.16)' }, { backgroundColor: 'hsl(var(--primary) / 0)' }],
            { duration: 900, easing: 'ease-out' },
        )
    }, []) // eslint-disable-line react-hooks/exhaustive-deps

    return (
        <li ref={row} className="flex min-h-9 items-center gap-2 py-1 pl-1">
            <span className="min-w-0 flex-1 truncate text-sm" title={studentName(student)}>
                {studentName(student)}
            </span>
            <MoveMenu student={student} groups={groups} here={here} onMove={(to) => onMove(studentKey(student), to)} />
        </li>
    )
}

/**
 * A group's students, A to Z. While groups are being revealed (shown is
 * set), every student has an empty slot in their place until their name
 * lands in it, so the list never reorders and the card never grows.
 */
function MemberList({ keys, byKey, groups, here, onMove, empty, shown = null, waiting = false }) {
    const members = keys.map((key) => byKey.get(key)).filter(Boolean).sort(byName)

    if (!members.length) return <p className="px-1 py-2 text-sm text-muted-foreground">{empty}</p>

    return (
        <ul className="divide-y">
            {members.map((student) => {
                const key = studentKey(student)

                return shown && !shown.has(key) ? (
                    <li key={`slot-${key}`} data-slot={key} aria-hidden="true" className="flex min-h-9 items-center py-1 pl-1">
                        <span
                            className={cn(
                                'h-7 flex-1 rounded-md border border-dashed',
                                waiting
                                    ? 'border-primary/40 bg-primary/5 motion-safe:animate-pulse'
                                    : 'border-muted-foreground/25 bg-muted/30',
                            )}
                        />
                    </li>
                ) : (
                    <MemberRow key={key} student={student} groups={groups} here={here} onMove={onMove} landed={Boolean(shown)} />
                )
            })}
        </ul>
    )
}

function Generator({ students, absences, onMake, replacing, dealing }) {
    const [mode, setMode] = useState('count')
    const [value, setValue] = useState(4)
    const [reveal, setReveal] = useReveal()
    const [skipAbsent, setSkipAbsent] = useState(true)
    const [confirm, setConfirm] = useState(false)
    const shuffleOnClose = useRef(false)

    const leaveOut = skipAbsent && absences.available ? absences.away : new Set()
    const pool = students.filter((student) => !leaveOut.has(studentKey(student)))

    // What the button will make, so "per group" needs no guessing: 34
    // students at 4 per group make 9 groups of 3–4.
    const who = `${pool.length} student${pool.length === 1 ? '' : 's'}`
    let preview = who
    if (pool.length && Number(value) >= 1) {
        const { count, smallest, largest } = groupSizes(pool.length, mode, value)
        const sizes = smallest === largest ? smallest : `${smallest}–${largest}`
        preview = `${who} into ${count} group${count === 1 ? '' : 's'} of ${sizes}`
    }

    function make() {
        const groups = makeGroups(pool, { mode, value })
        onMake(groups.map((members, index) => ({
            name: `Group ${index + 1}`,
            members: members.map(studentKey),
        })), reveal)
    }

    return (
        <section aria-labelledby="group-generator" className="flex flex-col gap-3 rounded-xl border bg-muted/20 p-3 sm:p-4">
            <h3 id="group-generator" className="text-sm font-semibold">
                {replacing ? 'Shuffle into new groups' : 'Make groups'}
            </h3>

            <div className="flex flex-wrap items-end gap-x-6 gap-y-3">
                {/* Reads as a sentence: "Make 4 groups" or "Make 4 per group". */}
                <div className="flex items-center gap-2">
                    <span className="text-sm" aria-hidden="true">Make</span>
                    <Input
                        id="group-value"
                        type="number"
                        inputMode="numeric"
                        min={1}
                        max={Math.max(1, pool.length)}
                        value={value}
                        onChange={(event) => setValue(event.target.value)}
                        aria-label={mode === 'count' ? 'Number of groups' : 'Students per group'}
                        className="h-9 w-16 text-center tabular-nums"
                    />
                    <Choice
                        id="group-mode-label"
                        label="Split by"
                        hideLabel
                        value={mode}
                        onChange={setMode}
                        options={[['count', 'groups'], ['size', 'per group']]}
                    />
                </div>

                <Choice id="group-reveal-label" label="Reveal" value={reveal} onChange={setReveal} options={REVEALS} />
            </div>

            <WhoToInclude id="group-include" hereOnly={skipAbsent} onChange={setSkipAbsent} absences={absences} students={students} />

            <div className="flex flex-wrap items-center gap-3">
                <Button
                    type="button"
                    onClick={() => {
                        // From the click, so the browser lets the reveal make sound.
                        sounds.wake()
                        if (replacing) setConfirm(true)
                        else make()
                    }}
                    disabled={dealing || !pool.length || !(Number(value) >= 1)}
                >
                    <Shuffle aria-hidden="true" className="size-4" />
                    {replacing ? 'Shuffle again' : 'Make groups'}
                </Button>
                <span className="text-sm text-muted-foreground">
                    {preview}
                    {pool.length < students.length && ' · the rest go under Not in a group'}
                </span>
            </div>

            <AlertDialog open={confirm} onOpenChange={setConfirm}>
                <AlertDialogContent
                    className="z-[70]"
                    // Shuffle once this box is gone, so the whole reveal is in
                    // view and the page has settled (its scroll lock changes
                    // the page width while it's open).
                    onCloseAutoFocus={() => {
                        if (!shuffleOnClose.current) return
                        shuffleOnClose.current = false
                        make()
                    }}
                >
                    <AlertDialogHeader>
                        <AlertDialogTitle>Shuffle into new groups?</AlertDialogTitle>
                        <AlertDialogDescription>
                            The groups below will be replaced. Nothing changes for students until you save.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            onClick={() => {
                                sounds.wake()
                                shuffleOnClose.current = true
                            }}
                        >
                            Shuffle
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </section>
    )
}

function Editor({ classId, className, draft, setDraft, saved, students, absences, onDone }) {
    const queryClient = useQueryClient()
    const [saving, setSaving] = useState(false)
    const [error, setError] = useState(null)
    const [copied, setCopied] = useState(false)
    const copiedTimer = useRef(null)
    // The groups are final when made; the reveal only shows them being dealt
    // out. { plan: from dealPlan, style, launched: how many names have left
    // the deck, shown: keys landed so far, focus: the group in the
    // spotlight, spot: its place in line, run }
    const [deal, setDeal] = useState(null)
    const [announce, setAnnounce] = useState('')
    const runs = useRef(0)
    const sayTimer = useRef(null)
    const barRef = useRef(null)
    const saveRef = useRef(null)
    const refocus = useRef(false)
    const deckRef = useRef(null)
    const gridRef = useRef(null)
    const layerRef = useRef(null)
    const dealing = deal !== null

    const byKey = useMemo(() => new Map(students.map((student) => [studentKey(student), student])), [students])
    const grouped = new Set(draft.groups.flatMap((group) => group.members))
    const ungrouped = students.map(studentKey).filter((key) => !grouped.has(key))
    const isNew = draft.id === null

    function move(key, to) {
        setDraft((now) => {
            const groups = now.groups.map((group) => ({
                ...group,
                members: group.members.filter((member) => member !== key),
            }))
            if (to !== UNGROUPED) groups[to].members.push(key)

            return { ...now, groups }
        })
    }

    // Clear the status first, so the same words twice are still read out.
    function say(text) {
        clearTimeout(sayTimer.current)
        setAnnounce('')
        sayTimer.current = setTimeout(() => setAnnounce(text), 100)
    }

    useEffect(() => () => {
        clearTimeout(sayTimer.current)
        clearTimeout(copiedTimer.current)
    }, [])

    // A group's keys A to Z, the order its rows and slots are in.
    const aToZ = (keys) => keys.map((key) => byKey.get(key)).filter(Boolean).sort(byName).map(studentKey)

    function make(groups, reveal = 'quick') {
        setDraft((now) => ({ ...now, groups }))
        // Names arrive A to Z, so each group's slots fill from the top down.
        const plan = dealPlan(groups.map((group) => aToZ(group.members)), reveal)

        if (reveal === 'instant' || prefersReducedMotion() || plan.steps.length < 2) {
            setDeal(null)
            say('Groups are ready.')
            sounds.win()
            return
        }

        runs.current += 1
        say(reveal === 'group' ? 'Revealing the groups one at a time…' : 'Dealing students into groups…')
        setDeal({ plan, style: reveal, launched: 0, shown: new Set(), focus: null, spot: 0, run: runs.current })
    }

    // Show all, or the last name landing. Show all then goes away, so the
    // keyboard moves on to Save.
    function finishDeal() {
        refocus.current = Boolean(barRef.current?.contains(document.activeElement))
        setDeal(null)
        say('Groups are ready.')
        sounds.win()
    }

    useEffect(() => {
        if (!dealing && refocus.current) {
            refocus.current = false
            saveRef.current?.focus()
        }
    }, [dealing])

    // Play the reveal: each name flies from the deck into its own slot, and
    // its group glows as it lands. Group by group lights up one group at a
    // time, shuffles the deck, and fills that group before the next. Show
    // all, leaving or a new shuffle stops it.
    useEffect(() => {
        if (!deal) return undefined

        const { plan } = deal
        const { flight } = plan
        const layer = layerRef.current
        const flights = []
        const started = performance.now()
        let nextStep = 0
        let nextFocus = 0
        let landed = 0
        let stopped = false
        let timer = null
        // Sound: each name lands with a note a step higher than the last in
        // its run (the whole deal for Quick, the group in the spotlight for
        // Group by group), and a drum roll builds while the deck is shuffled
        // for a group. The fanfare is for the last name (finishDeal).
        let run = 0
        let runLength = plan.steps.length
        let roll = null
        let plucked = -Infinity
        const cardOf = (index) => gridRef.current?.querySelector(`[data-group="${index}"]`)

        // Names fly in the page's own coordinates, not the screen's, so a
        // name still lands in its slot if the page scrolls while it's in the
        // air. The layer spans the whole page and clips anything past it.
        if (layer?.offsetParent) layer.style.height = `${layer.offsetParent.scrollHeight}px`

        // Quick deals to every group at once, so bring the groups into view.
        // Group by group scrolls to each group as its turn comes.
        const grid = gridRef.current
        if (deal.style !== 'group' && grid && grid.getBoundingClientRect().top > window.innerHeight * 0.55) {
            grid.scrollIntoView({ block: 'start' })
        }

        function land(key, card, sync = false) {
            if (stopped) return
            const show =() => setDeal((now) => now && { ...now, shown: new Set(now.shown).add(key) })
            if (sync) flushSync(show)
            else show()
            card?.animate?.(
                [{ boxShadow: '0 0 0 3px hsl(var(--primary) / 0.45)' }, { boxShadow: '0 0 0 0 hsl(var(--primary) / 0)' }],
                { duration: 450, easing: 'ease-out' },
            )
            landed += 1
            run += 1
            if (landed === plan.steps.length) {
                finishDeal()
            } else if (performance.now() - plucked > 40) {
                // Names landing together get one note, not a loud stack of the same one.
                plucked = performance.now()
                sounds.place(run - 1, runLength)
            }
        }

        // Light up the next group and scroll it into view. Its slots make it
        // full size already, so it all fits above the bar at the bottom.
        function spotlight({ group, at }, spot) {
            setDeal((now) => now && { ...now, focus: group, spot })
            const hand = plan.steps.filter((step) => step.group === group)
            run = 0
            runLength = hand.length
            // The deck is shuffled, with a drum roll, until the group's first
            // name leaves it. Both stop together as that name is dealt. The
            // last group gets whatever is left, so there's nothing to shuffle.
            const last = spot === plan.focus.length - 1
            const untilDealt = hand.length ? hand[0].at - (performance.now() - started) : 0
            if (!last && untilDealt >= 250) {
                shuffleDeck(deckRef.current, untilDealt)
                roll = { from: at, to: hand[0].at, last: -Infinity }
            }

            const card = cardOf(group)
            if (!card) return

            card.scrollIntoView({ block: 'nearest', behavior: 'smooth' })
            // A ring that spreads out from the card. Not a scale: that would
            // throw off where its slots are measured.
            card.animate?.(
                [{ boxShadow: '0 0 0 0 hsl(var(--primary) / 0.45)' }, { boxShadow: '0 0 0 14px hsl(var(--primary) / 0)' }],
                { duration: 700, easing: 'ease-out' },
            )
        }

        function launch({ key, group }) {
            // The student's own slot, wherever they are now (they may have
            // been moved since the reveal started).
            const slot = gridRef.current?.querySelector(`[data-slot="${key}"]`)
            const card = slot?.closest('[data-group]') ?? cardOf(group)
            const from = deckRef.current?.getBoundingClientRect()
            const to = slot?.getBoundingClientRect()
            const student = byKey.get(key)

            if (!layer || !from || !to || !student || typeof layer.animate !== 'function') {
                land(key, card)
                return
            }

            const base = layer.getBoundingClientRect()
            const startLeft = from.left - base.left
            const startTop = from.top - base.top
            const ghost = document.createElement('div')
            ghost.className = GHOST
            ghost.textContent = studentName(student)
            ghost.style.left = `${startLeft}px`
            ghost.style.top = `${startTop}px`
            layer.appendChild(ghost)

            // End with the name exactly where its row will show it.
            const inset = ghost.clientLeft + parseFloat(getComputedStyle(ghost).paddingLeft)
            const endLeft = to.left - base.left + parseFloat(getComputedStyle(slot).paddingLeft) - inset
            const endTop = to.top - base.top + (to.height - ghost.offsetHeight) / 2
            const animation = ghost.animate(
                [
                    { transform: 'translate(0, 0) rotate(-8deg) scale(1.08)' },
                    { transform: `translate(${endLeft - startLeft}px, ${endTop - startTop}px) rotate(0deg) scale(1)` },
                ],
                { duration: flight, easing: 'cubic-bezier(.2, .8, .2, 1)', fill: 'forwards' },
            )
            flights.push({ ghost, animation })
            animation.onfinish = () => {
                land(key, card, true)
                ghost.remove()
            }
        }

        function tick() {
            const elapsed = performance.now() - started

            while (nextFocus < plan.focus.length && plan.focus[nextFocus].at <= elapsed) {
                spotlight(plan.focus[nextFocus], nextFocus)
                nextFocus += 1
            }

            // A beat about every other tick, louder as the deal nears. It
            // runs on the same clock as the deal, so it can't outlast the shuffle.
            if (roll && elapsed < roll.to) {
                if (elapsed - roll.last >= 50) {
                    roll.last = elapsed
                    sounds.roll((elapsed - roll.from) / (roll.to - roll.from))
                }
            } else {
                roll = null
            }

            const before = nextStep
            while (nextStep < plan.steps.length && plan.steps[nextStep].at <= elapsed) launch(plan.steps[nextStep++])
            if (nextStep !== before) {
                const launched = nextStep
                setDeal((now) => now && { ...now, launched })
            }

            if (nextStep === plan.steps.length && !roll) clearInterval(timer)
        }

        timer = setInterval(tick, 30)
        tick()

        return () => {
            stopped = true
            clearInterval(timer)
            flights.forEach(({ ghost, animation }) => {
                animation.cancel()
                ghost.remove()
            })
            // Back to no height, so it never keeps the page taller than it is.
            if (layer) layer.style.height = ''
        }
    }, [deal?.run]) // eslint-disable-line react-hooks/exhaustive-deps

    function rename(index, name) {
        setDraft((now) => ({
            ...now,
            groups: now.groups.map((group, at) => (at === index ? { ...group, name } : group)),
        }))
    }

    function addGroup() {
        setDraft((now) => ({
            ...now,
            groups: [...now.groups, { name: `Group ${now.groups.length + 1}`, members: [] }],
        }))
    }

    // Its students go to Not in a group.
    function removeGroup(index) {
        setDraft((now) => ({ ...now, groups: now.groups.filter((_, at) => at !== index) }))
    }

    async function save() {
        if (!draft.name.trim()) {
            setError('Give this set a name, like “Lab groups”.')
            document.getElementById('group-set-name')?.focus()
            return
        }

        setSaving(true)
        setError(null)
        try {
            const set = isNew
                ? await groupsApi.create(classId, payload(draft))
                : await groupsApi.update(classId, draft.id, payload(draft))

            queryClient.setQueryData(groupsKey(classId), (data) => data && {
                ...data,
                sets: isNew
                    ? [set, ...data.sets.filter((item) => item.id !== set.id)]
                    : data.sets.map((item) => (item.id === set.id ? set : item)),
            })
            toast.success(isNew ? `Saved “${set.name}”.` : `Saved changes to “${set.name}”.`)
            onDone()
        } catch (failure) {
            setError(errorText(failure, 'Couldn’t save the groups. Try again.'))
        } finally {
            setSaving(false)
        }
    }

    async function remove() {
        try {
            await groupsApi.remove(classId, draft.id)
            queryClient.setQueryData(groupsKey(classId), (data) => data && {
                ...data,
                sets: data.sets.filter((item) => item.id !== draft.id),
            })
            const id = draft.id
            toast(`Deleted “${saved.name}”.`, {
                action: {
                    label: 'Undo',
                    onClick: async () => {
                        try {
                            const set = await groupsApi.restore(classId, id)
                            queryClient.setQueryData(groupsKey(classId), (data) => data && {
                                ...data,
                                sets: [set, ...data.sets.filter((item) => item.id !== set.id)]
                                    .sort((a, b) => String(b.created_at).localeCompare(String(a.created_at)) || b.id - a.id),
                            })
                        } catch (failure) {
                            toast.error(errorText(failure, 'Couldn’t bring the set back.'))
                        }
                    },
                },
            })
            onDone()
        } catch (failure) {
            setError(errorText(failure, 'Couldn’t delete the set. Try again.'))
        }
    }

    // Plain text for the class's group chat. Works without saving.
    async function copy() {
        const text = groupsText(draft.name.trim(), draft.groups, students)
        const dialog = barRef.current?.closest('[role="dialog"]') ?? document.body

        if (!(await copyToClipboard(text, dialog))) {
            toast.error('Couldn’t copy. Try Download instead.')
            return
        }

        toast.success('Copied. Paste it in your group chat.')
        setCopied(true)
        clearTimeout(copiedTimer.current)
        copiedTimer.current = setTimeout(() => setCopied(false), 2000)
    }

    function download() {
        const rows = draft.groups.flatMap((group, index) =>
            group.members.map((key) => byKey.get(key)).filter(Boolean).sort(byName).map((student) => ({
                Group: group.name.trim() || `Group ${index + 1}`,
                'ID number': student.user_id_no ?? '',
                Name: studentName(student),
            })))
        const workbook = XLSX.utils.book_new()
        const sheet = XLSX.utils.json_to_sheet(rows)
        sheet['!cols'] = [{ wch: 18 }, { wch: 14 }, { wch: 36 }]
        XLSX.utils.book_append_sheet(workbook, sheet, 'Groups')
        const safe = (value) => String(value).replace(/[\\/:*?"<>|]+/g, '-').trim()
        XLSX.writeFile(workbook, `${safe(className || 'Class')} - ${safe(draft.name.trim() || 'Groups')}.xlsx`)
    }

    const hasGroups = draft.groups.length > 0
    // Group by group: the group being revealed is outlined, the ones still
    // to come are faded.
    const spotlit = dealing && deal.style === 'group'
    const caption = spotlit && deal.focus !== null ? `Group ${deal.spot + 1} of ${deal.plan.focus.length}` : null
    const left = dealing ? deal.plan.steps.length - deal.launched : 0

    return (
        <div className="flex flex-col gap-4">
            <div className="flex flex-wrap items-end gap-4">
                <div className="flex min-w-[14rem] flex-1 flex-col gap-1.5 sm:max-w-sm">
                    <Label htmlFor="group-set-name">Name</Label>
                    <Input
                        id="group-set-name"
                        value={draft.name}
                        maxLength={100}
                        placeholder="Lab groups"
                        onChange={(event) => setDraft((now) => ({ ...now, name: event.target.value }))}
                    />
                </div>
                <div className="flex items-center gap-2 pb-2">
                    <Switch
                        id="group-set-visible"
                        checked={draft.visible}
                        onCheckedChange={(visible) => setDraft((now) => ({ ...now, visible }))}
                    />
                    <Label htmlFor="group-set-visible" className="text-sm">
                        Show to students
                        <span className="block text-xs font-normal text-muted-foreground">
                            Each student sees only their own group.
                        </span>
                    </Label>
                </div>
            </div>

            <Generator
                students={students}
                absences={absences}
                replacing={hasGroups}
                onMake={make}
                dealing={dealing}
            />

            <p role="status" className="sr-only">{announce}</p>
            <div ref={layerRef} aria-hidden="true" className="pointer-events-none absolute inset-x-0 top-0 z-[60] overflow-hidden" />

            {hasGroups && (
                <div ref={gridRef} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                    {draft.groups.map((group, index) => (
                        <section
                            key={index}
                            data-group={index}
                            aria-label={group.name || `Group ${index + 1}`}
                            className={cn(
                                'flex scroll-mb-20 scroll-mt-3 flex-col rounded-xl border bg-card p-3',
                                spotlit && 'transition-opacity duration-300',
                                // [outline-style:solid], as cn() drops a plain `outline` next to outline-2.
                                spotlit && deal.focus === index && '[outline-style:solid] outline-2 outline-offset-2 outline-primary',
                                spotlit && (deal.focus === null || index > deal.focus) && 'opacity-40',
                            )}
                        >
                            <div className="mb-1 flex items-center gap-2">
                                <Input
                                    aria-label={`Name of group ${index + 1}`}
                                    value={group.name}
                                    maxLength={100}
                                    onChange={(event) => rename(index, event.target.value)}
                                    className="h-8 flex-1 font-semibold"
                                />
                                <span className="shrink-0 text-xs tabular-nums text-muted-foreground">
                                    {dealing ? group.members.filter((key) => deal.shown.has(key)).length : group.members.length}
                                </span>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="size-8 shrink-0"
                                    title="Remove group (its students go to Not in a group)"
                                    onClick={() => removeGroup(index)}
                                    disabled={dealing}
                                >
                                    <Trash2 aria-hidden="true" className="size-4" />
                                    <span className="sr-only">Remove {group.name || `group ${index + 1}`}</span>
                                </Button>
                            </div>
                            <MemberList
                                keys={group.members}
                                byKey={byKey}
                                groups={draft.groups}
                                here={index}
                                onMove={move}
                                empty="No students yet."
                                shown={dealing ? deal.shown : null}
                                waiting={spotlit && deal.focus === index}
                            />
                        </section>
                    ))}
                    <button
                        type="button"
                        onClick={addGroup}
                        className="flex min-h-24 items-center justify-center gap-2 rounded-xl border border-dashed text-sm text-muted-foreground hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    >
                        <Plus aria-hidden="true" className="size-4" />
                        Add group
                    </button>
                </div>
            )}

            {hasGroups && (
                <section aria-labelledby="group-ungrouped" className="rounded-xl border border-dashed p-3">
                    <h3 id="group-ungrouped" className="mb-1 text-sm font-semibold">
                        Not in a group <span className="font-normal text-muted-foreground">({ungrouped.length})</span>
                    </h3>
                    <div className="sm:max-w-md">
                        <MemberList
                            keys={ungrouped}
                            byKey={byKey}
                            groups={draft.groups}
                            here={UNGROUPED}
                            onMove={move}
                            empty="Everyone is in a group."
                        />
                    </div>
                </section>
            )}

            <div ref={barRef} className="sticky bottom-0 -mx-3 flex flex-wrap items-center gap-2 border-t bg-background/95 px-3 py-3 backdrop-blur sm:-mx-5 sm:px-5">
                {dealing ? (
                    <>
                        {/* The deck the names fly out of. Its sides leave room for the cards to fan out when it's shuffled. */}
                        <div ref={deckRef} aria-hidden="true" className="relative ml-2 mr-3 h-9 w-24 shrink-0 sm:w-28">
                            {/* One card per name left, up to seven, so the deck thins out as it's dealt. */}
                            {DECK.filter((depth) => depth < left).map((depth) => (
                                <span
                                    key={depth}
                                    data-depth={depth}
                                    className="absolute inset-0 rounded-lg border border-primary/40 bg-card"
                                    style={{ transform: `translate(${depth}px, ${-depth}px)`, backgroundImage: CARD_BACK }}
                                />
                            ))}
                            <span
                                data-depth={0}
                                className={cn(
                                    'absolute inset-0 flex items-center justify-center rounded-lg border text-xs font-semibold tabular-nums',
                                    left ? 'border-primary/40 bg-card text-primary' : 'border-dashed text-muted-foreground',
                                )}
                            >
                                {left} to deal
                            </span>
                        </div>
                        {caption && (
                            <span
                                key={caption}
                                className="text-base font-semibold tabular-nums motion-safe:duration-300 motion-safe:animate-in motion-safe:fade-in motion-safe:zoom-in-90"
                            >
                                {caption}
                            </span>
                        )}
                        <Button type="button" variant="outline" className="ml-auto" onClick={finishDeal}>
                            Show all
                        </Button>
                    </>
                ) : (
                    <>
                        <Button ref={saveRef} type="button" onClick={save} disabled={saving || !hasGroups}>
                            {saving && <Loader2 aria-hidden="true" className="size-4 animate-spin" />}
                            {isNew ? 'Save groups' : 'Save changes'}
                        </Button>
                        <Button type="button" variant="outline" onClick={copy} disabled={!hasGroups}>
                            {copied ? <Check aria-hidden="true" className="size-4 text-green-600" /> : <Copy aria-hidden="true" className="size-4" />}
                            {/* One element, so the button's gap doesn't split the words. */}
                            <span>{copied ? 'Copied' : <>Copy</>}</span>
                        </Button>
                        <Button type="button" variant="outline" onClick={download} disabled={!hasGroups}>
                            <Download aria-hidden="true" className="size-4" />
                            Download
                        </Button>
                        {!isNew && (
                            <Button type="button" variant="ghost" className="ml-auto text-destructive hover:text-destructive" onClick={remove}>
                                <Trash2 aria-hidden="true" className="size-4" />
                                Delete set
                            </Button>
                        )}
                    </>
                )}
                {error && <p role="alert" className="basis-full text-sm text-destructive sm:order-first">{error}</p>}
            </div>
        </div>
    )
}

function SetList({ sets, students, onOpen, onNew }) {
    const onRoster = new Set(students.map(studentKey))

    return (
        <div className="flex flex-col gap-3">
            <div>
                <Button type="button" onClick={onNew}>
                    <Plus aria-hidden="true" className="size-4" />
                    New groups
                </Button>
            </div>

            {sets.length === 0 ? (
                <div className="flex min-h-[200px] flex-col items-center justify-center rounded-2xl border border-dashed bg-muted/20 px-6 py-10 text-center">
                    <Users aria-hidden="true" className="mb-3 size-6 text-muted-foreground" />
                    <h3 className="text-sm font-semibold">No saved groups yet</h3>
                    <p className="mt-1 max-w-xs text-sm text-muted-foreground">
                        Make groups for reporting, lab work or projects, and keep them for the term.
                    </p>
                </div>
            ) : (
                <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    {sets.map((set) => {
                        const inGroups = set.groups.reduce((total, group) => total + group.members.length, 0)
                        const out = [...onRoster].filter((key) => !set.groups.some((group) => group.members.includes(key))).length

                        return (
                            <li key={set.id}>
                                <button
                                    type="button"
                                    onClick={() => onOpen(set)}
                                    className="flex w-full flex-col gap-2 rounded-xl border bg-card p-4 text-left transition-colors hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    <div className="flex w-full items-start gap-2">
                                        <span className="min-w-0 flex-1 font-semibold [overflow-wrap:anywhere]">{set.name}</span>
                                        {set.visible_to_students ? (
                                            <Badge variant="secondary" className="shrink-0 gap-1"><Eye aria-hidden="true" className="size-3" />Shown to students</Badge>
                                        ) : (
                                            <Badge variant="outline" className="shrink-0 gap-1 text-muted-foreground"><EyeOff aria-hidden="true" className="size-3" />Hidden</Badge>
                                        )}
                                    </div>
                                    <span className="text-sm text-muted-foreground">
                                        {set.groups.length} group{set.groups.length === 1 ? '' : 's'} · {inGroups} student{inGroups === 1 ? '' : 's'}
                                        {out > 0 && <span className="text-amber-700 dark:text-amber-400"> · {out} not in a group</span>}
                                    </span>
                                    <span className="text-xs text-muted-foreground">Made {formatDate(set.created_at)}</span>
                                </button>
                            </li>
                        )
                    })}
                </ul>
            )}
        </div>
    )
}

export default function GroupMaker({ open, onClose, classId, className, absences }) {
    const { data, isLoading, isError, error, refetch } = useClassGroups(classId, open)
    const [draft, setDraft] = useState(null)
    const [saved, setSaved] = useState(null)
    const [leaving, setLeaving] = useState(null)

    const students = data?.students ?? []
    const dirty = draft !== null && JSON.stringify(payload(draft)) !== JSON.stringify(saved ? payload(saved) : payload(blankDraft()))

    const edit = (next) => {
        setDraft(next)
        setSaved(next.id === null ? null : next)
    }

    // Leaving with unsaved changes asks first.
    const leave = (then) => (dirty ? setLeaving(() => then) : then())
    const back = () => { setDraft(null); setSaved(null) }

    return (
        <FullScreen
            open={open}
            onClose={() => leave(() => { back(); onClose() })}
            title={draft ? (draft.id === null ? 'New groups' : draft.name || 'Groups') : 'Groups'}
            description={draft ? 'Move students with the Move button. Students see nothing until you save and show the set.' : 'Saved groups for this class.'}
            actions={draft && (
                <>
                    <Button type="button" variant="ghost" onClick={() => leave(back)}>
                        <ArrowLeft aria-hidden="true" className="size-4" />
                        All groups
                    </Button>
                    <SoundButton />
                </>
            )}
        >
            {isLoading ? (
                <p className="text-sm text-muted-foreground" role="status">Loading groups…</p>
            ) : isError ? (
                <div role="alert" className="flex flex-col items-start gap-2 text-sm">
                    <p className="text-destructive">{errorText(error, 'Couldn’t load the groups.')}</p>
                    <Button type="button" variant="outline" size="sm" onClick={() => refetch()}>Try again</Button>
                </div>
            ) : draft ? (
                <Editor
                    classId={classId}
                    className={className}
                    draft={draft}
                    setDraft={setDraft}
                    saved={saved}
                    students={students}
                    absences={absences}
                    onDone={back}
                />
            ) : (
                <SetList
                    sets={data?.sets ?? []}
                    students={students}
                    onOpen={(set) => edit(draftOf(set))}
                    onNew={() => edit(blankDraft())}
                />
            )}

            <AlertDialog open={leaving !== null} onOpenChange={(next) => { if (!next) setLeaving(null) }}>
                <AlertDialogContent className="z-[70]">
                    <AlertDialogHeader>
                        <AlertDialogTitle>Leave without saving?</AlertDialogTitle>
                        <AlertDialogDescription>Your changes to these groups will be lost.</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Keep editing</AlertDialogCancel>
                        <AlertDialogAction onClick={() => { const then = leaving; setLeaving(null); then?.() }}>
                            Leave
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </FullScreen>
    )
}
