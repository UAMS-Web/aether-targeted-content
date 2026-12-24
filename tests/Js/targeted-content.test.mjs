// The browser script that shows a Targeted Content block's matching row
// (`resources/frontend/targeted-content.js`), run in a Node VM against small stand-ins for the
// page, since the add-on ships no DOM library.

import { readFileSync } from 'node:fs'
import { runInNewContext } from 'node:vm'
import { describe, expect, it } from 'vitest'

const root = new URL('../../', import.meta.url)
const source = readFileSync(new URL('resources/frontend/targeted-content.js', root), 'utf8')
const agents = JSON.parse(readFileSync(new URL('tests/Fixtures/user-agents.json', root), 'utf8'))
const view = readFileSync(new URL('resources/views/page_builder/_uamsweb_block_targeted_content.antlers.html', root), 'utf8')
// The tag that writes each row's template for the view
const tag = readFileSync(new URL('src/Tags/AetherTargetedContent.php', root), 'utf8')
const SELECTOR = '[data-aether-targeted-content]:not([data-aether-targeted-content-decided])'

// 2026-03-10 12:00:30 UTC, half a minute past the minute
const NOON = Date.UTC(2026, 2, 10, 12, 0, 30)
const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) Mobile/15E148'
const WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)'

/**
 * A stand-in element with the attributes, children and template content the script reads.
 */
function element(tagName, attributes = {}, children = [], content = null) {
    const attrs = new Map(Object.entries(attributes))

    return {
        tagName,
        children,
        content,
        replaced: null,
        hasAttribute: (name) => attrs.has(name),
        getAttribute: (name) => (attrs.has(name) ? attrs.get(name) : null),
        setAttribute: (name, value) => attrs.set(name, value),
        replaceChildren(node) {
            this.replaced = node
        },
    }
}

/**
 * A Targeted Content block: one template per plan, then the default content.
 */
function block(plans) {
    const rows = plans.map((plan, index) =>
        element('TEMPLATE', { 'data-aether-targeted-content-variant': typeof plan === 'string' ? plan : JSON.stringify(plan) }, [], { row: index }),
    )
    const target = element('DIV', { 'data-aether-targeted-content-default': '' })

    return { block: element('DIV', { 'data-aether-targeted-content': '' }, [...rows, target]), target }
}

/**
 * Run the script on a page holding these blocks, for a visit, and return its global.
 */
function run(blocks = [], { now = NOON, search = '', userAgent = WINDOWS, readyState = 'complete' } = {}) {
    const listeners = []
    const document = {
        readyState,
        querySelectorAll(selector) {
            if (selector !== SELECTOR) {
                throw new Error(`unexpected selector ${selector}`)
            }

            return blocks.filter((candidate) => !candidate.hasAttribute('data-aether-targeted-content-decided'))
        },
        importNode: (node, deep) => ({ imported: node, deep }),
        addEventListener: (type, listener) => listeners.push([type, listener]),
    }
    const window = { location: { search }, navigator: { userAgent } }
    const FixedDate = class extends Date {
        static now() {
            return now
        }
    }

    runInNewContext(source, { window, document, URLSearchParams, JSON, Array, String, Math, Date: FixedDate })

    return { api: window.aetherTargetedContent, listeners }
}

const campaign = (parameter, value) => ({ type: 'campaign_parameter', parameter, value })
const device = (...devices) => ({ type: 'device', devices })
const dates = (start, end) => ({ type: 'date_range', start, end })

describe('deviceClass', () => {
    it.each(agents.map((agent) => [agent.name, agent.userAgent, agent.class]))('classifies %s as DeviceClass does', (name, userAgent, expected) => {
        expect(run().api.deviceClass(userAgent)).toBe(expected)
    })
})

describe('queryValue', () => {
    it.each([
        ['the value', '?utm_campaign=spring', 'spring'],
        ['the last of a repeated name', '?utm_campaign=fall&utm_campaign=spring', 'spring'],
        ['nothing for an empty value', '?utm_campaign', null],
        ['nothing for a value of spaces', '?utm_campaign=%20%20', null],
        ['a trimmed value', '?utm_campaign=+spring%09', 'spring'],
        ['a name with leading spaces dropped', '?%20%20utm_campaign=spring', 'spring'],
        ['a name with an unclosed bracket as an underscore', '?utm[campaign=spring', 'spring'],
        ['nothing for an unclosed bracket after the name', '?utm_campaign[x=spring', null],
        ['nothing for a name that starts with a bracket', '?[utm_campaign=spring', null],
        ['a name with a dot, read with an underscore', '?utm.campaign=spring', 'spring'],
        ['a name with a space, read with an underscore', '?utm%20campaign=spring', 'spring'],
        ['nothing for a list', '?utm_campaign[]=spring', null],
        ['the value set after a list', '?utm_campaign[]=fall&utm_campaign=spring', 'spring'],
        ['nothing for a missing name', '?utm_source=spring', null],
        ['a decoded value', '?utm_campaign=spring%20sale', 'spring sale'],
    ])('reads %s as the server does', (name, search, expected) => {
        expect(run().api.queryValue(search, 'utm_campaign')).toBe(expected)
    })
})

