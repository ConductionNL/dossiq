/*!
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
 * WHAT IS DRIVEN HERE: the Notifications section of the user settings dialog
 * is nextcloud-vue's CnNotificationMatrix (notification-settings-on-the-shared-
 * screen): one cell per notification and channel, each naming the layer that
 * decided it. Switching one records it as the reader's own and says so; handing
 * it back through the store reports the layer below again; and the daily digest
 * row names its layer like every other and agrees with the Daily overview
 * switch.
 *
 * HANDING BACK IS NOT A CONTROL ON THE SCREEN. The shared matrix emits true or
 * false and has no third state, so the per-row "use the setting from my team"
 * button went, named as a regression in that change's proposal; switching a
 * cell back stores an override with the same value. The store accepts a reset
 * (`clearPreference()` in src/services/notificationRoutingApi.js, waiting for
 * the library control), and that is what hands a value back here.
 *
 * THE ENTRIES ARE ADDRESSED BY THEIR TEST ID, NEVER BY POSITION OR COUNT. The
 * platform answers for every app on the instance and dossiq filters to its own,
 * so which rows exist depends on what else is installed. "The list has N rows"
 * is never asserted; "the list holds this notification, and it says who decided
 * it" is.
 *
 * THE PREFERENCE IS REAL STATE ON A SHARED INSTANCE. Every test that writes one
 * clears it again, because a preference left switched off is a notice a later
 * run never receives and cannot explain.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { getRequestToken } from './helpers/fixtures.ts'

// The in-app user settings dialog; App.vue opens it on this hash.
const PERSONAL_SETTINGS = '/apps/dossiq/#user-settings'
const DIGEST = 'workDigest-workDigestReady'
const CASE_ASSIGNED = 'case-caseAssigned'
const IN_APP = 'nc-notification'

/**
 * One cell of the matrix: a notification over a channel.
 *
 * @param page The page, on the user settings dialog.
 * @param event The notification, `<schema>-<key>`.
 * @param channel The channel id.
 * @return The cell.
 */
function cell(page: Page, event: string, channel: string = IN_APP) {
	return page.locator(
		`[data-testid="cn-nm-cell"][data-event="${event}"][data-channel="${channel}"]`,
	)
}

/**
 * Hand the reader's own value back, as `clearPreference()` does.
 *
 * @param api A request context signed in as the reader.
 * @param schema The schema the rule lives on.
 * @param notification The rule's own key.
 * @return Nothing; the override is gone when it resolves.
 */
async function handBack(
	api: APIRequestContext,
	schema: string,
	notification: string,
): Promise<void> {
	const res = await api.put(
		'/index.php/apps/openregister/api/notification-preferences',
		{
			headers: {
				requesttoken: await getRequestToken(api),
				'Content-Type': 'application/json',
			},
			data: { schema, notification, reset: true },
		},
	)
	expect(res.ok(), await res.text()).toBeTruthy()
}

