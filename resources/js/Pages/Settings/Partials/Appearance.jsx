import React, { useId } from 'react';
import { Check, Moon, Palette, PartyPopper, Sun } from 'lucide-react';

import { cn } from '@/Lib/Utils';
import { COLOR_THEMES, DARK_ACCENTS, DARK_LOOK, THEME_LOOKS, useTheme } from '@/Components/theme-provider';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Switch } from '@/Components/ui/switch';
import { useSeasonalTouches } from '@/Components/Season/season';

// A small drawing of a page in a theme: its background, a header line, a
// button in its colour and two lines of text.
function Preview({ look }) {
    return (
        <span
            aria-hidden="true"
            className="block h-20 overflow-hidden rounded-md border border-black/10 dark:border-white/15"
            style={{ background: look.page }}
        >
            <span className="block h-3 border-b border-black/5" style={{ background: look.page, filter: 'brightness(0.97)' }} />
            <span className="flex items-center gap-1.5 px-2.5 pt-2.5">
                <span className="h-3 w-9 rounded-full" style={{ background: look.accent }} />
                <span className="h-1.5 w-7 rounded-full opacity-30" style={{ background: look.accent }} />
            </span>
            <span className="mt-2 block space-y-1 px-2.5">
                <span className="block h-1.5 w-4/5 rounded-full bg-gray-400/40" />
                <span className="block h-1.5 w-3/5 rounded-full bg-gray-400/40" />
            </span>
        </span>
    );
}

// A choice drawn as a card: a radio under the hood, for keyboards and screen readers.
function Choice({ name, value, checked, onChange, look, label, icon: Icon }) {
    return (
        <label className="group relative block cursor-pointer">
            <input
                type="radio"
                name={name}
                value={value}
                checked={checked}
                onChange={() => onChange(value)}
                className="peer sr-only"
            />
            <span
                className={cn(
                    'block rounded-xl border bg-card p-2 transition-colors group-hover:bg-muted/50',
                    'peer-focus-visible:ring-2 peer-focus-visible:ring-ring peer-focus-visible:ring-offset-2 peer-focus-visible:ring-offset-background',
                    checked ? 'border-primary ring-1 ring-primary' : 'border-border',
                )}
            >
                <Preview look={look} />
                <span className="mt-2 flex items-center gap-2 px-0.5 text-sm font-medium">
                    {Icon && <Icon aria-hidden="true" className="size-4 text-muted-foreground" />}
                    <span className="flex-1">{label}</span>
                    {checked && <Check aria-hidden="true" className="size-4 text-primary" />}
                </span>
            </span>
        </label>
    );
}

// A colour theme's look in light or dark mode.
const lookOf = (color, dark) => (dark
    ? { page: DARK_LOOK.page, accent: DARK_ACCENTS[color] ?? DARK_ACCENTS.light }
    : THEME_LOOKS[color] ?? THEME_LOOKS.light);

/**
 * How the app looks: light or dark, and the colour theme, used in both.
 * Saved on this device (theme-provider), so each browser keeps its own.
 */
export default function Appearance() {
    const { dark, setDark, color, setColor } = useTheme();
    const [touches, setTouches] = useSeasonalTouches();
    const id = useId();

    return (
        <Card className="w-full min-w-0 gap-0 overflow-hidden rounded-2xl py-0 shadow-sm">
            <CardHeader className="mt-0 border-b bg-muted/20 p-5 sm:p-6">
                <div className="flex items-start gap-3">
                    <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <Palette aria-hidden="true" className="h-5 w-5" />
                    </div>
                    <div className="min-w-0 space-y-1">
                        <CardTitle className="text-lg font-semibold tracking-tight">Appearance</CardTitle>
                        <CardDescription className="text-sm leading-relaxed">
                            How the app looks on this device.
                        </CardDescription>
                    </div>
                </div>
            </CardHeader>

            <CardContent className="space-y-8 p-5 sm:p-6">
                <fieldset className="space-y-3">
                    <legend className="text-sm font-semibold">Mode</legend>
                    <p className="-mt-1 text-xs text-muted-foreground">
                        Also in the account menu, at the top right.
                    </p>
                    <div className="grid max-w-md grid-cols-2 gap-3">
                        <Choice
                            name={`${id}-mode`}
                            value="light"
                            checked={!dark}
                            onChange={() => setDark(false)}
                            look={lookOf(color, false)}
                            label="Light"
                            icon={Sun}
                        />
                        <Choice
                            name={`${id}-mode`}
                            value="dark"
                            checked={dark}
                            onChange={() => setDark(true)}
                            look={lookOf(color, true)}
                            label="Dark"
                            icon={Moon}
                        />
                    </div>
                </fieldset>

                <fieldset className="space-y-3">
                    <legend className="text-sm font-semibold">Colour theme</legend>
                    <p className="-mt-1 text-xs text-muted-foreground">
                        Used in light and dark mode.
                    </p>
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        {COLOR_THEMES.map((value) => (
                            <Choice
                                key={value}
                                name={`${id}-color`}
                                value={value}
                                checked={color === value}
                                onChange={setColor}
                                look={lookOf(value, dark)}
                                label={THEME_LOOKS[value].name}
                            />
                        ))}
                    </div>
                </fieldset>

                <div className="flex items-start justify-between gap-4 border-t pt-6">
                    <div className="flex min-w-0 items-start gap-3">
                        <PartyPopper aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                        <div className="min-w-0 space-y-1">
                            <label htmlFor={`${id}-touches`} className="text-sm font-semibold">Seasonal touches</label>
                            <p id={`${id}-touches-hint`} className="text-xs leading-relaxed text-muted-foreground">
                                Holiday greetings and decorations, like at Christmas, and their snow or confetti.
                            </p>
                        </div>
                    </div>
                    <Switch
                        id={`${id}-touches`}
                        checked={touches}
                        onCheckedChange={setTouches}
                        aria-describedby={`${id}-touches-hint`}
                    />
                </div>
            </CardContent>
        </Card>
    );
}
