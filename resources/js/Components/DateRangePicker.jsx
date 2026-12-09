import React, { useState } from 'react'
import { differenceInCalendarDays, format, isSameDay, isValid, parse } from 'date-fns'
import { CalendarIcon } from 'lucide-react'
import { Button } from '@/Components/ui/button'
import { Calendar } from '@/Components/ui/calendar'
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover'
import { useIsMobile } from '@/hooks/use-mobile'
import { cn } from '@/Lib/Utils'

// 'yyyy-MM-dd' as a local date; undefined when empty or not a date.
function toDate(value) {
    if (!value) return undefined

    const date = parse(String(value).slice(0, 10), 'yyyy-MM-dd', new Date())

    return isValid(date) ? date : undefined
}

const toValue = (date) => format(date, 'yyyy-MM-dd')

/** "Dec 1 – Dec 31, 2026"; one day: "Dec 1, 2026". */
function rangeText(from, to) {
    if (isSameDay(from, to)) return format(from, 'MMM d, yyyy')
    if (from.getFullYear() === to.getFullYear()) return `${format(from, 'MMM d')} – ${format(to, 'MMM d, yyyy')}`

    return `${format(from, 'MMM d, yyyy')} – ${format(to, 'MMM d, yyyy')}`
}

/**
 * The SIS date range field, DatePicker's sibling: an outline button showing
 * the range ("Dec 1 – Dec 31, 2026 · 31 days") that opens a calendar two
 * months wide (one on phones). Pick the first day, then the last (the same
 * day twice for one day); nothing changes until both are picked. It stays
 * open to show what was picked (picking again starts over) until you click
 * away or press Esc.
 *
 * - `from` / `to` and `onChange({ from, to })`: 'yyyy-MM-dd' text.
 * - `min` / `max`: 'yyyy-MM-dd'; days outside them can't be picked.
 * - `labelledBy`: the label's id, so screen readers hear "Dates, Dec 1 – Dec 31, 2026".
 */
export default function DateRangePicker({
    id,
    from,
    to,
    onChange,
    min,
    max,
    disabled = false,
    invalid = false,
    placeholder = 'Pick the dates',
    labelledBy,
    className,
    ...props
}) {
    const phone = useIsMobile()
    const [open, setOpen] = useState(false)
    const [month, setMonth] = useState(undefined)
    // The first day picked, waiting for the last.
    const [first, setFirst] = useState(null)
    // A range was just picked: the calendar stays open and says so.
    const [picked, setPicked] = useState(false)
    const start = toDate(from)
    const end = toDate(to)
    const complete = Boolean(start && end)
    const minDate = toDate(min)
    const maxDate = toDate(max)
    const days = complete ? differenceInCalendarDays(end, start) + 1 : 0
    const daysText = days === 1 ? '1 day' : `${days} days`

    const pick = (day) => {
        if (!day) return
        if (!first) {
            setFirst(day)
            setPicked(false)
            return
        }
        // Picked the other way round: still a range.
        const [a, b] = day < first ? [day, first] : [first, day]
        onChange({ from: toValue(a), to: toValue(b) })
        setFirst(null)
        setPicked(true)
    }

    let hint = 'Pick the first day, then the last.'
    if (first) hint = `From ${format(first, 'MMM d')}: now pick the last day.`
    else if (picked && complete) hint = `Picked ${rangeText(start, end)} (${daysText}).`

    return (
        <Popover
            open={open && !disabled}
            onOpenChange={(next) => {
                // Open on the range's first month, or the nearest allowed one.
                if (next) setMonth(start ?? (minDate && minDate > new Date() ? minDate : maxDate && maxDate < new Date() ? maxDate : new Date()))
                setFirst(null)
                setPicked(false)
                setOpen(next)
            }}
        >
            <PopoverTrigger asChild>
                <Button
                    id={id}
                    type="button"
                    variant="outline"
                    disabled={disabled}
                    aria-invalid={invalid || undefined}
                    aria-labelledby={labelledBy && id ? `${labelledBy} ${id}` : undefined}
                    className={cn(
                        'w-full justify-start gap-2 font-normal',
                        !complete && 'text-muted-foreground',
                        invalid && 'border-destructive',
                        className,
                    )}
                    {...props}
                >
                    <CalendarIcon aria-hidden="true" className="size-4 shrink-0 text-muted-foreground" />
                    <span className="min-w-0 truncate">{complete ? rangeText(start, end) : placeholder}</span>
                    {complete && (
                        <span className="ml-auto shrink-0 pl-2 text-xs text-muted-foreground">{daysText}</span>
                    )}
                </Button>
            </PopoverTrigger>
            {/* Above dialogs, which sit at z-50. */}
            <PopoverContent className="z-[60] w-auto overflow-hidden p-0" align="start">
                <Calendar
                    mode="range"
                    selected={first ? { from: first, to: undefined } : complete ? { from: start, to: end } : undefined}
                    onSelect={(_, day) => pick(day)}
                    month={month}
                    onMonthChange={setMonth}
                    numberOfMonths={phone ? 1 : 2}
                    // Side by side, the days spilling into the other month would show twice.
                    showOutsideDays={phone}
                    disabled={[minDate && { before: minDate }, maxDate && { after: maxDate }].filter(Boolean)}
                    autoFocus
                />
                <p aria-live="polite" className="border-t px-3 py-2 text-xs text-muted-foreground">
                    {hint}
                </p>
            </PopoverContent>
        </Popover>
    )
}
