/*
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The objection advisory committees (bezwaaradviescommissies) page is
 * RETIRED by page-topology-cleanup D2.2. A committee is a governance body
 * administered in decidiq (migrate-committees-to-decidiq): dossiq writes it
 * there through CommitteeDelegationService and reads it back through
 * GovernanceBodyReader, and a committee assigned to a case shows through
 * the decision-making leaf. This spec asserts the page is ABSENT, as the
 * other retired pages are (page-topology-cleanup F1), not that it renders.
 *
 * The standalone "Beslissingen op bezwaar" (BezwaarDecisions) and
 * "BAC-adviezen" (BezwaarAdviceRequests) index pages were retired by the
 * case-type-navigation change (their page objects, menu entries and routes
 * were removed); their obsolete scenarios were dropped here accordingly.
 */

import { expect, test } from '@playwright/test'
import { navToRoute, trackDossiqErrors } from '../helpers/nav.ts'

test.describe('Bezwaaradviescommissies (advisory committees) page', () => {
	// @spec openspec/changes/page-topology-cleanup/specs/decision-making-surface/spec.md
	test('is retired: no committee list and no create control', async ({
		page,
	}) => {
		const errors = trackDossiqErrors(page)
		await navToRoute(page, '/settings/bezwaar-committees')
		await expect(
			page.getByRole('button', { name: 'Add Objection Advisory Committee' }),
		).toHaveCount(0)
		await expect(
			page.getByRole('link', { name: 'Objection advisory committees' }),
		).toHaveCount(0)
		await expect(page.locator('body')).not.toContainText('Internal Server Error')
		expect(errors, errors.join('\n')).toEqual([])
	})
})