test.describe('notifications routed by role and domain', () => {
	test.beforeEach(async ({ page }) => {
		await page.goto(PERSONAL_SETTINGS)
		await expect(cell(page, CASE_ASSIGNED)).toBeVisible({ timeout: 30_000 })
	})

	test('every notification names the layer that decided it', async ({ page }) => {
		for (const channel of [IN_APP, 'email']) {
			await expect(
				cell(page, CASE_ASSIGNED, channel).getByTestId('cn-nm-source'),
				'a value with no layer beside it is the switch people stop trusting',
			).not.toHaveText('')
		}
	})

	test('switching a notification records it as the reader own value', async ({
		page,
		request,
	}) => {
		const target = cell(page, CASE_ASSIGNED)
		try {
			await target.getByTestId('cn-nm-toggle').click()
			await expect(target).toHaveAttribute('data-level', 'personal')
			await expect(target.getByTestId('cn-nm-source')).toHaveText(
				'Your choice',
			)
		} finally {
			// Hand it back, so the instance is left as it was found.
			await handBack(request, 'case', 'caseAssigned')
		}
	})

	/**
	 * E-mail is an opt-in channel: unchecked until the person checks it, and
	 * the write then carries the row's FULL channel set, so switching e-mail
	 * on does not switch the in-app notice off. Read back from the store and
	 * from a reloaded matrix, so a cell that only looked checked cannot pass.
	 */
	// @e2e case-management::switch-e-mail-on
	test('checking the e-mail cell stores the notification over both channels', async ({
		page,
		request,
	}) => {
		const inApp = cell(page, CASE_ASSIGNED)
		const email = cell(page, CASE_ASSIGNED, 'email')
		await expect(
			inApp.getByTestId('cn-nm-toggle'),
			'Nextcloud is on',
		).toBeChecked()
		await expect(
			email.getByTestId('cn-nm-toggle'),
			'e-mail is off until the person checks it',
		).not.toBeChecked()
		try {
			const write = page.waitForRequest(
				(req) =>
					/notification-preferences/.test(req.url())
					&& ['PUT', 'POST'].includes(req.method()),
			)
			await email.getByTestId('cn-nm-toggle').check()
			const sent = (await write).postDataJSON()
			expect(sent.notification).toBe('caseAssigned')
			expect(sent.enabled).toBe(true)
			expect([...sent.channels].sort()).toEqual(['email', 'nc-notification'])

			await expect
				.poll(
					async () => {
						const res = await request.get(
							'/index.php/apps/openregister/api/notification-preferences',
						)
						const row = (await res.json()).results.find(
							(r: { schema: string; notification: string }) =>
								r.schema === 'case'
								&& r.notification === 'caseAssigned',
						)
						return row
							? {
									enabled: row.enabled,
									channels: [...row.channels].sort(),
								}
							: null
					},
					{ timeout: 20_000 },
				)
				.toEqual({ enabled: true, channels: ['email', 'nc-notification'] })

			await page.reload()
			await expect(email.getByTestId('cn-nm-toggle')).toBeChecked({
				timeout: 30_000,
			})
			await expect(inApp.getByTestId('cn-nm-toggle')).toBeChecked()
		} finally {
			await handBack(request, 'case', 'caseAssigned')
		}
	})

	test('handing a notification back reports the layer below again', async ({
		page,
		request,
	}) => {
		const target = cell(page, CASE_ASSIGNED)
		await target.getByTestId('cn-nm-toggle').click()
		await expect(target).toHaveAttribute('data-level', 'personal')

		await handBack(request, 'case', 'caseAssigned')
		await page.reload()
		await expect(
			target,
			'once the reader has no value of their own, the layer below decides again',
		).not.toHaveAttribute('data-level', 'personal', { timeout: 30_000 })
		await expect(target.getByTestId('cn-nm-source')).not.toHaveText(
			'Your choice',
		)
	})

	test('the settings can be shown as they apply to one domain', async ({
		page,
	}) => {
		await page.getByTestId('notification-routing-scope').click()
		await page.getByRole('option', { name: 'Cases' }).click()

		await expect(
			cell(page, CASE_ASSIGNED),
			'a case notification is in the cases domain, so it is still listed there',
		).toBeVisible()
	})

	test('the daily digest names its deciding layer too', async ({ page }) => {
		await expect(
			page.getByRole('switch', { name: /daily digest/ }),
		).toBeVisible()
		await expect(
			cell(page, DIGEST).getByTestId('cn-nm-source'),
			'the digest switch moved onto a notification preference, so it reports a layer like the rest',
		).not.toHaveText('')
	})

	test('the digest switch and its routed entry agree', async ({ page }) => {
		await expect(cell(page, DIGEST)).toBeVisible()

		// The row is on while any of its channels is (notificationPreferenceProps
		// writeFor), and the Daily overview switch reads that same preference.
		const toggles = page.locator(
			`[data-testid="cn-nm-toggle"][data-event="${DIGEST}"]`,
		)
		const states = await toggles.evaluateAll((els) =>
			els.map((el) => (el as HTMLInputElement).checked),
		)
		const routed = states.some(Boolean)
		const own = await page
			.getByRole('switch', { name: /daily digest/ })
			.isChecked()

		expect(
			own,
			'one switch stored in two places that can disagree is the drift this change removes',
		).toBe(routed)
	})

	/**
	 * A team default that switched a notification off, as the person meets it.
	 *
	 * The admin is a member of the `admin` group, so a group default written
	 * there is the layer that decides for them once they hold no value of their
	 * own. The cell must then read off AND say the group decided it, which is
	 * the difference between "you are not told" and "you are not told, and this
	 * is why". The person's own value is handed back first, so the group layer
	 * really is the one deciding, and the group default is cleared again after.
	 */
	// @e2e case-management::a-person-sees-why-they-are-not-being-told
	test("a group default that switches a notification off is shown as off and as the group's", async ({
		page,
		request,
	}) => {
		const target = cell(page, CASE_ASSIGNED)
		// Control: before the group says anything, the app default decides.
		await handBack(request, 'case', 'caseAssigned')
		await page.reload()
		await expect(target).toBeVisible({ timeout: 30_000 })
		await expect(target).not.toHaveAttribute('data-level', 'group')

		try {
			await groupDefault(request, 'admin', 'case', 'caseAssigned', {
				enabled: false,
			})
			await page.reload()
			await expect(target).toHaveAttribute('data-level', 'group', {
				timeout: 30_000,
			})
			await expect(
				target.getByTestId('cn-nm-toggle'),
				'the team switched it off, so the person reads it off',
			).not.toBeChecked()
			await expect(
				target.getByTestId('cn-nm-source'),
				'and the layer that decided it is named beside the value',
			).toHaveText('Follows your group')
		} finally {
			await groupDefault(request, 'admin', 'case', 'caseAssigned', {
				reset: true,
			})
		}
	})

	/**
	 * The person switches back on what their team switched off. Their own
	 * value decides, and the team default stays readable under it, so handing
	 * it back holds no surprise (nextcloud-vue CnNotificationMatrix
	 * `cn-nm-underneath`; the team default comes from the platform's layers).
	 */
	// @e2e case-management::a-person-overrules-the-team-default
	test('a person who overrules the team default still sees the team default underneath', async ({
		page,
		request,
	}) => {
		const target = cell(page, CASE_ASSIGNED)
		await handBack(request, 'case', 'caseAssigned')
		try {
			await groupDefault(request, 'admin', 'case', 'caseAssigned', {
				enabled: false,
			})
			await page.reload()
			await expect(target).toHaveAttribute('data-level', 'group', {
				timeout: 30_000,
			})

			await target.getByTestId('cn-nm-toggle').click()
			await expect(target).toHaveAttribute('data-level', 'personal')
			await expect(target.getByTestId('cn-nm-source')).toHaveText(
				'Your choice',
			)

			// The underneath line comes from a fresh read of the layers.
			await page.reload()
			await expect(target).toHaveAttribute('data-level', 'personal', {
				timeout: 30_000,
			})
			await expect(
				target.getByTestId('cn-nm-underneath'),
				'the team default stays visible underneath the person own value',
			).toHaveText('Your group: off')
		} finally {
			await handBack(request, 'case', 'caseAssigned')
			await groupDefault(request, 'admin', 'case', 'caseAssigned', {
				reset: true,
			})
		}
	})
})

/**
 * Record or clear one group default, as a group administrator does.
 *
 * @param api A request context signed in as an administrator.
 * @param group The group id.
 * @param schema The schema the rule lives on.
 * @param notification The rule's own key.
 * @param value `{ enabled }` to record a default, `{ reset: true }` to clear it.
 * @return Nothing; the default is written when it resolves.
 */
async function groupDefault(
	api: APIRequestContext,
	group: string,
	schema: string,
	notification: string,
	value: { enabled?: boolean; reset?: boolean },
): Promise<void> {
	const res = await api.put(
		'/index.php/apps/openregister/api/notification-group-preferences',
		{
			headers: {
				requesttoken: await getRequestToken(api),
				'Content-Type': 'application/json',
			},
			data: { group, schema, notification, ...value },
		},
	)
	expect(res.ok(), await res.text()).toBeTruthy()
}
