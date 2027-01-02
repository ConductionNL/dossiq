/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A case type's Results and Role types lists on its Statuses tab (case-types
 * CT-07a, CT-07c, CT-08a, CT-08e, and the board's three Roltypen scenarios).
 *
 * The lists are the default (simple) profile's CaseTypeDetail
 * (src/menu-layout.simple.json, `case-type-results` and `case-type-roles`);
 * the suite's baseline is the full profile (ci-seed.sh sets
 * `menu_structure=full`), so the spec pins `simple` and puts the instance
 * back afterwards.
 *
 * - CT-07a: three results added with Add result, each with its archival
 *   action and period, are stored on this case type and listed with name,
 *   archival action and period.
 * - CT-07c: a result deleted from its row is gone from the list and the store.
 * - CT-08a: four role types added with Add role type, each with its generic
 *   role, are stored on this case type and listed with name and generic role.
 * - Role types read as the board: the name is bold text, not a link; the
 *   generic role is a plain word, not a pill; the row still opens the role
 *   type.
 * - Role types say how often they are used: a role type three cases name
 *   reads 3, an unused one reads None.
 * - Role types name the Nextcloud group: the group's display name, or
 *   "Not linked" when none is set.
 * - CT-08e: a role type no case uses, deleted from its row, is gone.
 *
 * Hermetic: every object carries the run prefix and is removed afterwards;
 * the Nextcloud group is created and deleted here.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	listObjects,
	objectId,
	patchObject,
	purgeObject,
	RUN_PREFIX,
	seedCase,
	seedStateMachine,
	showObject,
	trackCreatedObject,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { dismissSupportDialog, PAGE_LOAD } from './helpers/nav.ts'
import { occRun } from './helpers/occ.ts'

const GROUP_ID = `${RUN_PREFIX.toLowerCase()}-vergunningen`
const GROUP_NAME = `${RUN_PREFIX} Vergunningen`

let api: APIRequestContext
let token = ''
let menuBefore: 'full' | 'simple' = 'simple'

/**
 * Open a case type's Statuses tab and one of its lists.
 *
 * @param page       The page.
 * @param caseTypeId The case type.
 * @param title      The list's title.
 * @return The list.
 */
async function openList(
	page: Page,
	caseTypeId: string,
	title: RegExp,
): Promise<Locator> {
	await page.goto(`/apps/dossiq/settings/case-types/${caseTypeId}`, PAGE_LOAD)
	await dismissSupportDialog(page)
	await expect(page.getByRole('tab').first()).toBeVisible({ timeout: 30_000 })
	// At a narrow width Statuses sits in the tab row's More menu.
	const tab = page.getByRole('tab', { name: /^(Statuses|Statussen)/ })
	if ((await tab.count()) > 0) {
		await tab.first().click()
	} else {
		await page
			.getByRole('tab', { name: /^\s*(More|Meer)\s*$/ })
			.first()
			.click()
		await page
			.getByRole('menuitem', { name: /^(Statuses|Statussen)/ })
			.first()
			.click()
	}
	const list = page
		.locator('.cn-widget-wrapper')
		.filter({
			has: page.locator('.cn-widget-wrapper__title', { hasText: title }),
		})
		.first()
	await expect(list).toBeVisible({ timeout: 30_000 })

	return list
}

/**
 * One row of a list, by the run-prefixed name.
 *
 * @param list The list.
 * @param name The name without the run prefix.
 * @return The row.
 */
function row(list: Locator, name: string): Locator {
	return list
		.getByTestId('cn-object-row')
		.filter({ hasText: `${RUN_PREFIX} ${name}` })
}

/**
 * Pick an option of a select inside a form.
 *
 * @param page   The page.
 * @param dialog The form.
 * @param field  The field key.
 * @param option The option's label.
 */
async function pick(
	page: Page,
	dialog: Locator,
	field: string,
	option: string,
): Promise<void> {
	await dialog
		.locator(`[data-cn-field="${field}"] .vs__dropdown-toggle`)
		.first()
		.click()
	await page.getByRole('option', { name: option, exact: true }).click()
}

/**
 * Submit a form and wait for it to close.
 *
 * @param dialog The form.
 */
async function create(dialog: Locator): Promise<void> {
	await dialog
		.getByRole('button', { name: /^\s*(Create|Aanmaken)\s*$/ })
		.last()
		.click()
	await expect(dialog).toBeHidden({ timeout: 30_000 })
}

/**
 * Delete a row through its Actions menu, confirming if asked.
 *
 * @param page The page.
 * @param list The list.
 * @param name The row's name without the run prefix.
 */
