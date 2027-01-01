// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2027 Conduction B.V.

/**
 * What My Work declares for when the urgency ranking cannot be had.
 *
 * My Work is the Cases page's `my-work` view sorted by `urgency`, an option
 * whose rows come from GET /api/work-queue. When that endpoint fails,
 * nextcloud-vue's CnIndexPage lists the page's own rows in the option's
 * `order` and shows the option's `failedNote`. Both halves of the scenario
 * are therefore the manifest's to declare: a wrong `order` or a missing note
 * renders a list that fails silently, which is why the manifest is read from
 * disk here.
 *
 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)
/**
 * The translations of one source catalogue.
 *
 * @param {string} locale The locale, for example `nl`.
 * @return {Record<string, string>}
 */
function catalogue(locale) {
	return JSON.parse(
		fs.readFileSync(path.join(ROOT, 'l10n', 'source', `${locale}.json`), 'utf8'),
	).translations
}

const casesPage = manifest.pages.find((page) => page.id === 'Cases')
const urgency = casesPage.config.sortSelectOptions.find((option) => option.value === 'urgency')

describe('My Work when the work queue fails', () => {
	it('opens My Work on the urgency order that the work queue ranks', () => {
		const myWork = casesPage.config.defaultSavedViews.find((view) => view.slug === 'my-work')

		expect(myWork.overrides.sortOption).toBe('urgency')
		expect(urgency.source.url).toBe('/apps/dossiq/api/work-queue')
	})

	it('falls back to the page\'s own list ordered by deadline', () => {
		// The fallback order is the option's `order`, read by the page itself,
		// so it is the deadline and nothing else ranks before it.
		expect(urgency.order).toBe('deadline')
	})

	it('says in one line that the order is by deadline, in English and Dutch', () => {
		expect(urgency.source.failedNote).toBe('Ordered by deadline: the urgency could not be computed.')
		expect(catalogue('en')[urgency.source.failedNote]).toBe(urgency.source.failedNote)
		expect(catalogue('nl')[urgency.source.failedNote]).toBe('Gesorteerd op termijn: de urgentie kon niet worden berekend.')
	})
})
