import { useEffect, useRef } from 'react'
import { router, usePoll } from '@inertiajs/react'

/** Loads the page's `dashboard` prop again, for what changed in the meantime. */
export const refreshDashboard = () => router.reload({ only: ['dashboard'] })

/**
 * Keeps a dashboard current while it stays open: every few minutes, and right away on coming
 * back to its tab after a while.
 */
export function useFreshDashboard() {
    usePoll(3 * 60 * 1000, { only: ['dashboard'] })
    const hiddenAt = useRef(null)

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
