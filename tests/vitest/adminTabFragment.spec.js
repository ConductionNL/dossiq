/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin page keeps the open tab in the fragment; an older ?tab= address
 * still opens its tab and its section.
 *
 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-keeps-the-open-tab-in-the-address-fragment
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it, vi } from 'vitest'
import {
	moveTabQueryToFragment,
	scrollToWhenDrawn,
} from '../../src/utils/adminTabFragment.js'

const ROOT = path.resolve(__dirname, '../..')

function fakeWindow(href) {
	const win = {
		location: { href },
		history: {
			state: { kept: true },
			replaceState: vi.fn((state, title, url) => {
				win.location.href = url
			}),
		},
	}
	return win
}

describe('moveTabQueryToFragment', () => {
	it('turns ?tab=<id>#section-<x> into #<id> and returns the section', () => {
		const win = fakeWindow(
			'https://cloud.example/index.php/settings/admin/dossiq?tab=advanced#section-term-definitions-all',
		)
		expect(moveTabQueryToFragment(win)).toBe('section-term-definitions-all')
		expect(win.location.href).toBe(
			'https://cloud.example/index.php/settings/admin/dossiq#advanced',
		)
		expect(win.history.replaceState).toHaveBeenCalledWith(
			{ kept: true },
			'',
			win.location.href,
		)
	})

	it('keeps other query parameters, such as the sub-tab', () => {
		const win = fakeWindow(
			'https://cloud.example/settings/admin/dossiq?tab=substitution&subtab=planned',
		)
		expect(moveTabQueryToFragment(win)).toBe('')
		expect(win.location.href).toBe(
			'https://cloud.example/settings/admin/dossiq?subtab=planned#substitution',
		)
	})

	it('leaves an address without ?tab= alone', () => {
		const win = fakeWindow('https://cloud.example/settings/admin/dossiq#mail')
		expect(moveTabQueryToFragment(win)).toBe('')
		expect(win.history.replaceState).not.toHaveBeenCalled()
		expect(win.location.href).toBe(
			'https://cloud.example/settings/admin/dossiq#mail',
		)
	})

	it('does nothing without a history to replace', () => {
		expect(
			moveTabQueryToFragment({ location: { href: 'https://x/?tab=a' } }),
		).toBe('')
		expect(moveTabQueryToFragment(undefined)).toBe('')
	})
})

