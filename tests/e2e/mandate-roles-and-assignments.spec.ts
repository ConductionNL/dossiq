/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The mandate matrix admin: roles and role assignments (mandaat-matrix,
 * "OrganisatieRol and Toewijzing Management").
 *
 * Until this spec the Roles and Assignments sections wrote field names the
 * schemas do not have (name/type/parentRole, persoonId/vanaf/totEnMet and
 * allocationType "reguliere"), so OpenRegister refused every create with a 422
 * and the dialogs stayed open without a word, and a refused role delete was
 * swallowed. The vitests pinned those wrong names, so they stayed green. These
 * tests drive the real admin page against the real schemas:
 *
 *   - a substitute (waarnemer) assignment added through the dialog is stored
 *     with allocationType "observer" and stands out from a regular row;
 *   - ending an assignment stores the picked date as its validUntil;
 *   - deleting a role an active assignment points at is refused with the
 *     server's reason in the dialog, and the role stays; an unreferenced role
 *     does delete (so the refusal is about the reference, not about deleting);
 *   - a new role takes its verbs from OpenRegister's permission catalogue and
 *     says the deny is staged; when the catalogue cannot be read the editor
 *     says so and saving keeps the stored verbs.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { getRequestToken, RUN_PREFIX } from './helpers/fixtures.ts'
import { PAGE_LOAD } from './helpers/nav.ts'

const SETTINGS = '/index.php/settings/admin/dossiq'
const MANDATE_API = '/index.php/apps/dossiq/api/mandate'
const OBJECTS = '/index.php/apps/openregister/api/objects/dossiq'

const ROLE_HELD = `${RUN_PREFIX} rol met toewijzing`
const ROLE_FREE = `${RUN_PREFIX} rol zonder verwijzing`
const ROLE_PICK = `${RUN_PREFIX} rol voor waarnemer`
const ROLE_NEW = `${RUN_PREFIX} rol met rechten`

let api: APIRequestContext
let token = ''
const roleIds: Record<string, string> = {}
const assignmentIds: string[] = []

/**
 * Headers for a CSRF-protected write.
 *
 * @return The headers.
 */
function writeHeaders(): Record<string, string> {
	return {
		requesttoken: token,
		'OCS-APIRequest': 'true',
		'Content-Type': 'application/json',
	}
}

/**
 * Create a role through the app's own mandate endpoint.
 *
 * @param roleName The role's name.
 * @return The new role's id.
 */
async function seedRole(roleName: string): Promise<string> {
	const res = await api.post(`${MANDATE_API}/rollen`, {
		headers: writeHeaders(),
		data: { roleName, roleType: 'ambtelijk' },
	})
	expect(res.status(), await res.text()).toBe(201)
	return (await res.json()).id
}

/**
 * The stored assignments of this run, read back from the server.
 *
 * @return The rows.
 */
