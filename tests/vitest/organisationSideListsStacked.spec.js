/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Board DqOrganisation draws "Lopende zaken" and "Open tickets" as short
 * stacked lists: the row 10px under the title, no rule above it.
 *
 * @spec openspec/changes/archive/2026-11-25-organisation-side-lists-stacked/specs/party-pages/spec.md#requirement-the-organisations-side-lists-are-short-stacked-lists
 */

import { describe, expect, it } from 'vitest'
import { expandedManifest } from './helpers/expandedManifest.js'

const side = expandedManifest().pages.find(
	(page) => page.id === 'OrganisationDetail',
).config.sideColumn

describe('organisation side lists (DqOrganisation)', () => {
	it.each(['side-open-case', 'side-open-ticket'])('%s is a stacked list', (id) => {
		expect(side.find((widget) => widget.id === id).content.density).toBe(
			'stacked',
		)
	})
})
