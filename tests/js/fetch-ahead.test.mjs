import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { beforeEach, test } from 'node:test'

let fetchAhead, started, links, pageLoaded
let copy = 0

beforeEach(async () => {
    started = []
    links = []
    globalThis.window = {
        dispatchEvent: (event) => started.push(event.type),
        addEventListener: (name, run) => { if (name === 'load') pageLoaded = run },
    }
    globalThis.document = {
        readyState: 'complete',
        createElement: () => ({}),
        head: { append: (link) => links.push(link) },
    }
    // It remembers that it has started, so each test gets its own copy.
    ;({ fetchAhead } = await import(`../../resources/js/Lib/fetchAhead.js?copy=${copy++}`))
})

const signedOut = { props: {} }
const as = (user_role) => ({ props: { auth: { user: { id: 1, user_role } } } })

test('the sign-in page fetches nothing ahead', () => {
    window.studentPageFiles = ['a.js']
    fetchAhead(signedOut)
    fetchAhead({ props: { auth: null } })

    assert.deepEqual([started, links], [[], []])
})

test('starts after signing in, and only once', () => {
    for (const page of [signedOut, as('registrar'), as('registrar'), signedOut, as('registrar')]) fetchAhead(page)

    assert.deepEqual([started, links], [['signed-in'], []])
})

test('waits until the page itself has loaded', () => {
    document.readyState = 'interactive'
    fetchAhead(as('faculty'))
    assert.deepEqual(started, [])

    pageLoaded()
    assert.deepEqual(started, ['signed-in'])
})

test('a student gets only the student pages, three files at a time', () => {
    window.studentPageFiles = ['a.js', 'b.js', 'c.js', 'd.js', 'e.js']
    fetchAhead(as('student'))
    const fetched = () => links.map(({ rel, href }) => `${rel} ${href}`)

    assert.deepEqual(fetched(), ['prefetch a.js', 'prefetch b.js', 'prefetch c.js'])

    // The next one follows each time, also after one that failed.
    links[1].onload()
    links[0].onerror()
    assert.deepEqual(fetched().slice(3), ['prefetch d.js', 'prefetch e.js'])

    for (const link of links.slice(2)) link.onload()
    assert.equal(links.length, 5)
    assert.deepEqual(started, [], 'never the whole website')
})

test('a teacher who signs in after a student on the same tab still gets the whole website', () => {
    window.studentPageFiles = ['a.js']
    for (const page of [as('student'), signedOut, as('faculty'), signedOut, as('student')]) fetchAhead(page)

    assert.deepEqual([started, links.length], [['signed-in'], 1])
})

test('no list, nothing to fetch', () => {
    fetchAhead(as('student'))

    assert.deepEqual([started, links], [[], []])
})

test('the server waits for the same event and sends the same list', () => {
    const read = (file) => readFileSync(new URL(`../../${file}`, import.meta.url), 'utf8')

    assert.match(read('app/Providers/AppServiceProvider.php'), /Vite::prefetch\([^)]*event: 'signed-in'\)/)
    assert.match(read('resources/views/app.blade.php'), /window\.studentPageFiles = @json/)
})
