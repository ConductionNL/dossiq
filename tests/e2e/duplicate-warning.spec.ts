/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Filing a case that already exists, from the intake desk.
 *
 * The scoring is OpenRegister's and the policy is dossiq's, so this file
 * exercises the seam between them: a seeded case, a second one typed into the
 * New case dialog with the same subject and case type, and the panel that has
 * to name the first before the second exists.
 *
 * 🔴 THE THREE TESTS RUN IN ORDER AND THE ORDER IS PART OF THE FIXTURE.
 * Whether an account may file over a warning is a GROUP membership, which is
 * global to the instance and cannot be scoped per test. So the handler is
 * tested while `dossiq-coordinators` does not exist, the group is then created
 * and the session's own account added to it, and the coordinator is tested
 * after. Playwright runs a file serially, and `test.describe.configure` pins it
 * rather than relying on that.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { confirmSessionPassword } from './helpers/auth.ts'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	listObjects,
	objectId,
	RUN_PREFIX,
	seedCase,
	trackCreatedObject,
	updateObject,
} from './helpers/fixtures.ts'

const DASHBOARD_URL = '/apps/dossiq/'

/** The group the `case` schema names in its `overrideGroups`. */
const COORDINATORS = 'dossiq-coordinators'

/**
 * The throwaway case type's title, named for this spec alone. The picker
 * option is found by `hasText`, which is case-insensitive substring matching,
 * and every spec of one run shares RUN_PREFIX: case-type-rebind seeds
 * "<prefix> kapvergunning", so a plain "<prefix> Kapvergunning" matched both
 * options in a batch run (strict mode violation) while passing alone.
 */
const CASE_TYPE_TITLE = `${RUN_PREFIX} Kapvergunning duplicaatcontrole`
const START_STATUS = `${RUN_PREFIX} Ontvangen`

/**
 * The subject both cases carry.
 *
 * Identical on purpose. The `case` dedup rules weight `title` at 0.2
 * `normalized` plus 0.1 `levenshtein` against a 0.3 cut-off, so an identical
 * subject inside one case type is exactly one signal's worth and reaches the
 * threshold on its own. A merely similar subject does not, which is the line
 * the declaration draws and the reason this fixture does not vary the wording.
 */
const SUBJECT = `${RUN_PREFIX} Kap eik Eikenlaan 14`

let api: APIRequestContext
let token: string
let caseTypeId: string
let existingCaseId: string
let currentUser: string
/** Whether `dossiq-coordinators` existed before this run, and the session was in it. */
let coordinatorsExisted = false
let wasCoordinator = false

/**
 * Call the provisioning API, which is the only way to make an account a
 * coordinator from a test.
 *
 * @param method The HTTP verb.
 * @param path The OCS path.
 * @param data The form body, when there is one.
 */
async function ocs(
	method: 'post' | 'delete',
	path: string,
	data?: Record<string, string>,
): Promise<number> {
	const response = await api[method](path, {
		headers: {
			requesttoken: token,
			'OCS-APIRequest': 'true',
		},
		form: data ?? {},
	})

	return response.status()
}

/**
 * Whether the group exists on the instance.
 *
 * @param groupId The group.
 */
async function groupExists(groupId: string): Promise<boolean> {
	const response = await api.get(
		`/ocs/v2.php/cloud/groups?search=${encodeURIComponent(groupId)}&format=json`,
		{
			headers: { 'OCS-APIRequest': 'true' },
		},
	)
	expect(response.ok(), `group search -> ${response.status()}`).toBeTruthy()
	const groups = ((await response.json())?.ocs?.data?.groups ?? []) as string[]
	return groups.includes(groupId)
}

/**
 * Whether the user is a member of the group.
 *
 * @param userId  The user.
 * @param groupId The group.
 */
async function isMember(userId: string, groupId: string): Promise<boolean> {
	const response = await api.get(
		`/ocs/v2.php/cloud/users/${encodeURIComponent(userId)}/groups?format=json`,
		{
			headers: { 'OCS-APIRequest': 'true' },
		},
	)
	expect(response.ok(), `group membership -> ${response.status()}`).toBeTruthy()
	const groups = ((await response.json())?.ocs?.data?.groups ?? []) as string[]
	return groups.includes(groupId)
}

test.describe.configure({ mode: 'serial' })

