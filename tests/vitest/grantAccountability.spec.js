// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqSubsidie draws, under "Verantwoording en vaststelling", the
 * interim reports of a grant case with their assessment and the recovery
 * the settlement proposes. Both hang off the execution, two references away
 * from the case, so the two cards read GET /api/cases/{caseId}/grant-accountability,
 * where the server walks that chain. The subsidie case type lists both
 * cards after the settlement; they show on a case of the Subsidies folder,
 * as the other grant cards do.
 *
 * @spec openspec/changes/grant-cases-from-application-to-settlement/tasks.md#1.1
 */
import { buildManifest } from '@conduction/nextcloud-vue/src/utils/buildManifest.js'
import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { buildProfiledManifest } from '../../src/utils/structureProfile.js'

const ROOT = path.resolve(__dirname, '../..')
/**
 * A JSON file of the app.
 *
 * @param {...string} parts The path from the app root.
 * @return {object} The parsed file.
 */
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}

const fragments = fs
	.readdirSync(path.join(ROOT, 'src', 'manifest.d'))
	.filter((name) => name.endsWith('.json'))
	.sort()
	.map((name) => readJson('src', 'manifest.d', name))
const page = buildProfiledManifest(
	buildManifest,
	readJson('src', 'manifest.json'),
	fragments,
	readJson('src', 'menu-layout.simple.json'),
).pages.find((entry) => entry.id === 'CaseDetail').config

const reports = page.widgets.find((widget) => widget.id === 'case-grant-interim-reports')
const recovery = page.widgets.find((widget) => widget.id === 'case-grant-recovery')
const overview = page.widgets.find((widget) => widget.id === 'case-panels').content
	.tabs[0].widgetIds
const grant = readJson('lib', 'Settings', 'packages', 'subsidie', 'case-type.json').caseType
const register = readJson('lib', 'Settings', 'register.d', '50-subsidie.json').components.schemas
const routes = fs.readFileSync(path.join(ROOT, 'appinfo', 'routes.php'), 'utf8')
const en = readJson('l10n', 'en.json').translations
const nl = readJson('l10n', 'nl.json').translations

/**
 * Every string a card shows: its title, its empty and error text, its column
 * labels and values, and its state labels. A value that is one field alone
 * is the field's own text, not a string to translate.
 *
 * @param {object} card The widget.
 * @return {string[]} The strings.
 */
function stringsOf(card) {
	return [
		card.title,
		card.content.emptyText,
		card.content.errorText,
		...card.content.columns.flatMap((column) => [column.label, ...[column.value].flat()]),
		...Object.values(card.content.valueLabels.status),
	].filter((text) => !/^\{[^}]+\}$/.test(text))
}

describe('the accountability of a grant case', () => {
	it('reads both lists from one route that exists', () => {
		expect(routes).toContain(
			"'name' => 'settlement#accountability', 'url' => '/api/cases/{caseId}/grant-accountability', 'verb' => 'GET'",
		)
		for (const [card, list] of [[reports, 'interimReports'], [recovery, 'recoveries']]) {
			expect(card.type).toBe('record-list')
			expect(card.content.endpointSource).toEqual({
				url: '/apps/dossiq/api/cases/@objectId/grant-accountability',
				responsePath: list,
			})
		}
	})

	it('draws each interim report with its period, its assessment and its state', () => {
		expect(reports.content.columns.map((column) => column.label)).toEqual([
			'Number',
			'Period until',
			'Assessment',
			'Status',
		])
		expect(reports.content.columns[2].value).toEqual(['{opinion} on {assessedOn|date}', '{opinion}', 'Not yet'])
	})

	it('draws the recovery with its amount, what is paid back, its term and its state', () => {
		expect(recovery.content.columns.map((column) => column.label)).toEqual([
			'Recovery',
			'Amount',
			'Paid back',
			'Pay by',
			'Status',
		])
		expect(recovery.content.emptyText).toMatch(/^No recovery proposed\./)
	})

	it('labels and tones every state the schemas allow, and no other', () => {
		for (const [card, schema] of [[reports, 'interimReport'], [recovery, 'terugvordering']]) {
			const states = register[schema].properties.status.enum
			const status = card.content.columns.find((column) => column.label === 'Status')
			expect(Object.keys(card.content.valueLabels.status).sort()).toEqual([...states].sort())
			expect(Object.keys(status.tone.map).sort()).toEqual([...states].sort())
		}
	})

	it('shows on a grant case, where the subsidie case type lists both after the settlement', () => {
		for (const card of [reports, recovery]) {
			expect(card.visibleWhen).toEqual({
				field: '@context.caseType.category',
				op: 'in',
				value: ['Subsidies', 'Grants'],
			})
		}
		const settlement = overview.indexOf('case-settlement')
		expect(overview.indexOf('case-grant-interim-reports')).toBe(settlement + 1)
		expect(overview.indexOf('case-grant-recovery')).toBe(settlement + 2)
		expect(grant.overviewCards.slice(-3)).toEqual(['case-settlement', 'case-grant-interim-reports', 'case-grant-recovery'])
	})

	it('has every string in English and Dutch', () => {
		for (const text of [...stringsOf(reports), ...stringsOf(recovery)]) {
			expect(en[text], text).toBe(text)
			expect(nl[text], text).toBeTruthy()
		}
	})
})