async function storedAssignments(): Promise<any[]> {
	const res = await api.get(`${MANDATE_API}/toewijzingen`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(res.ok()).toBe(true)
	const rows = await res.json()
	return (Array.isArray(rows) ? rows : []).filter((row: any) =>
		Object.values(roleIds).includes(row.roleId),
	)
}

/**
 * Open one section of the mandate matrix admin.
 *
 * @param page The page.
 * @param section The section's label (Decisions, Roles, Assignments, Import).
 * @return The section block.
 */
async function openMandateSection(page: Page, section: string): Promise<Locator> {
	await page.goto(SETTINGS, PAGE_LOAD)
	const tab = page.getByRole('tab', { name: /Advanced/ }).first()
	await expect(tab).toBeVisible({ timeout: 60_000 })
	await tab.click()
	// The section mounts only once it is scrolled near (WhenNearView).
	const heading = page.getByRole('heading', {
		name: 'Mandate matrix: administration',
	})
	await heading.scrollIntoViewIfNeeded({ timeout: 60_000 })
	const block = page.locator('.mandaat-matrix-tab')
	await expect(block).toBeVisible({ timeout: 60_000 })
	await block.scrollIntoViewIfNeeded()
	await block.getByTestId('mandaat-matrix-sections').click()
	await page
		.locator('.vs__dropdown-option')
		.filter({ hasText: new RegExp(`^\\s*${section}\\s*$`) })
		.click()
	return block
}

/**
 * Pick an option in a dialog select by its label.
 *
 * @param page The page.
 * @param select The select's input.
 * @param option The option's label.
 */
async function pick(page: Page, select: Locator, option: string): Promise<void> {
	await select.click()
	await page
		.locator('.vs__dropdown-option')
		.filter({ hasText: option })
		.first()
		.click()
}

test.describe('Mandate matrix admin: roles and assignments', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(180_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		api = await playwright.request.newContext({ baseURL })
		token = await getRequestToken(api)
		roleIds.held = await seedRole(ROLE_HELD)
		roleIds.free = await seedRole(ROLE_FREE)
		roleIds.pick = await seedRole(ROLE_PICK)

		// An active assignment pins ROLE_HELD.
		const res = await api.post(`${MANDATE_API}/toewijzingen`, {
			headers: writeHeaders(),
			data: {
				userId: 'admin',
				roleId: roleIds.held,
				allocationType: 'primair',
				validFrom: '2026-01-01',
			},
		})
		expect(res.status(), await res.text()).toBe(201)
		assignmentIds.push((await res.json()).id)
	})

	test.afterAll(async () => {
		for (const row of await storedAssignments()) {
			await api.delete(`${OBJECTS}/medewerkerRolToewijzing/${row.id}`, {
				headers: writeHeaders(),
			})
		}
		const roles = await (
			await api.get(`${MANDATE_API}/rollen`, {
				headers: { 'OCS-APIRequest': 'true' },
			})
		).json()
		for (const role of roles.filter((r: any) => r.roleName === ROLE_NEW)) {
			await api.delete(`${OBJECTS}/organisatieRol/${role.id}`, {
				headers: writeHeaders(),
			})
		}
		for (const id of Object.values(roleIds)) {
			await api.delete(`${OBJECTS}/organisatieRol/${id}`, {
				headers: writeHeaders(),
			})
		}
		await api.dispose()
	})

	// @e2e mandaat-matrix::waarnemer-assignment-created
	test('a substitute assignment is stored as observer and stands out in the table', async ({
		page,
	}) => {
		const block = await openMandateSection(page, 'Assignments')
		await block.getByRole('button', { name: 'Add assignment' }).click()

		const dialog = page.getByRole('dialog', { name: 'Add role assignment' })
		await expect(dialog).toBeVisible()
		await dialog
			.locator('input#aa-person, #aa-person input')
			.first()
			.fill('admin')
		await pick(
			page,
			dialog.locator('input#aa-role, #aa-role input').first(),
			ROLE_PICK,
		)
		await pick(
			page,
			dialog.locator('input#aa-type, #aa-type input').first(),
			'Substitute',
		)
		await dialog.locator('#aa-vanaf').fill('2026-12-01')
		await dialog.getByRole('button', { name: 'Add', exact: true }).click()
		await expect(
			dialog,
			'the schema accepts the assignment, so the dialog closes',
		).toBeHidden({ timeout: 30_000 })

		const row = block.locator('tbody tr', { hasText: ROLE_PICK })
		await expect(row).toHaveCount(1)
		await expect(row).toContainText('admin')
		await expect(row).toContainText('Substitute')
		await expect(row).toContainText('2026-12-01')
		await expect(row).toHaveClass(/toewijzingen-table__row--waarnemer/)

		// The regular assignment of ROLE_HELD is drawn as a regular row.
		const regular = block.locator('tbody tr', { hasText: ROLE_HELD })
		await expect(regular).toContainText('Regular assignment')
		await expect(regular).not.toHaveClass(/toewijzingen-table__row--waarnemer/)

		const stored = (await storedAssignments()).filter(
			(r) => r.roleId === roleIds.pick,
		)
		expect(stored).toHaveLength(1)
		expect(stored[0]).toMatchObject({
			userId: 'admin',
			allocationType: 'observer',
			validFrom: '2026-12-01',
		})
	})

	// @e2e mandaat-matrix::ending-an-assignment
	test('ending an assignment stores the picked date as its end', async ({
		page,
	}) => {
		const block = await openMandateSection(page, 'Assignments')
		const row = block.locator('tbody tr', { hasText: ROLE_HELD })
		await expect(row).toHaveCount(1)
		await expect(row.locator('td').nth(4)).toHaveText('—')
		await row.getByRole('button', { name: 'End' }).click()

		const dialog = page.getByRole('dialog', { name: 'End role assignment' })
		await expect(dialog).toBeVisible()
		await dialog.locator('#ea-end').fill('2026-12-31')
		await dialog.getByRole('button', { name: 'End assignment' }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		await expect(row.locator('td').nth(4)).toHaveText('2026-12-31')
		const stored = (await storedAssignments()).find(
			(r) => r.roleId === roleIds.held,
		)
		expect(stored?.validUntil).toBe('2026-12-31')
	})

	// @e2e mandaat-matrix::role-deletion-blocked-when-referenced
	test('deleting a role an active assignment points at is refused with the reason, an unreferenced role deletes', async ({
		page,
	}) => {
		const block = await openMandateSection(page, 'Roles')

		const held = block
			.locator('[role="treeitem"], li, .cn-tree-view__node', {
				hasText: ROLE_HELD,
			})
			.last()
		await expect(held).toBeVisible({ timeout: 30_000 })
		await held.getByRole('button', { name: 'Delete' }).click()

		let dialog = page.getByRole('dialog', { name: 'Delete role' })
		await expect(dialog).toContainText(ROLE_HELD)
		await dialog.getByRole('button', { name: 'Delete' }).click()
		await expect(dialog, 'the refusal is shown, not swallowed').toContainText(
			'This role cannot be deleted while it is still referenced by 1 active role assignment(s)',
		)
		await expect(dialog.getByRole('button', { name: 'Delete' })).toBeDisabled()
		await dialog.getByRole('button', { name: 'Cancel' }).click()
		await expect(dialog).toBeHidden()

		const rolesAfter = await (
			await api.get(`${MANDATE_API}/rollen`, {
				headers: { 'OCS-APIRequest': 'true' },
			})
		).json()
		expect(rolesAfter.map((r: any) => r.id)).toContain(roleIds.held)

		// Control: the same steps on a role nothing points at delete it.
		const free = block
			.locator('[role="treeitem"], li, .cn-tree-view__node', {
				hasText: ROLE_FREE,
			})
			.last()
		await free.getByRole('button', { name: 'Delete' }).click()
		dialog = page.getByRole('dialog', { name: 'Delete role' })
		await dialog.getByRole('button', { name: 'Delete' }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })
		await expect(block.getByText(ROLE_FREE)).toHaveCount(0)
		const rolesFinal = await (
			await api.get(`${MANDATE_API}/rollen`, {
				headers: { 'OCS-APIRequest': 'true' },
			})
		).json()
		expect(rolesFinal.map((r: any) => r.id)).not.toContain(roleIds.free)
	})

	// @e2e mandaat-matrix::a-roles-permissions-come-from-openregisters-catalogue
	test('a role takes its verbs from the catalogue, and keeps them when the catalogue cannot be read', async ({
		page,
	}) => {
		let block = await openMandateSection(page, 'Roles')
		await block.getByRole('button', { name: 'New role' }).click()
		let dialog = page.getByRole('dialog', { name: 'New role' })
		await expect(dialog).toBeVisible()
		await dialog
			.locator('input#rol-naam, #rol-naam input')
			.first()
			.fill(ROLE_NEW)

		// The verbs are the catalogue's, each with the app that owns it.
		const permissions = dialog
			.locator('input#rol-permissions, #rol-permissions input')
			.first()
		await expect(permissions).toBeEnabled({ timeout: 30_000 })
		await permissions.click()
		await expect(
			page
				.locator('.vs__dropdown-option')
				.filter({ hasText: /^\s*handle \(dossiq\)\s*$/ }),
		).toHaveCount(1)
		await page
			.locator('.vs__dropdown-option')
			.filter({ hasText: /^\s*read \(openregister\)\s*$/ })
			.click()
		await permissions.click()
		await page
			.locator('.vs__dropdown-option')
			.filter({ hasText: /^\s*handle \(dossiq\)\s*$/ })
			.click()
		await page.keyboard.press('Escape')
		await expect(dialog.getByTestId('rol-permissions-deny-staged')).toHaveText(
			'Deny rules are staged on this instance: they are recorded but refuse nobody yet.',
		)
		await dialog.getByRole('button', { name: 'Save' }).click()
		await expect(
			dialog,
			'the schema accepts the role, so the dialog closes',
		).toBeHidden({ timeout: 30_000 })

		const stored = async () =>
			(
				await (
					await api.get(`${MANDATE_API}/rollen`, {
						headers: { 'OCS-APIRequest': 'true' },
					})
				).json()
			).find((r: any) => r.roleName === ROLE_NEW)
		expect((await stored())?.permissions?.slice().sort()).toEqual([
			'handle',
			'read',
		])

		// The catalogue cannot be read: the editor says so, offers nothing, and a save keeps the verbs.
		await page.route(
			/\/apps\/openregister\/api\/(v1\/)?permissions(\?|$)/,
			(route) => route.fulfill({ status: 500, body: '{}' }),
		)
		block = await openMandateSection(page, 'Roles')
		const row = block
			.locator('[role="treeitem"], li, .cn-tree-view__node', {
				hasText: ROLE_NEW,
			})
			.last()
		await row.getByRole('button', { name: 'Edit' }).click()
		dialog = page.getByRole('dialog', { name: 'Edit role' })
		await expect(dialog.getByTestId('rol-permissions-unread')).toHaveText(
			'The permission catalogue could not be read. The role keeps the permissions it has.',
		)
		await expect(
			dialog.locator('input#rol-permissions, #rol-permissions input').first(),
		).toBeDisabled()
		await expect(dialog.getByTestId('rol-permissions-deny-staged')).toHaveCount(
			0,
		)
		await dialog
			.locator('input#rol-team, #rol-team input')
			.first()
			.fill('Toezicht')
		await dialog.getByRole('button', { name: 'Save' }).click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })
		const after = await stored()
		expect(after?.team).toBe('Toezicht')
		expect(after?.permissions?.slice().sort()).toEqual(['handle', 'read'])
	})
})
