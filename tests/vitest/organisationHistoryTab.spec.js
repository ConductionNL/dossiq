/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An organisation's page has a Historie tab that lists its audit-trail entries
 * (status changes and updates), newest first, each with the user and the date.
 *
 * @spec openspec/specs/organisation-history-tab/spec.md#requirement-an-organisation-shows-its-history
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const config = JSON.parse(
	fs.readFileSync(
		path.join(ROOT, 'src/manifest.d/67-environment-organisations.json'),
		'utf8',
	),
).pages.find((entry) => entry.id === 'EnvironmentOrganisationDetail').config
const tab = config.widgets.find((entry) => entry.id === 'organisation-history')
const tabs = config.widgets.find((entry) => Array.isArray(entry.content?.tabs))
	.content.tabs

describe('the organisation history tab', () => {
	it('is the tab after Billing and shows the history widget', () => {
		const labels = tabs.map((entry) => entry.label)
		expect(labels.indexOf('Record history')).toBe(labels.indexOf('Billing') + 1)
		expect(tabs.at(-1).widgetId).toBe('organisation-history')
	})

	it("reads this organisation's audit trail for status changes and updates, newest first", () => {
		const url = new URL(
			tab.content.endpointSource.url,
			'https://example.invalid',
		)
		expect(url.pathname).toBe('/apps/openregister/api/audit-trails')
		expect(url.searchParams.get('object_uuid')).toBe('@objectId')
		const actions = url.searchParams.get('action').split(',')
		expect(actions).toContain('organisation.status_changed')
		expect(actions).toContain('organisation.updated')
		expect(url.searchParams.get('sort')).toBe('created')
		expect(url.searchParams.get('order')).toBe('DESC')
	})

	it('names each entry by its action and gives the user and the date', () => {
		expect(tab.type).toBe('record-list')
		expect(tab.content.title).toBe('{action}')
		expect(tab.content.meta).toBe('{userName} · {created|date}')
		expect(tab.content.valueLabels.action['organisation.status_changed']).toBe(
			'Status changed',
		)
	})
})
