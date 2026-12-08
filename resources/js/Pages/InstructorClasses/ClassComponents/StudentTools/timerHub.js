// What the class page's timer (ClassTimer) and the watcher on every other
// page (ClassTimerWatcher) share: whether the full-screen timer is open,
// which classes have their own timer page open (so the watcher leaves those
// to it), whether this tab is the one that sounds the alarm for the rest,
// and the corner where their pills stack.

// Whether the full-screen timer is open. Shared, so the Tools card on the
// Students tab can open the timer, which lives on the class page itself.
let shown = false
const shownListeners = new Set()

export function subscribeShown(listener) {
    shownListeners.add(listener)
    return () => shownListeners.delete(listener)
}

export const isShown = () => shown

export function setShown(value) {
    shown = value
    shownListeners.forEach((listener) => listener())
}

/** Opens the class timer, from the Tools card. */
export function openClassTimer() {
    setShown(true)
}

// Saved per class on this device. The watcher reads every class's.
export const TIMER_PREFIX = 'student-tools:timer:'
export const storageKey = (classId) => `${TIMER_PREFIX}${classId}`
// Added to a class page's link to open its timer on arrival.
export const OPEN_PARAM = 'timer'

const locks = () => (typeof navigator !== 'undefined' ? navigator.locks : undefined)
const classLock = (classId) => `class-timer:${classId}`

// Classes whose timer page is open in this tab.
const here = new Set()

/**
 * Marks a class's timer page as open, in this tab and (with Web Locks) for
 * other tabs too. Returns the function that unmarks it.
 */
export function holdClass(classId) {
    here.add(String(classId))
    const controller = new AbortController()
    let release = null
    locks()?.request(classLock(classId), { signal: controller.signal }, () => new Promise((resolve) => {
        release = resolve
    })).catch(() => {})

    return () => {
        here.delete(String(classId))
        controller.abort()
        release?.()
    }
}

/** Whether a class's timer page is open in this tab. */
export const heldHere = (classId) => here.has(String(classId))

/** The classes whose timer page is open in any tab (this one included). */
export async function heldAnywhere() {
    const held = new Set(here)
    try {
        const state = await locks()?.query()
        state?.held?.forEach(({ name }) => {
            if (name?.startsWith('class-timer:') && name !== WATCH_LOCK) held.add(name.slice('class-timer:'.length))
        })
    } catch {
        // No Web Locks: only this tab is known.
    }
    return held
}

const WATCH_LOCK = 'class-timer:watcher'

/**
 * Asks to be the one tab that sounds timers for pages that aren't their
 * class's own: onGranted runs once this tab is (at once with no other tab,
 * or when that tab closes). Without Web Locks every tab is. Returns the
 * function that gives it up.
 */
export function becomeWatcher(onGranted) {
    if (!locks()) {
        onGranted()
        return () => {}
    }

    const controller = new AbortController()
    let release = null
    locks().request(WATCH_LOCK, { signal: controller.signal }, () => {
        onGranted()
        return new Promise((resolve) => {
            release = resolve
        })
    }).catch(() => {})

    return () => {
        controller.abort()
        release?.()
    }
}

/**
 * The bottom-right corner where timer pills stack: the open class's at the
 * bottom, other classes' above it.
 */
export function timerDock() {
    let dock = document.getElementById('class-timer-dock')
    if (!dock) {
        dock = document.createElement('div')
        dock.id = 'class-timer-dock'
        dock.className = 'pointer-events-none fixed bottom-[calc(1rem+var(--bottom-bar,0px))] right-4 z-40 flex max-w-[calc(100vw-2rem)] flex-col items-end gap-2 [&>*]:pointer-events-auto'
        document.body.appendChild(dock)
    }
    return dock
}
