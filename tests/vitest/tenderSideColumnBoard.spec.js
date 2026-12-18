/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqTender draws, under Wie, the notice that the bids stay
 * confidential until the award: only the evaluation team sees the prices and
 * the scores, then the Contract card, the self-declarations (UEA) card and
 * the procurement and contract figures the contracts register counts.
 * The tender case type lists them in its side column.
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type/tasks.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
function readJson(...parts) {
	return JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
}
const caseDetail = readJson('src', 'menu-layout.simple.json').pages.find(
	(page) => page.id === 'CaseDetail',
).config
const notice = caseDetail.sideColumn.find(
	(entry) => typeof entry === 'object' && entry.id === 'side-tender-confidential',
)
const tenderType = readJson(
	'lib',
	'Settings',
	'packages',
	'aanbesteding',
	'case-type.json',
).caseType.find((row) => row.title === 'Aanbesteding')
const nl = readJson('l10n', 'source', 'nl.json').translations

describe('DqTender side column', () => {
	it('lists Termijn, Wie, the confidentiality notice, Contract, the self-declarations and the figures before Status', () => {
		expect(tenderType.sideCards).toEqual([
			'case-tile-deadline',
			'side-social-people',
			'side-tender-confidential',
			'side-case-contract',
			'side-tender-declarations',
			'side-procurement-figures',
			'case-banner-stack',
		])
	})

	it("has the registers count the figures, as tiles in the board's order", () => {
		const card = caseDetail.sideColumn.find(
			(entry) =>
				typeof entry === 'object' && entry.id === 'side-procurement-figures',
		)
		const running = { status: ['active', 'renewal-decision'] }
		expect(card.visibleWhen).toEqual({
			field: '@context.caseType.sideCards',
			op: 'contains',
			value: 'side-procurement-figures',
		})
		expect(nl[card.title]).toBe('Inkoop en contracten in cijfers')
		expect(card.content).toMatchObject({ layout: 'tiles', tileStyle: 'figures' })
		const [late, ending, eu, long] = card.content.fields
		expect(nl[late.label]).toBe('Gunning zonder publicatie')
		expect(late.countFrom).toEqual({
			register: 'dossiq',
			schema: 'publicationNotice',
			filter: {
				noticeType: 'gunningsbericht',
				state: ['draft', 'submitted', 'rejected'],
				publishBy: { lt: '@today' },
			},
		})
		expect(nl[late.note.parts[0].text]).toBe(
			'Niet gepubliceerd binnen 30 dagen na de definitieve gunning (Aw 2012 art. 2.130)',
		)
		expect(nl[ending.label]).toBe('Aflopend binnen 90 dagen')
		expect(ending.countFrom).toEqual({
			register: 'dossiq',
			schema: 'supplierContract',
			filter: { ...running, endDate: { gte: '@today', lt: '@today+90d' } },
		})
		expect(nl[ending.note.parts[0].text]).toBe('Van de')
		expect(ending.note.parts[1].countFrom).toEqual({
			register: 'dossiq',
			schema: 'supplierContract',
			filter: running,
		})
		expect(nl[ending.note.parts[1].phrase]).toBe(
			'{n} lopende en te verlengen contracten',
		)
		expect(nl[eu.label]).toBe('Op of boven de EU-drempel')
		expect(eu.countFrom).toEqual({
			register: 'dossiq',
			schema: 'publicationNotice',
			filter: {
				noticeType: 'aankondiging',
				targetPlatform: 'ted-ojeu',
				state: 'confirmed',
			},
		})
		expect(eu.note.parts[1].countFrom).toEqual({
			register: 'dossiq',
			schema: 'case',
			filter: { caseType: '@object.caseType', parentCase: null },
		})
		expect(nl[eu.note.parts[1].phrase]).toBe(
			'{n} aanbestedingen, aangekondigd op TED',
		)
		expect(nl[long.label]).toBe('Looptijd langer dan 4 jaar')
		expect(long.countFrom).toEqual({
			register: 'dossiq',
			schema: 'supplierContract',
			filter: { ...running, termMonths: { gt: 48 } },
		})
		expect(nl[long.note.parts[0].text]).toBe(
			'Elk met een motivering (Aw 2012 art. 2.140)',
		)
		expect(nl[card.content.footnote]).toBe(
			'Geteld door de registers van aanbestedingen en contracten; dossiq telt zelf niets op.',
		)
	})

	it("lists the tender's TED notices on the Overview, from the publication notices", () => {
		const widgets = readJson('src', 'menu-layout.simple.json').pages.find(
			(page) => page.id === 'CaseDetail',
		).configAppend.widgets
		const notices = widgets.find((widget) => widget.id === 'case-tender-notices')
		expect(notices.visibleWhen).toEqual({
			field: '@context.caseType.tenderChain',
			op: 'eq',
			value: true,
		})
		expect(nl[notices.title]).toBe('TED-aankondigingen')
		expect(notices.content).toMatchObject({
			register: 'dossiq',
			schema: 'publicationNotice',
			filter: { tender: '@objectId', targetPlatform: 'ted-ojeu' },
		})
		expect(nl[notices.content.columns[0].enumLabels.gunningsbericht]).toBe(
			'Aankondiging van een gegunde opdracht',
		)
		expect(nl[notices.content.columns[3].enumLabels.confirmed]).toBe(
			'Gepubliceerd',
		)
		expect(tenderType.overviewCards).toEqual([
			'case-tender-ranking',
			'case-overview-sections',
			'case-tender-material-change',
			'case-tender-notices',
		])
	})

	it("gives the board tender the board's three TED notices, the award notice still a draft", () => {
		const rows = readJson(
			'lib',
			'Settings',
			'packages',
			'aanbesteding',
			'examples',
			'70-publication-notices.json',
		).rows
		const board = rows.filter(
			(row) => row.tender === 'd3d3ce16-beec-55ad-a111-8b354098add2',
		)
		expect(
			board.map((row) => [row.noticeType, row.externalRef ?? null, row.state]),
		).toEqual([
			['aankondiging', '2026/S 112-345678', 'confirmed'],
			['rectificatie', '2026/S 130-401122', 'confirmed'],
			['gunningsbericht', null, 'draft'],
		])
	})

	it("has the register work out a contract's term in months, so a list can filter on it", () => {
		const contract = readJson(
			'lib',
			'Settings',
			'register.d',
			'99-supplier-contract-term.json',
		).components.schemas.supplierContract
		expect(contract.version).toBe('1.4.0')
		expect(
			contract.configuration['x-openregister-calculations'].termMonths,
		).toMatchObject({
			type: 'integer',
			materialise: true,
			expression: {
				monthsElapsed: [{ prop: 'endDate' }, { prop: 'startDate' }],
			},
		})
		expect(contract.properties.termMonths).toMatchObject({
			type: 'integer',
			readOnly: true,
		})
		expect(contract.properties.termReason.type).toBe('string')
	})

	it("counts the signed self-declarations out of the bids, and offers the register's export", () => {
		const card = caseDetail.sideColumn.find(
			(entry) =>
				typeof entry === 'object' && entry.id === 'side-tender-declarations',
		)
		expect(card.visibleWhen).toEqual({
			field: '@context.caseType.sideCards',
			op: 'contains',
			value: 'side-tender-declarations',
		})
		expect(nl[card.title]).toBe('Eigen verklaringen (UEA)')
		const [received, register] = card.content.fields
		expect(nl[received.label]).toBe('Ontvangen')
		expect(received.parts[0].countFrom).toEqual({
			register: 'dossiq',
			schema: 'bid',
			filter: { case: '@objectId', selfDeclaration: 'signed' },
		})
		expect(nl[received.parts[1].text]).toBe('van')
		expect(received.parts[2].countFrom).toEqual({
			register: 'dossiq',
			schema: 'bid',
			filter: { case: '@objectId' },
		})
		expect(nl[received.parts[2].phrase]).toBe('{n} inschrijvers, ondertekend')
		expect(nl[register.parts[0].text]).toBe(
			'UEA-verklaringen, per inschrijver één verklaring',
		)
		expect(card.content.link).toMatchObject({
			hrefBase: '/apps/openregister/api/objects/dossiq/bid',
			href: 'export?format=xml&case={id}',
		})
		expect(nl[card.content.link.label]).toBe(
			'EML-bestand downloaden (Eigen Verklaring, XML)',
		)
	})

	it("marks a late bid in both bid lists with the board's pill and note", () => {
		const simple = readJson('src', 'menu-layout.simple.json')
			.pages.find((page) => page.id === 'CaseDetail')
			.configAppend.widgets.find((widget) => widget.id === 'case-tender-bids')
		const full = JSON.stringify(readJson('src', 'manifest.json'))
		const fullList = JSON.parse(
			full.slice(
				full.indexOf('{"id":"case-tender-bid-list"'),
				full.indexOf(
					',"emptyText":"No bids received yet"',
					full.indexOf('{"id":"case-tender-bid-list"'),
				),
			) + '}}',
		)
		for (const list of [simple, fullList]) {
			const column = list.content.columns.find(
				(col) => col.key === 'timeliness',
			)
			expect(nl[column.enumLabels.late]).toBe('Laat ingediend')
			expect(nl[column.enumLabels['on-time']]).toBe('Op tijd')
			expect(nl[list.content.footnote]).toBe(
				'Een late inschrijving wordt bewaard met de aantekening laat ingediend en telt niet mee in de beoordeling, tenzij de inkoper dat met reden anders beslist.',
			)
		}
	})

	it('gives every board bid a signed self-declaration', () => {
		const bids = readJson(
			'lib',
			'Settings',
			'packages',
			'aanbesteding',
			'examples',
			'51-board-bids.json',
		).rows
		expect(bids).toHaveLength(5)
		expect(bids.every((bid) => bid.selfDeclaration === 'signed')).toBe(true)
	})

	it('shows the contract the case led to, or how it comes, with the way to Contracts', () => {
		const contract = caseDetail.sideColumn.find(
			(entry) =>
				typeof entry === 'object' && entry.id === 'side-case-contract',
		)
		expect(contract.visibleWhen).toEqual({
			field: '@context.caseType.sideCards',
			op: 'contains',
			value: 'side-case-contract',
		})
		expect(contract.content.schema).toBe('supplierContract')
		expect(contract.content.filter).toEqual({ caseRef: '@objectId' })
		expect(nl[contract.content.emptyText]).toBe(
			'Na de definitieve gunning maak je het contract aan. Het komt bij de andere contracten te staan.',
		)
		expect(contract.content.footerAction).toMatchObject({
			type: 'navigate',
			target: '/procurement/contracts',
		})
		expect(nl[contract.content.footerAction.label]).toBe('Naar contracten')
	})

	it('says the bids stay confidential until the award, on a tender only', () => {
		expect(notice.type).toBe('banner')
		expect(notice.visibleWhen).toEqual({
			field: '@context.caseType.tenderChain',
			op: 'eq',
			value: true,
		})
		expect(notice.content.icon).toBe('LockOutline')
		expect(nl[notice.content.lead]).toBe(
			'Inschrijvingen zijn vertrouwelijk tot de gunning.',
		)
		expect(nl[notice.content.text]).toBe(
			'Alleen het beoordelingsteam ziet de prijzen en de scores.',
		)
	})
})
