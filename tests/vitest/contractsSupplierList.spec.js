/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqContracts draws a Leveranciers section under the contracts table.
 * Its first part, the supplier list, names each supplier with its
 * qualification level (verlopen once the qualification lapsed) and its
 * status, and offers a way to add a supplier.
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
const contracts = readJson(
	'src',
	'manifest.d',
	'70-privacy-and-procurement.json',
).pages.find((page) => page.id === 'Contracts').config
const supplier = readJson(
	'lib',
	'Settings',
	'register.d',
	'99-supplier-qualification-standing.json',
).components.schemas.supplier
const nl = readJson('l10n', 'source', 'nl.json').translations

describe('DqContracts supplier list', () => {
	it('lists the suppliers after the contracts, with their standing and status, and a way to add one', () => {
		const [list] = contracts.afterList
		expect(list).toMatchObject({
			id: 'contracts-supplier-list',
			type: 'record-list',
		})
		expect(nl[list.title]).toBe('Leverancierslijst')
		expect(list.content).toMatchObject({
			register: 'dossiq',
			schema: 'supplier',
			title: '{legalName}',
		})
		expect(list.content.meta.parts.map((part) => nl[part])).toEqual([
			'Kwalificatieniveau: {qualificationStanding}',
			'Laatste levering: {lastDelivery|date}',
		])
		expect(list.content.aggregates.lastDelivery).toEqual({
			register: 'dossiq',
			schema: 'supplierDelivery',
			op: 'max',
			field: 'deliveredAt',
			where: { supplier: '@self.id' },
		})
		const levels = list.content.valueLabels.qualificationStanding
		expect([
			nl[levels.qualified],
			nl[levels.provisional],
			nl[levels.expired],
		]).toEqual(['volledig', 'basis', 'verlopen'])
		expect(nl[list.content.pill.labels.active]).toBe('Actief')
		expect(nl[list.content.pill.labels.suspended]).toBe('Geschorst')
		expect(list.content.footerAction).toMatchObject({
			type: 'navigate',
			target: '/procurement/suppliers',
		})
		expect(list.content.pill.colorMap).toMatchObject({
			active: 'success',
			suspended: 'error',
		})
		expect(nl[list.content.footerAction.label]).toBe('Leverancier toevoegen')
	})

	it('has the register work out the standing: the level, or expired once the qualification lapsed', () => {
		expect(supplier.version).toBe('1.3.0')
		const standing =
			supplier.configuration['x-openregister-calculations']
				.qualificationStanding
		expect(standing.materialise).toBe(true)
		expect(standing.expression.if[1]).toBe('expired')
		expect(standing.expression.if[2]).toEqual({ prop: 'qualificationLevel' })
		expect(supplier.properties.qualificationLevel.enum).toEqual([
			'unqualified',
			'provisional',
			'qualified',
			'preferred',
			'excluded',
		])
		expect(supplier.properties.qualificationStanding.enum).toContain('expired')
		expect(supplier.properties.status.enum).toContain('suspended')
	})

	it("gives three Zuiddrecht suppliers the board's standings: full, basic, and lapsed and barred", () => {
		const objects = readJson(
			'lib',
			'Settings',
			'example-sets',
			'zuiddrecht.json',
		).objects
		const data = (key) => objects.find((o) => o.key === key).data
		expect(data('leverancier-conduction')).toMatchObject({
			qualificationLevel: 'qualified',
			qualificationValidUntil: '{{date:300}}',
		})
		expect(data('leverancier-dijkveld-beveiliging')).toMatchObject({
			qualificationLevel: 'provisional',
		})
		expect(data('leverancier-grachtzicht-juridisch')).toMatchObject({
			status: 'suspended',
			qualificationValidUntil: '{{date:-40}}',
		})
	})

	it("lists a supplier's qualifications on its page, each with its validity as a pill", () => {
		const detail = readJson(
			'src',
			'manifest.d',
			'70-privacy-and-procurement.json',
		).pages.find((page) => page.id === 'SupplierDetail').config
		const card = detail.widgets.find(
			(widget) => widget.id === 'supplier-qualifications',
		)
		expect(card.content).toMatchObject({
			register: 'dossiq',
			schema: 'procurementSupplierQualification',
			filter: { supplier: '@objectId' },
		})
		expect(nl[card.title]).toBe('Kwalificatie')
		expect(nl[card.content.meta]).toBe(
			'{summary} · geldig tot {validUntil|date}',
		)
		expect([
			nl[card.content.pill.labels.valid],
			nl[card.content.pill.labels.expiring],
			nl[card.content.pill.labels.expired],
		]).toEqual(['Geldig', 'Verloopt binnenkort', 'Verlopen'])
		expect(
			detail.layout.some(
				(cell) => cell.widgetId === 'supplier-qualifications',
			),
		).toBe(true)
	})

	it("has the register work out a qualification's validity, and ships the two questionnaires the board names", () => {
		const fragment = readJson(
			'lib',
			'Settings',
			'register.d',
			'99-supplier-qualification.json',
		).components
		const qualification = fragment.schemas.procurementSupplierQualification
		expect(qualification.properties.validityStanding.enum).toEqual([
			'valid',
			'expiring',
			'expired',
		])
		const expression =
			qualification.configuration['x-openregister-calculations']
				.validityStanding.expression
		expect(expression.if[1]).toBe('expired')
		expect(expression.if[2].if.slice(1)).toEqual(['expiring', 'valid'])
		expect(expression.if[2].if[0].lt[1].dateAdd).toMatchObject({
			amount: 30,
			unit: 'days',
		})
		expect(fragment.objects.map((row) => row.key)).toEqual([
			'kyc-financial-health',
			'certificates',
		])
		const objects = readJson(
			'lib',
			'Settings',
			'example-sets',
			'zuiddrecht.json',
		).objects.filter((o) => o.schema === 'procurementSupplierQualification')
		expect(
			objects.map((o) => [o.data.questionnaire, o.data.validUntil]),
		).toEqual([
			['kyc-financial-health', '{{date:100}}'],
			['certificates', '{{date:26}}'],
		])
	})

	it("reminds the supplier and the account managers of its contracts within 90 days of a qualification's end", () => {
		const qualification = readJson(
			'lib',
			'Settings',
			'register.d',
			'99-supplier-qualification.json',
		).components.schemas.procurementSupplierQualification
		expect(qualification.version).toBe('2.0.0')
		expect(qualification.properties.supplier.$ref).toBe('supplier')
		const rules = qualification['x-openregister-notifications']
		for (const rule of Object.values(rules)) {
			expect(rule.trigger).toMatchObject({
				type: 'scheduled',
				filter: { validUntil: { operator: 'withinNext', value: 'P90D' } },
			})
			expect(Object.keys(rule.subject).sort()).toEqual(['en', 'nl'])
		}
		expect(rules.qualificationExpiringSupplier.recipients).toEqual([
			{ kind: 'email', field: 'supplier.contactEmail' },
		])
		expect(rules.qualificationExpiringOfficers.recipients[0]).toMatchObject({
			kind: 'referrers',
			of: 'supplier',
			schema: 'supplierContract',
			property: 'supplierRef',
			recipients: [{ kind: 'field', field: 'accountManager' }],
		})
	})

	it("shows a supplier's performance as the registers derive it, and its latest deliveries", () => {
		const detail = readJson(
			'src',
			'manifest.d',
			'70-privacy-and-procurement.json',
		).pages.find((page) => page.id === 'SupplierDetail').config
		const performance = detail.widgets.find(
			(widget) => widget.id === 'supplier-performance',
		)
		expect(performance.content.endpointSource.url).toBe(
			'/apps/openregister/api/objects/aggregations/dossiq/supplierDelivery/value',
		)
		expect(performance.content.endpointSource.params).toMatchObject({
			'metrics[0][field]': 'onTimePoints',
			'metrics[1][field]': 'deviationPoints',
			'filter[supplier]': '@objectId',
			'filter[deliveredAt][gte]': '@today-365d',
		})
		expect(nl[performance.title]).toBe('Prestaties')
		expect(nl[performance.content.fields[0].template]).toBe(
			'{values.avg_onTimePoints:number}% van {values.count} leveringen, 12 maanden',
		)
		expect(nl[performance.content.footnote]).toBe(
			'Afgeleid uit de registers (leveringen, SLA-overschrijdingen, klantcontact), niet apart bijgehouden.',
		)
		const deliveries = detail.widgets.find(
			(widget) => widget.id === 'supplier-deliveries',
		)
		expect(deliveries.content).toMatchObject({
			schema: 'supplierDelivery',
			filter: { supplier: '@objectId' },
			sort: { field: 'deliveredAt', dir: 'desc' },
		})
		const delivery = readJson(
			'lib',
			'Settings',
			'register.d',
			'99-supplier-delivery.json',
		).components.schemas.supplierDelivery
		expect(
			Object.keys(delivery.configuration['x-openregister-calculations']),
		).toEqual(['onTimePoints', 'deviationPoints', 'slaPoints'])
		const rows = readJson(
			'lib',
			'Settings',
			'example-sets',
			'zuiddrecht.json',
		).objects.filter((o) => o.schema === 'supplierDelivery')
		const late = rows.filter((o) => o.data.deliveredAt !== o.data.dueAt)
		expect([
			rows.length,
			late.length,
			rows.filter((o) => o.data.deviation).length,
		]).toEqual([50, 3, 1])
	})

	it("counts a supplier's complaints as the KCC contact moments of nature complaint that name it, on its page and beside the supplier list", () => {
		const pages = readJson(
			'src',
			'manifest.d',
			'70-privacy-and-procurement.json',
		).pages
		const cards = [
			pages
				.find((page) => page.id === 'SupplierDetail')
				.config.widgets.find(
					(widget) => widget.id === 'supplier-performance',
				),
			pages
				.find((page) => page.id === 'Contracts')
				.config.afterList.find(
					(card) => card.id === 'contracts-supplier-performance',
				),
		]
		for (const card of cards) {
			const complaints = card.content.fields.find(
				(field) => field.label === 'Complaints',
			)
			expect(nl[complaints.label]).toBe('Klachten')
			expect(complaints.parts).toEqual([
				{
					countFrom: {
						register: 'dossiq',
						schema: 'contactmoment',
						filter: { supplier: '@objectId', nature: 'complaint' },
					},
					phrase: '{n} via customer contact',
					phraseZero: 'none via customer contact',
				},
			])
			expect([
				nl[complaints.parts[0].phrase],
				nl[complaints.parts[0].phraseZero],
			]).toEqual(['{n} via klantcontact', 'geen via klantcontact'])
			expect(
				card.content.fields.map((field) => field.label).slice(-2),
			).toEqual(['SLA met', 'Complaints'])
		}
		const contact = readJson(
			'lib',
			'Settings',
			'register.d',
			'99-contact-moment-about-supplier.json',
		).components.schemas.contactmoment
		expect(contact.version).toBe('1.10.0')
		expect(contact.properties.supplier).toMatchObject({
			format: 'uuid',
			$ref: 'supplier',
			facetable: true,
		})
		const nature = readJson(
			'lib',
			'Settings',
			'register.d',
			'40-kcc-werkplek.json',
		).components.schemas.contactmoment.properties.nature
		expect(nature.enum).toContain('complaint')
	})

	it("names the contract of the supplier's latest breach after the breach count", () => {
		const pages = readJson(
			'src',
			'manifest.d',
			'70-privacy-and-procurement.json',
		).pages
		const cards = [
			pages
				.find((page) => page.id === 'SupplierDetail')
				.config.widgets.find(
					(widget) => widget.id === 'supplier-performance',
				),
			pages
				.find((page) => page.id === 'Contracts')
				.config.afterList.find(
					(card) => card.id === 'contracts-supplier-performance',
				),
		]
		for (const card of cards) {
			const sla = card.content.fields.find(
				(field) => field.label === 'SLA met',
			)
			const [count, contract] = sla.parts[1].parts
			expect(sla.parts[1].separator).toBe(' ')
			expect(count.countFrom.filter).toEqual({
				supplier: '@objectId',
				slaBreached: true,
			})
			expect(contract).toEqual({
				firstFrom: {
					register: 'dossiq',
					schema: 'supplierDelivery',
					filter: { supplier: '@objectId', slaBreached: true },
					sort: { field: 'deliveredAt', dir: 'desc' },
				},
				path: 'contract',
				label: 'in contract',
				resolve: {
					register: 'dossiq',
					schema: 'supplierContract',
					labelField: 'number',
				},
			})
			expect(nl[contract.label]).toBe('in contract')
		}
	})
})
