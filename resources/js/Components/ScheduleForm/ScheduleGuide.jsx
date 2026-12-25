import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import * as DialogPrimitive from '@radix-ui/react-dialog';
import { X } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { cn } from '@/Lib/Utils';
import { cardPlace, spotOf } from './guideSteps';
import { isolate } from './isolate';
import { BARS, BLOCKS, MESSAGES } from './tones';

const partsOf = (target) => [...document.querySelectorAll(`[data-guide="${target}"]`)];

// What the colors mean, as [color, name, text].
const Rows = ({ look, rows }) => (
    <ul className="space-y-1.5">
        {rows.map(([tone, name, text]) => (
            <li key={tone} className="flex gap-2">
                {look !== 'words' && (
                    <span aria-hidden="true" className={cn('mt-0.5 h-4 w-6 shrink-0 rounded-sm', (look === 'bars' ? BARS : BLOCKS)[tone])} />
                )}
                <span>
                    <span className={cn('font-medium', look === 'words' && MESSAGES[tone])}>{name}{text && ':'}</span> {text}
                </span>
            </li>
        ))}
    </ul>
);

/**
 * Shows how the schedule form works, on the form itself: it lights up one part at a time
 * with a card beside it. Some parts can be tried meanwhile, and the rest of the page waits
 * until the guide ends. `steps` come from `guideSteps` and may change while it is open.
 */
export default function ScheduleGuide({ steps, scrollTo, onEnd, onClosed }) {
    const card = useRef(null);
    const next = useRef(null);
    const [chosen, setChosen] = useState(0);
    // Where the light and the card are in the window.
    const [places, setPlaces] = useState(null);
    // Only on the way to another step: while the page scrolls, the light must keep up with it.
    const [slides, setSlides] = useState(false);

    const number = Math.min(chosen, steps.length - 1);
    const isLast = number === steps.length - 1;
    const { target, title, look, rows, text, note, sides, isUsable } = steps[number];
    // Other steps mean another layout: a small window, or in or out of full screen.
    const layout = steps.map((step) => step.target).join();

    const go = (to) => {
        setChosen(to);
        setSlides(true);
    };

    useEffect(() => {
        if (!slides) return;

        const timer = setTimeout(() => setSlides(false), 250);
        return () => clearTimeout(timer);
    }, [slides, number]);

    useLayoutEffect(() => {
        partsOf(target)[0]?.scrollIntoView({ block: scrollTo, behavior: 'instant' });
    }, [target, scrollTo]);

    // Not a layout effect: when the full screen ends, it first makes the page usable again.
    useEffect(() => {
        const parts = partsOf(target);
        if (parts.length === 0) return;

        const undo = isolate(parts);
        parts.forEach((part) => { part.inert = !isUsable; });

        return () => {
            undo();
            parts.forEach((part) => { part.inert = false; });
        };
    }, [target, isUsable, layout]);

    // The parts move when the page scrolls, the window changes or something is tried.
    useLayoutEffect(() => {
        let frame;

        const follow = () => {
            const parts = partsOf(target);

            if (parts.length > 0) {
                const view = { width: document.documentElement.clientWidth, height: window.innerHeight };
                const spot = spotOf(parts.map((part) => part.getBoundingClientRect()), view);
                const size = { width: card.current.offsetWidth, height: card.current.offsetHeight };
                const now = { spot, card: cardPlace(spot, size, view, sides) };
                setPlaces((before) => (JSON.stringify(before) === JSON.stringify(now) ? before : now));
            }
            frame = requestAnimationFrame(follow);
        };
        follow();

        return () => cancelAnimationFrame(frame);
    }, [target, sides.join()]);

    const sliding = slides && 'transition-[left,top,width,height] duration-200 motion-reduce:transition-none';

    return createPortal(
        <DialogPrimitive.Root open modal={false} onOpenChange={onEnd}>
            <div
                aria-hidden="true"
                style={places?.spot}
                className={cn(
                    'pointer-events-none fixed z-50 rounded-lg shadow-[0_0_0_200vmax_rgb(0_0_0/0.5)] ring-2 ring-primary dark:shadow-[0_0_0_200vmax_rgb(0_0_0/0.7)]',
                    sliding,
                )}
            />

            <DialogPrimitive.Content
                ref={card}
                data-guide-card
                style={places?.card}
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    next.current.focus({ preventScroll: true });
                }}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    onClosed();
                }}
                // Trying something on the form does not end the guide.
                onInteractOutside={(event) => event.preventDefault()}
                className={cn(
                    'fixed z-50 max-h-[calc(100dvh-1rem)] w-[calc(100vw-2rem)] max-w-xs overflow-y-auto rounded-lg border bg-popover p-4 text-sm text-popover-foreground shadow-lg outline-none sm:w-[15.5rem]',
                    sliding,
                )}
            >
                {/* Lets the Tab key go on to the lit part, where the dialog would keep it in the card. */}
                <div className="space-y-3" onKeyDown={(event) => event.key === 'Tab' && event.stopPropagation()}>
                    <div className="flex items-center justify-between text-xs text-muted-foreground">
                        {number + 1} of {steps.length}
                        <DialogPrimitive.Close aria-label="Close the guide" className="-m-2 rounded-md p-2 outline-none hover:text-foreground focus-visible:ring-1 focus-visible:ring-ring">
                            <X className="size-4" aria-hidden="true" />
                        </DialogPrimitive.Close>
                    </div>

                    <div aria-live="polite" className="space-y-2">
                        <DialogPrimitive.Title className="text-base font-semibold leading-tight">{title}</DialogPrimitive.Title>
                        <DialogPrimitive.Description asChild>
                            <div className="space-y-2">
                                {look === 'blocks' && <Rows look={look} rows={rows} />}
                                {text.map((sentence) => <p key={sentence}>{sentence}</p>)}
                                {rows && look !== 'blocks' && <Rows look={look} rows={rows} />}
                                {note && <p className="border-t pt-2 text-xs text-muted-foreground">{note}</p>}
                            </div>
                        </DialogPrimitive.Description>
                    </div>

                    <div className="flex justify-end gap-2">
                        {number > 0 && <Button type="button" variant="outline" size="sm" className="max-sm:h-11 max-sm:flex-1" onClick={() => go(number - 1)}>Back</Button>}
                        <Button ref={next} type="button" size="sm" className="max-sm:h-11 max-sm:flex-1" onClick={() => (isLast ? onEnd() : go(number + 1))}>
                            {isLast ? 'Done' : 'Next'}
                        </Button>
                    </div>
                </div>
            </DialogPrimitive.Content>
        </DialogPrimitive.Root>,
        document.body,
    );
}
