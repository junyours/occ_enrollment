// What the parts of the registrar's grade upload panel share.

export const LABEL = { midterm: 'Midterm', final: 'Final' }

// "Fri, Dec 5, 2026, 5:00 PM", in school time.
export function formatWhen(iso, timeZone) {
    return new Intl.DateTimeFormat('en-PH', {
        timeZone, weekday: 'short', month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit',
    }).format(new Date(iso))
}

// ISO time → { date: 'yyyy-MM-dd', time: 'HH:mm' } in school time.
export function toParts(iso, timeZone) {
    if (!iso) return { date: '', time: '' }
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
    }).formatToParts(new Date(iso))
    const part = (type) => parts.find((entry) => entry.type === type)?.value

    return { date: `${part('year')}-${part('month')}-${part('day')}`, time: `${part('hour')}:${part('minute')}` }
}

export function errorText(error) {
    const data = error?.response?.data
    return Object.values(data?.errors ?? {}).flat()[0] || data?.message || 'Couldn’t save. Please try again.'
}
