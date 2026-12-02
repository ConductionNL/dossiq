/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqGrant, Verlening: an overview row may read a case endpoint
 * (`source`) through templates, so the subsidie case type shows what the
 * application asked for and the decision granted instead of dashes.
 *
 * @spec openspec/changes/grant-cases-from-application-to-settlement/tasks.md#3.3
 */
import fs from 'fs'
import path from 'path'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({ getLanguage: () => 'nl' }))

const { resolveOverviewSections, rowSourcePathOf, rowSourcesOf } = await import('../../src/utils/caseOverviewSections.js')
const { formatDate } = await import('../../src/utils/caseHelpers.js')

const subsidie = JSON.parse(fs.readFileSync(path.join(__dirname, '../..', 'lib/Settings/packages/subsidie/case-type.json'), 'utf8'))
const declared = subsidie.caseType.overviewSections
const euro = (amount) => new Intl.NumberFormat('nl', { style: 'currency', currency: 'EUR', minimumFractionDigits: Number.isInteger(amount) ? 0 : 2, maximumFractionDigits: 2 }).format(amount)

const chain = {
	empty: false,
	executions: [],
	granting: {
		scheme: 'Subsidieregeling bewonersinitiatieven 2026',
		requestedAmount: 27500,
		decisionNumber: 'B-1',
		decisionType: 'verleningsbeschikking',
		decisionDate: '2026-02-12',
		grantedAmount: 24000,
		termStart: '2026-01-01',
		termEnd: '2026-12-31',
	},
}
const caseObject = { id: 'case-1', initiatorDisplayName: 'Buurtvereniging Oost', receivedAt: '2026-01-08' }
const verlening = (sources) => resolveOverviewSections(declared, caseObject, {}, {}, sources).find((section) => section.id === 'verlening')

describe('overview rows that read a case endpoint', () => {
	it('names each endpoint the rows read once, and its path', () => {
		expect(rowSourcesOf(declared)).toEqual(['grant-chain'])
		expect(rowSourcesOf([{ rows: [{ source: '../x' }, { source: 'Grant' }, { field: 'a' }] }])).toEqual([])
		expect(rowSourcePathOf('grant-chain', 'case 1')).toBe('/apps/dossiq/api/cases/case%201/grant-chain')
	})

	it('fills the Verlening rows from the granting, as board DqGrant draws them', () => {
		const rows = Object.fromEntries(verlening({ 'grant-chain': chain }).rows.map((row) => [row.label, row.value]))

		expect(rows).toEqual({
			Aanvrager: 'Buurtvereniging Oost',
			Regeling: 'Subsidieregeling bewonersinitiatieven 2026',
			Aangevraagd: euro(27500) + ' op ' + formatDate('2026-01-08'),
			Verleend: euro(24000) + ', beschikking van ' + formatDate('2026-02-12'),
			Beschikking: 'Verleningsbeschikking van ' + formatDate('2026-02-12'),
			Periode: formatDate('2026-01-01') + ' tot ' + formatDate('2026-12-31'),
		})
	})

	it('falls back to a shorter template, then a dash, when values are missing', () => {
		const granting = { scheme: '', requestedAmount: 1500.5, decisionNumber: '', decisionType: '', decisionDate: '', grantedAmount: null, termStart: '', termEnd: '' }
		const rows = Object.fromEntries(
			resolveOverviewSections(declared, { id: 'c' }, {}, {}, { 'grant-chain': { granting } })
				.find((section) => section.id === 'verlening').rows.map((row) => [row.label, row.value]),
		)

		expect(rows.Aangevraagd).toBe(euro(1500.5))
		expect(rows.Regeling).toBe('—')
		expect(rows.Verleend).toBe('—')
		expect(rows.Beschikking).toBe('—')
		expect(rows.Periode).toBe('—')
	})

	it('shows dashes while the endpoint is on its way or could not be read', () => {
		for (const sources of [{}, { 'grant-chain': null }]) {
			const values = verlening(sources).rows.map((row) => row.value)
			expect(values).toEqual(['Buurtvereniging Oost', '—', '—', '—', '—', '—'])
		}
	})
})
