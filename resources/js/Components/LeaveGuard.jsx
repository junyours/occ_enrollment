import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import {
    AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter,
    AlertDialogHeader, AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { buttonVariants } from '@/Components/ui/button';

/**
 * While `when` is true, asks before someone leaves the page by a link or the Back button, so
 * nothing unsaved is lost without a word. Its content says what that is. When they close the
 * tab, the browser asks in its own words.
 */
export default function LeaveGuard({ when, children }) {
    // Goes on to where they were heading.
    const [goOn, setGoOn] = useState(null);
    const mayLeave = useRef(false);

    useEffect(() => {
        if (!when) return;

        const warn = (event) => {
            if (!mayLeave.current) event.preventDefault();
        };
        const stopBack = (event) => {
            if (mayLeave.current || event.navigationType !== 'traverse' || !event.cancelable) return;
            event.preventDefault();
            const { key } = event.destination;
            setGoOn(() => () => window.navigation.traverseTo(key));
        };
        const letLinksGo = router.on('before', ({ detail: { visit } }) => {
            if (mayLeave.current || visit.prefetch) return;
            setGoOn(() => () => router.visit(visit.url, visit));
            return false;
        });
        window.addEventListener('beforeunload', warn);
        // Inertia hears of the Back button before any page does. Older browsers can't stop it.
        window.navigation?.addEventListener('navigate', stopBack);

        return () => {
            letLinksGo();
            window.removeEventListener('beforeunload', warn);
            window.navigation?.removeEventListener('navigate', stopBack);
        };
    }, [when]);

    return (
        <AlertDialog open={goOn !== null} onOpenChange={(open) => !open && setGoOn(null)}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>Leave without saving?</AlertDialogTitle>
                    <AlertDialogDescription>{children}</AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Stay here</AlertDialogCancel>
                    <AlertDialogAction
                        className={buttonVariants({ variant: 'destructive' })}
                        onClick={() => {
                            mayLeave.current = true;
                            goOn();
                        }}
                    >
                        Leave
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
