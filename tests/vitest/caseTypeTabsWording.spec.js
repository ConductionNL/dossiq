// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The words on a case type's Fields and Rules tabs (DOSSIQ-FIXES batch 10):
 * names with an apostrophe read as typed (#6417), the status condition field
 * is "Status" (#6420), an empty condition list says why (#6421), every field
 * type has a word (#6396), and the catalogue has one Uncategorised folder and
 * shows titles and kinds (#6397, #6398), and the Rules tab ends with Close
 * after silence (#6418). Uses the real @nextcloud/l10n, so
 * its escaping is what is tested.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it, vi } from 'vitest'
import CaseTypeRuleDialog from '../../src/modals/CaseTypeRuleDialog.vue'
import {
	actionSentence,
	caseTypeRuleRow,
	ruleFields,
} from '../../src/services/caseTypeRules.js'
import {
	buildCatalogue,
	catalogueEntry,
	folderOf,
} from '../../src/services/fieldCatalogue.js'
import { fieldKind } from '../../src/utils/fieldDescription.js'
import { fold } from './support/foldSource.js'

// The suite aliases @nextcloud/l10n to a stub that never escapes; this file
// needs the real one, whose escaping is the bug (#6417).
vi.mock(
	'@nextcloud/l10n',
	async () => await import('../../node_modules/@nextcloud/l10n/dist/index.mjs'),
)
vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn(), post: vi.fn() } }))

const ROOT = path.resolve(__dirname, '../..')

describe('rule sentences show names as typed (#6417)', () => {
	it('does not escape an apostrophe or ampersand in an action or a status', () => {
		expect(
			actionSentence(
				{ action: 'requireDocument', documentType: 'd1' },
				{ documentTypes: { d1: "Foto's & tekening" } },
			),
		).toBe("document Foto's & tekening is required")
		const row = caseTypeRuleRow(
			{
				id: 'r1',
				when: { event: 'statusEntered', status: 's1' },
				actions: [{ action: 'addTask', title: 'Check <a> "b"' }],
			},
			[],
			{ statuses: { s1: "Besluit's" } },
		)
		expect(row.title).toBe("If status Besluit's is entered")
		expect(row.line).toBe('then task Check <a> "b" is added')
	})

	it('names a document field and the status field as typed and capitalised (#6420)', () => {
		const fields = ruleFields({
			statusTypes: [{ id: 's1', name: 'Ontvangen' }],
			documentTypes: [{ id: 'd1', name: "Foto's bestaande situatie" }],
		})
		expect(fields.map((f) => f.label)).toEqual(
			expect.arrayContaining(['Status', "Document Foto's bestaande situatie"]),
		)
	})
})

describe('the rule dialog explains an empty condition list (#6421)', () => {
	it('says what to add when there is nothing a condition can name, and nothing extra otherwise', () => {
		const empty = CaseTypeRuleDialog.computed.conditionsEmptyText.call({
			fields: [],
		})
		expect(empty).toContain('Add them on the Fields and Statuses tabs')
		expect(
			CaseTypeRuleDialog.computed.conditionsEmptyText.call({
				fields: [{ id: 'a' }],
			}),
		).toBeUndefined()
	})
})

describe('the Rules tab menu closes when an entry is chosen (#6416)', () => {
	it('sets closeAfterClick on Edit, Turn off and Delete', () => {
		const source = fs.readFileSync(
			path.join(ROOT, 'src/views/settings/tabs/RulesTab.vue'),
			'utf8',
		)
		for (const id of [
			'case-rule-edit',
			'case-rule-toggle',
			'case-rule-delete',
		]) {
			expect(fold(source)).toMatch(
				new RegExp(`data-testid="${id}" :closeAfterClick="true"`),
			)
		}
	})
})

describe('every field type has a word (#6396)', () => {
	it('labels each value propertyType allows', () => {
		const register = JSON.parse(
			fs.readFileSync(
				path.join(ROOT, 'lib/Settings/dossiq_register.json'),
				'utf8',
			),
		)
		const types =
			register.components.schemas.propertyDefinition.properties.propertyType
				.enum
		for (const type of types.filter((t) => t !== 'enum')) {
			expect(fieldKind({ propertyType: type }), type).not.toBe(type)
		}
		expect(fieldKind({ propertyType: 'json' })).toBe('Structured data')
	})
})

