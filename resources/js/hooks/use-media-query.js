import { useCallback, useSyncExternalStore } from 'react';

// Whether a CSS media query matches right now, e.g. '(min-width: 1024px)'.
export function useMediaQuery(query) {
    const subscribe = useCallback((onChange) => {
        const list = window.matchMedia(query);
        list.addEventListener('change', onChange);
        return () => list.removeEventListener('change', onChange);
    }, [query]);

    return useSyncExternalStore(subscribe, () => window.matchMedia(query).matches, () => false);
}