describe('rowMatches', () => {
    const visit = (overrides = {}) => ({ now: NOON, search: '?utm_campaign=spring', userAgent: IPHONE, ...overrides })

    it('matches a row with no conditions', () => {
        expect(run().api.rowMatches({ match: 'all', conditions: [] }, visit())).toBe(true)
        expect(run().api.rowMatches({ match: 'any', conditions: [] }, visit())).toBe(true)
    })

    it('needs every condition under all, and one under any', () => {
        const { rowMatches } = run().api
        const conditions = [campaign('utm_campaign', 'spring'), device('desktop')]

        expect(rowMatches({ match: 'all', conditions }, visit())).toBe(false)
        expect(rowMatches({ match: 'any', conditions }, visit())).toBe(true)
        expect(rowMatches({ match: 'all', conditions: [campaign('utm_campaign', 'spring'), device('phone')] }, visit())).toBe(true)
    })

    it.each([
        ['an unknown match', { match: 'most', conditions: [] }],
        ['no conditions list', { match: 'all' }],
        ['no plan', null],
        ['the never type', { match: 'any', conditions: [{ type: 'never' }] }],
        ['an unknown type', { match: 'any', conditions: [{ type: 'referrer', hosts: ['google.com'], match: 'domain' }] }],
        ['a device list that is not a list', { match: 'any', conditions: [{ type: 'device', devices: 'phone' }] }],
    ])('does not match %s', (name, plan) => {
        expect(run().api.rowMatches(plan, visit())).toBe(false)
    })

    it('matches a campaign parameter exactly', () => {
        const { rowMatches } = run().api
        const plan = (value) => ({ match: 'all', conditions: [campaign('utm_campaign', value)] })

        expect(rowMatches(plan('spring'), visit())).toBe(true)
        expect(rowMatches(plan('Spring'), visit())).toBe(false)
        expect(rowMatches(plan('spring'), visit({ search: '' }))).toBe(false)
    })

    it('matches a device class, and not an agent that names none', () => {
        const { rowMatches } = run().api
        const plan = { match: 'all', conditions: [device('phone', 'tablet')] }

        expect(rowMatches(plan, visit())).toBe(true)
        expect(rowMatches(plan, visit({ userAgent: WINDOWS }))).toBe(false)
        expect(rowMatches({ match: 'all', conditions: [device('phone', 'tablet', 'desktop')] }, visit({ userAgent: 'curl/8.7.1' }))).toBe(false)
    })

    it('matches a date range to the minute, both ends inclusive and either open', () => {
        const { rowMatches } = run().api
        const minute = Date.UTC(2026, 2, 10, 12, 0)
        const plan = (start, end) => ({ match: 'all', conditions: [dates(start, end)] })

        expect(rowMatches(plan(minute, minute), visit())).toBe(true)
        expect(rowMatches(plan(minute + 60000, null), visit())).toBe(false)
        expect(rowMatches(plan(null, minute - 60000), visit())).toBe(false)
        expect(rowMatches(plan(null, null), visit())).toBe(true)
    })
})

describe('show', () => {
    it('shows the first matching row in place of the default content, and marks the block decided', () => {
        const page = block([
            { match: 'all', conditions: [device('desktop')] },
            { match: 'all', conditions: [campaign('utm_campaign', 'spring')] },
            { match: 'all', conditions: [] },
        ])
        run([page.block], { search: '?utm_campaign=spring', userAgent: IPHONE })

        expect(page.target.replaced).toEqual({ imported: { row: 1 }, deep: true })
        expect(page.target.getAttribute('data-aether-targeted-content-variant-shown')).toBe('1')
        expect(page.block.hasAttribute('data-aether-targeted-content-decided')).toBe(true)
    })

    it('leaves the default content when no row matches', () => {
        const page = block([{ match: 'all', conditions: [device('tablet')] }])
        run([page.block], { userAgent: WINDOWS })

        expect(page.target.replaced).toBeNull()
        expect(page.target.hasAttribute('data-aether-targeted-content-variant-shown')).toBe(false)
        expect(page.block.hasAttribute('data-aether-targeted-content-decided')).toBe(true)
    })

    it('skips a row whose plan is not JSON', () => {
        const page = block(['{not json', { match: 'any', conditions: [] }])
        run([page.block])

        expect(page.target.replaced).toEqual({ imported: { row: 1 }, deep: true })
    })

    it('decides each block once, and every block on the page', () => {
        const first = block([{ match: 'all', conditions: [] }])
        const second = block([{ match: 'all', conditions: [device('desktop')] }])
        const { api } = run([first.block, second.block])
        first.target.replaced = 'kept'
        api.show()

        expect(first.target.replaced).toBe('kept')
        expect(second.target.replaced).toEqual({ imported: { row: 0 }, deep: true })
    })

    it('does nothing to a block without default content', () => {
        const row = element('TEMPLATE', { 'data-aether-targeted-content-variant': JSON.stringify({ match: 'all', conditions: [] }) }, [], {})
        const lone = element('DIV', { 'data-aether-targeted-content': '' }, [row, element('TEMPLATE', {}, [], {})])

        expect(() => run([lone])).not.toThrow()
    })

    it('decides blocks parsed later once the page is parsed, while it is still loading', () => {
        expect(run([], { readyState: 'loading' }).listeners.map(([type]) => type)).toEqual(['DOMContentLoaded'])
        expect(run([], { readyState: 'complete' }).listeners).toEqual([])
    })
})

