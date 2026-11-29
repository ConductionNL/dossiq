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
 * @spec openspec/changes/admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-keeps-the-open-tab-in-the-address-fragment
 */

/**
 * Rewrite `?tab=<id>[#<anchor>]` to `#<id>` without a new history entry.
 *
 * @param {Window} win The window whose address is read and replaced.
 * @param {string} queryKey The query parameter that named the tab.
 * @return {string} The anchor the old address pointed at, or '' when there was none or nothing changed.
 * @spec openspec/changes/admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-keeps-the-open-tab-in-the-address-fragment
 */
export function moveTabQueryToFragment(win = globalThis.window, queryKey = 'tab') {
	if (!win?.location || !win.history?.replaceState) {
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
 * Scroll the element with this id into view as soon as it exists. A lazy tab
 * draws its panel a few frames after mount, so this looks again on each
 * animation frame, up to `frames` times.
 *
 * @param {string} id The element id.
 * @param {object} options The document and frame scheduler to use, and how many frames to wait.
 * @param {Document} options.doc The document to look in.
 * @param {(callback: () => void) => void} options.nextFrame Schedules a callback for the next frame.
 * @param {number} options.frames How many frames to look before giving up.
 * @return {void}
 * @spec openspec/changes/admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-admin-page-keeps-the-open-tab-in-the-address-fragment
 */
export function scrollToWhenDrawn(id, { doc = globalThis.document, nextFrame = (cb) => globalThis.window.requestAnimationFrame(cb), frames = 120 } = {}) {
	if (!id || !doc) {
		return
	}
	const look = (left) => {
		const element = doc.getElementById(id)
		if (element) {
			element.scrollIntoView({ block: 'start' })
			return
		}
		if (left > 0) {
			nextFrame(() => look(left - 1))
		}
	}
	look(frames)
}