test.describe('The duplicate warning at intake', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)

		const whoami = await api.get('/ocs/v2.php/cloud/user?format=json', {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(whoami.ok(), `whoami -> ${whoami.status()}`).toBeTruthy()
		currentUser = String((await whoami.json())?.ocs?.data?.id ?? '')
		expect(currentUser, 'the session must resolve to a user id').not.toBe('')

		// The session must NOT be a coordinator yet: the first test asserts what
		// a handler sees, and a membership would turn that assertion green for
		// the wrong reason. Only the membership is taken away, never the group:
		// `dossiq-coordinators` is provisioned by the app (ProvisionAssignedGroups,
		// seeded with the administrators) and other surfaces declare it, so
		// deleting it hid every Procesanalyse widget from everyone for the rest
		// of the run (WidgetRoles: a role no group answers to is unresolvable).
		// afterAll puts back exactly what was there.
		await confirmSessionPassword(api)
		coordinatorsExisted = await groupExists(COORDINATORS)
		wasCoordinator =
			coordinatorsExisted && (await isMember(currentUser, COORDINATORS))
		if (wasCoordinator) {
			await ocs('delete', `/ocs/v2.php/cloud/users/${currentUser}/groups`, {
				groupid: COORDINATORS,
			})
		}

		const caseType = await createObject(api, token, 'caseType', {
			title: CASE_TYPE_TITLE,
			identifier: `${RUN_PREFIX.toLowerCase()}-kapvergunning`,
			description: 'Throwaway case type for the duplicate warning spec.',
			// PUBLISHED, NOT DRAFT. `case.caseType` carries
			// `x-relation-filter: {isDraft: false}`, so a draft type never
			// appears in the New case picker and the failure reads as a missing
			// option rather than as a draft.
			isDraft: false,
		})
		caseTypeId = objectId(caseType)

		const status = await createObject(api, token, 'statusType', {
			name: START_STATUS,
			caseType: caseTypeId,
			order: 1,
			isFinal: false,
			description: 'Throwaway starting status for the duplicate warning spec.',
		})
		await updateObject(api, token, 'caseType', caseTypeId, {
			initialStatus: objectId(status),
		})

		const existing = await seedCase(api, token, {
			title: SUBJECT,
			caseType: caseTypeId,
			description: 'The case the second filing is supposed to find.',
		})
		existingCaseId = objectId(existing)
	})

	test.afterAll(async () => {
		if (!api) return
		await confirmSessionPassword(api).catch(() => undefined)
		if (currentUser && !wasCoordinator) {
			await ocs('delete', `/ocs/v2.php/cloud/users/${currentUser}/groups`, {
				groupid: COORDINATORS,
			})
		}
		if (wasCoordinator) {
			await ocs('post', `/ocs/v2.php/cloud/users/${currentUser}/groups`, {
				groupid: COORDINATORS,
			})
		}
		if (!coordinatorsExisted) {
			// Only a group this run created goes again.
			await ocs('delete', `/ocs/v2.php/cloud/groups/${COORDINATORS}`)
		}
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	/**
	 * Open the New case dialog and type the subject of the case that exists.
	 *
	 * @param page The Playwright page.
	 */
	async function fileTheSameCaseAgain(page) {
		await page.goto(DASHBOARD_URL)
		await expect(page).not.toHaveURL(/login/, { timeout: 15000 })
		await page.getByRole('button', { name: 'New case', exact: true }).click()

		const dialog = page.getByRole('dialog').filter({
			has: page.locator('[data-testid-modal="cn-form-dialog"]'),
		})
		await expect(dialog).toBeVisible({ timeout: 20000 })

		await dialog
			.locator('[data-cn-field="title"]')
			.getByRole('textbox')
			.fill(SUBJECT)

		const combo = dialog.getByRole('combobox', { name: /Case type/ })
		await combo.click()
		// Matched by TEXT: vue-select splits an option label into adjacent
		// spans and the accessible name joins them with a space, so an exact
		// name match never hits on a label carrying the run prefix.
		const option = page.getByRole('option').filter({ hasText: CASE_TYPE_TITLE })
		if (!(await option.isVisible().catch(() => false))) {
			await combo.pressSequentially(RUN_PREFIX, { delay: 30 })
		}
		await expect(option).toBeVisible({ timeout: 20000 })
		await option.click()

		await dialog.getByRole('button', { name: 'Create' }).click()

		return dialog
	}

	// @e2e openspec/specs/friendly-case-create-form/spec.md#a-likely-duplicate-is-shown
	test('names the open case this one looks like, with a link to it', async ({
		page,
	}) => {
		await fileTheSameCaseAgain(page)

		const panel = page.locator('[data-testid="cn-duplicate-warning-note"]')
		await expect(panel).toBeVisible({ timeout: 30000 })

		// The match is named AND reachable. A panel that reported a count
		// without a link would leave a handler with a warning and nowhere to
		// check it, which is the whole gesture this exists for.
		const link = page
			.locator('[data-testid="cn-duplicate-warning-match"] a')
			.first()
		await expect(link).toBeVisible()
		await expect(link).toHaveAttribute('href', new RegExp(existingCaseId))

		// The case type says `warn`, so the way through is offered.
		const carryOn = page.locator('[data-testid="cn-duplicate-warning-continue"]')
		await expect(carryOn).toBeVisible()
		await expect(carryOn).toBeEnabled()

		await carryOn.click()

		await expect(async () => {
			const cases = await listObjects(api, 'case', { _limit: '200' })
			const filed = cases.filter((row) => String(row.title ?? '') === SUBJECT)
			expect(filed.length, 'the second case should have been filed').toBe(2)
			for (const row of filed) {
				trackCreatedObject('case', objectId(row))
			}
		}).toPass({ timeout: 30000 })
	})

	// @e2e openspec/specs/friendly-case-create-form/spec.md#block-stops-a-handler-not-a-coordinator
	test('offers a handler no way past a case type that blocks', async ({
		page,
	}) => {
		await updateObject(api, token, 'caseType', caseTypeId, {
			duplicatePolicy: 'block',
		})

		await fileTheSameCaseAgain(page)

		await expect(
			page.locator('[data-testid="cn-duplicate-warning-blocked"]'),
		).toBeVisible({ timeout: 30000 })
		await expect(
			page.locator('[data-testid="cn-duplicate-warning-continue"]'),
		).toHaveCount(0)
	})

	// @e2e openspec/specs/friendly-case-create-form/spec.md#block-stops-a-handler-not-a-coordinator
	test('offers a coordinator a way past, once they say why', async ({ page }) => {
		await confirmSessionPassword(api)
		if (!(await groupExists(COORDINATORS))) {
			expect(
				await ocs('post', '/ocs/v2.php/cloud/groups', {
					groupid: COORDINATORS,
				}),
				'the coordinators group should have been created',
			).toBeLessThan(300)
		}
		expect(
			await ocs('post', `/ocs/v2.php/cloud/users/${currentUser}/groups`, {
				groupid: COORDINATORS,
			}),
			'the session should have been made a coordinator',
		).toBeLessThan(300)

		await fileTheSameCaseAgain(page)

		const carryOn = page.locator('[data-testid="cn-duplicate-warning-continue"]')
		await expect(carryOn).toBeVisible({ timeout: 30000 })

		// Offered, but not yet allowed. The reason is the point of the
		// override: without it the next handler reading two near-identical
		// cases cannot tell which of them was meant.
		await expect(carryOn).toBeDisabled()

		// NcTextField hands its attributes to the <input>, so the test id sits
		// on the textbox itself; the wrapper form is kept for an older library.
		await page
			.locator(
				'input[data-testid="cn-duplicate-warning-reason"], [data-testid="cn-duplicate-warning-reason"] input',
			)
			.first()
			.fill('A second tree on the same address, a separate permit.')

		await expect(carryOn).toBeEnabled()
		await carryOn.click()

		await expect(async () => {
			const cases = await listObjects(api, 'case', { _limit: '200' })
			const filed = cases.filter((row) => String(row.title ?? '') === SUBJECT)
			for (const row of filed) {
				trackCreatedObject('case', objectId(row))
			}
			const overridden = filed.filter(
				(row) => String(row.duplicateOverrideReason ?? '') !== '',
			)
			expect(
				overridden.length,
				'the reason should have been recorded on the case that was filed anyway',
			).toBe(1)
			expect(
				(overridden[0].duplicateOverrideOf ?? []).length,
				'the case should record what it was filed over',
			).toBeGreaterThan(0)
		}).toPass({ timeout: 30000 })
	})
})
