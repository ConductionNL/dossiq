/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin page keeps its open tab in the address fragment (`#<tab id>`,
 * `CnAdminSettingsShell` `tabInFragment`). Addresses in the older form name
 * the tab in the query and may carry a section anchor
 * (`?tab=advanced#section-term-definitions-all`): the manifest, the
 * connections declaration and the page's own links. These helpers turn such
 * an address into the fragment form before the page mounts, and bring the
 * section into view once its tab has drawn.
 *
 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-keeps-the-open-tab-in-the-address-fragment
 */

/**
 * Rewrite `?tab=<id>[#<anchor>]` to `#<id>` without a new history entry.
 *
 * @param {Window} win The window whose address is read and replaced.
 * @param {string} queryKey The query parameter that named the tab.
 * @return {string} The anchor the old address pointed at, or '' when there was none or nothing changed.
 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-keeps-the-open-tab-in-the-address-fragment
 */
export function moveTabQueryToFragment(win = globalThis.window, queryKey = 'tab') {
	if (!canRewriteUrl(win)) {
		return ''
	}
	const url = new URL(win.location.href)
	const tab = url.searchParams.get(queryKey)
	if (!tab) {
		return ''
	}
	const anchor = url.hash.replace(/^#/, '')
	url.searchParams.delete(queryKey)
	url.hash = '#' + encodeURIComponent(tab)
	win.history.replaceState(win.history.state, '', url.toString())
	return anchor === tab ? '' : anchor
}

/**
 * Whether the window has an address and a history to rewrite it in.
 *
 * @param {Window|undefined} win The window.
 * @return {boolean} True when it can be rewritten.
 */
function canRewriteUrl(win) {
	return Boolean(win?.location && win.history?.replaceState)
}

/**
 * Scroll the element with this id into view as soon as it exists, and keep it
 * there while the page settles. A lazy tab draws its panel a few frames after
 * mount, so this looks again on each animation frame, up to `frames` times.
 * Cards above the section then load their rows and push it down, so once it
 * is in view this checks its position each frame and scrolls back when it
 * moved, until it held still for `stableFrames` frames, `settleFrames` frames
 * passed, or the reader scrolled, clicked or typed themselves.
 *
 * @param {string} id The element id.
 * @param {object} options The document and frame scheduler to use, and how many frames to wait.
 * @param {Document} options.doc The document to look in.
 * @param {(callback: () => void) => void} options.nextFrame Schedules a callback for the next frame.
 * @param {number} options.frames How many frames to look before giving up.
 * @param {number} options.stableFrames How many frames the element must hold still before watching stops.
 * @param {number} options.settleFrames How many frames at most to keep the element in view.
 * @return {void}
 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-keeps-the-open-tab-in-the-address-fragment
 */
export function scrollToWhenDrawn(
	id,
	{
		doc = globalThis.document,
		nextFrame = (cb) => globalThis.window.requestAnimationFrame(cb),
		frames = 120,
		stableFrames = 30,
		settleFrames = 600,
	} = {},
) {
	if (!id || !doc) {
		return
	}
	const look = (left) => {
		const element = doc.getElementById(id)
		if (element) {
			element.scrollIntoView({ block: 'start' })
			keepInView(element, { doc, nextFrame, stableFrames, settleFrames })
			return
		}
		if (left > 0) {
			nextFrame(() => look(left - 1))
		}
	}
	look(frames)
}

/** The reader's own moves that end the watch: they now decide where the page is. */
const READER_EVENTS = ['wheel', 'touchstart', 'pointerdown', 'keydown']

/**
 * Hold a scrolled-to element in view while content above it still loads.
 *
 * @param {Element} element The element that was scrolled into view.
 * @param {object} options See scrollToWhenDrawn.
 * @param {Document} options.doc The document whose reader events end the watch.
 * @param {(callback: () => void) => void} options.nextFrame Schedules a callback for the next frame.
 * @param {number} options.stableFrames How many frames the element must hold still before watching stops.
 * @param {number} options.settleFrames How many frames at most to keep the element in view.
 * @return {void}
 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-keeps-the-open-tab-in-the-address-fragment
 */
export function keepInView(element, { doc, nextFrame, stableFrames, settleFrames }) {
	if (typeof element.getBoundingClientRect !== 'function') {
		return
	}
	let stopped = false
	const stop = () => {
		stopped = true
	}
	const listen = typeof doc?.addEventListener === 'function'
	if (listen) {
		READER_EVENTS.forEach((name) =>
			doc.addEventListener(name, stop, {
				once: true,
				passive: true,
				capture: true,
			}),
		)
	}
	const finish = () => {
		if (listen && typeof doc.removeEventListener === 'function') {
			READER_EVENTS.forEach((name) =>
				doc.removeEventListener(name, stop, { capture: true }),
			)
		}
	}
	let top = element.getBoundingClientRect().top
	const watch = (left, still) => {
		if (stopped || left <= 0 || still >= stableFrames) {
			finish()
			return
		}
		const now = element.getBoundingClientRect().top
		if (Math.abs(now - top) > 1) {
			element.scrollIntoView({ block: 'start' })
			top = element.getBoundingClientRect().top
			nextFrame(() => watch(left - 1, 0))
			return
		}
		nextFrame(() => watch(left - 1, still + 1))
	}
	nextFrame(() => watch(settleFrames, 0))
}
