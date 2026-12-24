/**
 * Show the first matching variant row of each Targeted Content block, in place of its default content.
 *
 * The block's view writes each row the browser can decide as a `template` element whose
 * `data-aether-targeted-content-variant` attribute holds the row's plan: how its conditions
 * combine (`all` or `any`) and each condition's type and settings, normalized by the add-on's
 * `BrowserCondition` classes. This script repeats what each condition's `matches()` reads from
 * the visit, using what the browser holds: the address's query string, the user agent and the
 * clock. It reads nothing else, stores nothing and sends nothing.
 *
 * The view loads it right after each block, so it runs before the rest of the page is parsed;
 * a block it has already decided is skipped. Without the script, the default content stays.
 */
(function (window, document) {
    'use strict'

    // The tokens of `DeviceClass::fromUserAgent()`, which this must match
    var TELEVISION = /\b(?:TV|AFT[A-Z]+|SMART-TV|SmartTV|HbbTV|Web0S|CrKey)\b/
    var TABLET = /\b(?:iPad|Tablet|PlayBook|Kindle|Silk)\b/i
    var PHONE = /\b(?:iPhone|iPod|Windows Phone|BlackBerry|BB10|Opera Mini|IEMobile|Mobile)\b/i
    var DESKTOP = /\b(?:Windows NT|Macintosh|X11|CrOS|Linux)\b/i

    /**
     * The device class a user agent names (`phone`, `tablet` or `desktop`), or null when it names none.
     */
    function deviceClass(userAgent) {
        var agent = String(userAgent || '')

        // A television's agent also carries tablet and desktop tokens, so it is set aside first
        if (TELEVISION.test(agent)) {
            return null
        }

        // Check the tablet tokens next: an iPad's agent also says "Mobile"
        if (TABLET.test(agent)) {
            return 'tablet'
        }

        // An Android agent without "Mobile" is a tablet's, by Android's own convention
        if (/\bAndroid\b/i.test(agent)) {
            return /\bMobile\b/i.test(agent) ? 'phone' : 'tablet'
        }

        if (PHONE.test(agent)) {
            return 'phone'
        }

        return DESKTOP.test(agent) ? 'desktop' : null
    }

    /**
     * The value of a query parameter as the server reads it, or null when it is absent, empty or
     * a list.
     *
     * PHP keeps the last of repeated names. It drops a name's leading spaces, turns a dot or a
     * space in it into an underscore, reads a name with a closed bracket as a list, turns an
     * unclosed bracket into an underscore, and ignores a name that starts with one. Laravel's
     * default middleware then trims the value and reads an empty one as null.
     */
    function queryValue(search, name) {
        var value = null
        new URLSearchParams(search).forEach(function (current, raw) {
            var key = raw.replace(/^ +/, '')
            var open = key.indexOf('[')
            if (key === '' || open === 0) {
                return
            }

            var list = open > 0 && key.indexOf(']', open) > open
            var base = (list ? key.slice(0, open) : key).replace(list ? /[. ]/g : /[. []/g, '_')
            if (base === name) {
                value = list ? null : current.replace(/^[\s\uFEFF\u200B\u200E]+|[\s\uFEFF\u200B\u200E]+$/g, '') || null
            }
        })

        return value
    }

    /**
     * Whether one condition entry matches the visit. An unknown type, or the `never` type that
     * marks unreadable settings, does not.
     */
    function entryMatches(entry, visit) {
        switch (entry && entry.type) {
            case 'date_range': {
                // Both ends inclusive, to the minute the fieldtype saves
                var now = Math.floor(visit.now / 60000) * 60000

                return (entry.start === null || now >= entry.start) && (entry.end === null || now <= entry.end)
            }
            case 'campaign_parameter':
                return queryValue(visit.search, entry.parameter) === entry.value
            case 'device': {
                var device = deviceClass(visit.userAgent)

                return device !== null && Array.isArray(entry.devices) && entry.devices.indexOf(device) !== -1
            }
            default:
                return false
        }
    }

    /**
     * Whether a row's plan matches the visit: every condition under `all`, any one under `any`,
     * and always when the row has none.
     */
    function rowMatches(plan, visit) {
        var conditions = plan && Array.isArray(plan.conditions) ? plan.conditions : null
        if (conditions === null || (plan.match !== 'all' && plan.match !== 'any')) {
            return false
        }

        if (conditions.length === 0) {
            return true
        }

        return plan.match === 'any'
            ? conditions.some(function (entry) { return entryMatches(entry, visit) })
            : conditions.every(function (entry) { return entryMatches(entry, visit) })
    }

    /**
     * Decide each block on the page not yet decided, showing its first matching row.
     */
    function show() {
        var visit = {
            now: Date.now(),
            search: window.location.search,
            userAgent: window.navigator.userAgent,
        }

        var blocks = document.querySelectorAll('[data-aether-targeted-content]:not([data-aether-targeted-content-decided])')
        Array.prototype.forEach.call(blocks, function (block) {
            block.setAttribute('data-aether-targeted-content-decided', '')

            // Find the default content and the rows, in order
            var target = null
            var rows = []
            Array.prototype.forEach.call(block.children, function (child) {
                if (child.hasAttribute('data-aether-targeted-content-default')) {
                    target = child
                } else if (child.tagName === 'TEMPLATE' && child.hasAttribute('data-aether-targeted-content-variant')) {
                    rows.push(child)
                }
            })

            if (target === null) {
                return
            }

            // Show the first row that matches; an unreadable plan matches nothing
            for (var i = 0; i < rows.length; i++) {
                var plan
                try {
                    plan = JSON.parse(rows[i].getAttribute('data-aether-targeted-content-variant'))
                } catch (error) {
                    continue
                }

                if (rowMatches(plan, visit)) {
                    target.replaceChildren(document.importNode(rows[i].content, true))
                    target.setAttribute('data-aether-targeted-content-variant-shown', String(i))

                    return
                }
            }
        })
    }

    window.aetherTargetedContent = { deviceClass: deviceClass, queryValue: queryValue, rowMatches: rowMatches, show: show }

    show()

    // A block parsed after this script ran is decided once the page is parsed
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', show)
    }
})(window, document)
