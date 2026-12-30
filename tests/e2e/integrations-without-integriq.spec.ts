/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Integrations page on an instance without integriq.
 *
 * The page lists integriq's connection rows, so without integriq there is
 * nothing to list: opened by URL it shows the missing-dependency screen naming
 * Integriq, and the menu does not offer it at all (`visibleIf.appInstalled`).
 * The other admin entries of the same menu section stay, as the control.
 *
 * Runs only where integriq is NOT enabled; on an instance that has it, the
 * test skips with that reason (integrations-page.spec.ts covers that side).
 *
 * @e2e admin-settings::without-integriq-the-page-says-what-is-missing
 */

import { expect, test } from '@playwright/test'
import { PAGE_LOAD } from './helpers/nav.ts'

test.describe('Integrations without integriq', () => {
	test('the page names Integriq as missing and the menu does not list it', async ({
		page,
		request,
	}) => {
		const apps = await request.get(
			'/ocs/v2.php/cloud/apps?filter=enabled&format=json',
			{
				headers: { 'OCS-APIRequest': 'true' },
			},
		)
		expect(apps.ok()).toBeTruthy()
		const enabled = ((await apps.json()).ocs?.data?.apps ?? []) as string[]
		test.skip(
			enabled.includes('integriq'),
			'integriq is enabled here; integrations-page.spec.ts covers that side',
		)

		await page.goto('/index.php/apps/dossiq/settings/integrations', PAGE_LOAD)

		await expect(page.getByText('This feature needs another app')).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.getByText('Integriq', { exact: true })).toBeVisible()

		const navigation = page.getByRole('navigation', { name: 'Main navigation' })
		const advanced = navigation.getByRole('button', {
			name: 'Advanced',
			exact: true,
		})
		await advanced.click()
		await expect(
			navigation.getByRole('link', { name: 'Map layers' }),
			'an admin entry of the same menu section is listed',
		).toBeVisible()
		await expect(
			navigation.getByRole('link', { name: 'Integrations', exact: true }),
		).toHaveCount(0)
	})
})
