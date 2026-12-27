// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The English and Dutch catalogues carry the words the app shell shows:
 * the navigation, the form labels and the buttons. English is the source
 * language, so its entry is the string itself; Dutch is a real translation.
 *
 * @spec openspec/specs/dossiq-app-scaffold/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')

/**
 * One locale's source catalogue.
 *
 * @param {string} locale The locale code.
 * @return {object} Its translations by English string.
 */
function catalogue(locale) {
	return JSON.parse(
		fs.readFileSync(path.join(ROOT, 'l10n', 'source', locale + '.json'), 'utf8'),
	).translations
}

const en = catalogue('en')
const nl = catalogue('nl')

describe('the app shell words in English and Dutch', () => {
	it.each([
		['Dashboard', 'Dashboard'],
		['Cases', 'Zaken'],
		['Tasks', 'Taken'],
		['My work', 'Mijn werk'],
	])('names the navigation entry %s as %s in Dutch', (english, dutch) => {
		expect(en[english]).toBe(english)
		expect(nl[english]).toBe(dutch)
	})

	it.each([
		['Title', 'Titel'],
		['Description', 'Omschrijving'],
		['Status', 'Status'],
		['Save', 'Opslaan'],
		['Delete', 'Verwijderen'],
		['New case', 'Nieuwe zaak'],
	])('names the label or button %s as %s in Dutch', (english, dutch) => {
		expect(en[english]).toBe(english)
		expect(nl[english]).toBe(dutch)
	})
})
