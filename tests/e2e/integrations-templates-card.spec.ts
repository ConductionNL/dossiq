/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Document templates row on the Integrations page reads what the template
 * seam binds (beschikking-generatie REQ-BG-VENDOR-01, "The card reads what the
 * seam bound"). With `beschikking_template_adapter` empty the seam binds
 * filinq's adapter when filinq is enabled and the mock otherwise, so the row
 * reads Configured with "Filinq renders the templates." while filinq is on,
 * and Simulated with the mock's sentence once filinq is switched off.
 *
 * Filinq is switched with occ: enabling or disabling it is the app event
 * dossiq's TemplatesConnectionListener reports the row on, and the page has
 * no control of its own for it. The instance is put back the way it was.
 * Needs integriq (the page reads its connection registry) and filinq
 * installed; skips with the reason otherwise.
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { getRequestToken } from './helpers/fixtures.ts'
import { dismissSupportDialog } from './helpers/nav.ts'
import { occRun } from './helpers/occ.ts'

const CONNECTIONS_API =
	'/index.php/apps/openregister/api/objects/integriq/app_connection'
const ADAPTER_KEY = 'beschikking_template_adapter'

let api: APIRequestContext
let filinqWasEnabled = false
let adapterBefore = ''

/**
 * Dossiq's Document templates row in integriq's registry.
 *
 * @return The row, or undefined when integriq has none.
 */
async function templatesRow(): Promise<any> {
	const res = await api.get(`${CONNECTIONS_API}?app=dossiq&_limit=200`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(res.ok(), await res.text()).toBeTruthy()
	const body = await res.json()
	return (body.results ?? body).find(
		(row: any) => row.app === 'dossiq' && row.key === 'templates',
	)
}

/**
 * Enable or disable filinq through occ, which fires the app event.
 *
 * @param on Whether filinq should be enabled.
 */
async function switchFilinq(on: boolean): Promise<void> {
	const result = await occRun([on ? 'app:enable' : 'app:disable', 'filinq'])
	expect(result.code, result.output).toBe(0)
}

/**
 * The enabled apps, as the provisioning API lists them.
 *
 * @return The app ids.
 */
async function enabledApps(): Promise<string[]> {
	const apps = await api.get('/ocs/v2.php/cloud/apps?filter=enabled&format=json', {
		headers: { 'OCS-APIRequest': 'true' },
	})
	return apps.ok() ? ((await apps.json()).ocs?.data?.apps ?? []) : []
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	await getRequestToken(api)
	const enabled = await enabledApps()
	test.skip(
		!enabled.includes('integriq'),
		"the Integrations page reads integriq's registry, and integriq is not enabled",
	)
	filinqWasEnabled = enabled.includes('filinq')
	if (!filinqWasEnabled) {
		const tried = await occRun(['app:enable', 'filinq'])
		test.skip(
			tried.code !== 0,
			`filinq is not installed on this instance: ${tried.output.trim()}`,
		)
	}
	adapterBefore = (
		await occRun(['config:app:get', 'dossiq', ADAPTER_KEY])
	).output.trim()
	if (adapterBefore !== '') {
		expect(
			(await occRun(['config:app:delete', 'dossiq', ADAPTER_KEY])).code,
		).toBe(0)
	}
})

test.afterAll(async () => {
	if (api === undefined) {
		return
	}
	if (adapterBefore !== '') {
		await occRun([
			'config:app:set',
			'dossiq',
			ADAPTER_KEY,
			'--value',
			adapterBefore,
		])
	}
	await occRun([filinqWasEnabled ? 'app:enable' : 'app:disable', 'filinq'])
	await api.dispose()
})

test.describe('the Document templates card', () => {
	test.setTimeout(180_000)

	// @e2e beschikking-generatie::the-card-reads-what-the-seam-bound
	test('reads Configured while filinq renders, and Simulated once filinq is off', async ({
		page,
	}) => {
		// GIVEN filinq enabled and the adapter key empty.
		await switchFilinq(false)
		await switchFilinq(true)
		const live = await templatesRow()
		expect(live, 'dossiq reported a Document templates row').toBeTruthy()
		expect(live.status).toBe('configured')

		await page.goto('/apps/dossiq/settings/integrations?app=dossiq')
		await dismissSupportDialog(page)
		const row = page.getByRole('row', { name: /Document templates/ })
		await expect(row).toBeVisible({ timeout: 30_000 })
		await expect(row).toContainText(/Configured|Ingericht/)
		await expect(row).not.toContainText(/Simulated|Gesimuleerd/)
		await expect(row).toContainText('Filinq renders the templates.')

		// AND with filinq disabled and the key still empty, Simulated.
		await switchFilinq(false)
		expect((await templatesRow()).status).toBe('simulated')
		await page.reload()
		await dismissSupportDialog(page)
		await expect(row).toBeVisible({ timeout: 30_000 })
		await expect(row).toContainText(/Simulated|Gesimuleerd/)
		await expect(row).toContainText(/Filinq is not installed/)
	})
})
