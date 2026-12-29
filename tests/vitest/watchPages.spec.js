// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * watchPages: which observed pages are reported as displayed, with the
 * default half-a-page share and with share 0 and a margin.
 *
 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { watchPages } from '../../src/services/pagedDocument.js'

let observers = []

/** A stand-in IntersectionObserver that records its callback and options. */
class FakeObserver {
	constructor(callback, options) {
		this.callback = callback
		this.options = options
		this.observed = []
		this.disconnected = false
		observers.push(this)
	}

	observe(element) {
		this.observed.push(element)
	}

	disconnect() {
		this.disconnected = true
	}
}

/**
 * An observer entry for one page.
 *
 * @param {number} page The page number.
 * @param {number} visible The visible height of a 100px page in a 1000px area.
 * @param {boolean} [isIntersecting] Whether the page intersects at all.
 * @return {object} The entry.
 */
function entry(page, visible, isIntersecting = true) {
	return {
		isIntersecting,
		target: { dataset: { page: String(page) } },
		boundingClientRect: { height: 100 },
		rootBounds: { height: 1000 },
		intersectionRect: { height: visible },
	}
}

describe('watchPages', () => {
	beforeEach(() => {
		observers = []
		globalThis.IntersectionObserver = FakeObserver
	})

	afterEach(() => {
		delete globalThis.IntersectionObserver
	})

	it('reports a page once at least half of it is in view, by default', () => {
		const seen = vi.fn()
		const root = {}
		const watcher = watchPages(root, { onDisplayed: seen })
		const [observer] = observers

		expect(observer.options.root).toBe(root)
		expect(observer.options.rootMargin).toBe('0px')

		observer.callback([entry(1, 40), entry(2, 50), entry(3, 90, false)])
		expect(seen.mock.calls).toEqual([[2]])

		watcher.observe('el')
		watcher.disconnect()
		expect(observer.observed).toEqual(['el'])
		expect(observer.disconnected).toBe(true)
	})

	it('with share 0 reports any intersecting page and uses the margin', () => {
		const drawn = vi.fn()
		watchPages({}, { onDisplayed: drawn, share: 0, margin: '400px 0px' })
		const [observer] = observers

		expect(observer.options.rootMargin).toBe('400px 0px')
		observer.callback([entry(4, 0), entry(5, 10, false)])
		expect(drawn.mock.calls).toEqual([[4]])
	})

	it('does nothing without IntersectionObserver', () => {
		delete globalThis.IntersectionObserver
		const watcher = watchPages({}, { onDisplayed: vi.fn() })
		expect(() => watcher.observe('el')).not.toThrow()
		expect(() => watcher.disconnect()).not.toThrow()
	})
})
