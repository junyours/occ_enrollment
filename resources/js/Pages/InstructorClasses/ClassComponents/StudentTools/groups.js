// Shuffling, picking and splitting a class into groups. No React here, so
// it can be checked on its own.

export const studentKey = (student) => student.student_subject_id

/** Lastname, Firstname M. */
export function studentName(student) {
    const cap = (value) =>
        String(value ?? '')
            .trim()
            .toLowerCase()
            .replace(/(^|[\s'-])\p{L}/gu, (match) => match.toUpperCase())
    const last = cap(student?.last_name)
    const first = cap(student?.first_name)
    const middle = cap(student?.middle_name)

    if (!last && !first) return 'Unnamed student'

    return `${last}${last && first ? ', ' : ''}${first}${middle ? ` ${middle[0]}.` : ''}`
}

export const byName = (a, b) =>
    studentName(a).localeCompare(studentName(b), undefined, { sensitivity: 'base' })

/** A shuffled copy (Fisher–Yates). */
export function shuffle(items, random = Math.random) {
    const copy = [...items]

    for (let index = copy.length - 1; index > 0; index--) {
        const other = Math.floor(random() * (index + 1))
        ;[copy[index], copy[other]] = [copy[other], copy[index]]
    }

    return copy
}

/** A random student who hasn't been picked yet, or null when all have. */
export function pickNext(pool, pickedKeys, random = Math.random) {
    const picked = new Set(pickedKeys)
    const left = pool.filter((student) => !picked.has(studentKey(student)))

    return left.length ? left[Math.floor(random() * left.length)] : null
}

/**
 * When each student drops out of a "last one standing" draw, in ms from
 * the start: most go in a rush, then the gaps grow, so the last few drop
 * about half a second apart. The whole draw takes at most 4.5 seconds.
 */
export function drawTimes(count, { longest = 4500, lastGap = 600 } = {}) {
    if (count <= 0) return []

    const duration = Math.min(longest, 1000 + 140 * count)
    // With t = duration * x^power, the last gap is about duration * power / count.
    const power = Math.max(1.2, (lastGap * count) / duration)

    return Array.from({ length: count }, (_, index) =>
        Math.round(duration * ((index + 1) / count) ** power))
}

/**
 * How many groups: either asked for directly ("count"), or the number that
 * makes groups closest to the wanted size ("size"). Sizes always differ by
 * at most one, and a size split never leaves anyone in a group alone.
 */
export function groupCount(total, mode, value) {
    const wanted = Math.max(1, Math.floor(Number(value) || 1))

    if (total <= 0) return 0
    if (mode !== 'size') return Math.min(wanted, total)
    if (wanted === 1) return total

    let count = Math.max(1, Math.round(total / wanted))
    while (count > 1 && Math.floor(total / count) < 2) count--

    return count
}

/** What a split would make: how many groups, and their smallest and largest size. */
export function groupSizes(total, mode, value) {
    const count = groupCount(total, mode, value)

    return count
        ? { count, smallest: Math.floor(total / count), largest: Math.ceil(total / count) }
        : { count: 0, smallest: 0, largest: 0 }
}

/** Split students into groups of near-equal size, names A–Z in each. */
export function makeGroups(students, { mode = 'count', value = 2 } = {}, random = Math.random) {
    const count = groupCount(students.length, mode, value)
    const groups = Array.from({ length: count }, () => [])

    if (!count) return groups

    // Deal like cards, from a random group, so the extra students of an
    // uneven split don't always land in Group 1.
    const start = Math.floor(random() * count)
    shuffle(students, random).forEach((student, index) => {
        groups[(start + index) % count].push(student)
    })

    return groups.map((group) => group.sort(byName))
}

/**
 * The order to deal finished groups out, like cards: one student to each
 * group in turn, so the groups fill evenly as you watch. Each group's
 * students go in the order given (A to Z on screen, so its slots fill from
 * the top). Each entry is [student key, group index].
 */
export function dealOrder(groups) {
    const hands = groups.map((group) => [...(group.members ?? group)])
    const longest = Math.max(0, ...hands.map((hand) => hand.length))
    const order = []

    for (let round = 0; round < longest; round++) {
        hands.forEach((hand, index) => {
            if (round < hand.length) order.push([hand[round], index])
        })
    }

    return order
}

/**
 * How fast to deal: ms between cards and how long each takes to land. A
 * class of 30 or more takes about three seconds; small ones go slower.
 */
export function dealPace(count, { longest = 3200, flight = 480 } = {}) {
    const step = Math.max(35, Math.min(110, Math.floor((longest - flight) / Math.max(1, count))))

    return { step, flight, total: count > 0 ? (count - 1) * step + flight : 0 }
}

/**
 * When each name leaves the deck, for a reveal style. Each step is
 * { key, group, at } with at in ms from the start; focus says when each
 * group takes the spotlight.
 *   quick: one name to each group in turn, about three seconds in all.
 *   group: one group at a time. Its card lights up while the deck is
 *          shuffled, then its names arrive one by one; the next group starts
 *          after a pause. The last group takes what's left, unshuffled.
 *          Many small groups go a little faster, so it stays near half a
 *          minute (longest) where it can.
 * Either way, each group's names arrive in the order given: pass them A to
 * Z and its slots fill from the top down.
 */
export function dealPlan(groups, style = 'quick', { longest = 30000 } = {}) {
    if (style === 'group') {
        const hands = groups.map((group) => [...(group.members ?? group)])
        const filled = hands.filter((hand) => hand.length)
        const flight = 520
        // Per group: a second to shuffle the deck, then a name every 380 ms,
        // and a pause after the last one lands. The last group gets what's
        // left of the deck, unshuffled, after a shorter beat.
        const beats = filled.reduce((sum, hand) => sum + 1000 + (hand.length - 1) * 380 + 500, 0) - 500 - (filled.length ? 600 : 0)
        const pace = beats > 0 ? Math.min(1, Math.max(0.5, (longest - filled.length * flight) / beats)) : 1
        const intro = Math.round(1000 * pace)
        const lastIntro = Math.round(400 * pace)
        const gap = Math.round(380 * pace)
        const hold = Math.round(500 * pace)
        const steps = []
        const focus = []
        let at = 0

        hands.forEach((hand, index) => {
            if (!hand.length) return

            focus.push({ group: index, at })
            at += focus.length === filled.length ? lastIntro : intro
            hand.forEach((key, position) => steps.push({ key, group: index, at: at + position * gap }))
            at += (hand.length - 1) * gap + flight + hold
        })

        return { steps, focus, flight, total: Math.max(0, at - hold) }
    }

    const order = dealOrder(groups)
    const { step, flight, total } = dealPace(order.length)

    return {
        steps: order.map(([key, group], index) => ({ key, group, at: index * step })),
        focus: [],
        flight,
        total,
    }
}

/** Plain text for pasting into chat or an announcement. */
export function groupsText(title, groups, students) {
    const byKey = new Map(students.map((student) => [studentKey(student), student]))
    const lines = title ? [title, ''] : []

    groups.forEach((group, index) => {
        lines.push(group.name?.trim() || `Group ${index + 1}`)
        // A to Z, like the screen, whatever order students were moved in.
        group.members
            .map((key) => byKey.get(key))
            .filter(Boolean)
            .sort(byName)
            .forEach((student, number) => lines.push(`${number + 1}. ${studentName(student)}`))
        lines.push('')
    })

    return lines.join('\n').trim()
}