describe('what the script touches', () => {
    // Globals and properties that store, send or read beyond the URL, the agent and the clock
    const FORBIDDEN_GLOBALS = ['fetch', 'XMLHttpRequest', 'WebSocket', 'EventSource', 'Image', 'localStorage', 'sessionStorage', 'indexedDB', 'caches', 'navigator', 'document', 'location', 'history', 'opener', 'parent', 'top', 'postMessage', 'importScripts']

    /**
     * Wrap an object so every property read is recorded under a prefix.
     */
    function watched(target, prefix, reads) {
        return new Proxy(target, {
            get(object, key, receiver) {
                reads.push(`${prefix}.${String(key)}`)

                return Reflect.get(object, key, receiver)
            },
        })
    }

    it('reads only the URL, the agent and the clock, and stores and sends nothing', () => {
        // Build a page with a matching row, and watch the window, the document and their parts
        const reads = []
        const { block: page } = block([{ match: 'all', conditions: [campaign('utm_campaign', 'spring'), device('phone'), dates(null, null)] }])
        const listeners = []
        const document = watched({
            readyState: 'complete',
            cookie: '',
            referrer: 'https://www.example.test/',
            querySelectorAll: () => [page].filter((candidate) => !candidate.hasAttribute('data-aether-targeted-content-decided')),
            importNode: (node, deep) => ({ imported: node, deep }),
            addEventListener: (type, listener) => listeners.push([type, listener]),
        }, 'document', reads)
        const window = watched({
            location: watched({ search: '?utm_campaign=spring', href: 'https://www.example.test/?utm_campaign=spring' }, 'location', reads),
            navigator: watched({ userAgent: IPHONE, sendBeacon: () => true }, 'navigator', reads),
        }, 'window', reads)

        // Offer every forbidden global as a getter that records its use
        const context = { window, document, URLSearchParams, JSON, Array, String, Math, Date }
        for (const name of FORBIDDEN_GLOBALS.filter((candidate) => !(candidate in context))) {
            Object.defineProperty(context, name, {
                enumerable: true,
                get() {
                    reads.push(`global.${name}`)

                    return undefined
                },
            })
        }

        // Run it on the page
        runInNewContext(source, context)

        // Expect the row shown, and only these reads
        expect(page.hasAttribute('data-aether-targeted-content-decided')).toBe(true)
        const allowed = ['document.addEventListener', 'document.importNode', 'document.querySelectorAll', 'document.readyState', 'location.search', 'navigator.userAgent', 'window.location', 'window.navigator']
        expect(reads.length).toBeGreaterThan(0)
        expect([...new Set(reads)].filter((key) => !allowed.includes(key))).toEqual([])
    })
})

describe('the block view', () => {
    it('carries every attribute the script reads from it', () => {
        // The attributes the script reads, less the one it writes itself to mark a block decided
        const read = new Set([...source.matchAll(/(?:hasAttribute|getAttribute)\('([^']+)'\)|\[(data-[a-z-]+)\]/g)].map((match) => match[1] ?? match[2]))
        read.delete('data-aether-targeted-content-decided')

        expect([...read].sort()).toEqual(['data-aether-targeted-content', 'data-aether-targeted-content-default', 'data-aether-targeted-content-variant'])
        for (const name of read) {
            expect(`${view}\n${tag}`).toMatch(new RegExp(`<[a-z]+ [^>]*\\b${name}(?=[\\s=>])`))
        }
    })

    it('renders each row in a template, through the tag that writes it', () => {
        expect(view).toMatch(/\{\{ aether_targeted_content:variant :plan="variant:browser_plan"/)
        expect(tag).toMatch(/'<template data-aether-targeted-content-variant="'/)
    })
})
