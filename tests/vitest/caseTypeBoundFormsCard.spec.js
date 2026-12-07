/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqCaseTypeFields, Formulieren en ontvangst: the forms of other apps
 * that open a case of the type, each with its mapping state, under the
 * intake form and the receipt.
 *
 * @spec openspec/changes/case-type-bound-forms/specs/case-types/spec.md
 */

import { describe, expect, it } from 'vitest'
import nl from '../../l10n/source/nl.json'
import layout from '../../src/menu-layout.simple.json'

const page = layout.pages.find((p) => p.id === 'CaseTypeDetail')
const widgets = page.configAppend.widgets
const card = widgets.find((w) => w.id === 'case-type-bound-forms')
const fields = widgets.find((w) => w.type === 'tabs').content.tabs.find((t) => t.id === 'fields')

describe('Forms that open this case type', () => {
	it('sits right under Forms and receipt on the Fields tab', () => {
		const at = fields.widgetIds.indexOf('case-type-forms-receipt')
		expect(fields.widgetIds[at + 1]).toBe('case-type-bound-forms')
	})

	it('reads the bound forms endpoint, one row per form with its state as the pill', () => {
		expect(card.content.endpointSource).toEqual({ url: '/apps/dossiq/api/case-types/@objectId/bound-forms', responsePath: 'items' })
		expect(card.content.title).toBe('{title}')
		expect(card.content.meta).toBe('{summary}')
		expect(card.content.pill.cases[0]).toEqual({ when: { field: 'fits', op: 'eq', value: true }, label: 'Mapping fits', variant: 'success' })
		expect(card.content.pill.label).toBe('{problem}')
		expect(nl.translations['Mapping fits']).toBe('Koppeling klopt')
	})
})
