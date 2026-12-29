// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The on-demand catalogue loader: one script tag, once, in the page's
 * language, and none when the page holds the catalogue or names no language.
 *
 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
 */

import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { onDemandCatalogue } from '../../src/l10nOnDemand.js'

const SCRIPT = {
	src: 'https://cloud.example/apps/dossiq/js/dossiq-dashboardWidgets-l10n.js?v=abc',
}

/**
 * The catalogue tags the loader appended.
 *
 * @return {Array<HTMLScriptElement>} The tags.
 */
function catalogueTags() {
	return [...document.head.querySelectorAll('script')].filter((tag) =>
		tag.src.includes('/l10n/'),
	)
}

beforeEach(() => {
	document.documentElement.setAttribute('lang', 'de-DE')
	delete window._oc_l10n_registry_translations
})

afterEach(() => {
	catalogueTags().forEach((tag) => tag.remove())
	document.documentElement.removeAttribute('lang')
	delete window._oc_l10n_registry_translations
})

describe('onDemandCatalogue', () => {
	it('appends one tag for the page language, however often it is asked', () => {
		const load = onDemandCatalogue('dossiq', SCRIPT)

		const first = load()
		const second = load()

		expect(second).toBe(first)
		expect(catalogueTags().map((tag) => tag.src)).toEqual([
			'https://cloud.example/apps/dossiq/l10n/de_DE.js?v=abc',
		])
	})

	it('appends nothing when the page names no language', async () => {
		document.documentElement.removeAttribute('lang')

		await onDemandCatalogue('dossiq', SCRIPT)()

		expect(catalogueTags()).toEqual([])
	})

	it("still loads when the page holds only another app's catalogue", () => {
		window._oc_l10n_registry_translations = { files: {} }

		onDemandCatalogue('dossiq', SCRIPT)()

		expect(catalogueTags()).toHaveLength(1)
	})
})
