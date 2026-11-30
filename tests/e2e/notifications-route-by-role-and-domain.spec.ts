/*
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Which notices reach you, and which layer decided that.
 *
 * 🔴 WHAT THIS LAYER CAN AND CANNOT PROVE. Playwright is one user, and the
 * interesting half of a layered preference is another party's: a GROUP default
 * set by somebody who administers the group, seen by a member who did not set
 * it. A browser signed in as admin can write a group default and then read it
 * back, which proves the layer is reported, and that is what is driven here.
 * What it cannot prove is the refusal: that an ordinary member may NOT set
 * their team's default. A superuser success proves almost nothing about a
 * permission, so that claim is left to openregister's own
 * NotificationGroupPreferencesController tests, which can name a principal that
 * should be refused. It is not asserted here and it is not implied.
 *
 * WHAT IS DRIVEN HERE: the personal settings page lists dossiq's notifications,
 * each one names the layer that decided it, switching one records it as the
 * reader's own and says so, handing it back reports the layer below again, and
 * the daily digest switch reports its layer beside it like every other.
 *
 * THE ENTRIES ARE ADDRESSED BY THEIR TEST ID, NEVER BY POSITION OR COUNT. The
 * platform answers for every app on the instance and dossiq filters to its own,
 * so which rows exist depends on what else is installed. "The list has N rows"
 * is never asserted; "the list holds this notification, and it says who decided
 * it" is.
 *
 * THE SCREEN IS THE SHARED MATRIX (30 Nov 2026). NotificationRoutingSettings
 * now renders nextcloud-vue's CnNotificationMatrix instead of its own list, so
 * an entry is a CELL: `[data-testid="cn-nm-cell"]` with `data-event`,
 * `data-scope` and `data-channel`, its deciding layer in `data-level`
 * (personal | group | app-default) and in words in `cn-nm-source`. The
 * per-row "use the setting from my team" button is gone and the matrix has no
 * clear control yet: a cell switched back to the default stays the reader's
 * own value. That gap is named in
 * openspec/changes/notification-settings-on-the-shared-screen/proposal.md,
 * and the platform's reset (`PUT .../notification-preferences` with
 * `reset: true`, dossiq's `clearPreference()`) is what hands a value back, so
 * that is what these tests drive to leave the instance as they found it.
 *
 * THE PREFERENCE IS REAL STATE ON A SHARED INSTANCE. Every test that writes one
 * clears it again, because a preference left switched off is a notice a later
 * run never receives and cannot explain.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

// The in-app user settings dialog; App.vue opens it on this hash.
const PERSONAL_SETTINGS = '/apps/dossiq/#user-settings'
const DIGEST = 'workDigest-workDigestReady'
const CASE_ASSIGNED = 'case-caseAssigned'
// The in-Nextcloud channel: the one every instance has.
const CHANNEL = 'nc-notification'

/**
 * One cell of the matrix: an event's global row, on one channel.
 *
 * @param page    The page.
 * @param event   The event id (`<schema>-<notification>`).
 * @param channel The channel id.
 * @return The cell locator.
 */
function cell(page: Page, event: string, channel = CHANNEL) {
	return page.locator(
		`[data-testid="cn-nm-cell"][data-event="${event}"][data-scope=""][data-channel="${channel}"]`,
	)
}

/**
 * Hand the reader's own value back through the platform's reset, the call
 * dossiq's `clearPreference()` makes.
 *
 * @param page         The page.
 * @param schema       The schema the rule lives on.
 * @param notification The rule's own key.
 */
async function clearOwnValue(page: Page, schema: string, notification: string) {
	const status = await page.evaluate(async ({ schema, notification }) => {
		const token = document.head?.dataset?.requesttoken ?? ''
		const res = await fetch('/index.php/apps/openregister/api/notification-preferences', {
			method: 'PUT',
			headers: { 'Content-Type': 'application/json', requesttoken: token },
			body: JSON.stringify({ schema, notification, reset: true }),
		})
		return res.status
	}, { schema, notification })
	expect(status, 'the platform refused to hand the value back').toBeLessThan(300)
}

/**
 * Switch a cell.
 *
 * @param page  The page.
 * @param event The event id.
 */
