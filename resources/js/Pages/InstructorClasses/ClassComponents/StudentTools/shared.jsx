import React from 'react'
import axios from 'axios'
import * as DialogPrimitive from '@radix-ui/react-dialog'
import { useQuery } from '@tanstack/react-query'
import { Volume2, VolumeX, X } from 'lucide-react'

import { Button } from '@/Components/ui/button'
import { cn } from '@/Lib/Utils'

import { sounds, useSoundSetting } from './sounds'

const config = { headers: { Accept: 'application/json' }, timeout: 20000 }
const base = (classId) => `/classes/${encodeURIComponent(classId)}/groups`

export const groupsApi = {
    async list(classId, signal) {
        return (await axios.get(base(classId), { ...config, signal })).data
    },
    async create(classId, values) {
        return (await axios.post(base(classId), values, config)).data.set
    },
    async update(classId, id, values) {
        return (await axios.put(`${base(classId)}/${id}`, values, config)).data.set
    },
    async remove(classId, id) {
        await axios.delete(`${base(classId)}/${id}`, config)
    },
    async restore(classId, id) {
        return (await axios.post(`${base(classId)}/${id}/restore`, {}, config)).data.set
    },
}

export const groupsKey = (classId) => ['class-groups', classId]

/** True when the device asks for less motion: the tools then skip their animations. */
export const prefersReducedMotion = () =>
    typeof window !== 'undefined'
    && Boolean(window.matchMedia?.('(prefers-reduced-motion: reduce)').matches)

/** The class's groupable roster and saved sets. */
export function useClassGroups(classId, enabled = true) {
    return useQuery({
        queryKey: groupsKey(classId),
        queryFn: ({ signal }) => groupsApi.list(classId, signal),
        enabled: Boolean(classId) && enabled,
        staleTime: 30_000,
    })
}

export function errorText(error, fallback = 'Something went wrong. Try again.') {
    const data = error?.response?.data
    const first = data?.errors && Object.values(data.errors).flat()[0]

    return first || data?.message || (error?.code === 'ERR_NETWORK' ? 'You’re offline. Connect and try again.' : fallback)
}

/**
 * Copy text to the clipboard. Resolves true when it worked. Sites without
 * HTTPS have no clipboard API, so this falls back to copying from a hidden
 * text box, put inside `within` (the open dialog): a dialog won't let focus
 * leave it, so a box elsewhere couldn't be selected.
 */
export async function copyToClipboard(text, within = document.body) {
    try {
        if (window.isSecureContext && navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(text)
            return true
        }
    } catch {
        // Blocked: try the fallback.
    }

    const box = document.createElement('textarea')
    const before = document.activeElement
    box.value = text
    box.readOnly = true
    box.style.cssText = 'position:fixed;top:0;left:0;width:1px;height:1px;opacity:0;pointer-events:none'
    within.appendChild(box)
    box.focus({ preventScroll: true })
    box.select()

    let copied = false
    try {
        copied = document.execCommand('copy')
    } catch {
        copied = false
    }

    box.remove()
    before?.focus?.({ preventScroll: true })
    return copied
}

/** A tool filling the screen, so it also works on a projector. */
export function FullScreen({ open, onClose, title, description, actions, onEscapeKeyDown, onOpenAutoFocus, onKeyDown, children }) {
    return (
        <DialogPrimitive.Root open={open} onOpenChange={(next) => { if (!next) onClose() }}>
            <DialogPrimitive.Portal>
                <DialogPrimitive.Content
                    className="fixed inset-0 z-50 flex flex-col gap-4 overflow-y-auto bg-background p-3 text-foreground focus:outline-none sm:p-5"
                    onInteractOutside={(event) => event.preventDefault()}
                    onEscapeKeyDown={onEscapeKeyDown}
                    onOpenAutoFocus={onOpenAutoFocus}
                    onKeyDown={onKeyDown}
                >
                    <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                        <div className="min-w-0">
                            <DialogPrimitive.Title className="text-lg font-semibold">{title}</DialogPrimitive.Title>
                            <DialogPrimitive.Description className="text-sm text-muted-foreground">
                                {description}
                            </DialogPrimitive.Description>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            {actions}
                            <Button type="button" variant="outline" onClick={onClose}>
                                <X aria-hidden="true" className="size-4" />
                                Close
                            </Button>
                        </div>
                    </div>

                    {children}
                </DialogPrimitive.Content>
            </DialogPrimitive.Portal>
        </DialogPrimitive.Root>
    )
}

/** Sound on or off, for the picker and the groups alike. */
export function SoundButton() {
    const [on, toggle] = useSoundSetting()

    return (
        <Button
            type="button"
            variant="ghost"
            aria-pressed={on}
            title={on ? 'Sound is on' : 'Sound is off'}
            className={cn(!on && 'text-muted-foreground')}
            // Turning it on plays a tick, to check the speakers.
            onClick={() => {
                if (toggle()) sounds.tick(0.6)
            }}
        >
            {on ? <Volume2 aria-hidden="true" className="size-4" /> : <VolumeX aria-hidden="true" className="size-4" />}
            Sound
        </Button>
    )
}

/**
 * Who the picker or groups draw from: the students here today (Absent and
 * Excused left out; the default) or the whole class. "Here today" needs
 * today's attendance; without it, everyone is included. The choice only
 * shows when someone is away; otherwise it's just a note.
 */
export function WhoToInclude({ id, hereOnly, onChange, absences, students, disabled = false }) {
    const total = students.length
    const away = students.filter((student) => absences.away.has(student.student_subject_id)).length
    const useToday = hereOnly && absences.available
    const options = [
        { value: true, label: 'Here today', count: absences.available ? total - away : null, disabled: !absences.available },
        { value: false, label: 'All students', count: total, disabled: false },
    ]

    let note = absences.note
    if (absences.available && useToday && away > 0) {
        note = `${away} absent or excused left out. Late students are included.`
    } else if (absences.available && !useToday && away > 0) {
        note = `Including the ${away} absent or excused today.`
    }

    // With nobody away (or no attendance yet) both choices are the same
    // students, so just say who's in.
    if (!absences.available || away === 0) {
        return note ? <p className="text-xs text-muted-foreground">{note}</p> : null
    }

    return (
        <div className="flex flex-col gap-1.5">
            <span className="text-xs text-muted-foreground" id={`${id}-label`}>Include</span>
            <div role="radiogroup" aria-labelledby={`${id}-label`} className="inline-flex w-fit rounded-lg border bg-background p-0.5">
                {options.map((option) => {
                    const selected = useToday === option.value

                    return (
                        <button
                            key={option.label}
                            type="button"
                            role="radio"
                            aria-checked={selected}
                            disabled={option.disabled || disabled}
                            onClick={() => onChange(option.value)}
                            className={cn(
                                'rounded-md px-3 py-1.5 text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50',
                                selected ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {option.label}
                            {option.count !== null && <span className="ml-1 tabular-nums opacity-80">({option.count})</span>}
                        </button>
                    )
                })}
            </div>
            {note && <p className="text-xs text-muted-foreground">{note}</p>}
        </div>
    )
}
