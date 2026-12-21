/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Boards DqContact and DqOrganisation head the Tickets card with "Alle 2
 * tickets bekijken", which opens the party's tickets in pipelinq. One ticket
 * reads "1 ticket bekijken", not "Alle 1 tickets bekijken".
 *
 * @spec openspec/changes/archive/2026-11-28-party-tickets-link/specs/party-pages/spec.md#requirement-the-tickets-card-links-to-the-partys-tickets-in-pipelinq
 */

import { fillCountLabel } from '@conduction/nextcloud-vue/src/utils/fillCountLabel.js'
import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { expandedManifest } from './helpers/expandedManifest.js'

const ROOT = path.resolve(__dirname, '../..')
const read = (file) => JSON.parse(fs.readFileSync(path.join(ROOT, file), 'utf8'))
const pages = expandedManifest().pages
const nl = read('l10n/source/nl.json').translations

describe.each(['ContactDetail', 'OrganisationDetail'])('%s Tickets card', (id) => {
	const card = pages
		.find((page) => page.id === id)
		.config.widgets.find((widget) => widget.id === 'contact-open-tickets')

	it("links to the party's tickets in pipelinq by its master entity", () => {
		expect(card.content.headerLink).toEqual({
			label: 'View {total||all }{total} {total|ticket|tickets}',
			href: '/apps/pipelinq/tickets/party/{ref}',
			params: { ref: '@object.masterEntityRef' },
		})
		expect(nl[card.content.headerLink.label]).toBe(
			'{total||Alle }{total} {total|ticket|tickets} bekijken',
		)
	})

	it('says one ticket in the singular, more in the plural', () => {
		const label = card.content.headerLink.label
		expect(fillCountLabel(label, 1, [])).toBe('View 1 ticket')
		expect(fillCountLabel(label, 2, [])).toBe('View all 2 tickets')
		expect(fillCountLabel(nl[label], 1, [])).toBe('1 ticket bekijken')
		expect(fillCountLabel(nl[label], 2, [])).toBe('Alle 2 tickets bekijken')
	})

	it('names the count in the link, not in a note beside it', () => {
		expect(card.content.headerNote).toBeUndefined()
	})
})
