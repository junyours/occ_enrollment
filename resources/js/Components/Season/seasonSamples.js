import { flushSync } from 'react-dom'
import { createRoot } from 'react-dom/client'

import { ART_SETS } from './season'
import { sampleSvg } from './SeasonArt'
import { resolveColor } from './SeasonDecor'

// A spot's sample picture: its built-in picture as a PNG the size to upload,
// to open in any drawing app and draw over (the Seasons page).

function markupOf(element) {
    const host = document.createElement('div')
    const root = createRoot(host)
    flushSync(() => root.render(element))
    const markup = host.innerHTML
    root.unmount()
    return markup
}

/**
 * The sample for a spot: { blob, name, width, height }. With no picture set
 * picked, the Christmas one. fit: the background's (a tile, or a whole picture).
 */
export async function samplePicture(spot, { art, colors, fit = 'pattern' }) {
    const sample = sampleSvg(spot, {
        art: art && art !== 'none' && ART_SETS[art] ? art : 'christmas',
        colors: colors.map(resolveColor),
        fit,
        color: resolveColor(spot === 'sidebar' ? 'hsl(var(--sidebar-foreground))' : 'hsl(var(--primary))'),
        page: resolveColor('hsl(var(--background))'),
    })
    if (!sample) throw new Error(`No sample for ${spot}`)

    const url = URL.createObjectURL(new Blob([markupOf(sample.element)], { type: 'image/svg+xml' }))
    try {
        const image = new Image()
        image.src = url
        await image.decode()
        const canvas = document.createElement('canvas')
        canvas.width = sample.width
        canvas.height = sample.height
        canvas.getContext('2d').drawImage(image, 0, 0, sample.width, sample.height)
        const blob = await new Promise((resolve, reject) => {
            canvas.toBlob((png) => (png ? resolve(png) : reject(new Error('The sample could not be made.'))), 'image/png')
        })
        const kind = spot === 'background' && fit === 'fill' ? 'background-fill' : spot
        return { blob, name: `season-${kind}-sample-${sample.width}x${sample.height}.png`, width: sample.width, height: sample.height }
    } finally {
        URL.revokeObjectURL(url)
    }
}

/** Saves the spot's sample to the computer (the browser's downloads). */
export async function downloadSample(spot, options) {
    const { blob, name } = await samplePicture(spot, options)
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = name
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(url), 10000)
}
