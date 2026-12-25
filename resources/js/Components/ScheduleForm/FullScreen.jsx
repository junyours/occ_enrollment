import { useEffect, useRef } from 'react';
import { cn } from '@/Lib/Utils';
import { isolate } from './isolate';

let isWanted = false;

// Without the tabs and bars of the browser and the computer around it.
async function fillMonitor() {
    isWanted = true;
    if (document.fullscreenElement) return;

    try {
        await document.documentElement.requestFullscreen();
        if (!isWanted) leaveMonitor();
        // Where the browser allows it, Esc comes here first, so it can close just an open list.
        await navigator.keyboard?.lock?.(['Escape']);
    } catch {
        // Not possible here: the form still fills the window.
    }
}

// The next schedule opens as a new form, which takes over before the timeout.
function leaveMonitor() {
    isWanted = false;
    setTimeout(() => {
        if (isWanted || !document.fullscreenElement) return;
        navigator.keyboard?.unlock?.();
        document.exitFullscreen().catch(() => {});
    });
}

/**
 * Its content in its place on the page or, when `on`, over the whole monitor with
 * `side` next to it. The content stays mounted, so nothing typed in it is lost.
 * `onLeave` runs when the browser ended the full screen by itself (F11, holding Esc).
 */
export default function FullScreen({ on, label, side, onEscape, onLeave, children }) {
    const box = useRef(null);
    const handlers = useRef();
    handlers.current = { onEscape, onLeave };

    useEffect(() => {
        if (!on) return;

        // The page behind can't be scrolled or reached with the Tab key.
        const giveBack = isolate([box.current]);
        const { overflow } = document.body.style;
        document.body.style.overflow = 'hidden';

        // An open list or menu closes first, and marks the key as used.
        const pressed = (event) => {
            if (event.key === 'Escape' && !event.defaultPrevented) handlers.current.onEscape();
        };
        const changed = () => {
            if (!document.fullscreenElement) handlers.current.onLeave();
        };
        document.addEventListener('keydown', pressed);
        document.addEventListener('fullscreenchange', changed);
        fillMonitor();

        return () => {
            giveBack();
            document.body.style.overflow = overflow;
            document.removeEventListener('keydown', pressed);
            document.removeEventListener('fullscreenchange', changed);
            leaveMonitor();
        };
    }, [on]);

    return (
        <div
            ref={box}
            {...(on && { role: 'dialog', 'aria-modal': true, 'aria-label': label })}
            className={cn(on && 'fixed inset-0 z-50 !m-0 flex bg-background')}
        >
            {on && side}
            <div className={cn(on && 'min-w-0 flex-1 overflow-y-auto')}>{children}</div>
        </div>
    );
}
