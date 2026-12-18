// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

/**
 * A phrase picked by the sign of a number is translated (REQ-SPT-01): the
 * library's conditionalPhrase takes its phrases pre-translated and a manifest
 * string is not, so dossiq registers its own, which a Dutch reader sees as
 * "249 dagen te laat" in Termijnsignalen.
 *
 * @spec openspec/specs/sign-phrases-translated/spec.md
 */
import fs from 'fs'
import path from 'path'
import { describe, expect, it, vi } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const NL = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'l10n/source/nl.json'), 'utf8'),
).translations

vi.mock('@nextcloud/l10n', async (importOriginal) => {
	const real = await importOriginal()
	const fill = (text, vars) =>
		text.replace(/\{(\w+)\}/g, (m, k) =>
			vars && Object.hasOwn(vars, k) ? String(vars[k]) : m,
		)
	const dutch = (app, text, vars) => fill(NL[text] ?? text, vars)
	return { ...real, translate: dutch, t: dutch }
})

vi.mock('../../src/store/modules/object.js', () => ({ useObjectStore: () => ({}) }))
vi.mock('../../src/store/modules/subCase.js', () => ({
	useSubCaseStore: () => ({ subCaseCounts: {} }),
}))

const { default: formatters } = await import('../../src/services/formatters.js')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
)

const OPTIONS = {
	negative: '{n} days overdue',
	zero: 'Due today',
	positive: '{n} days remaining',
}

describe('the conditionalPhrase formatter', () => {
	it("reads the phrase the sign picks in the reader's language, with the absolute value", () => {
		expect(formatters.conditionalPhrase(-249, {}, {}, OPTIONS)).toBe(
			'249 dagen te laat',
		)
		expect(formatters.conditionalPhrase(0, {}, {}, OPTIONS)).toBe(
			NL['Due today'],
		)
		expect(formatters.conditionalPhrase('3', {}, {}, OPTIONS)).toBe(
			'Nog 3 dagen',
		)
	})

	it('shows nothing for no value, and the value for a non-number or a sign without a phrase', () => {
		expect(formatters.conditionalPhrase(null, {}, {}, OPTIONS)).toBe('')
		expect(formatters.conditionalPhrase('', {}, {}, OPTIONS)).toBe('')
		expect(formatters.conditionalPhrase('soon', {}, {}, OPTIONS)).toBe('soon')
		expect(
			formatters.conditionalPhrase(
				-2,
				{},
				{},
				{ positive: '{n} days inactive' },
			),
		).toBe('-2')
	})

	it('has a Dutch phrase for every phrase the manifest declares', () => {
		const phrases = []
		const walk = (node) => {
			if (Array.isArray(node)) {
				node.forEach(walk)
			} else if (node && typeof node === 'object') {
				if (
					node.formatter === 'conditionalPhrase'
					&& node.formatterOptions
				) {
					phrases.push(...Object.values(node.formatterOptions))
				}
				Object.values(node).forEach(walk)
			}
		}
		walk(manifest)
		expect(phrases.length).toBeGreaterThan(0)
		for (const phrase of phrases) {
			expect(NL[phrase], phrase).toBeTruthy()
		}
	})
})
