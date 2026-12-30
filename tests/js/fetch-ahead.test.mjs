import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { beforeEach, test } from 'node:test'

let fetchAhead, started, pageLoaded
let copy = 0

beforeEach(async () => {
    started = []
    globalThis.window = {
        dispatchEvent: (event) => started.push(event.type),
        addEventListener: (name, run) => { if (name === 'load') pageLoaded = run },
    }
    globalThis.document = { readyState: 'complete' }
    // It remembers that it has started, so each test gets its own copy.
    ;({ fetchAhead } = await import(`../../resources/js/Lib/fetchAhead.js?copy=${copy++}`))
})

const signedOut = { props: {} }
const signedIn = { props: { auth: { user: { id: 1 } } } }

test('the sign-in page fetches nothing ahead', () => {
    fetchAhead(signedOut)
    fetchAhead({ props: { auth: null } })

    assert.deepEqual(started, [])
})

test('starts after signing in, and only once', () => {
    for (const page of [signedOut, signedIn, signedIn, signedOut, signedIn]) fetchAhead(page)

    assert.deepEqual(started, ['signed-in'])
})

test('waits until the page itself has loaded', () => {
    document.readyState = 'interactive'
    fetchAhead(signedIn)
    assert.deepEqual(started, [])

    pageLoaded()
    assert.deepEqual(started, ['signed-in'])
})

test('the server waits for the same event', () => {
    const provider = readFileSync(new URL('../../app/Providers/AppServiceProvider.php', import.meta.url), 'utf8')

    assert.match(provider, /Vite::prefetch\([^)]*event: 'signed-in'\)/)
})
