// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The organisation page's register cards, read from the manifest the app boots.
 *
 *  - The Officers card is a read-only table with the columns the business
 *    register scenario names: name, role, authority and the date the officer
 *    took office.
 *  - The Beneficial owners card shows only while the reader's response carries
 *    the field, because the register withholds it from readers without the right.
 *
 * @spec openspec/specs/organisation-page/spec.md
 */

import { evaluateVisibleWhenLocal } from '@conduction/nextcloud-vue/src/utils/visibleWhen.js'
import { describe, expect, it } from 'vitest'
import { expandedManifest } from './helpers/expandedManifest.js'

const page = expandedManifest().pages.find((p) => p.id === 'OrganisationDetail')
const widget = (id) => page.config.widgets.find((w) => w.id === id)

describe('organisation-page: Groenwerk Van Dijk B.V. shows its two directors', () => {
	const officers = widget('org-officers')

	it('reads the officers of the company as a read-only table', () => {
		expect(officers.type).toBe('field-list')
		expect(officers.content.field).toBe('officers')
		expect(officers.content.variant).toBe('table')
		expect(officers.content.readOnly).toBe(true)
	})

	it('shows each officer with role, authority and the date they took office', () => {
		const columns = officers.content.columns
		expect(columns.map((column) => column.path)).toEqual(['name', 'role', 'authority', 'since'])
		expect(columns.find((column) => column.path === 'since').format).toBe('date-long')
	})

	it('has a place on the page, so the card is not defined and never drawn', () => {
		const pointed = [
			...page.config.layout.map((cell) => cell.widgetId),
			...page.config.widgets
				.filter((w) => w.id === 'contact-panels')
				.flatMap((w) => w.content.tabs.flatMap((tab) => tab.widgetIds || [tab.widgetId])),
		]
		expect(pointed).toContain('org-officers')
	})
})

describe('organisation-page: a reader without the right to beneficial owners sees no card', () => {
	const condition = widget('org-beneficial-owners').visibleWhen

	it('hides the card when the response does not carry the beneficial owners', () => {
		expect(evaluateVisibleWhenLocal(condition, { name: 'Groenwerk Van Dijk B.V.' })).toBe(false)
		expect(evaluateVisibleWhenLocal(condition, { beneficialOwners: [] })).toBe(false)
		expect(evaluateVisibleWhenLocal(condition, { beneficialOwners: null })).toBe(false)
	})

	it('shows the card when the reader receives at least one beneficial owner', () => {
		const data = { beneficialOwners: [{ name: 'Gerrit van Dijk', natureOfInterest: 'Shares' }] }
		expect(evaluateVisibleWhenLocal(condition, data)).toBe(true)
	})
})
