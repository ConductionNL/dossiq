/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqOrganisation draws six tabs, Contactpersonen among them; the
 * Hoofdcontact card opens that tab too.
 *
 * @spec openspec/changes/archive/2026-11-25-organisation-contact-persons-tab/specs/party-pages/spec.md#requirement-an-organisations-contact-persons-have-their-own-tab
 */

import { describe, expect, it } from 'vitest'
import { expandedManifest } from './helpers/expandedManifest.js'

const config = expandedManifest().pages.find(
	(page) => page.id === 'OrganisationDetail',
).config
const tabs = config.widgets.find((widget) => widget.id === 'contact-panels').content
	.tabs

describe('DqOrganisation tab strip', () => {
	it("draws the board's tabs in the strip: contact persons after contact moments, the register tabs after files", () => {
		expect(
			tabs
				.filter((tab) => tab.overflow !== true)
				.map((tab) => tab.widgetId ?? 'overview'),
		).toEqual([
			'overview',
			'contact-cases',
			'contact-moments',
			'org-contact-persons',
			'contact-documents',
			'org-establishments',
			'org-officers',
			'org-beneficial-owners',
			'contact-history',
		])
		expect(
			tabs.find((tab) => tab.widgetId === 'org-contact-persons').countFrom,
		).toBeDefined()
	})

	it("keeps the board's six tabs at a count of 0, and shows a register tab only with rows", () => {
		// hideEmpty moved Contact moments and Contact persons out of the strip
		// for every organisation without them (cov-unit-7, 11 Dec).
		const panels = config.widgets.find(
			(widget) => widget.id === 'contact-panels',
		).content
		expect(panels.hideEmpty).not.toBe(true)
		const board = [
			'contact-cases',
			'contact-moments',
			'org-contact-persons',
			'contact-documents',
			'contact-history',
		]
		for (const id of board) {
			expect(
				tabs.find((tab) => tab.widgetId === id).visibleWhen,
			).toBeUndefined()
		}
		for (const [id, field] of [
			['org-establishments', 'establishments'],
			['org-officers', 'officers'],
			['org-beneficial-owners', 'beneficialOwners'],
		]) {
			expect(tabs.find((tab) => tab.widgetId === id).visibleWhen).toEqual({
				field,
				op: 'notEmpty',
			})
		}
	})

	it('lets the main contact card open it', () => {
		expect(
			config.sideColumn.find((entry) => entry.id === 'side-main-contact')
				.content.link.tab,
		).toBe('org-contact-persons')
	})
})
