import { useSyncExternalStore } from 'react'

// Desktop notifications for the class timer, for when time's up and the
// instructor is in another tab or app. Off until they turn it on (which
// asks the browser), and remembered on this device.

const KEY = 'student-tools:timer-notify'
let wanted = null
const listeners = new Set()
let watching = false

// Browsers allow them only on HTTPS (or localhost). Android's browsers only
// show them from a service worker, so the timer leaves them out there.
function supported() {
    return typeof window !== 'undefined'
        && 'Notification' in window
        && window.isSecureContext
        && !/Android/i.test(window.navigator.userAgent)
}

function isWanted() {
    if (wanted === null) {
        try {
            wanted = window.localStorage.getItem(KEY) === 'on'
        } catch {
            wanted = false
        }
    }
    return wanted
}

function save(value) {
    wanted = value
    try {
        window.localStorage.setItem(KEY, value ? 'on' : 'off')
    } catch {
        // Private mode: the choice lasts until reload.
    }
    emit()
}

function emit() {
    listeners.forEach((listener) => listener())
}

/** unsupported, blocked (in the browser's settings), on or off. */
function status() {
    if (!supported()) return 'unsupported'
    if (window.Notification.permission === 'denied') return 'blocked'
    return isWanted() && window.Notification.permission === 'granted' ? 'on' : 'off'
}

function subscribe(listener) {
    listeners.add(listener)
    // Notice the permission changing in the browser's settings too.
    if (!watching && supported()) {
        watching = true
        window.navigator.permissions?.query({ name: 'notifications' })
            .then((permission) => {
                permission.onchange = emit
            })
            .catch(() => {})
    }
    return () => listeners.delete(listener)
}

/** Whether the timer notifies, and a toggle that asks the browser the first time. */
export function useNotifySetting() {
    const state = useSyncExternalStore(subscribe, status)

    async function toggle() {
        if (state === 'on') {
            save(false)
            return
        }
        if (state !== 'off') return

        let permission = window.Notification.permission
        if (permission === 'default') {
            try {
                // Older Safari takes a callback and returns nothing.
                permission = await new Promise((resolve) => {
                    const asked = window.Notification.requestPermission(resolve)
                    if (asked) asked.then(resolve, () => resolve('default'))
                })
            } catch {
                permission = 'default'
            }
        }
        if (permission === 'granted') save(true)
        else emit()
    }

    return [state, toggle]
}

/**
 * Shows a notification if they're on and allowed. onClick runs when it's
 * clicked, after bringing this tab forward. Returns it (to close it once
 * it's no longer news), or null.
 */
export function notify({ title, body, tag, onClick }) {
    if (status() !== 'on') return null

    try {
        const notice = new window.Notification(title, { body, tag, icon: '/logo.png' })
        notice.onclick = () => {
            window.focus()
            notice.close()
            onClick?.()
        }
        return notice
    } catch {
        return null
    }
}
