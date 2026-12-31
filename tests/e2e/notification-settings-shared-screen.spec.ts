/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * case-management, requirement "dossiq's notification settings are the shared
 * screen": the Notifications section of the user settings dialog renders
 * CnNotificationMatrix over the platform's answer, and says what the platform
 * decided rather than guessing.
 *
 * WHAT IS STAGED AND WHAT IS REAL. Each scenario's GIVEN is a platform answer
 * this instance does not produce on its own: a channel an administrator has
 * forced, a channel the platform refuses for this recipient, a platform with
 * no channel axis, a write the platform refuses. The browser therefore reads
 * the REAL answer of GET /api/notification-preferences and the test changes
 * only the one entry the scenario is about (case-caseAssigned) before the page
 * gets it, or answers the one write with the refusal. Everything else (the
 * dialog, the mapping in src/services/notificationPreferenceProps.js, the
 * matrix, the re-read after a refused write) runs as shipped. The handler's
 * own "off" in the forced scenario is a real override, written and handed back
 * through the platform.
 *
 * Rows are addressed by test id, never by position or count: which rows exist
 * depends on what else is installed (notifications-route-by-role-and-domain).
 */

import type { APIRequestContext, Page, Route } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { getRequestToken } from './helpers/fixtures.ts'

const PERSONAL_SETTINGS = '/apps/dossiq/#user-settings'
const PREFERENCES =
	/\/apps\/openregister\/api\/(v1\/)?notification-preferences(\?|$)/
const CASE_ASSIGNED = 'case-caseAssigned'
const IN_APP = 'nc-notification'

const FORCED_BY = 'Functioneel beheer'
const FORCED_REASON =
	'Een toegewezen zaak moet de behandelaar altijd bereiken (Awb-termijn).'
const REFUSAL = 'Deze melding gaat niet naar een ontvanger buiten de organisatie.'

type Entry = Record<string, unknown>

/**
 * One cell of the matrix.
 *
 * @param page    The page, on the user settings dialog.
 * @param event   The notification, `<schema>-<key>`.
 * @param channel The channel id.
 */
function cell(page: Page, event: string, channel: string = IN_APP) {
	return page.locator(
		`[data-testid="cn-nm-cell"][data-event="${event}"][data-channel="${channel}"]`,
	)
}

/**
 * The in-app cell of a notification other than case-caseAssigned.
 *
 * @param page The page, on the user settings dialog.
 */
function otherCell(page: Page) {
	return page
		.locator(
			`[data-testid="cn-nm-cell"]:not([data-event="${CASE_ASSIGNED}"])[data-channel="${IN_APP}"]`,
		)
		.first()
}

/**
 * Answer GET notification-preferences with the platform's real answer, the
 * entries passed through `change` first.
 *
 * @param page   The page.
 * @param change Rewrites one entry (return it changed) or every entry.
 */
async function stageAnswer(
	page: Page,
	change: (entry: Entry) => Entry,
): Promise<void> {
	await page.route(PREFERENCES, async (route: Route) => {
		if (route.request().method() !== 'GET') {
			await route.fallback()
			return
		}
		const response = await route.fetch()
		const body = await response.json()
		body.results = (body.results ?? []).map((entry: Entry) =>
			change({ ...entry }),
		)
		await route.fulfill({ response, json: body })
	})
}

/**
 * Hand the reader's own value back.
 *
 * @param api          A request context signed in as the reader.
 * @param notification The rule's own key on the case schema.
 */
async function handBack(
	api: APIRequestContext,
	notification: string,
): Promise<void> {
	const res = await api.put(
		'/index.php/apps/openregister/api/notification-preferences',
		{
			headers: {
				requesttoken: await getRequestToken(api),
				'Content-Type': 'application/json',
			},
			data: { schema: 'case', notification, reset: true },
		},
	)
	expect(res.ok(), await res.text()).toBeTruthy()
}

/**
 * The stored row for case/caseAssigned, as the platform answers it now.
 *
 * @param api A request context signed in as the reader.
 */
async function storedRow(api: APIRequestContext): Promise<Entry | undefined> {
	const res = await api.get(
		'/index.php/apps/openregister/api/notification-preferences',
	)
	return (await res.json()).results.find(
		(r: Entry) => r.schema === 'case' && r.notification === 'caseAssigned',
	)
}

function isCaseAssigned(entry: Entry): boolean {
	return entry.schema === 'case' && entry.notification === 'caseAssigned'
}

