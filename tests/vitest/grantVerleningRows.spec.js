/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqGrant, Verlening: an overview row may read a case endpoint
 * (`source`) through templates, so the subsidie case type shows what the
 * application asked for and the decision granted instead of dashes.
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3.3
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({ getLanguage: () => 'nl' }))

const { resolveOverviewSections, rowSourcePathOf, rowSourcesOf } =
	await import('../../src/utils/caseOverviewSections.js')
const { formatDate } = await import('../../src/utils/caseHelpers.js')

const subsidie = JSON.parse(
	fs.readFileSync(
		path.join(
			__dirname,
			'../..',
			'lib/Settings/packages/subsidie/case-type.json',
		),
		'utf8',
	),
)
const declared = subsidie.caseType.overviewSections
function euro(amount) {
	return new Intl.NumberFormat('nl', {
		style: 'currency',
		currency: 'EUR',
		minimumFractionDigits: Number.isInteger(amount) ? 0 : 2,
		maximumFractionDigits: 2,
	}).format(amount)
}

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
const caseObject = {
	id: 'case-1',
	initiatorDisplayName: 'Buurtvereniging Oost',
	receivedAt: '2026-01-08',
}
function verlening(sources) {
	return resolveOverviewSections(declared, caseObject, {}, {}, sources).find(
		(section) => section.id === 'verlening',
	)
}

describe('overview rows that read a case endpoint', () => {
	it('names each endpoint the rows read once, and its path', () => {
		expect(rowSourcesOf(declared)).toContain('grant-chain')
		expect(
			rowSourcesOf([
				{ rows: [{ source: '../x' }, { source: 'Grant' }, { field: 'a' }] },
			]),
		).toEqual([])
		expect(rowSourcePathOf('grant-chain', 'case 1')).toBe(
			'/apps/dossiq/api/cases/case%201/grant-chain',
		)
	})

	it('fills the Verlening rows from the granting, as board DqGrant draws them', () => {
		const rows = Object.fromEntries(
			verlening({ 'grant-chain': chain }).rows.map((row) => [
				row.label,
				row.value,
			]),
		)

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
		const granting = {
			scheme: '',
			requestedAmount: 1500.5,
			decisionNumber: '',
			decisionType: '',
			decisionDate: '',
			grantedAmount: null,
			termStart: '',
			termEnd: '',
		}
		const rows = Object.fromEntries(
			resolveOverviewSections(
				declared,
				{ id: 'c' },
				{},
				{},
				{ 'grant-chain': { granting } },
			)
				.find((section) => section.id === 'verlening')
				.rows.map((row) => [row.label, row.value]),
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
			expect(values).toEqual(['—', '—', '—', '—', '—', '—'])
		}
	})
})

