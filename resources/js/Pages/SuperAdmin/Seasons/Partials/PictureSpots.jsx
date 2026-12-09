import React, { useId, useRef } from 'react'
import { Download, Upload } from 'lucide-react'

import { cn } from '@/Lib/Utils'
import { Button } from '@/Components/ui/button'
import { Checkbox } from '@/Components/ui/checkbox'
import {
    ART_SPOTS, BACKGROUND_FITS, BACKGROUND_STRENGTHS, IMAGE_SPOTS, PICTURE_TYPES, SPOT_GUIDES, SPOT_NUMBERS, seasonSpot,
} from '@/Components/Season/season'
import { SpotBand, SpotCorner, SpotHat, SpotScene, useThemeColor, wallpaperStyle } from '@/Components/Season/SeasonArt'

/** A spot's number, as in the preview. */
export function SpotNumber({ spot, className }) {
    return (
        <span aria-hidden="true" className={cn('flex size-5 shrink-0 items-center justify-center rounded-full bg-fuchsia-600 text-[11px] font-semibold leading-none text-white', className)}>
            {SPOT_NUMBERS[spot]}
        </span>
    )
}

// What the spot would show, small.
function Thumb({ spot, found, dim }) {
    const color = useThemeColor()
    const box = cn('relative flex h-10 shrink-0 overflow-hidden rounded-md border bg-background', dim && 'opacity-50')
    if (!found) {
        return <span aria-hidden="true" className={cn(box, 'w-16 items-center justify-center border-dashed text-[10px] text-muted-foreground')}>None</span>
    }
    switch (spot) {
        case 'header':
            return <span aria-hidden="true" className={cn(box, 'w-28 text-primary')}><SpotBand found={found} height={20} /></span>
        case 'greeting':
            return <span aria-hidden="true" className={cn(box, 'w-10 items-center justify-center text-primary')}><SpotHat found={found} className="size-8" /></span>
        case 'sidebar':
            return <span aria-hidden="true" className={cn(box, 'w-16 items-end bg-sidebar text-sidebar-foreground')}><SpotScene found={found} className="block h-auto max-h-full w-full" /></span>
        case 'card':
            return <span aria-hidden="true" className={cn(box, 'w-14 items-center justify-center')}><SpotCorner found={found} className="h-9 w-11" /></span>
        default:
            return <span aria-hidden="true" className={cn(box, 'w-16')} style={wallpaperStyle(found, color, { scale: 0.3, fade: '6rem', fixed: false })} />
    }
}