describe('scrollToWhenDrawn', () => {
	it('scrolls once the element appears, looking again each frame', () => {
		const element = { scrollIntoView: vi.fn() }
		let calls = 0
		const doc = { getElementById: vi.fn(() => (++calls >= 3 ? element : null)) }
		const nextFrame = (cb) => cb()
		scrollToWhenDrawn('section-x', { doc, nextFrame, frames: 10 })
		expect(doc.getElementById).toHaveBeenCalledTimes(3)
		expect(element.scrollIntoView).toHaveBeenCalledWith({ block: 'start' })
	})

	it('gives up after the frame budget', () => {
		const doc = { getElementById: vi.fn(() => null) }
		scrollToWhenDrawn('section-x', { doc, nextFrame: (cb) => cb(), frames: 4 })
		expect(doc.getElementById).toHaveBeenCalledTimes(5)
	})

	it('does nothing for an empty id', () => {
		const doc = { getElementById: vi.fn() }
		scrollToWhenDrawn('', { doc, nextFrame: (cb) => cb() })
		expect(doc.getElementById).not.toHaveBeenCalled()
	})

	/**
	 * An element whose top follows a script: before frame i its top becomes drift[i] (when given),
	 * and scrolling it into view puts it back at 0.
	 *
	 * @param {number[]} drift The top the element moves to before each frame.
	 * @return {object} The fake element.
	 */
	function driftingElement(drift) {
		let frame = 0
		let top = 0
		return {
			scrollIntoView: vi.fn(() => {
				top = 0
			}),
			getBoundingClientRect: vi.fn(() => ({ top })),
			advance: () => {
				if (frame < drift.length) {
					top = drift[frame]
				}
				frame++
			},
		}
	}

	/**
	 * A frame scheduler the test steps by hand.
	 *
	 * @return {object} nextFrame, run(count, before) and the number of pending frames.
	 */
	function frameQueue() {
		const queue = []
		return {
			nextFrame: (cb) => queue.push(cb),
			run(count, before = () => {}) {
				for (let i = 0; i < count && queue.length > 0; i++) {
					before()
					queue.shift()()
				}
			},
			get pending() {
				return queue.length
			},
		}
	}

	it('scrolls back when a card above it loads and pushes the section down', () => {
		const element = driftingElement([0, 0, 480])
		const doc = {
			getElementById: () => element,
			addEventListener: vi.fn(),
			removeEventListener: vi.fn(),
		}
		const frames = frameQueue()
		scrollToWhenDrawn('section-x', {
			doc,
			nextFrame: frames.nextFrame,
			stableFrames: 3,
			settleFrames: 50,
		})
		frames.run(50, () => element.advance())
		// Once on finding it, once when the table above pushed it down by 480.
		expect(element.scrollIntoView).toHaveBeenCalledTimes(2)
		expect(frames.pending).toBe(0)
		expect(doc.addEventListener).toHaveBeenCalledTimes(4)
		expect(doc.removeEventListener).toHaveBeenCalledTimes(4)
	})

	it('stops watching once the reader scrolls themselves', () => {
		const listeners = {}
		const element = driftingElement([])
		const doc = {
			getElementById: () => element,
			addEventListener: vi.fn((name, cb) => {
				listeners[name] = cb
			}),
			removeEventListener: vi.fn(),
		}
		const frames = frameQueue()
		scrollToWhenDrawn('section-x', {
			doc,
			nextFrame: frames.nextFrame,
			stableFrames: 100,
			settleFrames: 100,
		})
		frames.run(2)
		listeners.wheel()
		element.getBoundingClientRect.mockReturnValue({ top: -900 })
		frames.run(10)
		expect(element.scrollIntoView).toHaveBeenCalledTimes(1)
		expect(frames.pending).toBe(0)
	})

	it('gives up keeping it in view after the settle budget', () => {
		let top = 0
		const element = {
			scrollIntoView: vi.fn(),
			getBoundingClientRect: () => ({ top: (top += 10) }),
		}
		const frames = frameQueue()
		scrollToWhenDrawn('section-x', {
			doc: { getElementById: () => element },
			nextFrame: frames.nextFrame,
			stableFrames: 3,
			settleFrames: 5,
		})
		frames.run(100)
		// Found once, then scrolled back on each of the five frames it kept moving.
		expect(element.scrollIntoView).toHaveBeenCalledTimes(6)
		expect(frames.pending).toBe(0)
	})
})

describe('the admin page wiring', () => {
	const admin = fs.readFileSync(
		path.join(ROOT, 'src/views/settings/AdminRoot.vue'),
		'utf8',
	)
	const entry = fs.readFileSync(path.join(ROOT, 'src/settings.js'), 'utf8')

	it('passes tabInFragment and keeps tabStorageKey as the fallback', () => {
		const shell = admin.slice(
			admin.indexOf('<CnAdminSettingsShell'),
			admin.indexOf('>', admin.indexOf('@reimported')),
		)
		expect(shell).toMatch(/\n\t\ttabInFragment\n/)
		expect(shell).toContain('tabStorageKey="dossiq.admin.activeTab"')
	})

	it('rewrites the address before mount and scrolls after', () => {
		const rewrite = entry.indexOf('moveTabQueryToFragment()')
		const mount = entry.indexOf("app.mount('#dossiq-settings')")
		const scroll = entry.indexOf('scrollToWhenDrawn(section)')
		expect(rewrite).toBeGreaterThan(-1)
		expect(rewrite).toBeLessThan(entry.indexOf('createApp(AdminRoot)'))
		expect(scroll).toBeGreaterThan(mount)
	})
})
