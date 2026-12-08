// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The words on a case type's Fields and Rules tabs (DOSSIQ-FIXES batch 10):
 * names with an apostrophe read as typed (#6417), the status condition field
 * is "Status" (#6420), an empty condition list says why (#6421), every field
 * type has a word (#6396), and the catalogue has one Uncategorised folder and
 * shows titles and kinds (#6397, #6398). Uses the real @nextcloud/l10n, so
 * its escaping is what is tested.
 *
 * @spec openspec/specs/case-types/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it, vi } from 'vitest'
import { actionSentence, caseTypeRuleRow, ruleFields } from '../../src/services/caseTypeRules.js'
import { buildCatalogue, catalogueEntry, folderOf } from '../../src/services/fieldCatalogue.js'
import { fieldKind } from '../../src/utils/fieldDescription.js'
import CaseTypeRuleDialog from '../../src/modals/CaseTypeRuleDialog.vue'

// The suite aliases @nextcloud/l10n to a stub that never escapes; this file
// needs the real one, whose escaping is the bug (#6417).
vi.mock('@nextcloud/l10n', async () => await import('../../node_modules/@nextcloud/l10n/dist/index.mjs'))
vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn(), post: vi.fn() } }))

const ROOT = path.resolve(__dirname, '../..')

describe('rule sentences show names as typed (#6417)', () => {
	it('does not escape an apostrophe or ampersand in an action or a status', () => {
		expect(actionSentence({ action: 'requireDocument', documentType: 'd1' }, { documentTypes: { d1: "Foto's & tekening" } }))
			.toBe("document Foto's & tekening is required")
		const row = caseTypeRuleRow(
			{ id: 'r1', when: { event: 'statusEntered', status: 's1' }, actions: [{ action: 'addTask', title: 'Check <a> "b"' }] },
			[],
			{ statuses: { s1: "Besluit's" } },
		)
		expect(row.title).toBe("If status Besluit's is entered")
		expect(row.line).toBe('then task Check <a> "b" is added')
	})

	it('names a document field and the status field as typed and capitalised (#6420)', () => {
		const fields = ruleFields({ statusTypes: [{ id: 's1', name: 'Ontvangen' }], documentTypes: [{ id: 'd1', name: "Foto's bestaande situatie" }] })
		expect(fields.map((f) => f.label)).toEqual(expect.arrayContaining(['Status', "Document Foto's bestaande situatie"]))
	})
})

describe('the rule dialog explains an empty condition list (#6421)', () => {
	it('says what to add when there is nothing a condition can name, and nothing extra otherwise', () => {
		const empty = CaseTypeRuleDialog.computed.conditionsEmptyText.call({ fields: [] })
		expect(empty).toContain('Add them on the Fields and Statuses tabs')
		expect(CaseTypeRuleDialog.computed.conditionsEmptyText.call({ fields: [{ id: 'a' }] })).toBeUndefined()
	})
})

describe('the Rules tab menu closes when an entry is chosen (#6416)', () => {
	it('sets closeAfterClick on Edit, Turn off and Delete', () => {
		const source = fs.readFileSync(path.join(ROOT, 'src/views/settings/tabs/RulesTab.vue'), 'utf8')
		for (const id of ['case-rule-edit', 'case-rule-toggle', 'case-rule-delete']) {
			expect(source).toMatch(new RegExp(`data-testid="${id}" :closeAfterClick="true"`))
		}
	})
})

describe('every field type has a word (#6396)', () => {
	it('labels each value propertyType allows', () => {
		const register = JSON.parse(fs.readFileSync(path.join(ROOT, 'lib/Settings/dossiq_register.json'), 'utf8'))
		const types = register.components.schemas.propertyDefinition.properties.propertyType.enum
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
		const { folders, fields } = buildCatalogue([
			{ id: 'a', name: 'plafond', propertyType: 'number', category: 'Uncategorised' },
			{ id: 'b', name: 'bouwkosten', propertyType: 'number' },
			{ id: 'c', name: 'kenteken', propertyType: 'string', category: 'Voertuig' },
		], 'ct-1')
		expect(folders).toEqual([{ id: 'Voertuig', name: 'Voertuig' }])
		expect(fields.filter((f) => f.folderId === undefined).map((f) => f.name)).toEqual(['plafond', 'bouwkosten'])
	})

	it('shows the title, else the definition, else the name, and the kind in words', () => {
		expect(catalogueEntry([{ id: 'a', name: 'verzoekerNaam', title: 'Naam verzoeker', propertyType: 'string' }]))
			.toMatchObject({ label: 'Naam verzoeker', typeLabel: 'Text' })
		expect(catalogueEntry([{ id: 'b', name: 'kenteken', definition: 'Kenteken', propertyType: 'json' }]))
			.toMatchObject({ label: 'Kenteken', typeLabel: 'Structured data' })
		expect(catalogueEntry([{ id: 'c', name: 'bedrag', propertyType: 'number' }]).label).toBe('bedrag')
	})
})

describe('the Fields and Statuses tab widgets (#6401, #6409)', () => {
	const manifest = JSON.parse(fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'))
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
		expect(find(manifest, 'case-type-fields-editor').content.rowTitle).toBe('plain')
	})

	it('keeps a status name unique within its case type', () => {
		expect(find(manifest, 'case-type-statuses-editor').content.formFieldOverrides.name.unique).toEqual({ filter: { caseType: '@objectId' } })
	})
})
