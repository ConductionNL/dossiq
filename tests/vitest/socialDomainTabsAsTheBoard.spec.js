/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqSocialDomain draws a Melding Jeugdwet case with five tabs:
 * Overzicht, Onderzoek, Indicatie, Overleg and Historie. The jeugdwet case
 * type lists exactly those (read by the case page's `tabsFrom`), and each id
 * is a tab the simple profile's case panels declare.
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/tasks.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}
const panels = readJson('src', 'menu-layout.simple.json').pages.find(
	(page) => page.id === 'CaseDetail',
).configPatch.widgets['case-panels'].content.tabs
const tabIds = panels.map((tab) => tab.id || tab.widgetId)
const jeugdwet = readJson(
	'lib',
	'Settings',
	'packages',
	'jeugdwet',
	'case-type.json',
).caseType

describe('DqSocialDomain tabs', () => {
	it("shows the board's five tabs on a Melding Jeugdwet, in its order", () => {
		expect(jeugdwet.tabs).toEqual([
			'overview',
			'case-investigation-steps',
			'case-social-indications',
			'case-social-meetings',
			'case-timeline-panel',
		])
	})

	it('names only tabs the case page declares, so none is silently dropped', () => {
		for (const id of jeugdwet.tabs) {
			expect(tabIds, id).toContain(id)
		}
	})

	it('gives the board case its one case meeting, so Overleg counts 1 as drawn', () => {
		const example = readJson(
			'lib',
			'Settings',
			'packages',
			'jeugdwet',
			'examples',
			'35-case-meeting.json',
		)
		expect(example.schema).toEqual({
			app: 'dossiq',
			register: 'dossiq',
			slug: 'mdoOverleg',
		})
		const boardCase = readJson(
			'lib',
			'Settings',
			'packages',
			'jeugdwet',
			'examples',
			'20-case.json',
		).rows.find((row) => row.title === 'Melding Jeugdwet gezin Oosthaven')
		expect(example.rows).toHaveLength(1)
		expect(example.rows[0].caseIds).toEqual([boardCase.id])
		expect(
			example.rows[0].participants.filter((person) => person.extern),
		).toHaveLength(2)
	})
})