async function deleteRow(page: Page, list: Locator, name: string): Promise<void> {
	await row(list, name)
		.getByRole('button', { name: /^(Actions|Acties)$/ })
		.click()
	await page.getByRole('menuitem', { name: /^(Delete|Verwijderen)$/ }).click()
	const confirm = page.getByRole('dialog').getByRole('button', {
		name: /^(Delete|Verwijderen|Confirm|Bevestigen|Yes|Ja)$/,
	})
	if (
		await confirm
			.first()
			.isVisible({ timeout: 3_000 })
			.catch(() => false)
	) {
		await confirm.first().click()
	}
	await expect(row(list, name)).toHaveCount(0, { timeout: 30_000 })
}

/**
 * Hand every row of a schema on a case type to the teardown.
 *
 * @param schema     The schema.
 * @param caseTypeId The case type.
 */
async function track(schema: string, caseTypeId: string): Promise<void> {
	for (const stored of await listObjects(api, schema, {
		caseType: caseTypeId,
		_limit: 100,
	})) {
		trackCreatedObject(schema, objectId(stored))
	}
}

const caseTypes: string[] = []

test.beforeAll(async ({ playwright, baseURL }) => {
	test.setTimeout(300_000)
	api = await playwright.request.newContext({ baseURL })
	token = await getRequestToken(api)
	menuBefore = await pinMenuStructure(api, token, 'simple')
	expect(
		(await occRun(['group:add', '--display-name', GROUP_NAME, GROUP_ID])).code,
	).toBe(0)
})

test.afterAll(async () => {
	test.setTimeout(180_000)
	for (const id of caseTypes) {
		await track('resultType', id)
		await track('roleType', id)
	}
	await saveMenuStructure(api, token, menuBefore)
	await occRun(['group:delete', GROUP_ID])
	await cleanupRunObjects(api, token)
	await api.dispose()
})

