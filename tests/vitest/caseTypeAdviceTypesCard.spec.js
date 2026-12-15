/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqCaseType, Fasen en taken, Adviezen bij dit zaaktype: the case type's
 * advice types as a table, edited in place, each entry the shape the register
 * fragment declares.
 *
 * @spec openspec/specs/consultation-management/spec.md
 */

import { describe, expect, it } from 'vitest'
import nl from '../../l10n/source/nl.json'
import fragment from '../../lib/Settings/register.d/93-case-type-advice-types.json'
import layout from '../../src/menu-layout.simple.json'

const page = layout.pages.find((p) => p.id === 'CaseTypeDetail')
const card = page.configAppend.widgets.find((w) => w.id === 'case-type-advice-types')
const declared =
	fragment.components.schemas.caseType.properties.adviceTypes.items.properties

describe('Advice on this case type', () => {
	it("edits caseType.adviceTypes as the board's table of four columns", () => {
		expect(card.type).toBe('field-list')
		expect(card.content.field).toBe('adviceTypes')
		expect(card.content.variant).toBe('table')
		expect(card.content.columns.map((c) => c.path)).toEqual([
			'name',
			'mandatory',
			'advisoryBody',
			'defaultTerm',
		])
		expect(nl.translations[card.title]).toBe('Adviezen bij dit zaaktype')
	})

	it('writes only fields the fragment declares, a term the pattern accepts', () => {
		const fields = card.content.add.fields
		fields.forEach((f) => expect(Object.keys(declared)).toContain(f.key))
		const pattern = new RegExp(declared.defaultTerm.pattern)
		fields
			.find((f) => f.key === 'defaultTerm')
			.options.forEach((o) => expect(o.value).toMatch(pattern))
	})

	it('offers the advisory bodies of the registry as the default advisor', () => {
		const advisor = card.content.add.fields.find((f) => f.key === 'advisoryBody')
		expect(advisor.optionsSource.url).toContain('/objects/dossiq/advisoryBody')
		expect(
			card.content.columns.find((c) => c.path === 'advisoryBody').labelsFrom,
		).toBe('advisoryBody')
	})
})