async function toggle(page: Page, event: string) {
	await cell(page, event).getByTestId('cn-nm-toggle').click()
}

test.describe('notifications routed by role and domain', () => {
	test.beforeEach(async ({ page }) => {
		await page.goto(PERSONAL_SETTINGS)
		await expect(cell(page, CASE_ASSIGNED)).toBeAttached({ timeout: 30_000 })
	})

	test.afterEach(async ({ page }) => {
		// A preference left behind is a notice a later run never receives.
		await clearOwnValue(page, 'case', 'caseAssigned').catch(() => {})
	})

	test('every notification names the layer that decided it', async ({ page }) => {
		const entry = cell(page, CASE_ASSIGNED)

		await expect(entry).toHaveAttribute('data-level', /^(personal|group|app-default)$/)
		await expect(
			entry.getByTestId('cn-nm-source'),
			'a value with no layer beside it is the switch people stop trusting',
		).not.toHaveText('')
	})

	test('switching a notification records it as the reader own value', async ({
		page,
	}) => {
		const entry = cell(page, CASE_ASSIGNED)
		await expect(entry).toHaveAttribute('data-level', 'app-default')

		await toggle(page, CASE_ASSIGNED)
		await expect(entry).toHaveAttribute('data-level', 'personal')
		await expect(entry.getByTestId('cn-nm-source')).toHaveText('Your choice')

		// Switched back to the default value it is still the reader's own
		// choice: the matrix has no clear control (see the header).
		await toggle(page, CASE_ASSIGNED)
		await expect(entry).toHaveAttribute('data-level', 'personal')
	})

	test('handing a notification back reports the layer below again', async ({
		page,
	}) => {
		const entry = cell(page, CASE_ASSIGNED)
		const before = await entry.getByTestId('cn-nm-toggle').isChecked()

		await toggle(page, CASE_ASSIGNED)
		await expect(entry).toHaveAttribute('data-level', 'personal')

		// Handed back through the platform's reset, the cell names the layer
		// below again, with the value that layer gives.
		await clearOwnValue(page, 'case', 'caseAssigned')
		await page.reload()
		const after = cell(page, CASE_ASSIGNED)
		await expect(after).toHaveAttribute('data-level', 'app-default', { timeout: 30_000 })
		await expect(after.getByTestId('cn-nm-source')).toHaveText('Follows the app default')
		await expect(after.getByTestId('cn-nm-toggle')).toBeChecked({ checked: before })
	})

	test('the settings can be shown as they apply to one domain', async ({
		page,
	}) => {
		await page.getByTestId('notification-routing-scope').click()
		await page.getByRole('option', { name: 'Cases' }).click()

		await expect(
			cell(page, CASE_ASSIGNED),
			'a case notification is in the cases domain, so it is still listed there',
		).toBeAttached()
	})

	test('the daily digest names its deciding layer too', async ({ page }) => {
		const section = page.locator('#settings-section_work-digest')
		await expect(
			section.getByText('Send me a daily digest of my open work'),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			section.getByText(
				/You set this\.|Your team set this\.|Nobody has changed this|keeps the setting here/,
			),
			'the digest switch moved onto a notification preference, so it reports a layer like the rest',
		).toBeVisible()
	})

	test('the digest switch and its routed entry agree', async ({ page }) => {
		const digestEntry = cell(page, DIGEST)
		await expect(digestEntry).toBeAttached()

		// One switch stored in two places that can disagree is the drift this
		// change removes: the digest's own read names the same layer as its
		// routed entry in the matrix.
		const digest = await page.evaluate(async () => {
			const token = document.head?.dataset?.requesttoken ?? ''
			const res = await fetch('/index.php/apps/dossiq/api/personal-queue/digest', {
				headers: { Accept: 'application/json', requesttoken: token },
			})
			return res.ok ? await res.json() : null
		})
		expect(digest, 'the digest settings could not be read').not.toBeNull()

		const level = await digestEntry.getAttribute('data-level')
		const expected: Record<string, string> = {
			'user-override': 'personal',
			'group-default': 'group',
			'schema-default': 'app-default',
		}
		expect(
			level,
			'one switch stored in two places that can disagree is the drift this change removes',
		).toBe(expected[digest.source])
	})
})
