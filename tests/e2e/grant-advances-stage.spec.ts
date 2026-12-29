/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A grant passes through its advances (case-page, requirement "A grant
 * passes through its advances"): on the subsidie package's case type a case
 * in In behandeling is moved by its handler to Voorschotten on the case
 * page's stage timeline, and from there Beschikt can still be reached while
 * the statuses behind it cannot.
 *
 * The package is installed when the instance lacks it, except on a shared
 * instance, where the spec skips (installing writes a case type into the
 * register everybody works in). The status ids are read from the installed
 * case type by name, not copied from the package file.
 *
 * @spec openspec/specs/case-page/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { IS_SHARED_INSTANCE } from './base-url.ts'
import {
	cleanupRunObjects,
	getRequestToken,
	listObjects,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'

const APP_URL = `/apps/${REGISTER}/`
const PACKAGES = `/index.php/apps/${REGISTER}/api/packages`
const PACKAGE_ID = 'subsidie'

let api: APIRequestContext
let token = ''
let skipReason = ''
let caseId = ''
const status: Record<string, string> = {}

/**
 * The stage row of the case page's timeline, by the status it leads to.
 *
 * @param page     The page.
 * @param statusId The status type id.
 * @return The row, which takes the click and carries aria-current / aria-disabled.
 */
function stage(page: Page, statusId: string) {
	return page
		.getByTestId('cn-stages-widget')
		.locator('.cn-timeline-stages__stage')
		.filter({ has: page.getByTestId(`cn-stages-widget-stage-${statusId}`) })
}

test.beforeAll(async ({ playwright, baseURL }) => {
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)

	const catalogue = await api.get(PACKAGES, { headers: { requesttoken: token } })
	expect(catalogue.ok(), `package catalogue -> ${catalogue.status()}`).toBeTruthy()
	const entry = ((await catalogue.json()).results as any[]).find(
		(row) => row.id === PACKAGE_ID,
	)
	if (!entry?.installed) {
		if (IS_SHARED_INSTANCE) {
			skipReason =
				'the subsidie package is not installed on this shared instance'
			return
		}
		const installed = await api.post(`${PACKAGES}/${PACKAGE_ID}/install`, {
			headers: { requesttoken: token },
		})
		expect(installed.status(), await installed.text()).toBe(200)
	}

	const found = await api.get(
		`/index.php/apps/openregister/api/objects/${REGISTER}/caseType?grantChain=true&_limit=20`,
		{
			headers: { requesttoken: token },
		},
	)
	expect(found.ok(), `grantChain case types -> ${found.status()}`).toBeTruthy()
	const type = ((await found.json()).results as any[]).find(
		(row) => row.grantChain === true && row.isDraft !== true,
	)
	expect(
		type,
		'the subsidie package writes a published case type with grantChain',
	).toBeTruthy()
	const caseTypeId = objectId(type)

	const statuses = (await listObjects(api, 'statusType')).filter(
		(row: any) => row.caseType === caseTypeId,
	)
	for (const name of [
		'Ontvangen',
		'In behandeling',
		'Voorschotten',
		'Beschikt',
		'Afgewezen',
	]) {
		const row = statuses.find((candidate: any) => candidate.name === name)
		expect(row, `the subsidie case type has the status ${name}`).toBeTruthy()
		status[name] = objectId(row)
	}

	caseId = objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} Subsidie buurthuis met voorschotten`,
			caseType: caseTypeId,
			assignee: 'admin',
			status: status['In behandeling'],
		}),
	)
})

test.afterAll(async () => {
	await cleanupRunObjects(api, token, ['case'])
	await api.dispose()
})

test.describe('a grant passes through its advances', () => {
	test.setTimeout(180_000)

	// @e2e case-page::a-granted-case-with-advances
	test('the handler starts the advances and the case can still be granted', async ({
		page,
	}) => {
		test.skip(skipReason !== '', skipReason)

		await page.goto(`${APP_URL}cases/${caseId}`, PAGE_LOAD)
		await dismissSupportDialog(page)

		await expect(stage(page, status['In behandeling'])).toHaveAttribute(
			'aria-current',
			'step',
			{ timeout: 60_000 },
		)
		await expect(stage(page, status.Voorschotten)).not.toHaveAttribute(
			'aria-disabled',
			'true',
			{ timeout: 20_000 },
		)

		// From In behandeling, Beschikt is only reached by "Subsidie beschikken",
		// whose guard wants a granted amount the case does not have yet.
		await expect(stage(page, status.Beschikt)).toHaveAttribute(
			'aria-disabled',
			'true',
		)

		await stage(page, status.Voorschotten).click()

		await expect
			.poll(async () => (await showObject(api, 'case', caseId)).status, {
				timeout: 20_000,
				message: 'the case record moved to Voorschotten',
			})
			.toBe(status.Voorschotten)
		await expect(stage(page, status.Voorschotten)).toHaveAttribute(
			'aria-current',
			'step',
			{ timeout: 20_000 },
		)

		// From Voorschotten the grant can still be settled at Beschikt, and the
		// statuses the package reaches only from In behandeling are closed.
		await expect(stage(page, status.Beschikt)).not.toHaveAttribute(
			'aria-disabled',
			'true',
			{ timeout: 20_000 },
		)
		await expect(stage(page, status.Afgewezen)).toHaveAttribute(
			'aria-disabled',
			'true',
		)
		expect(
			(await showObject(api, 'case', caseId)).endDate ?? null,
			'Voorschotten does not close the case',
		).toBeFalsy()
	})
})