test.describe('Results and role types on the case type page', () => {
	test.setTimeout(300_000)

	// @e2e case-types::ct-07a-add-result-types-to-a-case-type
	// @e2e case-types::ct-07c-delete-a-result-type
	test('three results added with their archival rules are listed, and one deleted from its row is gone', async ({
		page,
	}) => {
		const { caseTypeId } = await seedStateMachine(api, token)
		caseTypes.push(caseTypeId)
		const list = await openList(page, caseTypeId, /^(Results|Resultaten)$/)

		const results: Array<[string, string, string, string]> = [
			['Vergunning verleend', 'Retain', '20', 'P20Y'],
			['Vergunning geweigerd', 'Destroy', '10', 'P10Y'],
			['Ingetrokken', 'Destroy', '5', 'P5Y'],
		]
		for (const [name, action, years] of results) {
			await list
				.getByRole('button', { name: /^(Add result|Resultaat toevoegen)$/ })
				.first()
				.click()
			const dialog = page
				.getByRole('dialog')
				.filter({ has: page.locator('[data-cn-field="archivalAction"]') })
			await expect(dialog).toBeVisible({ timeout: 20_000 })
			await dialog
				.locator('[data-cn-field="name"] input')
				.fill(`${RUN_PREFIX} ${name}`)
			await pick(page, dialog, 'archivalAction', action)
			const period = dialog.locator('[data-cn-field="archivalPeriod"]')
			await period.locator('input[type="number"]').fill(years)
			await period.locator('.vs__dropdown-toggle').click()
			await page.getByRole('option', { name: /^\s*years\s*$/ }).click()
			await create(dialog)
			await expect(row(list, name)).toHaveCount(1, { timeout: 30_000 })
		}

		// Stored on this case type, with the rules typed.
		const stored = await listObjects(api, 'resultType', {
			caseType: caseTypeId,
			_limit: 50,
		})
		const byName = new Map(
			stored.map((r: any) => [
				String(r.name).replace(`${RUN_PREFIX} `, ''),
				r,
			]),
		)
		for (const [name, , , iso] of results) {
			expect(byName.get(name)?.archivalPeriod, `${name} period`).toBe(iso)
		}
		expect(byName.get('Vergunning verleend')?.archivalAction).toBe('bewaren')
		expect(byName.get('Ingetrokken')?.archivalAction).toBe('vernietigen')

		// Listed with name, archival action and period.
		await expect(row(list, 'Vergunning verleend')).toContainText(/Retain/)
		await expect(row(list, 'Vergunning verleend')).toContainText(/20 years/)
		await expect(row(list, 'Vergunning geweigerd')).toContainText(/Destroy/)
		await expect(row(list, 'Vergunning geweigerd')).toContainText(/10 years/)

		// CT-07c: Ingetrokken, used by no case, deleted from its row.
		await deleteRow(page, list, 'Ingetrokken')
		await expect
			.poll(
				async () =>
					(
						await listObjects(api, 'resultType', {
							caseType: caseTypeId,
							_limit: 50,
						})
					)
						.map((r: any) =>
							String(r.name).replace(`${RUN_PREFIX} `, ''),
						)
						.sort(),
				{ timeout: 30_000 },
			)
			.toEqual(['Vergunning geweigerd', 'Vergunning verleend'])
	})

	// @e2e case-types::ct-07d-delete-result-type-in-use-blocked
	test('deleting a result five closed cases carry is refused with the count, and the result stays', async ({
		page,
	}) => {
		const sm = await seedStateMachine(api, token)
		caseTypes.push(sm.caseTypeId)
		const name = 'Vergunning verleend'
		const made = await createObject(api, token, 'resultType', {
			name: `${RUN_PREFIX} ${name}`,
			caseType: sm.caseTypeId,
		})
		const resultId = trackCreatedObject('resultType', objectId(made))
		const closed: string[] = []
		for (let i = 1; i <= 5; i++) {
			const done = await seedCase(api, token, {
				title: `${RUN_PREFIX} Afgehandelde vergunning ${i}`,
				caseType: sm.caseTypeId,
				status: sm.statusDone,
				resultTypeId: resultId,
			})
			closed.push(objectId(done))
		}
		try {
			const list = await openList(
				page,
				sm.caseTypeId,
				/^(Results|Resultaten)$/,
			)
			await expect(row(list, name)).toHaveCount(1, { timeout: 30_000 })
			await row(list, name)
				.getByRole('button', { name: /^(Actions|Acties)$/ })
				.click()
			await page
				.getByRole('menuitem', { name: /^(Delete|Verwijderen)$/ })
				.click()
			const confirm = page.getByRole('dialog').getByRole('button', {
				name: /^(Delete|Verwijderen|Confirm|Bevestigen|Yes|Ja)$/,
			})
			if (
				await confirm
					.first()
					.isVisible({ timeout: 3_000 })
					.catch(() => false)
			) {
				await confirm.first().click()
			}

			await expect(
				page
					.getByText(
						new RegExp(
							`Cannot delete result type '${RUN_PREFIX} ${name}': referenced by 5 cases`,
						),
					)
					.first(),
			).toBeVisible({ timeout: 30_000 })
			await expect(row(list, name)).toHaveCount(1)
			expect(
				(
					await listObjects(api, 'resultType', {
						caseType: sm.caseTypeId,
						_limit: 50,
					})
				).map((r: any) => objectId(r)),
			).toContain(resultId)
		} finally {
			// The result type stays in use while its results exist, so the
			// cases and their results go first. A closed case whose archive date
			// lies ahead is held by retention; date it in the past before the purge.
			for (const id of closed) {
				const stored = await showObject(api, 'case', id).catch(() => null)
				await patchObject(api, token, 'case', id, {
					archiveActionDate: '2000-01-01',
				}).catch(() => undefined)
				await purgeObject(api, token, 'case', id)
				if (
					stored !== null
					&& typeof stored.result === 'string'
					&& stored.result !== ''
				) {
					await purgeObject(api, token, 'result', stored.result)
				}
			}
		}
	})

	// @e2e case-types::ct-08a-add-role-types-to-a-case-type
	// @e2e case-types::ct-08e-delete-a-role-type-not-in-use
	test('four role types added with their generic roles are listed, and an unused one deleted from its row is gone', async ({
		page,
	}) => {
		const { caseTypeId } = await seedStateMachine(api, token)
		caseTypes.push(caseTypeId)
		const list = await openList(page, caseTypeId, /^(Role types|Roltypen)$/)

		const roles: Array<[string, string, string]> = [
			['Aanvrager', 'Initiator', 'initiator'],
			['Behandelaar', 'Handler', 'handler'],
			['Technisch adviseur', 'Advisor', 'advisor'],
			['Beslisser', 'Decision maker', 'decision_maker'],
		]
		for (const [name, label] of roles) {
			await list
				.getByRole('button', { name: /^(Add role type|Roltype toevoegen)$/ })
				.first()
				.click()
			const dialog = page
				.getByRole('dialog')
				.filter({ has: page.locator('[data-cn-field="genericRole"]') })
			await expect(dialog).toBeVisible({ timeout: 20_000 })
			await dialog
				.locator('[data-cn-field="name"] input')
				.fill(`${RUN_PREFIX} ${name}`)
			await pick(page, dialog, 'genericRole', label)
			await create(dialog)
			await expect(row(list, name)).toHaveCount(1, { timeout: 30_000 })
			await expect(row(list, name)).toContainText(label)
		}

		const stored = await listObjects(api, 'roleType', {
			caseType: caseTypeId,
			_limit: 50,
		})
		expect(
			stored
				.map(
					(r: any) =>
						`${String(r.name).replace(`${RUN_PREFIX} `, '')} ${r.genericRole}`,
				)
				.sort(),
		).toEqual(roles.map(([name, , code]) => `${name} ${code}`).sort())

		// CT-08e: Beslisser, on no case, deleted from its row.
		await deleteRow(page, list, 'Beslisser')
		await expect
			.poll(
				async () =>
					(
						await listObjects(api, 'roleType', {
							caseType: caseTypeId,
							_limit: 50,
						})
					).length,
				{ timeout: 30_000 },
			)
			.toBe(3)
	})

	// @e2e case-types::role-types-read-as-the-board
	// @e2e case-types::role-types-say-how-often-they-are-used
	// @e2e case-types::role-types-name-the-nextcloud-group-that-holds-them
	test('the role types read as the board: bold name, plain generic role, use count and Nextcloud group', async ({
		page,
	}) => {
		const { caseTypeId } = await seedStateMachine(api, token)
		caseTypes.push(caseTypeId)
		const used = objectId(
			await createObject(api, token, 'roleType', {
				name: `${RUN_PREFIX} Aanvrager`,
				caseType: caseTypeId,
				genericRole: 'initiator',
				ncGroupId: GROUP_ID,
			}),
		)
		trackCreatedObject('roleType', used)
		trackCreatedObject(
			'roleType',
			objectId(
				await createObject(api, token, 'roleType', {
					name: `${RUN_PREFIX} Zaakcoordinator`,
					caseType: caseTypeId,
					genericRole: 'coordinator',
				}),
			),
		)
		for (let i = 1; i <= 3; i++) {
			const caseId = objectId(
				await seedCase(api, token, {
					title: `${RUN_PREFIX} Roltype in gebruik ${i}`,
					caseType: caseTypeId,
					description: 'Seeded for the role types list e2e.',
				}),
			)
			trackCreatedObject(
				'role',
				objectId(
					await createObject(api, token, 'role', {
						name: `${RUN_PREFIX} Aanvrager ${i}`,
						case: caseId,
						roleType: used,
						participant: 'admin',
					}),
				),
			)
		}

		const list = await openList(page, caseTypeId, /^(Role types|Roltypen)$/)
		const aanvrager = row(list, 'Aanvrager')
		const other = row(list, 'Zaakcoordinator')
		await expect(aanvrager).toHaveCount(1, { timeout: 30_000 })

		// The name is bold text, not a link; the generic role a plain word.
		const name = aanvrager.locator('td.cn-table-col--title')
		await expect(name).toHaveText(`${RUN_PREFIX} Aanvrager`)
		await expect(name.locator('a')).toHaveCount(0)
		const look = await name.evaluate((cell) => {
			const probe = document.createElement('span')
			probe.style.color = 'var(--color-primary-element)'
			document.body.appendChild(probe)
			const primary = getComputedStyle(probe).color
			probe.remove()
			const style = getComputedStyle(cell)
			return { weight: Number(style.fontWeight), color: style.color, primary }
		})
		expect(look.weight, 'the name is bold').toBeGreaterThanOrEqual(600)
		// A link-styled title is drawn in the primary colour; text is not.
		expect(look.color, 'the name is text, not drawn as a link').not.toBe(
			look.primary,
		)
		await expect(aanvrager).toContainText('Initiator')
		await expect(
			aanvrager
				.locator('.cn-pill, .cn-status-badge, [class*="pill"]')
				.filter({ hasText: 'Initiator' }),
		).toHaveCount(0)

		// In use: 3 for the role three cases name, None for the other.
		// Columns: role type, description, generic role, in use, group.
		const cell = (r: Locator, i: number) => r.locator('td').nth(i)
		await expect(cell(aanvrager, 2)).toHaveText(/^\s*Initiator\s*$/)
		await expect(cell(aanvrager, 3)).toHaveText(/^\s*3\s*$/, { timeout: 30_000 })
		await expect(cell(other, 3)).toHaveText(/^\s*(None|Geen)\s*$/)

		// The Nextcloud group by its display name, or Not linked.
		await expect(cell(aanvrager, 4)).toHaveText(
			new RegExp(`^\\s*${GROUP_NAME}\\s*$`),
			{ timeout: 30_000 },
		)
		await expect(cell(other, 4)).toHaveText(
			/^\s*(Not linked|Niet gekoppeld)\s*$/,
		)

		// The row still opens the role type.
		await name.click()
		await expect(page).toHaveURL(new RegExp(`/settings/role-types/${used}`), {
			timeout: 30_000,
		})
	})
})
