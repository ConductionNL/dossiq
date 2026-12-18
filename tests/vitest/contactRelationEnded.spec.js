/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqContact "Als de relatie is beëindigd": End relationship stamps the
 * day and who pressed it, the destruction date follows two years later on
 * save, and the side card shows only while the relationship has ended.
 *
 * @spec openspec/specs/party-pages/spec.md#requirement-an-ended-relationship-names-its-destruction-date
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const page = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
).pages.find((entry) => entry.id === 'ContactDetail').config
const person = JSON.parse(
	fs.readFileSync(
		path.join(ROOT, 'lib/Settings/register.d/26-person-relation-ended.json'),
		'utf8',
	),
).components.schemas.brpPerson.properties
const action = (id) => page.headerActions.find((entry) => entry.id === id)

describe('DqContact ended relationship', () => {
	it('ends the relationship today, by the person who pressed it, after a confirmation', () => {
		const end = action('contact-end-relation')
		expect(end).toMatchObject({
			type: 'api-call',
			method: 'PATCH',
			confirm: true,
		})
		expect(end.url).toBe(
			'/apps/openregister/api/objects/dossiq/brpPerson/@objectId',
		)
		expect(end.payload).toEqual({
			relationEndedOn: '@today',
			relationEndedBy: '@me.displayName',
		})
		expect(end.visibleWhen).toEqual({ field: 'relationEndedOn', op: 'empty' })
	})

	it('restores the relationship by clearing the end', () => {
		const restore = action('contact-restore-relation')
		expect(restore.payload).toEqual({
			relationEndedOn: null,
			relationEndedBy: null,
		})
		expect(restore.visibleWhen).toEqual({
			field: 'relationEndedOn',
			op: 'notEmpty',
		})
	})

	it('computes the destruction date two years after the end, on save', () => {
		expect(person.destructionDate.computed.evaluateOn).toBe('save')
		expect(person.destructionDate.computed.expression).toContain(
			"date_modify('+2 years')",
		)
		expect(person.destructionDate.readOnly).toBe(true)
	})

	it('shows the card only while the relationship has ended', () => {
		const card = page.sideColumn.find(
			(widget) => widget.id === 'side-relation-ended',
		)
		expect(card.visibleWhen).toEqual({
			field: 'relationEndedOn',
			op: 'notEmpty',
		})
		expect(
			card.content.fields.map((field) => field.label).filter(Boolean),
		).toEqual(['Relationship ended', 'Destruction'])
	})
})
