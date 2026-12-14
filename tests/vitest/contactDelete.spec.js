/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqContact "Contact verwijderen": Delete contact under More asks first,
 * naming how many cases and tickets hang on the contact, says they keep their
 * data, and leaves for the contact list once the contact is gone.
 *
 * @spec openspec/specs/party-pages/spec.md#requirement-deleting-a-contact-and-the-avg-requests-sit-under-meer
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const page = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src/manifest.json'), 'utf8'),
).pages.find((entry) => entry.id === 'ContactDetail').config
const nl = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'l10n/source/nl.json'), 'utf8'),
).translations
const action = page.headerActions.find((entry) => entry.id === 'contact-delete')

describe('DqContact Delete contact', () => {
	it('deletes the person and leaves for the contact list', () => {
		expect(action).toMatchObject({
			type: 'api-call',
			method: 'DELETE',
			onSuccessRoute: 'Contacts',
		})
		expect(action.url).toBe(
			'/apps/openregister/api/objects/dossiq/brpPerson/@objectId',
		)
	})

	it('always asks first, naming the cases and tickets that hang on the contact', () => {
		expect(action.confirm).toBe(true)
		expect(action.confirmCounts.cases).toEqual({
			register: 'dossiq',
			schema: 'case',
			filter: { requester: '@objectId' },
		})
		expect(action.confirmCounts.tickets).toMatchObject({
			url: '/apps/dossiq/api/parties/open-tickets/list',
			zeroWhenMissing: true,
		})
		expect(action.confirmMessage).toContain('{count.cases}')
		expect(action.confirmMessage).toContain('{count.tickets}')
		expect(action.confirmMessageWithoutCounts).not.toMatch(/\{/)
	})

	it('shows only to whoever may delete a person', () => {
		expect(action.requires).toEqual({
			register: 'dossiq',
			schema: 'brpPerson',
			action: 'delete',
			whenDenied: 'hide',
		})
	})

	it('speaks the board words in Dutch', () => {
		expect(nl[action.label]).toBe('Contact verwijderen')
		expect(nl[action.confirmLabel]).toBe('Toch verwijderen')
		expect(nl[action.confirmMessage]).toContain(
			'Zaken en tickets houden hun gegevens maar verwijzen niet meer naar dit contact.',
		)
	})
})
