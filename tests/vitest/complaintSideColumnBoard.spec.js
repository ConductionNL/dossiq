/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqComplaints draws a complaint's side column as Termijn, Wie
 * (Klager, Behandelaar, Klachtencoördinator) and Gerelateerd. The complaint
 * case type lists those three cards, and the Who and Related cards show on any
 * case whose type lists them, not only on social-domain cases.
 *
 * @spec openspec/changes/complaints-are-a-case-type/tasks.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const readJson = (...parts) => JSON.parse(fs.readFileSync(path.join(ROOT, ...parts), 'utf8'))
const caseDetail = readJson('src', 'menu-layout.simple.json').pages.find((page) => page.id === 'CaseDetail').config
const sideIds = caseDetail.sideColumn.map((entry) => (typeof entry === 'string' ? entry : entry.id))
const complaintType = readJson('lib', 'Settings', 'dossiq_register.json').components.objects
	.find((row) => row['@self']?.schema === 'caseType' && row.identifier === 'klacht-behandeling')

describe('DqComplaints side column', () => {
	it('lists Termijn, Wie and Gerelateerd for a complaint, all cards of the side column', () => {
		expect(complaintType.sideCards).toEqual(['case-tile-deadline', 'side-social-people', 'side-related-cases'])
		complaintType.sideCards.forEach((id) => expect(sideIds).toContain(id))
	})

	it('shows Who on any case whose type lists it', () => {
		const who = caseDetail.sideColumn.find((entry) => typeof entry === 'object' && entry.id === 'side-social-people')
		expect(who.visibleWhen.any).toContainEqual({ field: '@context.caseType.sideCards', op: 'contains', value: 'side-social-people' })
	})

	it('shows Related only on a case whose type lists it, its type\'s fact lines above its cases and Escalate to a case under them', () => {
		const related = caseDetail.sideColumn.find((entry) => typeof entry === 'object' && entry.id === 'side-related-cases')
		expect(related.visibleWhen).toEqual({ field: '@context.caseType.sideCards', op: 'contains', value: 'side-related-cases' })
		const [facts, cases] = related.content.sections
		// The case type's own lines first (Melding 2026-1187, 3 eerdere klachten), silent when it declares none.
		expect(facts.endpointSource.url).toBe('/apps/dossiq/api/cases/@objectId/related-facts')
		expect(facts.emptyText).toBe('')
		expect(cases.endpointSource.url).toBe('/apps/dossiq/api/cases/@objectId/relations')
		expect(cases.emptyText).toBe('No related cases yet')
		const escalate = related.content.footerAction
		expect(escalate.label).toBe('Escalate to a case')
		expect(escalate.props.config.confirm.request).toEqual({ method: 'POST', url: '/apps/dossiq/api/cases/@objectId/related-case' })
		expect(escalate.props.config.fields.map((field) => field.field)).toEqual(['caseType', 'title'])
	})

	it('lists the open cases of its own type about to expire and expired, under the overview', () => {
		expect(complaintType.overviewCards).toContain('case-type-terms-at-risk')
		const widgets = readJson('src', 'menu-layout.simple.json').pages.find((page) => page.id === 'CaseDetail').configAppend.widgets
		const atRisk = widgets.find((widget) => widget.id === 'case-type-terms-at-risk')
		expect(atRisk.visibleWhen).toEqual({ field: '@context.caseType.overviewCards', op: 'contains', value: 'case-type-terms-at-risk' })
		const [soon, past] = atRisk.content.sections
		for (const section of [soon, past]) {
			expect(section.filter).toMatchObject({ caseType: '@object.caseType', isFinalStatus: false, isDraft: false })
			expect(section.sort).toEqual({ field: 'deadline', dir: 'asc' })
		}
		expect(soon.filter['deadline[gte]']).toBe('@today')
		expect(soon.filter['deadline[lt]']).toBe('@today+8d')
		expect(past.filter['deadline[lt]']).toBe('@today')
		expect(past.filter).not.toHaveProperty('deadline[gte]')
	})

	it('writes the term rows of a complaint under the countdown, on a complaint only', () => {
		const layout = readJson('src', 'menu-layout.simple.json').pages.find((page) => page.id === 'CaseDetail')
		const facts = layout.configPatch.widgets['case-tile-deadline'].content.facts
		expect(facts.map((row) => row.label)).toEqual(['Statutory', 'Deferral', 'Acknowledgement of receipt'])
		for (const row of facts) {
			expect(row.visibleWhen).toEqual({ field: 'caseTypeIdentifier', value: 'klacht-behandeling' })
			expect(row).not.toHaveProperty('field')
		}
		expect(facts[0].text).toBe('{statutoryTerm|termDuration}, until {statutoryDeadline|date}')
		expect(facts[1].cases[0].when).toEqual({ field: 'extensionCount', op: 'gt', value: 0 })
		expect(facts[2].text[facts[2].text.length - 1]).toBe('Not sent yet')
	})
})