function Choice({ label, value, options, onChange }) {
    return (
        <div role="radiogroup" aria-label={label} className="flex rounded-lg bg-muted p-0.5">
            {Object.entries(options).map(([key, text]) => (
                <button
                    key={key}
                    type="button"
                    role="radio"
                    aria-checked={value === key}
                    onClick={() => onChange(key)}
                    className={cn(
                        'h-7 rounded-md px-2.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                        value === key ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {text}
                </button>
            ))}
        </div>
    )
}

function SpotRow({ spot, decorations, images, upload, error, onToggle, onPick, onRemove, onSample, onActive, setDecoration }) {
    const id = useId()
    const input = useRef(null)
    const label = ART_SPOTS[spot]
    const checked = (decorations.art_spots ?? []).includes(spot)
    const own = images[spot === 'pages' ? 'background' : spot]
    const uploadable = IMAGE_SPOTS.includes(spot)
    // What it shows when ticked.
    const found = seasonSpot({ decorations: { ...decorations, images, art_spots: [spot] } }, spot)
    const fill = spot === 'background' && own && decorations.background_fit === 'fill'
    const guide = SPOT_GUIDES[fill ? 'background_fill' : spot]
    const hasSet = decorations.art && decorations.art !== 'none'

    let status = 'Nothing yet'
    if (upload) status = `New: ${upload.file.name}`
    else if (own) status = spot === 'pages' ? 'Your background picture' : 'Your picture'
    else if (found) status = 'Built-in'

    return (
        <li
            className="flex gap-3 py-3"
            onMouseEnter={() => onActive(spot)}
            onMouseLeave={() => onActive(null)}
            onFocus={() => onActive(spot)}
            onBlur={(event) => { if (!event.currentTarget.contains(event.relatedTarget)) onActive(null) }}
        >
            <Checkbox
                id={`${id}-on`}
                checked={checked}
                onCheckedChange={(value) => onToggle(spot, value === true)}
                aria-describedby={`${id}-guide`}
                className="mt-0.5"
            />
            <div className="min-w-0 flex-1 space-y-2">
                <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <SpotNumber spot={spot} />
                    <label htmlFor={`${id}-on`} className="text-sm font-medium leading-none">{label}</label>
                    <span className="min-w-0 truncate text-xs text-muted-foreground">· {status}</span>
                </div>
                <p id={`${id}-guide`} className="text-xs leading-relaxed text-muted-foreground">
                    {guide.shows}{uploadable && ` ${guide.upload}`}
                </p>
                <div className="flex flex-wrap items-center gap-2">
                    <Thumb spot={spot} found={found} dim={!checked} />
                    {uploadable && (
                        <>
                            <input
                                ref={input}
                                type="file"
                                accept={PICTURE_TYPES.join(',')}
                                tabIndex={-1}
                                aria-hidden="true"
                                className="sr-only"
                                onChange={(event) => {
                                    const file = event.target.files?.[0]
                                    // The same file can be picked again after it's removed.
                                    event.target.value = ''
                                    if (file) onPick(spot, file)
                                }}
                            />
                            <Button type="button" variant="outline" size="sm" onClick={() => input.current?.click()} aria-label={`${own ? 'Replace' : 'Upload'} your own picture: ${label}`}>
                                <Upload aria-hidden="true" className="size-4" />
                                {own ? 'Replace' : 'Upload'}
                            </Button>
                            {own && (
                                <Button type="button" variant="ghost" size="sm" onClick={() => onRemove(spot)} aria-label={`${hasSet ? 'Use the built-in picture' : 'Remove your picture'}: ${label}`}>
                                    {hasSet ? 'Use built-in' : 'Remove'}
                                </Button>
                            )}
                            {spot === 'background' ? (
                                <>
                                    <Button type="button" variant="ghost" size="sm" onClick={() => onSample(spot, 'pattern')} aria-label="Download a sample tile, 360 × 360">
                                        <Download aria-hidden="true" className="size-4" />
                                        Sample tile
                                    </Button>
                                    <Button type="button" variant="ghost" size="sm" onClick={() => onSample(spot, 'fill')} aria-label="Download a sample screen picture, 1920 × 1080">
                                        <Download aria-hidden="true" className="size-4" />
                                        Sample screen
                                    </Button>
                                </>
                            ) : (
                                <Button type="button" variant="ghost" size="sm" onClick={() => onSample(spot)} aria-label={`Download a sample picture: ${label}, ${guide.sample.join(' × ')}`}>
                                    <Download aria-hidden="true" className="size-4" />
                                    Sample
                                </Button>
                            )}
                        </>
                    )}
                </div>
                {spot === 'background' && own && (
                    <div className="flex flex-wrap items-center gap-2">
                        <Choice label="How it shows" value={decorations.background_fit ?? 'pattern'} options={BACKGROUND_FITS} onChange={(value) => setDecoration('background_fit', value)} />
                        {fill && (
                            <Choice label="How strong" value={decorations.background_strength ?? 'soft'} options={BACKGROUND_STRENGTHS} onChange={(value) => setDecoration('background_strength', value)} />
                        )}
                    </div>
                )}
                {error && <p role="alert" className="text-xs font-medium text-destructive">{error}</p>}
            </div>
        </li>
    )
}

/**
 * The Pictures rows of the season editor: for each spot, whether it shows,
 * what shows there (the built-in picture or your own), upload, remove, and a
 * sample to draw over. images: each spot's picture now, as a URL.
 */
export default function PictureSpots({ decorations, images, uploads, errors, ...handlers }) {
    return (
        <ul className="divide-y">
            {Object.keys(ART_SPOTS).map((spot) => (
                <SpotRow
                    key={spot}
                    spot={spot}
                    decorations={decorations}
                    images={images}
                    upload={uploads[spot]}
                    error={errors[spot]}
                    {...handlers}
                />
            ))}
        </ul>
    )
}
