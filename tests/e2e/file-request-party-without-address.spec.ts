/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A file request is addressed to a party of the case (people-on-the-case,
 * REQ-POC-005b "A person with no address is shown and disabled"): the Files
 * tab's "Request a file from a party" dialog lists every person linked to the
 * case; one without an email address is listed, cannot be picked, and says
 * why beside their name, while a person with an address can be picked.
 *
 * WHAT THIS SPEC WRITES. One archival case (purged afterwards), two person
 * links on it through OpenRegister's contacts endpoint (removed with the case),
 * and one Nextcloud user with an email address (deleted afterwards). The
 * administrator has no email address on a fresh instance; the spec clears it
 * for the run so that holds anywhere, and puts it back.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	adoptableCaseTypes,
	getRequestToken,
	objectId,
	purgeObject,
	REGISTER,
	RUN_PREFIX,
	seedCase,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const ADMIN = process.env.ADMIN_USER ?? 'admin'
const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }

let api: APIRequestContext
let token = ''
let caseId = ''
let adminEmail = ''
const reachable = `${RUN_PREFIX.toLowerCase().replace(/[^a-z0-9]/g, '')}-party`

/**
 * Link a Nextcloud user to the case in a role type.
 *
 * @param uid The user.
 * @param role The role type key.
 */
async function link(uid: string, role: string): Promise<void> {
	const res = await api.post(
		`/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}/contacts`,
		{
			headers: {
				requesttoken: token,
				...OCS,
				'Content-Type': 'application/json',
			},
			data: { userId: uid, role },
		},
	)
	expect(
		res.ok(),
		`link ${uid} -> ${res.status()} ${await res.text()}`,
	).toBeTruthy()
}

/**
 * Set a user's email address through the provisioning API.
 *
 * @param uid The user.
 * @param email The address, empty to clear it.
 */
async function setEmail(uid: string, email: string): Promise<void> {
	const res = await api.put(`/ocs/v2.php/cloud/users/${encodeURIComponent(uid)}`, {
		headers: { requesttoken: token, ...OCS },
		form: { key: 'email', value: email },
	})
	expect(res.ok(), `set email of ${uid} -> ${res.status()}`).toBeTruthy()
}

test.describe('A file request lists the parties of the case', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)

		const me = await api.get(
			`/ocs/v2.php/cloud/users/${encodeURIComponent(ADMIN)}`,
			{ headers: OCS },
		)
		adminEmail = String((await me.json())?.ocs?.data?.email ?? '')
		await setEmail(ADMIN, '')

		const created = await api.post('/ocs/v2.php/cloud/users', {
			headers: { requesttoken: token, ...OCS },
			form: {
				userid: reachable,
				password: `Pw-${RUN_PREFIX}-x9!`,
				displayName: 'Fenna Veldhuis',
				email: 'fenna.veldhuis@example.org',
			},
		})
		expect(
			created.ok(),
			`create user -> ${created.status()} ${await created.text()}`,
		).toBeTruthy()

		const caseType = (await adoptableCaseTypes(api))[0]
		expect(
			caseType,
			'the instance must ship at least one published case type',
		).toBeTruthy()
		caseId = objectId(
			await seedCase(api, token, {
				title: `${RUN_PREFIX} File request parties`,
				caseType: objectId(caseType),
				startDate: new Date().toISOString().slice(0, 10),
			}),
		)

		const listing = await (
			await api.get(
				`/index.php/apps/openregister/api/objects/${REGISTER}/case/${caseId}/contacts`,
				{
					headers: { requesttoken: token, ...OCS },
				},
			)
		).json()
		const role = String(listing?.roles?.[0]?.key ?? '')
		expect(
			role,
			'the case schema must declare a role a person can hold',
		).not.toBe('')
		await link(ADMIN, role)
		await link(reachable, role)
	})

	test.afterAll(async () => {
		if (caseId !== '') {
			await purgeObject(api, token, 'case', caseId).catch(() => undefined)
		}
		await api
			.delete(`/ocs/v2.php/cloud/users/${encodeURIComponent(reachable)}`, {
				headers: { requesttoken: token, ...OCS },
			})
			.catch(() => undefined)
		if (adminEmail !== '') {
			await setEmail(ADMIN, adminEmail).catch(() => undefined)
		}
		await api.dispose()
	})

	// @e2e people-on-the-case::req-poc-005b-a-person-with-no-address-is-shown-and-disabled
	test('a person with no email address is listed, cannot be picked and says why; one with an address can be picked', async ({
		page,
	}) => {
		await page.goto(`/apps/${REGISTER}/cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)
		await page.getByRole('tab', { name: 'Files' }).click()
		await page
			.getByRole('button', { name: 'Request a file from a party' })
			.click()

		const dialog = page.getByRole('dialog', {
			name: 'Request a file from a party',
		})
		await expect(dialog).toBeVisible({ timeout: 30_000 })

		const without = dialog.locator(`[data-party="user:${ADMIN}"]`)
		await expect(without).toHaveAttribute(
			'data-testid',
			'file-request-party-unavailable',
			{ timeout: 30_000 },
		)
		await expect(without.getByTestId('file-request-party-reason')).toHaveText(
			'No email address, so this party cannot be asked',
		)
		await expect(without.locator('input[type="radio"]')).toBeDisabled()

		const withAddress = dialog.locator(`[data-party="user:${reachable}"]`)
		await expect(withAddress).toHaveAttribute(
			'data-testid',
			'file-request-party',
		)
		await expect(withAddress).toContainText('Fenna Veldhuis')
		await expect(withAddress).toContainText('fenna.veldhuis@example.org')
		await expect(withAddress.locator('input[type="radio"]')).toBeEnabled()
		await expect(
			withAddress.getByTestId('file-request-party-reason'),
		).toHaveCount(0)

		// Only the reachable party can be the recipient: picking it enables Send.
		await withAddress.getByText('Fenna Veldhuis').click()
		await expect(withAddress.locator('input[type="radio"]')).toBeChecked()
		await expect(without.locator('input[type="radio"]')).not.toBeChecked()
		await expect(dialog.getByTestId('file-request-send')).toBeEnabled()
	})
})
