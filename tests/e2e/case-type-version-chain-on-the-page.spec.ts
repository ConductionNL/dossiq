/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The version chain of a case type, as an administrator meets it on the
 * page: New version and Deprecate in the header actions, the Version chain
 * panel, and the index that lists one row per case type until All versions
 * is chosen.
 *
 * case-type-version-chain.spec.ts proves the chain over the API (the new
 * version keeps the identifier, publishing closes the old one, a case moves
 * along it). Everything here is about what the pages draw from that, which is
 * manifest config (`case-type-new-version`, `case-type-deprecate`,
 * `case-type-chain`, the index's `all-versions` chip): a renamed field or a
 * dropped `visibleWhen` would leave every API assertion green.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedLinearLifecycle,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import {
	clickHeaderAction,
	dismissSupportDialog,
	openHeaderActionsMenu,
	PAGE_LOAD,
} from './helpers/nav.ts'

/** One identifier for the whole chain, unique to this run. */
const IDENTIFIER = `${RUN_PREFIX.toLowerCase()}-versies-op-de-pagina`

/** The title every version shares, unique to this run. */
const TITLE = `${RUN_PREFIX} versies op de pagina`

let versionOne = ''
let versionTwo = ''

/**
 * Open one case type's page.
 *
 * @param page The page.
 * @param id   The case type uuid.
 */
async function openCaseType(page: Page, id: string): Promise<void> {
	await page.goto(`/apps/${REGISTER}/settings/case-types/${id}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByTestId('cn-detail-page-header')).toBeVisible({
		timeout: 30_000,
	})
}

/**
 * The status name as the blueprint answers it (a string, or a translated map).
 *
 * @param status The status row.
 *
 * @return The name.
 */
function nameOf(status: any): string {
	const name = status?.name
	if (typeof name === 'string') {
		return name
	}
	if (name !== null && typeof name === 'object') {
		return String(name.nl ?? Object.values(name)[0] ?? '')
	}
	return ''
}

test.describe('The version chain on the case type pages', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)

		versionOne = objectId(
			await createObject(api, token, 'caseType', {
				title: TITLE,
				identifier: IDENTIFIER,
				description: 'Throwaway caseType for the version-chain page e2e.',
				processingDeadline: 'P30D',
				purpose: 'De versiereeks op de pagina doorlopen.',
				trigger: 'Aanvraag van een inwoner.',
				subject: 'Versiereeks',
				origin: 'aanvragen',
				confidentiality: 'openbaar',
				responsibleUnit: 'Team Zaaktypen',
				isDraft: false,
				version: 1,
			}),
		)
		const ontvangen = objectId(
			await createObject(api, token, 'statusType', {
				name: 'Ontvangen',
				caseType: versionOne,
				order: 1,
			}),
		)
		const afgehandeld = objectId(
			await createObject(api, token, 'statusType', {
				name: 'Afgehandeld',
				caseType: versionOne,
				order: 2,
				isFinal: true,
			}),
		)
		await seedLinearLifecycle(api, token, versionOne, [ontvangen, afgehandeld])
		await api.dispose()
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		await cleanupRunObjects(api, await getRequestToken(api))
		await api.dispose()
	})

	// @e2e zaaktype-versioning::deprecate-is-refused-on-the-only-version
	test('a published version without a successor offers New version and not Deprecate', async ({
		page,
	}) => {
		await openCaseType(page, versionOne)
		await openHeaderActionsMenu(page)

		// The menu is open and drawn: New version is in it.
		await expect(
			page.getByTestId('cn-action-case-type-new-version'),
		).toBeVisible()
		await expect(page.getByTestId('cn-action-case-type-deprecate')).toHaveCount(
			0,
		)
	})

	// @e2e zaaktype-versioning::new-version-opens-the-draft
	test('New version opens the page of the new draft, which points back at version 1', async ({
		page,
		request,
	}) => {
		await openCaseType(page, versionOne)
		await clickHeaderAction(page, 'cn-action-case-type-new-version')

		const dialog = page.getByTestId('case-type-new-version-dialog')
		await expect(dialog).toBeVisible({ timeout: 15_000 })
		await page.getByTestId('case-type-new-version-confirm').click()

		// The page of the draft opens: another case type's page, not this one.
		await expect(page).toHaveURL(/\/settings\/case-types\/[0-9a-f-]{36}$/, {
			timeout: 30_000,
		})
		await expect
			.poll(() => page.url().split('/').pop(), { timeout: 30_000 })
			.not.toBe(versionOne)
		versionTwo = String(page.url().split('/').pop())
		await expect(page.getByTestId('cn-detail-page-header')).toBeVisible({
			timeout: 30_000,
		})

		const draft = await showObject(request, 'caseType', versionTwo)
		expect(draft.previousVersion).toBe(versionOne)
		expect(draft.identifier).toBe(IDENTIFIER)
		expect(draft.isDraft).toBe(true)
		expect(Number(draft.version)).toBe(2)
	})

	// @e2e zaaktype-versioning::two-versions-are-listed
	test('the Version chain panel lists the draft version 2 above version 1', async ({
		page,
	}) => {
		expect(versionTwo, 'the previous test opened a draft').not.toBe('')
		await openCaseType(page, versionOne)

		// The panel mounts when it scrolls into view, like every widget below
		// the fold on this page.
		const panel = page.getByRole('group', { name: 'case-type-chain' })
		await panel.scrollIntoViewIfNeeded()
		await expect(panel.getByText('Version chain', { exact: true })).toBeVisible(
			PAGE_LOAD,
		)
		const rows = panel.locator('tbody tr')
		await expect(rows).toHaveCount(2, PAGE_LOAD)
		await expect(rows.nth(0).getByRole('cell').first()).toHaveText('2')
		await expect(rows.nth(1).getByRole('cell').first()).toHaveText('1')
		// Version 2 reads as draft, version 1 does not.
		await expect(rows.nth(0)).toContainText(/Draft|Concept/)
		await expect(rows.nth(1)).toContainText(/Published|Gepubliceerd/)
	})

	// @e2e zaaktype-versioning::superseded-versions-are-hidden-by-default
	test('once version 2 is published the index lists it alone until All versions is chosen', async ({
		page,
		request,
	}) => {
		const token = await getRequestToken(request)
		const blueprint = await request.get(
			`/index.php/apps/${REGISTER}/api/case-types/${versionTwo}/blueprint`,
			{ headers: { 'OCS-APIRequest': 'true' } },
		)
		const ontvangen = (await blueprint.json()).statusTypes.find(
			(status: any) => nameOf(status) === 'Ontvangen',
		)
		expect(ontvangen, 'version 2 carries its own Ontvangen').toBeTruthy()
		await updateObject(request, token, 'caseType', versionTwo, {
			initialStatus: objectId(ontvangen),
		})
		const published = await request.post(
			`/index.php/apps/${REGISTER}/api/case-types/${versionTwo}/publish`,
			{
				headers: { requesttoken: token },
				data: { changeNote: 'Tweede versie' },
			},
		)
		expect(published.ok(), await published.text()).toBeTruthy()

		await page.goto(`/apps/${REGISTER}/settings/case-types`, PAGE_LOAD)
		await dismissSupportDialog(page)
		const rows = page.getByRole('row').filter({ hasText: TITLE })
		await expect(rows).toHaveCount(1, PAGE_LOAD)

		await page
			.getByRole('button', { name: /^(All versions|Alle versies)$/ })
			.click()
		await expect(rows).toHaveCount(2, PAGE_LOAD)

		// And with a successor, version 1 now offers Deprecate: the action the
		// first test found absent was absent for the rule, not for good.
		await openCaseType(page, versionOne)
		await openHeaderActionsMenu(page)
		await expect(page.getByTestId('cn-action-case-type-deprecate')).toBeVisible(
			PAGE_LOAD,
		)
	})
})