test.describe("dossiq's notification settings are the shared screen", () => {
	test.setTimeout(120_000)

	// @e2e case-management::an-administrator-has-forced-a-channel
	test('a notice forced on over the handler\'s own "off" is locked and names who forced it and why', async ({
		page,
		request,
	}) => {
		// GIVEN the handler has switched the notice off for themselves (real).
		const off = await request.put(
			'/index.php/apps/openregister/api/notification-preferences',
			{
				headers: {
					requesttoken: await getRequestToken(request),
					'Content-Type': 'application/json',
				},
				data: {
					schema: 'case',
					notification: 'caseAssigned',
					enabled: false,
				},
			},
		)
		expect(off.ok(), await off.text()).toBeTruthy()
		try {
			expect(
				(await storedRow(request))?.source,
				"the off is the handler's own",
			).toBe('user-override')

			// AND an administrator has forced it on.
			await stageAnswer(page, (entry) =>
				isCaseAssigned(entry)
					? {
							...entry,
							forced: {
								value: true,
								by: FORCED_BY,
								reason: FORCED_REASON,
							},
						}
					: entry,
			)

			// WHEN the handler opens their notification settings.
			await page.goto(PERSONAL_SETTINGS)
			const target = cell(page, CASE_ASSIGNED)
			await expect(target).toBeVisible({ timeout: 30_000 })

			// THEN the row is locked, on as forced ...
			const toggle = target.getByTestId('cn-nm-toggle')
			await expect(toggle).toBeDisabled()
			await expect(toggle).toBeChecked()
			// ... it names who forced it and the reason they gave ...
			await expect(target.getByTestId('cn-nm-source')).toHaveText(
				`Set by ${FORCED_BY}: ${FORCED_REASON}`,
			)
			// ... and it does not read as a setting the handler made.
			await expect(target).not.toHaveAttribute('data-level', 'personal')
			await expect(target).not.toContainText('Your choice')

			// A notice the administrator did not force stays the handler's to change.
			await expect(otherCell(page).getByTestId('cn-nm-toggle')).toBeEnabled()
		} finally {
			await handBack(request, 'caseAssigned')
		}
	})

	// @e2e case-management::an-administrator-has-forced-a-channel-off
	test('a notice forced off over the handler\'s own "on" renders off and locked, never on', async ({
		page,
		request,
	}) => {
		// The handler's own value is ON (real), so a forced row read as "always
		// on" would show this cell checked: the scenario's failure is visible.
		const on = await request.put(
			'/index.php/apps/openregister/api/notification-preferences',
			{
				headers: {
					requesttoken: await getRequestToken(request),
					'Content-Type': 'application/json',
				},
				data: {
					schema: 'case',
					notification: 'caseAssigned',
					enabled: true,
				},
			},
		)
		expect(on.ok(), await on.text()).toBeTruthy()
		try {
			expect(
				(await storedRow(request))?.source,
				"the on is the handler's own",
			).toBe('user-override')

			// GIVEN an administrator has forced the notice OFF.
			await stageAnswer(page, (entry) =>
				isCaseAssigned(entry)
					? {
							...entry,
							forced: {
								value: false,
								by: FORCED_BY,
								reason: FORCED_REASON,
							},
						}
					: entry,
			)

			// WHEN the handler opens their notification settings.
			await page.goto(PERSONAL_SETTINGS)
			const target = cell(page, CASE_ASSIGNED)
			await expect(target).toBeVisible({ timeout: 30_000 })

			// THEN the row renders as off and locked ...
			const toggle = target.getByTestId('cn-nm-toggle')
			await expect(toggle).toBeDisabled()
			await expect(toggle).not.toBeChecked()
			// ... says who forced it ...
			await expect(target.getByTestId('cn-nm-source')).toHaveText(
				`Set by ${FORCED_BY}: ${FORCED_REASON}`,
			)
			// ... and is not the handler's "on" read through.
			await expect(target).not.toHaveAttribute('data-level', 'personal')

			// A click on the locked cell switches nothing on and writes nothing.
			let writes = 0
			page.on('request', (req) => {
				if (
					PREFERENCES.test(req.url())
					&& ['PUT', 'POST'].includes(req.method())
				)
					writes++
			})
			await toggle.click({ force: true })
			await expect(toggle).not.toBeChecked()
			expect(writes, 'a forced row sends no write').toBe(0)
		} finally {
			await handBack(request, 'caseAssigned')
		}
	})

	// @e2e case-management::the-platform-refuses-a-channel-for-this-recipient
	test('a channel the platform refuses for this recipient states the rule, not a missing configuration', async ({
		page,
	}) => {
		await stageAnswer(page, (entry) =>
			isCaseAssigned(entry)
				? { ...entry, refused: { reason: REFUSAL } }
				: entry,
		)

		await page.goto(PERSONAL_SETTINGS)
		const target = cell(page, CASE_ASSIGNED)
		await expect(target).toBeVisible({ timeout: 30_000 })

		await expect(target.getByTestId('cn-nm-toggle')).toBeDisabled()
		await expect(target.getByTestId('cn-nm-source')).toHaveText(REFUSAL)
		await expect(target).not.toContainText('Not available on this instance')

		// A row the platform does not refuse is untouched by it.
		await expect(otherCell(page).getByTestId('cn-nm-toggle')).toBeEnabled()
		await expect(otherCell(page).getByTestId('cn-nm-source')).not.toHaveText(
			REFUSAL,
		)
	})

	// @e2e case-management::the-platform-has-no-channel-axis
	test('a platform without a channel axis gets exactly one column, called Notifications', async ({
		page,
	}) => {
		await stageAnswer(page, (entry) => {
			const { availableChannels, optInChannels, channels, ...rest } = entry
			void availableChannels
			void optInChannels
			void channels
			return {
				...rest,
				layers: Array.isArray(entry.layers)
					? (entry.layers as Entry[]).map(
							({ channels: c, ...layer }) => (void c, layer),
						)
					: entry.layers,
			}
		})

		await page.goto(PERSONAL_SETTINGS)
		const headers = page.getByTestId('cn-nm-channel-header')
		await expect(headers.first()).toBeVisible({ timeout: 30_000 })
		await expect(headers).toHaveCount(1)
		await expect(headers.first()).toHaveText(/^\s*Notifications\s*$/)

		// One cell per notification: no per-channel column was made up.
		await expect(
			page.locator(
				`[data-testid="cn-nm-cell"][data-event="${CASE_ASSIGNED}"]`,
			),
		).toHaveCount(1)
		await expect(cell(page, CASE_ASSIGNED, 'email')).toHaveCount(0)
		await expect(page.getByText('By email')).toHaveCount(0)
	})

	// @e2e case-management::a-write-the-platform-refuses
	test('a refused write is said out loud and the switch is read back to what the platform stored', async ({
		page,
		request,
	}) => {
		const before = await storedRow(request)
		expect(before?.channels, 'e-mail is off at the start').not.toContain('email')

		await page.goto(PERSONAL_SETTINGS)
		const email = cell(page, CASE_ASSIGNED, 'email')
		await expect(email).toBeVisible({ timeout: 30_000 })
		await expect(email.getByTestId('cn-nm-toggle')).not.toBeChecked()

		// The platform refuses this one write.
		let refused = 0
		await page.route(PREFERENCES, async (route: Route) => {
			if (route.request().method() === 'PUT' && refused === 0) {
				refused++
				await route.fulfill({
					status: 500,
					json: { message: 'Database unavailable' },
				})
				return
			}
			await route.fallback()
		})
		const reread = page.waitForRequest(
			(req) =>
				PREFERENCES.test(req.url())
				&& req.method() === 'GET'
				&& refused === 1,
		)

		// WHEN the handler changes the setting.
		await email.getByTestId('cn-nm-toggle').click()

		// THEN the screen says so ...
		await expect(page.getByTestId('notification-routing-message')).toHaveText(
			'That setting was not saved.',
			{ timeout: 20_000 },
		)
		// ... and re-reads, so the switch shows what was stored, not where the click put it.
		await reread
		await expect(email.getByTestId('cn-nm-toggle')).not.toBeChecked({
			timeout: 20_000,
		})
		expect(refused).toBe(1)
		const after = await storedRow(request)
		expect(after?.channels).toEqual(before?.channels)
		expect(after?.source).toBe(before?.source)
	})

	// @e2e case-management::a-layer-nobody-answered-for
	test('a value the handler set over a default nobody reported does not show the effective value as that default', async ({
		page,
	}) => {
		// GIVEN the platform says the handler's own override decided, and sends
		// no record of the layers underneath.
		await stageAnswer(page, (entry) =>
			isCaseAssigned(entry)
				? {
						...entry,
						enabled: true,
						channels: [IN_APP],
						source: 'user-override',
						layers: [],
					}
				: entry,
		)

		await page.goto(PERSONAL_SETTINGS)
		const target = cell(page, CASE_ASSIGNED)
		await expect(target).toBeVisible({ timeout: 30_000 })

		// The value is the handler's own, and on.
		await expect(target).toHaveAttribute('data-level', 'personal')
		await expect(target.getByTestId('cn-nm-source')).toHaveText('Your choice')
		await expect(target.getByTestId('cn-nm-toggle')).toBeChecked()
		// THEN the shipped default underneath is not made up from that value:
		// "Default: on" would be the effective value copied onto a layer the
		// platform never answered for.
		await expect(target.getByTestId('cn-nm-underneath')).not.toHaveText(
			'Default: on',
		)
	})
})
