import { useEffect, useRef, useState } from 'react';
import { X } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Drawer, DrawerClose, DrawerContent, DrawerDescription, DrawerHeader, DrawerTitle, DrawerTrigger } from '@/Components/ui/drawer';
import { useIsMobile } from '@/hooks/use-mobile';
import { cn } from '@/Lib/Utils';

/**
 * A panel beside the page, for a list or for settings: from the right on a computer, from the bottom
 * on a phone. What is in it scrolls by itself (`min-h-0 flex-1 overflow-y-auto`).
 *
 * - `trigger`: the button that opens it, if the panel has one of its own.
 * - `onOpenChange`: gives back `false` to stay open, for example while something is not saved.
 * - `badge`: beside the title.
 * - `start`: before the title, such as somebody's initials.
 */
export function SidePanel({ open, onOpenChange, trigger, start, title, badge, description, className, children }) {
    const isMobile = useIsMobile();
    const body = useRef(null);
    const lastFocused = useRef(null);
    const pressedWithAnother = useRef(false);
    // Starts closed, because a drawer that is open from its first moment doesn't slide in.
    const [hasStarted, setHasStarted] = useState(false);
    useEffect(() => setHasStarted(true), []);

    // The windows and calendars that open from here lie on top of the drawer, not inside it. Closing
    // one of them must not close the drawer too. A click that closes one has already done so when the
    // drawer hears of it, so this looks when the mouse goes down.
    useEffect(() => {
        if (!open) return undefined;
        const look = () => {
            pressedWithAnother.current = Boolean(document.querySelector(
                '[data-radix-popper-content-wrapper], [role="dialog"][data-state="open"], [role="alertdialog"][data-state="open"]',
            ));
        };
        // Their focus is lost when they close, and Tab would go on in the page behind the drawer.
        const goBack = (event) => {
            if (event.key !== 'Tab' || document.activeElement !== document.body) return;
            event.preventDefault();
            (lastFocused.current?.isConnected ? lastFocused.current : body.current)?.focus();
        };
        document.addEventListener('pointerdown', look, true);
        document.addEventListener('keydown', goBack, true);

        return () => {
            document.removeEventListener('pointerdown', look, true);
            document.removeEventListener('keydown', goBack, true);
        };
    }, [open]);

    const isForAnother = ({ reason, event }) => (
        reason === 'focus-out'
        || (reason === 'escape-key' && event.defaultPrevented)
        || (reason === 'outside-press' && pressedWithAnother.current)
    );

    return (
        <Drawer
            open={open && hasStarted}
            swipeDirection={isMobile ? 'down' : 'right'}
            showSwipeHandle={isMobile}
            onOpenChange={(next, details) => {
                if ((!next && isForAnother(details)) || onOpenChange(next) === false) details.cancel();
            }}
        >
            {trigger && <DrawerTrigger render={trigger} />}
            <DrawerContent
                // Starts on what is in it, or the Close button would be ringed right away.
                initialFocus={body}
                className={cn('data-[swipe-axis=y]:h-[92dvh] data-[swipe-axis=y]:max-h-[92dvh]', className)}
            >
                <DrawerHeader className="flex-row items-start justify-between gap-3 border-b px-5 pb-4 pt-4 text-left group-data-[swipe-axis=y]/drawer-popup:text-left sm:px-6">
                    <div className="flex min-w-0 items-center gap-3.5">
                        {start}
                        <div className="min-w-0">
                            <div className="flex items-center gap-2.5">
                                <DrawerTitle className="text-xl font-semibold">{title}</DrawerTitle>
                                {badge}
                            </div>
                            <DrawerDescription>{description}</DrawerDescription>
                        </div>
                    </div>
                    <DrawerClose render={<Button type="button" variant="ghost" size="icon" aria-label="Close" className="-mr-2 shrink-0" />}>
                        <X className="size-4" aria-hidden="true" />
                    </DrawerClose>
                </DrawerHeader>
                <div
                    ref={body}
                    tabIndex={-1}
                    className="flex min-h-0 flex-1 flex-col focus:outline-none"
                    onFocus={({ target }) => { if (body.current.contains(target)) lastFocused.current = target; }}
                >
                    {children}
                </div>
            </DrawerContent>
        </Drawer>
    );
}
