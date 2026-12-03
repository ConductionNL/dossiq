/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqTender draws, under Wie, the notice that the bids stay
 * confidential until the award: only the evaluation team sees the prices and
 * the scores, then the Contract card and the self-declarations (UEA) card.
 * The tender case type lists them in its side column.
 *
 * @spec openspec/changes/tenders-run-on-the-tender-case-type/tasks.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const readJson = (...parts) => JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
const caseDetail = readJson('src', 'menu-layout.simple.json').pages.find((page) => page.id === 'CaseDetail').config
const notice = caseDetail.sideColumn.find((entry) => typeof entry === 'object' && entry.id === 'side-tender-confidential')
const tenderType = readJson('lib', 'Settings', 'packages', 'aanbesteding', 'case-type.json').caseType
const nl = readJson('l10n', 'nl.json').translations

describe('DqTender side column', () => {
	it('lists Termijn, Wie, the confidentiality notice, Contract and the self-declarations before Status', () => {
		expect(tenderType.sideCards).toEqual(['case-tile-deadline', 'side-social-people', 'side-tender-confidential', 'side-case-contract', 'side-tender-declarations', 'case-banner-stack'])
	})

	it('counts the signed self-declarations out of the bids, and offers the register\'s export', () => {
		const card = caseDetail.sideColumn.find((entry) => typeof entry === 'object' && entry.id === 'side-tender-declarations')
		expect(card.visibleWhen).toEqual({ field: '@context.caseType.sideCards', op: 'contains', value: 'side-tender-declarations' })
		expect(nl[card.title]).toBe('Eigen verklaringen (UEA)')
		const [received, register] = card.content.fields
		expect(nl[received.label]).toBe('Ontvangen')
		expect(received.parts[0].countFrom).toEqual({ register: 'dossiq', schema: 'bid', filter: { case: '@objectId', selfDeclaration: 'signed' } })
		expect(nl[received.parts[1].text]).toBe('van')
		expect(received.parts[2].countFrom).toEqual({ register: 'dossiq', schema: 'bid', filter: { case: '@objectId' } })
		expect(nl[received.parts[2].phrase]).toBe('{n} inschrijvers, ondertekend')
		expect(nl[register.parts[0].text]).toBe('UEA-verklaringen, per inschrijver één verklaring')
		expect(card.content.link).toMatchObject({ hrefBase: '/apps/openregister/api/objects/dossiq/bid', href: 'export?format=xml&case={id}' })
		expect(nl[card.content.link.label]).toBe('EML-bestand downloaden (Eigen Verklaring, XML)')
	})

	it('gives every board bid a signed self-declaration', () => {
		const bids = readJson('lib', 'Settings', 'packages', 'aanbesteding', 'examples', '51-board-bids.json').rows
		expect(bids).toHaveLength(5)
		expect(bids.every((bid) => bid.selfDeclaration === 'signed')).toBe(true)
	})

	it('shows the contract the case led to, or how it comes, with the way to Contracts', () => {
		const contract = caseDetail.sideColumn.find((entry) => typeof entry === 'object' && entry.id === 'side-case-contract')
		expect(contract.visibleWhen).toEqual({ field: '@context.caseType.sideCards', op: 'contains', value: 'side-case-contract' })
		expect(contract.content.schema).toBe('supplierContract')
		expect(contract.content.filter).toEqual({ caseRef: '@objectId' })
		expect(nl[contract.content.emptyText]).toBe('Na de definitieve gunning maak je het contract aan. Het komt bij de andere contracten te staan.')
		expect(contract.content.footerAction).toMatchObject({ type: 'navigate', target: '/procurement/contracts' })
		expect(nl[contract.content.footerAction.label]).toBe('Naar contracten')
	})

	it('says the bids stay confidential until the award, on a tender only', () => {
		expect(notice.type).toBe('banner')
		expect(notice.visibleWhen).toEqual({ field: '@context.caseType.tenderChain', op: 'eq', value: true })
		expect(notice.content.icon).toBe('LockOutline')
		expect(nl[notice.content.lead]).toBe('Inschrijvingen zijn vertrouwelijk tot de gunning.')
		expect(nl[notice.content.text]).toBe('Alleen het beoordelingsteam ziet de prijzen en de scores.')
	})
})
