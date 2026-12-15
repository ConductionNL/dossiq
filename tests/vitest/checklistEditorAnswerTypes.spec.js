// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The checklist editor offers the template's own answer types, each with a
 * label, and the fields those types need: choices for multiple choice, a
 * range for a number or a measurement, help text and the photo requirement
 * for every item (dossiq#6024).
 *
 * @spec openspec/specs/inspection-checklists/spec.md#inspection-checklist-admin-ui
 */

import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))

function stub(tag) {
	return {
		render() {
			return h(tag, this.$slots.default ? this.$slots.default() : [])
		},
	}
}

vi.mock('@nextcloud/vue', () => ({
	NcButton: stub('button'),
	NcLoadingIcon: stub('span'),
	NcEmptyContent: stub('div'),
	NcIconSvgWrapper: stub('span'),
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnConfirmDialog: stub('div'),
	CnFormDialog: stub('div'),
	CnObjectRow: stub('div'),
	CnRowActions: stub('span'),
}))

const ChecklistTemplatesTab = (
	await import('../../src/views/settings/tabs/ChecklistTemplatesTab.vue')
).default

/**
 * @return {object} The properties of one checklist item in the editor's schema.
 */
function itemProperties() {
	return ChecklistTemplatesTab.computed.templateSchema.call({}).properties.items
		.items.properties
}

describe('the checklist editor answer types (dossiq#6024)', () => {
	it('offers the six template types, each with a label, yes/no/n.a. by default', () => {
		const type = itemProperties().type
		expect(type.enum).toEqual([
			'yes_no_na',
			'text',
			'getal',
			'meerkeuze',
			'photo',
			'meting',
		])
		expect(Object.keys(type['x-enum-labels'])).toEqual(type.enum)
		expect(type['x-enum-labels']).toMatchObject({
			yes_no_na: 'Yes/No/N.a.',
			getal: 'Number',
			meerkeuze: 'Multiple choice',
			meting: 'Measurement',
		})
		expect(type.default).toBe('yes_no_na')
	})

	it('asks for choices only on a multiple-choice item', () => {
		const choices = itemProperties().choices
		expect(choices).toMatchObject({ type: 'array', items: { type: 'string' } })
		expect(choices['x-openregister-visible-when']).toEqual({
			field: 'type',
			equals: 'meerkeuze',
		})
	})

	it('asks for a range only on a number or measurement item', () => {
		const props = itemProperties()
		for (const key of ['numericMin', 'numericMax']) {
			expect(props[key].type).toBe('number')
			expect(props[key]['x-openregister-visible-when']).toEqual({
				field: 'type',
				in: ['getal', 'meting'],
			})
		}
	})

	it('gives every item its help text and a photo requirement of never, if no or always', () => {
		const props = itemProperties()
		expect(props.helpText.type).toBe('string')
		expect(props.photoRequired.enum).toEqual(['nooit', 'if_no', 'altijd'])
		expect(props.photoRequired['x-enum-labels']).toEqual({
			nooit: 'Never',
			if_no: 'If the answer is no',
			altijd: 'Always',
		})
		expect(props.photoRequired.default).toBe('nooit')
	})

	it('keeps the fields in the order the dialog shows them', () => {
		const props = itemProperties()
		const ordered = Object.keys(props).sort(
			(a, b) => props[a].order - props[b].order,
		)
		expect(ordered).toEqual([
			'question',
			'type',
			'choices',
			'numericMin',
			'numericMax',
			'helpText',
			'photoRequired',
			'required',
			'weight',
		])
	})
})
