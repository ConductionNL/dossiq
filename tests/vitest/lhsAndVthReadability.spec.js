/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * VTH, LHS and inspections fixes (DOSSIQ-FIXES batch 11): the LHS
 * recommendation's side cards link the case and read on one or two lines,
 * the recommendations list names the case and offers no Add, and the VTH
 * settings tab translates the enforcement strategy card, marks the buttons
 * that leave for another app, gives the checklist row menu its icons and
 * lets a checklist's full name be read.
 *
 * @spec openspec/specs/lhs-advice/spec.md
 * @spec openspec/specs/admin-settings/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { fold } from './support/foldSource.js'

const root = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(root, 'src/manifest.json'), 'utf8'),
)
const admin = fs.readFileSync(
	path.join(root, 'src/views/settings/AdminRoot.vue'),
	'utf8',
)
const checklists = fs.readFileSync(
	path.join(root, 'src/views/settings/tabs/ChecklistTemplatesTab.vue'),
	'utf8',
)
const nl = JSON.parse(
	fs.readFileSync(path.join(root, 'l10n/source/nl.json'), 'utf8'),
).translations

/**
 * @param {string} id The page id.
 * @return {object} The manifest page.
 */
function page(id) {
	return manifest.pages.find((p) => p.id === id)
}

/**
 * @param {string} id The side card id.
 * @return {object} The LHS recommendation's side card.
 */
function sideCard(id) {
	return page('LhsRecommendationDetail').config.sideColumn.find(
		(card) => card.id === id,
	)
}

/**
 * @param {string} at A marker inside the NcButton.
 * @return {string} The NcButton element around the marker.
 */
function buttonAround(at) {
	const i = admin.indexOf(at)
	return admin.slice(
		admin.lastIndexOf('<NcButton', i),
		admin.indexOf('</NcButton>', i),
	)
}

describe('LHS recommendation side cards (dossiq#6064, #6063)', () => {
	it('links the case to its page in both cards', () => {
		for (const id of ['side-case', 'side-recommendation']) {
			const field = sideCard(id).content.fields.find((f) => f.path === 'case')
			expect(field.route).toEqual({
				name: 'CaseDetail',
				params: { id: '@source.case' },
			})
		}
	})

	it('stacks each label above its value in the Recommendation card', () => {
		expect(sideCard('side-recommendation').content.columns).toBe(1)
	})

	it('names severity and behaviour in sentence case, with the fourth consequence', () => {
		const fields = sideCard('side-recommendation').content.fields
		expect(fields.find((f) => f.path === 'severity').map).toEqual({
			gering: 'Minor',
			aanzienlijk: 'Considerable',
			ernstig: 'Serious',
			zeer_ernstig: 'Very serious',
		})
		expect(fields.find((f) => f.path === 'behaviour').map.calculerend).toBe(
			'Calculating',
		)
		const labels = fields.map((f) => f.label).filter(Boolean)
		expect(labels).toContain('Matrix version')
		expect(labels).toContain('Recommended by')
		expect(labels).toContain('Recommended intervention')
	})

	it('has Dutch for the new labels and the LHS behaviour words', () => {
		expect(nl['Recommended by']).toBe('Aanbevolen door')
		expect(nl['Very serious']).toBe('Zeer ernstig')
		expect(nl.Calculating).toBe('Calculerend')
		expect(nl.Criminal).toBe('Crimineel')
	})
})

describe('LHS recommendations list (dossiq#6066)', () => {
	const config = page('LhsRecommendations').config

	it('shows the case by its title and links it', () => {
		expect(config.columns[0]).toEqual({
			key: 'case',
			label: 'Case',
			labelField: 'title',
			route: 'CaseDetail',
		})
	})

	it('offers no Add, a recommendation is calculated', () => {
		expect(config.showAdd).toBe(false)
	})
})

describe('VTH settings tab (dossiq#6028, #6030, #6032, #6026)', () => {
	it('translates the enforcement strategy card', () => {
		const at = admin.indexOf('enforcementMatrixFacts() {')
		const body = admin.slice(at, admin.indexOf('\n\t\t},', at))
		expect(body).toContain("label: this.t('dossiq', 'Matrix')")
		expect(body).toContain("label: this.t('dossiq', 'Version')")
		expect(body).toContain("label: this.t('dossiq', 'Last changed')")
		expect(body).toContain(
			"emptyText: this.t('dossiq', 'No active enforcement matrix yet')",
		)
		expect(body).not.toMatch(/label: '/)
	})

	it('marks Link activity and Add rule as leaving for another app, Add checklist keeps its plus', () => {
		expect(buttonAround("t('dossiq', 'Link activity')")).toContain(
			'<OpenInNew :size="20" />',
		)
		expect(buttonAround("t('dossiq', 'Add rule')")).toContain(
			'<OpenInNew :size="20" />',
		)
		expect(buttonAround('@click="openNewChecklist"')).toContain(
			'<Plus :size="20" />',
		)
	})

	it('gives Edit and Delete in the checklist row menu their icons', () => {
		expect(fold(checklists)).toContain(
			"{ id: 'edit', label: t('dossiq', 'Edit'), icon: 'Pencil',",
		)
		expect(fold(checklists)).toContain(
			"{ id: 'delete', label: t('dossiq', 'Delete'), icon: 'DeleteOutline',",
		)
	})

	it('wraps a checklist name instead of cutting it off', () => {
		const at = checklists.indexOf(
			'.checklists-tab__item :deep(.cn-object-row__title) {',
		)
		expect(at).toBeGreaterThan(-1)
		expect(checklists.slice(at, checklists.indexOf('}', at))).toContain(
			'white-space: normal;',
		)
	})
})
