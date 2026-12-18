// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DqCaseType's Versies card reads "Versie 4, 2 okt 2026 · 31 lopende zaken":
 * per version, the cases that run on it and are not finished.
 */

import { fillTemplate } from '@conduction/nextcloud-vue/src/utils/fillTemplate.js'
import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const page = read('src/menu-layout.simple.json').pages.find(
	(entry) => entry.id === 'CaseTypeDetail',
)
const versions = page.config.sideColumn.find(
	(card) => card.id === 'side-case-type-versions',
).content
const nl = read('l10n/source/nl.json').translations

describe('case type versions with their running cases (DqCaseType)', () => {
	it('counts the unfinished cases of each version', () => {
		expect(versions.aggregates.runningCases).toEqual({
			register: 'dossiq',
			schema: 'case',
			op: 'count',
			where: { caseType: '@self.id', isFinalStatus: false },
			text: {
				zero: 'no running cases',
				one: '{count} running case',
				other: '{count} running cases',
			},
		})
	})

	it('reads date · n lopende zaken, and geen lopende zaken at zero', () => {
		// A draft has no validFrom yet and reads only its last change (draft-version-date): it has no running cases,
		// so DqCaseTypeOverview's "Concept, gewijzigd 7 okt" carries no count.
		// A published version without validFrom (every shipped case type) still reads its running cases (#5841).
		expect(versions.meta.parts).toEqual([
			[
				'{validFrom|date} · {runningCases}',
				'Draft, changed {versionDate|date}',
				'{runningCases}',
			],
		])
		const text = versions.aggregates.runningCases.text
		expect([nl[text.zero], nl[text.one], nl[text.other]]).toEqual([
			'geen lopende zaken',
			'{count} lopende zaak',
			'{count} lopende zaken',
		])
	})

	it('keeps the running cases of a published version without a valid-from date (#5841)', () => {
		const [alternatives] = versions.meta.parts
		const first = (row) =>
			alternatives
				.map((template) => fillTemplate(template, row))
				.find((text) => text !== '') ?? ''
		expect(first({ isDraft: false, runningCases: '6 running cases' })).toBe(
			'6 running cases',
		)
		expect(
			first({
				isDraft: true,
				versionDate: '2026-10-07',
				runningCases: 'no running cases',
			}),
		).toMatch(/^Draft, changed /)
		expect(
			first({
				isDraft: false,
				validFrom: '2026-10-02',
				runningCases: '31 running cases',
			}),
		).toMatch(/ · 31 running cases$/)
	})
})
