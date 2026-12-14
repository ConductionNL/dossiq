// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * dossiq#6337 (app half): the Icon and Colour selects of New case type and of
 * the case type's Edit form name each option in words ("Office building",
 * "Light blue"), translated, instead of component names and stored values.
 * The icon-and-name-on-one-line layout is the library half.
 *
 * @spec openspec/specs/case-type-overview-cards/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const manifest = read('src/manifest.json')
const nl = read('l10n/source/nl.json').translations
const en = read('l10n/source/en.json').translations
function overrides(id) {
	return manifest.pages.find((p) => p.id === id).config.fieldOverrides
}

describe.each(['CaseTypes', 'CaseTypeDetail'])('%s', (id) => {
	it('names every icon option in words, in Dutch too', () => {
		const { enum: icons, enumLabels } = overrides(id).icon
		expect(Object.keys(enumLabels).sort()).toEqual([...icons].sort())
		for (const label of Object.values(enumLabels)) {
			expect(label).not.toMatch(/[a-z][A-Z]/)
			expect(en[label], label).toBe(label)
			expect(nl[label], label).toBeTruthy()
		}
	})

	it('names every colour option in words, in Dutch too', () => {
		const { optionSwatches, enumLabels } = overrides(id).colour
		expect(Object.keys(enumLabels).sort()).toEqual(
			Object.keys(optionSwatches).sort(),
		)
		for (const label of Object.values(enumLabels)) {
			expect(en[label], label).toBe(label)
			expect(nl[label]).not.toBe(label)
		}
	})
})
