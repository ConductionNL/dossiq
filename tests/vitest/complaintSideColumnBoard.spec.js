/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqComplaints draws a complaint's side column as Termijn, Wie
 * (Klager, Behandelaar, Klachtencoördinator) and Gerelateerd. The complaint
 * case type lists those three cards, and the Who and Related cards show on any
 * case whose type lists them, not only on social-domain cases.
 *
 * @spec openspec/changes/archive/2026-12-03-complaints-are-a-case-type/tasks.md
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
const sideIds = caseDetail.sideColumn.map((entry) =>
	typeof entry === 'string' ? entry : entry.id,
)
const complaintType = readJson(
	'lib',
	'Settings',
	'dossiq_register.json',
).components.objects.find(
	(row) =>
		row['@self']?.schema === 'caseType'
		&& row.identifier === 'klacht-behandeling',
)

describe('DqComplaints side column', () => {
	it('lists Termijn, Wie and Gerelateerd for a complaint, all cards of the side column', () => {
		expect(complaintType.sideCards).toEqual([
			'case-tile-deadline',
			'side-social-people',
			'side-related-cases',
		])
		complaintType.sideCards.forEach((id) => expect(sideIds).toContain(id))
	})

	it('shows Who on any case whose type lists it', () => {
		const who = caseDetail.sideColumn.find(
			(entry) =>
				typeof entry === 'object' && entry.id === 'side-social-people',
		)
		expect(who.visibleWhen.any).toContainEqual({
			field: '@context.caseType.sideCards',
			op: 'contains',
			value: 'side-social-people',
		})
	})

	it("shows Related only on a case whose type lists it, its type's fact lines above its cases and Escalate to a case under them", () => {
		const related = caseDetail.sideColumn.find(
			(entry) =>
				typeof entry === 'object' && entry.id === 'side-related-cases',
		)
		expect(related.visibleWhen).toEqual({
			field: '@context.caseType.sideCards',
			op: 'contains',
			value: 'side-related-cases',
		})
		const [facts, cases] = related.content.sections
		// The case type's own lines first (Melding 2026-1187, 3 eerdere klachten), silent when it declares none.
		expect(facts.endpointSource.url).toBe(
			'/apps/dossiq/api/cases/@objectId/related-facts',
		)
		expect(facts.emptyText).toBe('')
		expect(cases.endpointSource.url).toBe(
			'/apps/dossiq/api/cases/@objectId/relations',
		)
		expect(cases.emptyText).toBe('No related cases yet')
		const escalate = related.content.footerAction
		expect(escalate.label).toBe('Escalate to a case')
		expect(escalate.props.config.confirm.request).toEqual({
			method: 'POST',
			url: '/apps/dossiq/api/cases/@objectId/related-case',
		})
		expect(escalate.props.config.fields.map((field) => field.field)).toEqual([
			'caseType',
			'title',
		])
	})

	it('lists the open cases of its own type about to expire and expired, under the overview', () => {
		expect(complaintType.overviewCards).toContain('case-type-terms-at-risk')
		const widgets = readJson('src', 'menu-layout.simple.json').pages.find(
			(page) => page.id === 'CaseDetail',
		).configAppend.widgets
		const atRisk = widgets.find(
			(widget) => widget.id === 'case-type-terms-at-risk',
		)
		expect(atRisk.visibleWhen).toEqual({
			field: '@context.caseType.overviewCards',
			op: 'contains',
			value: 'case-type-terms-at-risk',
		})
		const [soon, past, escalated] = atRisk.content.sections
		// Under Verlopen, the board's escalation notice: the expired cases the term engine escalated (TermRoleNotice).
		expect(escalated.presentation).toBe('notice')
		expect(escalated.filter).toMatchObject({
			caseType: '@object.caseType',
			isFinalStatus: false,
			'deadline[lt]': '@today',
			'overdueEscalatedAt[gte]': '2000-01-01',
		})
		// The first candidate names the role it went to; the second stands in when the role type has no name.
		expect(escalated.title[0]).toContain('{overdueEscalatedRole}')
		expect(escalated.title[1]).toContain('{overdueEscalatedAt|date}')
		expect(escalated.title[1]).not.toContain('{overdueEscalatedRole}')
		expect(escalated.emptyText).toBe('')
		expect(complaintType.overdueEscalation).toEqual({
			genericRole: 'coordinator',
		})
		for (const section of [soon, past]) {
			expect(section.filter).toMatchObject({
				caseType: '@object.caseType',
				isFinalStatus: false,
				isDraft: false,
			})
			expect(section.sort).toEqual({ field: 'deadline', dir: 'asc' })
		}
		expect(soon.filter['deadline[gte]']).toBe('@today')
		expect(soon.filter['deadline[lt]']).toBe('@today+8d')
		expect(past.filter['deadline[lt]']).toBe('@today')
		expect(past.filter).not.toHaveProperty('deadline[gte]')
	})

	it('writes the term rows of a complaint under the countdown, on a complaint only', () => {
		const layout = readJson('src', 'menu-layout.simple.json').pages.find(
			(page) => page.id === 'CaseDetail',
		)
		const all = layout.configPatch.widgets['case-tile-deadline'].content.facts
		// Every other case type gets the Extension row instead (CM-06f); a complaint keeps its own Deferral row.
		const extension = all.find((row) => row.label === 'Extension')
		expect(extension.visibleWhen).toEqual({
			field: 'caseTypeIdentifier',
			op: 'neq',
			value: 'klacht-behandeling',
		})
		const facts = all.filter((row) => row !== extension)
		expect(facts.map((row) => row.label)).toEqual([
			'Statutory',
			'Deferral',
			'Acknowledgement of receipt',
		])
		for (const row of facts) {
			expect(row.visibleWhen).toEqual({
				field: 'caseTypeIdentifier',
				value: 'klacht-behandeling',
			})
			expect(row).not.toHaveProperty('field')
		}
		expect(facts[0].text).toBe(
			'{statutoryTerm|termDuration}, until {statutoryDeadline|date}',
		)
		expect(facts[1].cases[0].when).toEqual({
			field: 'extensionCount',
			op: 'gt',
			value: 0,
		})
		expect(facts[2].text[facts[2].text.length - 1]).toBe('Not sent yet')
		// The acknowledgement's own term leads when the case type names one (board: Binnen 3 dagen, verstuurd 14 okt per e-mail).
		expect(facts[2].text[0]).toBe(
			'Within {acknowledgementTerm|termDuration}, sent {acknowledgementDuty.sentAt|date}',
		)
		expect(facts[2].text).toContain(
			'Within {acknowledgementTerm|termDuration}, not sent yet',
		)
		const byEmail = facts[2].cases.find(
			(entry) => entry.when.field === 'acknowledgementDuty.channel',
		)
		expect(byEmail.when.value).toBe('email')
		expect(byEmail.text[0]).toBe(
			'Within {acknowledgementTerm|termDuration}, sent {acknowledgementDuty.sentAt|date} by e-mail',
		)
		// The filed letter is named first, so the case that holds it wins (board: ...; de brief staat in Documenten).
		const filedByEmail = facts[2].cases[1]
		expect(filedByEmail.when.all).toEqual([
			{ field: 'acknowledgementDuty.channel', value: 'email' },
			{ field: 'acknowledgementDuty.documentId', op: 'notEmpty' },
		])
		expect(filedByEmail.text[0]).toBe(
			'Within {acknowledgementTerm|termDuration}, sent {acknowledgementDuty.sentAt|date} by e-mail; the letter is in Documents',
		)
		expect(facts[2].cases.indexOf(filedByEmail)).toBeLessThan(
			facts[2].cases.indexOf(byEmail),
		)
		const filed = facts[2].cases[3]
		expect(filed.when).toEqual({
			field: 'acknowledgementDuty.documentId',
			op: 'notEmpty',
		})
		expect(filed.text[1]).toBe(
			'Sent {acknowledgementDuty.sentAt|date}; the letter is in Documents',
		)
		const letterField = readJson(
			'lib',
			'Settings',
			'register.d',
			'99-acknowledgement-letter-filed.json',
		).components.schemas.case
		expect(
			letterField.properties.acknowledgementDuty.properties.documentId.type,
		).toBe('string')
		expect(complaintType.acknowledgementTerm).toBe('P3D')
		// The case carries its type's term, materialised as statutoryTerm is, because a facts row reads the case only.
		const fragment = readJson(
			'lib',
			'Settings',
			'register.d',
			'99-case-acknowledgement-term.json',
		).components.schemas
		expect(fragment.caseType.properties.acknowledgementTerm.type).toBe('string')
		const calculation =
			fragment.case.configuration['x-openregister-calculations']
				.acknowledgementTerm
		expect(calculation).toMatchObject({
			materialise: true,
			expression: { prop: '@ref.caseType.acknowledgementTerm' },
		})
	})
})