describe('the Verantwoording en vaststelling rows', () => {
	const verantwoording = (sources) =>
		Object.fromEntries(
			resolveOverviewSections(declared, caseObject, {}, {}, sources)
				.find((section) => section.id === 'verantwoording')
				.rows.map((row) => [row.label, row.value]),
		)

	it('read the chain, the settlements and the accountability, as board DqGrant draws them', () => {
		const rows = verantwoording({
			'grant-chain': { executions: [{ status: 'interim_report_assessed' }] },
			settlements: {
				settlements: [
					{
						status: 'determined',
						determinedAmount: 35000,
						determinationDate: '2027-05-10',
					},
				],
			},
			'grant-accountability': {
				interimReports: [
					{
						periodEnd: '2026-06-30',
						receivedOn: '2026-07-15',
						status: 'approved',
						opinion: 'voldoende',
						assessedOn: '2026-07-29',
					},
				],
				recoveries: [{ amount: 5000, status: 'draft' }],
			},
		})

		expect(rows).toEqual({
			Tussenrapportage:
				'Ontvangen '
				+ formatDate('2026-07-15')
				+ ', beoordeeld als voldoende op '
				+ formatDate('2026-07-29'),
			Eindverantwoording: 'Nog niet ingediend',
			Vaststelling:
				euro(35000) + ', vastgesteld op ' + formatDate('2027-05-10'),
			Terugvordering: euro(5000) + ', voorstel, wacht op de manager',
		})
	})

	it('name the period for a report that came in before the received day was recorded', () => {
		const rows = verantwoording({
			'grant-accountability': {
				interimReports: [
					{
						periodEnd: '2026-06-30',
						receivedOn: '',
						status: 'approved',
						opinion: 'voldoende',
						assessedOn: '2026-07-29',
					},
				],
				recoveries: [],
			},
		})

		expect(rows.Tussenrapportage).toBe(
			'Periode tot '
				+ formatDate('2026-06-30')
				+ ', beoordeeld als voldoende op '
				+ formatDate('2026-07-29'),
		)
	})

	it('say a submitted report came in on its received day', () => {
		const rows = verantwoording({
			'grant-accountability': {
				interimReports: [
					{
						periodEnd: '2026-06-30',
						receivedOn: '2026-07-15',
						status: 'submitted',
						opinion: '',
						assessedOn: '',
					},
				],
				recoveries: [],
			},
		})

		expect(rows.Tussenrapportage).toBe(
			'Ontvangen ' + formatDate('2026-07-15') + ', ingediend',
		)
	})

	it('say what has not happened yet once the answers hold nothing', () => {
		const rows = verantwoording({
			'grant-chain': { executions: [] },
			settlements: {
				settlements: [
					{
						status: 'draft',
						determinedAmount: null,
						determinationDate: '',
					},
				],
			},
			'grant-accountability': {
				interimReports: [
					{
						periodEnd: '2026-12-31',
						status: 'expected',
						opinion: '',
						assessedOn: '',
					},
				],
				recoveries: [],
			},
		})

		expect(rows).toEqual({
			Tussenrapportage:
				'Periode tot ' + formatDate('2026-12-31') + ', verwacht',
			Eindverantwoording: 'Nog niet ingediend',
			Vaststelling: 'In voorbereiding',
			Terugvordering: 'Nog geen voorstel',
		})
		expect(verantwoording({}).Vaststelling).toBe('—')
	})

	it('say, before anything is settled or recovered, when the settlement comes and below which costs a recovery follows, as board DqGrant', () => {
		// @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3-checks
		const rows = verantwoording({
			'grant-chain': { executions: [{ status: 'interim_report_assessed' }] },
			settlements: { settlements: [] },
			'grant-accountability': {
				interimReports: [],
				recoveries: [],
				granted: 24000,
			},
		})

		expect(rows.Vaststelling).toBe(
			'Nog niet: binnen 13 weken na de eindverantwoording. Het vastgestelde bedrag komt op de vaststelling, de zaak zelf verandert niet',
		)
		expect(rows.Terugvordering).toBe(
			'Nog geen voorstel. Blijven de werkelijke kosten onder '
				+ euro(24000)
				+ ', dan stelt dossiq het verschil voor op deze zaak',
		)
	})

	it("names the final report's deadline, 13 weeks after the term ends, until it is in, as board DqGrant", () => {
		// @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3-checks
		const chainWith = (status, termEnd) =>
			verantwoording({
				'grant-chain': { executions: [{ status }], granting: { termEnd } },
			}).Eindverantwoording

		expect(chainWith('in_execution', '2026-12-31')).toBe(
			'Uiterlijk ' + formatDate('2027-04-01'),
		)
		expect(
			chainWith('interim_report_assessed', '2026-12-31T00:00:00+00:00'),
		).toBe('Uiterlijk ' + formatDate('2027-04-01'))
		expect(chainWith('in_execution', '')).toBe('Nog niet ingediend')
		expect(chainWith('determination_requested', '2026-12-31')).toBe(
			'Ingediend, vaststelling gevraagd',
		)
	})

	it('reads each endpoint once', () => {
		expect(rowSourcesOf(declared).sort()).toEqual([
			'grant-accountability',
			'grant-chain',
			'settlements',
		])
	})
})

describe('a case that holds the row itself', () => {
	it('shows its own value, as the board example case writes it, before the endpoint', () => {
		const written = {
			id: 'case-2',
			properties: [
				{ name: 'aangevraagd', value: '€ 27.500 op 8 jan 2026' },
				{ name: 'terugvordering', value: 'Nog geen voorstel.' },
			],
		}
		const sections = resolveOverviewSections(
			declared,
			written,
			{},
			{},
			{
				'grant-chain': chain,
				'grant-accountability': {
					interimReports: [],
					recoveries: [{ amount: 5000, status: 'draft' }],
				},
			},
		)
		const value = (id, label) =>
			sections
				.find((section) => section.id === id)
				.rows.find((row) => row.label === label).value

		expect(value('verlening', 'Aangevraagd')).toBe('€ 27.500 op 8 jan 2026')
		expect(value('verantwoording', 'Terugvordering')).toBe('Nog geen voorstel.')
		expect(value('verlening', 'Verleend')).toBe(
			euro(24000) + ', beschikking van ' + formatDate('2026-02-12'),
		)
	})

	it('shows the example case of the package as the board draws it, with no grant records', () => {
		const example = JSON.parse(
			fs.readFileSync(
				path.join(
					__dirname,
					'../..',
					'lib/Settings/packages/subsidie/examples/20-board-case.json',
				),
				'utf8',
			),
		).rows[0]
		const sections = resolveOverviewSections(
			declared,
			example,
			{},
			{},
			{
				'grant-chain': { empty: true, executions: [] },
				settlements: { settlements: [] },
				'grant-accountability': { interimReports: [], recoveries: [] },
			},
		)
		const values = sections.flatMap((section) =>
			section.rows.map((row) => row.value),
		)

		expect(values).not.toContain('—')
	})
})