describe('the attribute catalogue (#6397, #6398)', () => {
	it('treats the stored default "Uncategorised" as no category, so one folder shows', () => {
		expect(folderOf({ category: 'Uncategorised' })).toBe('')
		expect(folderOf({ category: ' uncategorised ' })).toBe('')
		expect(folderOf({ category: 'Voertuig' })).toBe('Voertuig')
		const { folders, fields } = buildCatalogue(
			[
				{
					id: 'a',
					name: 'plafond',
					propertyType: 'number',
					category: 'Uncategorised',
				},
				{ id: 'b', name: 'bouwkosten', propertyType: 'number' },
				{
					id: 'c',
					name: 'kenteken',
					propertyType: 'string',
					category: 'Voertuig',
				},
			],
			'ct-1',
		)
		expect(folders).toEqual([{ id: 'Voertuig', name: 'Voertuig' }])
		expect(
			fields.filter((f) => f.folderId === undefined).map((f) => f.name),
		).toEqual(['plafond', 'bouwkosten'])
	})

	it('shows the title, else the definition, else the name, and the kind in words', () => {
		expect(
			catalogueEntry([
				{
					id: 'a',
					name: 'verzoekerNaam',
					title: 'Naam verzoeker',
					propertyType: 'string',
				},
			]),
		).toMatchObject({ label: 'Naam verzoeker', typeLabel: 'Text' })
		expect(
			catalogueEntry([
				{
					id: 'b',
					name: 'kenteken',
					definition: 'Kenteken',
					propertyType: 'json',
				},
			]),
		).toMatchObject({ label: 'Kenteken', typeLabel: 'Structured data' })
		expect(
			catalogueEntry([{ id: 'c', name: 'bedrag', propertyType: 'number' }])
				.label,
		).toBe('bedrag')
	})
})

describe('the Fields and Statuses tab widgets (#6395, #6401, #6407, #6409)', () => {
	const manifest = JSON.parse(
		fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
	)
	const find = (node, id) => {
		if (!node || typeof node !== 'object') return null
		if (node.id === id) return node
		for (const value of Object.values(node)) {
			const hit = find(value, id)
			if (hit) return hit
		}
		return null
	}

	it('draws field names plain, not as links', () => {
		expect(find(manifest, 'case-type-fields-editor').content.rowTitle).toBe(
			'plain',
		)
	})

	it.each(['case-type-statuses-editor', 'case-type-fields-editor'])(
		'%s: the dialog follows formIncludeFields and each section shows once (#6395, #6407)',
		(id) => {
			const content = find(manifest, id).content
			const overrides = content.formFieldOverrides
			const orders = content.formIncludeFields.map(
				(key) => overrides[key]?.order,
			)
			expect(orders.every((o) => typeof o === 'number')).toBe(true)
			expect([...orders].sort((a, b) => a - b)).toEqual(orders)
			const sections = content.formIncludeFields.map(
				(key) => overrides[key]?.section || '',
			)
			const runs = sections.filter(
				(section, i) => section !== '' && section !== sections[i - 1],
			)
			expect(new Set(runs).size).toBe(runs.length)
			expect(
				sections.indexOf('') === 0
					&& sections.lastIndexOf('')
						< sections.findIndex((x) => x !== ''),
			).toBe(true)
		},
	)

	it('names the inputs in words a person uses', () => {
		expect(
			find(manifest, 'case-type-statuses-editor').content.formFieldOverrides
				.isFinal.label,
		).toBe('Final status')
		const fields = find(manifest, 'case-type-fields-editor').content
			.formFieldOverrides
		expect(fields.propertyType.label).toBe('Kind')
		expect(fields.isRequired.label).toBe('Required')
	})

	it('lets a field be given a title and offered as a filter (#6394)', () => {
		const include = find(manifest, 'case-type-fields-editor').content
			.formIncludeFields
		expect(include.slice(0, 2)).toEqual(['name', 'title'])
		expect(include).toContain('filterable')
	})

	it('keeps a status name unique within its case type', () => {
		expect(
			find(manifest, 'case-type-statuses-editor').content.formFieldOverrides
				.name.unique,
		).toEqual({ filter: { caseType: '@objectId' } })
	})
})

