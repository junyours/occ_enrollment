import React from 'react'

import { cn } from '@/Lib/Utils'

import { seasonGreeting, seasonSpot, useSeason } from './season'
import { SpotHat } from './SeasonArt'
import { SeasonCelebration, SeasonRibbon } from './SeasonDecor'

/**
 * A dashboard's greeting: the season's ("Merry Christmas, Barry! 🎄") while
 * one is live, or the usual one; with a picture on its first letter, the season's
 * ribbon under it and its effect on arrival.
 */
export default function SeasonGreeting({ firstName, fallback, className }) {
    const season = useSeason()
    const text = (season && seasonGreeting(season.greeting, firstName)) || fallback
    const hat = seasonSpot(season, 'greeting')

    return (
        <>
            <h2 className={cn(className, hat && 'relative mt-3.5')}>
                {hat && <SpotHat found={hat} className="absolute -left-1 -top-3.5 size-8" />}
                {text}
            </h2>
            {season?.decorations?.ribbon && <SeasonRibbon decorations={season.decorations} className="my-1.5" />}
            {season && <SeasonCelebration season={season} />}
        </>
    )
}
