import { useEffect, useRef } from 'react'
import { router, usePage, usePoll } from '@inertiajs/react'

/** Loads the page's `dashboard` prop again, for what changed in the meantime. */
export const refreshDashboard = () => router.reload({ only: ['dashboard'] })

// When the newest copy that was shown was made.
let newest = ''

/**
 * Keeps a dashboard current while it stays open: every few minutes, and right away on coming
 * back to its tab after a while, or to the page with the browser's Back button.
 */
export function useFreshDashboard() {
    const { now } = usePage().props.dashboard
    usePoll(3 * 60 * 1000, { only: ['dashboard'] })
    const hiddenAt = useRef(null)

    // Back brings the copy from before, which still asks for what was just done.
    useEffect(() => { if (now <= newest) refreshDashboard() }, [])
    useEffect(() => { newest = now }, [now])

    useEffect(() => {
        const onChange = () => {
            if (document.visibilityState === 'hidden') {
                hiddenAt.current = Date.now()
                return
            }

            if (hiddenAt.current && Date.now() - hiddenAt.current > 60 * 1000) refreshDashboard()

            hiddenAt.current = null
        }

        document.addEventListener('visibilitychange', onChange)

        return () => document.removeEventListener('visibilitychange', onChange)
    }, [])
}