describe('the Rules tab ends with Close after silence (#6418)', () => {
	const layout = JSON.parse(
		fs.readFileSync(path.join(ROOT, 'src/menu-layout.simple.json'), 'utf8'),
	)
	const all = []
	const walk = (node) => {
		if (Array.isArray(node)) {
			node.forEach(walk)
		} else if (node && typeof node === 'object') {
			all.push(node)
			Object.values(node).forEach(walk)
		}
	}
	walk(layout)

	it('puts the card after the rules on the Rules tab', () => {
		const tab = all.find(
			(n) =>
				n.id === 'rules'
				&& Array.isArray(n.widgetIds)
				&& n.widgetIds.includes('case-type-rules'),
		)
		expect(tab.widgetIds).toEqual([
			'case-type-rules',
			'case-type-close-after-silence',
		])
	})

	it('edits the three case type fields and says the period alone closes nothing', () => {
		const card = all.find((n) => n.id === 'case-type-close-after-silence')
		expect(card.type).toBe('data')
		expect(card.content.include).toEqual([
			'autoCloseOnSilence',
			'autoCloseAfterSilenceDays',
			'autoCloseWarningDays',
		])
		expect(card.content.footnote).toContain(
			'a period without the switch closes nothing',
		)
	})

	it('is read only on a published version', () => {
		const register = JSON.parse(
			fs.readFileSync(
				path.join(ROOT, 'lib/Settings/dossiq_register.json'),
				'utf8',
			),
		)
		const props = register.components.schemas.caseType.properties
		for (const key of [
			'autoCloseOnSilence',
			'autoCloseAfterSilenceDays',
			'autoCloseWarningDays',
		]) {
			expect(props[key]['x-openregister-readonly-when']).toEqual({
				field: 'isDraft',
				equals: false,
			})
		}
	})
})

describe('the add dialogs on the Statuses tab (#6408)', () => {
	const layout = JSON.parse(
		fs.readFileSync(path.join(ROOT, 'src/menu-layout.simple.json'), 'utf8'),
	)
	const widgets = []
	const walk = (node) => {
		if (Array.isArray(node)) {
			node.forEach(walk)
		} else if (node && typeof node === 'object') {
			if (typeof node.id === 'string' && node.content) widgets.push(node)
			Object.values(node).forEach(walk)
		}
	}
	walk(layout)
	const content = (id) => widgets.find((w) => w.id === id).content

	it.each([
		['case-type-results', 'Add result'],
		['case-type-roles', 'Add role type'],
		['case-type-document-types', 'Add document type'],
		['case-type-decision-types', 'Add decision type'],
	])(
		'%s asks only what an admin fills in, in order, never the case type',
		(id, addLabel) => {
			const c = content(id)
			expect(c.addLabel).toBe(addLabel)
			expect(c.formIncludeFields[0]).toBe('name')
			expect(c.formIncludeFields).not.toContain('caseType')
			expect(c.formIncludeFields).not.toContain('catalogus')
			const orders = c.formIncludeFields.map(
				(key) => c.formFieldOverrides[key].order,
			)
			expect([...orders].sort((a, b) => a - b)).toEqual(orders)
		},
	)

	it('asks a required generic role and the group as a picker', () => {
		const o = content('case-type-roles').formFieldOverrides
		expect(o.genericRole.required).toBe(true)
		expect(o.genericRole.enumLabels.decision_maker).toBe('Decision maker')
		expect(o.ncGroupId.widget).toBe('group')
	})

	it('asks the archival action in words and the period as a duration', () => {
		const o = content('case-type-results').formFieldOverrides
		expect(o.archivalAction.enumLabels.vernietigen).toBe('Destroy')
		expect(o.archivalPeriod.widget).toBe('duration')
	})
})
