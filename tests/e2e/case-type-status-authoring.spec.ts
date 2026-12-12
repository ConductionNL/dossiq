/*
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a status is authored as, and what that authoring reaches
 * (case-type-authored-not-edited, REQ-CT-10; and REQ-CT-20's deadline).
 *
 * WHAT ONLY A BROWSER CAN SHOW HERE
 * ---------------------------------
 * `tests/vitest/caseTypeStatusFieldLists.spec.js` pins the manifest's
 * Statuses list and its form, and `StatusTypeLookupTest`, `SetStatusHandlerTest`
 * and `StatusChecklistTest` pin the readers on the server. Each half is green
 * on its own. What none of them can show is the CHAIN a functional
 * administrator relies on: that the Statuses list actually writes the colour,
 * the role and the checklist it offers, and that what it wrote is then read by
 * the thing it is for. A role nobody's flow can find, or a checklist item that
 * never becomes a task, looks exactly like a working form until a case arrives.
 *
 * So each test drives the case type page for the part a person does, and then
 * asks the PRODUCT, not the form, whether it took:
 *
 *  - the role is read back by running a flow step that names only the role
 *    (`dossiq.setStatus` with `role: in-progress` and no status name), through
 *    OpenRegister's synchronous test-run endpoint;
 *  - the checklist is read back as a task in the engine, and in the case's
 *    Tasks pane, after the case enters the status;
 *  - the deadline is read back off a case filed through the New case dialog,
 *    not off the case type's blueprint, which is only the input to it.
 *
 * WHERE THE STATUSES LIVE
 * -----------------------
 * On the case type's own page (`/settings/case-types/<id>`), Statuses tab: the
 * manifest's `case-type-statuses-editor` object list over nextcloud-vue
 * (case-type-status-field-lists-as-config). A row is edited through its
 * Actions menu, in the same form dialog as Add status; the checklist is a
 * list inside that form, each item added in its own small form.
 *
 * LOCALE
 * ------
 * Nothing forces the language of the E2E instance. Controls are found by
 * `data-testid`, by text this spec seeded (every name carries RUN_PREFIX), or
 * by an accessible name matched in both English and Dutch.
 *
 * WHY THE COLOUR IS ASSERTED AS A TOKEN, NOT A PIXEL
 * --------------------------------------------------
 * The row's swatch is painted `var(--nl-color-orange, #e17000)`, and which of
 * the two a browser resolves depends on whether the instance carries the NL
 * Design System theme. The token in the inline style says which colour the
 * code CHOSE, which is what this is about.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	cleanupRunObjects,
	createObject,
	executeTransition,
	getRequestToken,
	listObjects,
	objectId,
	REGISTER,
	RUN_PREFIX,
	seedCase,
	showObject,
	trackCreatedObject,
	updateObject,
} from './helpers/fixtures.ts'
import { dismissSupportDialog, openCaseTypeTab, tickCheckbox } from './helpers/nav.ts'

/** Where `StatusesTab` is mounted. See the header. */

/** OpenRegister's flow store and its synchronous test-run endpoint. */
const FLOWS_BASE = '/index.php/apps/openregister/api/flows'
const FLOW_TEST_RUN = '/index.php/apps/openregister/api/flow-runs/test'

/** The engine's own task table. A flow task is not an OpenRegister object. */
const FLOW_TASKS_BASE = '/index.php/apps/openregister/api/flow-tasks'

/** The checklist item the scenario names, verbatim. */
const CHECK_IDENTITY = 'Check identity'

/** The transition that carries a case into the status that gets a checklist. */
const TO_REVIEW = 'csa-to-toetsing'

let api: APIRequestContext
let token = ''

/** The case type whose statuses the administrator edits. */
const authored = {
	caseType: '',
	title: `${RUN_PREFIX} Statusbeheer`,
	intake: '',
	progress: '',
	review: '',
	closed: '',
	older: '',
}

/** The parent that sets twelve weeks, and the child that sets six. */
const bezwaar = { parent: '', child: '', intake: '' }
const CHILD_TITLE = `${RUN_PREFIX} Bezwaar (verkort)`

/** One case per scenario, so no test reads another's writes. */
const cases: Record<string, string> = {}

/** Flows this run created. The engine has its own table and its own delete. */
const flows: string[] = []

/**
 * Headers for a CSRF-protected write through the session.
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
 * Create one statusType of the authored case type.
 *
 * @param name  The status name, without the run prefix.
 * @param order Its position in the lifecycle.
 * @param extra isFinal and the like.
 * @return The new status's id.
 */
async function seedStatus(
	name: string,
	order: number,
	extra: Record<string, unknown> = {},
): Promise<string> {
	const row = await createObject(api, token, 'statusType', {
		name: `${RUN_PREFIX} ${name}`,
		caseType: authored.caseType,
		order,
		isFinal: false,
		...extra,
	})
	return objectId(row)
}

/**
 * Open the authored case type's Statuses list on its Case types page.
 *
 * The list is the manifest's `case-type-statuses-editor` object list
 * (case-type-status-field-lists-as-config): its card is found by its own
 * Add status button, which no other card on the page carries.
 *
 * @param page The Playwright page.
 * @return The Statuses card.
 */
async function openStatusesTab(page: Page): Promise<Locator> {
	await openCaseTypeTab(page, authored.title, /^(Statuses|Statussen)/)
	const list = page.locator('.cn-widget-wrapper').filter({
		has: page.getByRole('button', { name: /^(Add status|Status toevoegen)$/ }),
	})
	await expect(list.getByTestId('cn-object-list-table')).toBeVisible({
		timeout: 30_000,
	})
	return list
}

/**
 * The row of one status in the Statuses list.
 *
 * @param list The Statuses card.
 * @param name The status name, without the run prefix.
 * @return The row.
 */
function statusRow(list: Locator, name: string): Locator {
	return list
		.getByTestId('cn-object-row')
		.filter({ hasText: `${RUN_PREFIX} ${name}` })
}

/**
 * The open status form, found by a field only the status form has.
 *
 * @param page The Playwright page.
 * @return The dialog.
 */
function statusForm(page: Page): Locator {
	return page
		.getByRole('dialog')
		.filter({ has: page.locator('[data-cn-field="publicLabel"]') })
}

/**
 * One field of a form dialog, by its schema key.
 *
 * @param dialog The form dialog.
 * @param key    The property key.
 * @return The field.
 */
function field(dialog: Locator, key: string): Locator {
	return dialog.locator(`[data-cn-field="${key}"]`)
}

/**
 * Open one status in the list's Edit form, through the row's Actions menu.
 *
 * @param page The Playwright page.
 * @param list The Statuses card.
 * @param name The status name, without the run prefix.
 * @return The open form.
 */
async function startEditing(
	page: Page,
	list: Locator,
	name: string,
): Promise<Locator> {
	const row = statusRow(list, name)
	await expect(row).toHaveCount(1, { timeout: 30_000 })
	await row.getByRole('button', { name: /^(Actions|Acties)$/ }).click()
	await page.getByRole('menuitem', { name: /^(Edit|Bewerken)$/ }).click()

	const dialog = statusForm(page)
	await expect(dialog).toBeVisible({ timeout: 30_000 })
	// The form opens on the stored row: the name is in, not a fresh form.
	await expect(field(dialog, 'name').getByRole('textbox')).toHaveValue(
		`${RUN_PREFIX} ${name}`,
	)
	return dialog
}

/**
 * Pick one option in a select of the form, by the field's key.
 *
 * @param page   The Playwright page.
 * @param dialog The form dialog.
 * @param key    The property key.
 * @param option The option's text.
 */
async function pick(
	page: Page,
	dialog: Locator,
	key: string,
	option: RegExp,
): Promise<void> {
	await field(dialog, key).getByRole('combobox').click()
	// By TEXT, not by accessible name. NcSelect's default option splits its
	// label into two spans for the ellipsis, and the accessible name joins
	// them with a space: "In progress" computes as something like
	// "In progr ess" and a name match never hits. textContent has no
	// separator, so hasText sees what a reader sees.
	await page.getByRole('option').filter({ hasText: option }).first().click()
}

/**
 * Save the form and wait for it to close.
 *
 * @param dialog The form dialog.
 */
async function save(dialog: Locator): Promise<void> {
	await dialog.getByRole('button', { name: /^(Save|Opslaan)$/ }).click()
	// A closed dialog is what a successful save looks like. A refused save
	// keeps the form open with its error, so this wait fails naming that.
	await expect(dialog).toBeHidden({ timeout: 30_000 })
}

/**
 * The tasks one status put on one case, read from the ENGINE.
 *
 * `workflowStepId` is filtered in the reading: the inbox route declares no
 * filter for it. `scope=all` because a checklist task on a case with no
 * handler is assigned to nobody, and the default scope would answer `[]`.
 *
 * @param onCase       The case.
 * @param workflowStep The statusType that asked for them.
 * @return The engine rows.
 */
async function tasksOf(onCase: string, workflowStep: string): Promise<any[]> {
	const query = new URLSearchParams({
		objectUuid: onCase,
		scope: 'all',
		limit: '200',
	})
	const res = await api.get(`${FLOW_TASKS_BASE}?${query.toString()}`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(
		res.ok(),
		`list engine tasks for ${onCase} -> ${res.status()} ${await res.text()}`,
	).toBeTruthy()

	const rows: any[] = (await res.json())?.results ?? []
	return rows.filter((row) => String(row.workflowStepId ?? '') === workflowStep)
}

/**
 * Cancel every engine task standing on this run's cases.
 *
 * The engine publishes no delete, and its rows are not OpenRegister objects,
 * so `cleanupRunObjects` cannot reach them. Failures are swallowed: a task
 * already terminal answers a conflict, which is not a teardown failure.
 */
async function cancelEngineTasks(): Promise<void> {
	for (const caseId of Object.values(cases)) {
		try {
			const query = new URLSearchParams({
				objectUuid: caseId,
				scope: 'all',
				limit: '200',
			})
			const res = await api.get(`${FLOW_TASKS_BASE}?${query.toString()}`, {
				headers: { 'OCS-APIRequest': 'true' },
			})
			const rows: any[] = (await res.json())?.results ?? []
			for (const row of rows) {
				await api.post(`${FLOW_TASKS_BASE}/${String(row.uuid)}/cancel`, {
					headers: writeHeaders(),
					data: {},
				})
			}
		} catch {
			// Best effort; the next run's residue sweep is the backstop.
		}
	}
}

/**
 * Add a day count to an ISO date, in UTC so no timezone shifts the answer.
 *
 * @param isoDate A `YYYY-MM-DD` date.
 * @param days    How many days to add.
 * @return The resulting `YYYY-MM-DD`.
 */
function addDays(isoDate: string, days: number): string {
	const date = new Date(`${isoDate.slice(0, 10)}T00:00:00Z`)
	date.setUTCDate(date.getUTCDate() + days)
	return date.toISOString().slice(0, 10)
}

test.describe('A status is authored on the page, and what was authored runs', () => {
	test.setTimeout(300_000)

	test.beforeAll(async ({ browser, playwright, baseURL }) => {
		test.setTimeout(180_000)
		const context = await browser.newContext()
		api = await playwright.request.newContext({
			baseURL,
			storageState: await context.storageState(),
		})
		await context.close()
		token = await getRequestToken(api)

		// ── the case type the administrator edits ──────────────────────────
		// PUBLISHED: `case.caseType` filters on `isDraft: false`, and the
		// schema defaults the flag to true.
		authored.caseType = objectId(
			await createObject(api, token, 'caseType', {
				title: authored.title,
				identifier: `${RUN_PREFIX.toLowerCase()}-csa-authored`,
				description: 'Throwaway caseType for case-type-status-authoring.',
				isDraft: false,
			}),
		)
		// None of the statuses names a role or a checklist: those are what the
		// tests author, and a seeded value would let a form that saves nothing
		// pass.
		authored.intake = await seedStatus('Ontvangen', 1)
		authored.progress = await seedStatus('In behandeling', 2)
		authored.review = await seedStatus('Toetsing', 3)
		authored.closed = await seedStatus('Afgehandeld', 4, { isFinal: true })
		// A status as it was saved before colour, role, hiddenInLists and the
		// checklist existed, still carrying the notification pair the old
		// editor wrote. Nothing the schema declares today is set on it.
		authored.older = await seedStatus('Aanhouden', 5, {
			notifyInitiator: true,
			notificationText: 'Uw zaak is aangehouden',
		})
		await updateObject(api, token, 'caseType', authored.caseType, {
			initialStatus: authored.intake,
		})
		await createObject(api, token, 'workflowTemplate', {
			title: `${RUN_PREFIX} Statusbeheer workflow`,
			caseType: authored.caseType,
			isActive: true,
			isDraft: false,
			version: 1,
			transitions: JSON.stringify([
				{
					id: TO_REVIEW,
					label: `${RUN_PREFIX} Naar toetsing`,
					fromStatus: authored.intake,
					toStatus: authored.review,
					guards: [],
				},
				// The way a flow addressing the in-progress role moves the case.
				// Under OpenRegister's edges (#8543) a move only follows an edge,
				// so without this one the role step failed no_edge_to_status.
				{
					id: 'csa-to-in-behandeling',
					label: `${RUN_PREFIX} In behandeling nemen`,
					fromStatus: authored.intake,
					toStatus: authored.progress,
					guards: [],
				},
			]),
		})

		for (const key of ['role', 'checklist']) {
			cases[key] = objectId(
				await seedCase(api, token, {
					title: `${RUN_PREFIX} Statusbeheer ${key}`,
					caseType: authored.caseType,
					status: authored.intake,
				}),
			)
		}

		// ── the parent with twelve weeks, the child with six ────────────────
		bezwaar.parent = objectId(
			await createObject(api, token, 'caseType', {
				title: `${RUN_PREFIX} Bezwaar`,
				identifier: `${RUN_PREFIX.toLowerCase()}-csa-parent`,
				description:
					'Throwaway parent caseType for case-type-status-authoring.',
				processingDeadline: 'P12W',
				isDraft: false,
			}),
		)
		bezwaar.intake = objectId(
			await createObject(api, token, 'statusType', {
				name: `${RUN_PREFIX} Bezwaar ontvangen`,
				caseType: bezwaar.parent,
				order: 1,
				isFinal: false,
			}),
		)
		await createObject(api, token, 'statusType', {
			name: `${RUN_PREFIX} Bezwaar afgehandeld`,
			caseType: bezwaar.parent,
			order: 2,
			isFinal: true,
		})
		await updateObject(api, token, 'caseType', bezwaar.parent, {
			initialStatus: bezwaar.intake,
		})
		// The child names the parent and declares no status of its own. Its
		// deadline is the ONE thing it overrides.
		bezwaar.child = objectId(
			await createObject(api, token, 'caseType', {
				title: CHILD_TITLE,
				identifier: `${RUN_PREFIX.toLowerCase()}-csa-child`,
				description:
					'Throwaway child caseType for case-type-status-authoring.',
				parentCaseType: bezwaar.parent,
				processingDeadline: 'P6W',
				isDraft: false,
			}),
		)
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		// Engine tasks first: they are found through the cases, which the
		// sweep below is about to remove.
		await cancelEngineTasks()
		for (const id of flows) {
			await api
				.delete(`${FLOWS_BASE}/${id}`, { headers: writeHeaders() })
				.catch(() => undefined)
		}
		await cleanupRunObjects(api, token)
		await api.dispose()
	})

	// @e2e case-types::a-functional-administrator-gives-a-status-a-colour-and-a-role
	test('a colour and a role picked on the Statuses tab reach the row and a flow', async ({
		page,
	}) => {
		const list = await openStatusesTab(page)

		const editing = await startEditing(page, list, 'In behandeling')
		await pick(page, editing, 'colour', /^\s*(Orange|Oranje)\s*$/)
		await pick(page, editing, 'role', /^\s*(In progress|In behandeling)\s*$/)
		await save(editing)

		// THEN the status row shows that colour: the swatch beside the name
		// and the colour's own label in its column.
		const row = statusRow(list, 'In behandeling')
		await expect(row.locator('.cn-cell-renderer__swatch-dot')).toHaveAttribute(
			'style',
			/--nl-color-orange\b/,
			{ timeout: 30_000 },
		)
		await expect(row.getByRole('cell').nth(1)).toHaveText(/^\s*(Orange|Oranje)\s*$/)
		// The list draws no role column; the role is read back from the store
		// below and, which is the point, by a flow.

		// What the page wrote, which is what everything below reads.
		const stored = await showObject(api, 'statusType', authored.progress)
		expect(String(stored.colour)).toBe('orange')
		expect(String(stored.role)).toBe('in-progress')

		// AND a flow addressing the in-progress role resolves to this status.
		// The step names the ROLE and no status name, so the only way it can
		// land anywhere is through what the administrator just picked.
		const created = await api.post(FLOWS_BASE, {
			headers: writeHeaders(),
			data: {
				name: `${RUN_PREFIX} Rol in behandeling`,
				description: 'Throwaway flow for case-type-status-authoring.',
				trigger: 'manual',
				nodes: [
					{
						id: 'move',
						type: 'dossiq.setStatus',
						config: { role: 'in-progress' },
						exit: true,
					},
				],
				edges: [],
			},
		})
		expect(created.status(), await created.text()).toBe(201)
		const flowId = String((await created.json()).id ?? '')
		expect(flowId, 'the flow came back without an id').not.toBe('')
		flows.push(flowId)

		// The SYNCHRONOUS test run: a queued run walks only when cron fires,
		// and asserting on one would assert on nothing.
		const before = await showObject(api, 'case', cases.role)
		expect(String(before.status)).toBe(authored.intake)
		const ran = await api.post(FLOW_TEST_RUN, {
			headers: writeHeaders(),
			data: { flowId, seedItems: [{ json: before }] },
		})
		expect(ran.status(), await ran.text()).toBe(200)
		const run = await ran.json()
		expect(
			String(run.status),
			`the role step should complete: ${JSON.stringify(run.log ?? run)}`,
		).toBe('completed')

		const after = await showObject(api, 'case', cases.role)
		expect(
			String(after.status),
			'the flow should have moved the case to the status carrying the role',
		).toBe(authored.progress)
	})

	// @e2e case-types::the-author-sets-it-on-the-status-row
	test('the two applicant fields are offered on the status row, and what is typed is stored', async ({
		page,
	}) => {
		const list = await openStatusesTab(page)
		const editing = await startEditing(page, list, 'Toetsing')

		// THEN both fields are offered, under a heading that says whose words
		// they are. By ACCESSIBLE NAME rather than by testid: a field a screen
		// reader cannot name is not offered to everybody who authors a case
		// type, and a testid would pass on one that is unlabelled. The name
		// carries the form's "(optional)" after the label.
		const label = editing.getByRole('textbox', {
			name: /^(Public label|Publiek label)\b/,
		})
		const description = editing.getByRole('textbox', {
			name: /^(Public description|Publieke omschrijving)\b/,
		})
		await expect(
			editing.getByRole('heading', {
				name: /^(For the applicant|Voor de aanvrager)$/,
			}),
		).toBeVisible()
		await expect(label).toBeVisible()
		await expect(description).toBeVisible()

		// AND the label field offers the status name as its placeholder, which
		// is how the author is shown the fallback without it being written to
		// the row. A copied value would be indistinguishable from a chosen one
		// on the next save.
		await expect(label).toHaveAttribute('placeholder', `${RUN_PREFIX} Toetsing`)
		await expect(label).toHaveValue('')

		await label.fill('We beoordelen uw aanvraag')
		await description.fill('U hoeft nu niets te doen.')
		await save(editing)

		// What the page wrote. The form maps both directions, so a property
		// missing from either would come back empty here.
		const stored = await showObject(api, 'statusType', authored.review)
		expect(String(stored.publicLabel)).toBe('We beoordelen uw aanvraag')
		expect(String(stored.publicDescription)).toBe('U hoeft nu niets te doen.')

		// AND reopening the row shows what was saved rather than a fresh form.
		const reopened = await startEditing(page, list, 'Toetsing')
		await expect(
			reopened.getByRole('textbox', {
				name: /^(Public label|Publiek label)\b/,
			}),
		).toHaveValue('We beoordelen uw aanvraag')
	})

	// @e2e case-types::a-status-asks-for-a-checklist
	test('a required checklist item saved on a status becomes a task on the case', async ({
		page,
	}) => {
		const list = await openStatusesTab(page)

		const editing = await startEditing(page, list, 'Toetsing')
		const checklist = field(editing, 'checklist')
		await checklist
			.getByRole('button', {
				name: /^(Add a checklist item|Checklistpunt toevoegen)$/,
			})
			.click()
		// The item opens in its own small form over the status form, found by
		// the two fields only a checklist item has.
		const item = page
			.getByRole('dialog')
			.filter({ has: page.locator('[data-cn-field="title"]') })
			.filter({ has: page.locator('[data-cn-field="required"]') })
		await expect(item).toBeVisible({ timeout: 15_000 })
		await field(item, 'title').getByRole('textbox').fill(CHECK_IDENTITY)
		// The switch's input sits under its label, which takes the click.
		await tickCheckbox(field(item, 'required').getByRole('switch'))
		await item.getByRole('button', { name: /^(Create|Aanmaken)$/ }).click()
		await expect(item).toBeHidden({ timeout: 15_000 })

		// THEN the status form lists the one item before it is saved.
		await expect(checklist.getByTestId('cn-object-row')).toHaveCount(1)
		await expect(checklist.getByTestId('cn-object-row')).toContainText(
			CHECK_IDENTITY,
		)
		await save(editing)

		// What the page wrote: one item, required, under the scenario's title.
		const stored = await showObject(api, 'statusType', authored.review)
		expect(stored.checklist).toEqual([{ title: CHECK_IDENTITY, required: true }])

		// AND a case entering that status gets a task called Check identity.
		expect(await tasksOf(cases.checklist, authored.review)).toEqual([])
		const moved = await executeTransition(api, token, cases.checklist, TO_REVIEW)
		expect(moved.status, JSON.stringify(moved.body)).toBe(200)
		expect(String((await showObject(api, 'case', cases.checklist)).status)).toBe(
			authored.review,
		)

		const tasks = await tasksOf(cases.checklist, authored.review)
		expect(tasks.map((row) => String(row.title))).toEqual([CHECK_IDENTITY])

		// And the handler sees it where the work is done.
		await page.goto(`/apps/${REGISTER}/cases/${cases.checklist}`, {
			timeout: 60_000,
		})
		await dismissSupportDialog(page)
		const strip = page.locator('.cn-tabs-widget')
		await expect(strip).toBeVisible({ timeout: 30_000 })
		// The case page's Tasks tab; its name carries the open count.
		await strip.getByRole('tab', { name: /^(Tasks|Taken)\b/ }).first().click()
		const panel = strip.locator('[role="tabpanel"]:not([hidden])')
		await expect(panel).toContainText(
			CHECK_IDENTITY,
			{ timeout: 30_000 },
		)
	})

	// @e2e case-types::a-child-overrides-one-deadline
	test('a case filed on a child type is due six weeks after it starts, not twelve', async ({
		page,
	}) => {
		const title = `${RUN_PREFIX} Bezwaar tegen besluit`

		await page.goto(`/apps/${REGISTER}/`, { timeout: 60_000 })
		await dismissSupportDialog(page)
		await page
			.getByRole('button', { name: /^(New case|Nieuwe zaak)$/ })
			// The navigation and the page header both carry one; either opens
			// the same dialog.
			.first()
			.click({ timeout: 30_000 })
		// The dialog ROOT: NcDialog renders its buttons in a footer beside the
		// div that carries the test id.
		const dialog = page.getByRole('dialog').filter({
			has: page.locator('[data-testid-modal="cn-form-dialog"]'),
		})
		await expect(dialog).toBeVisible({ timeout: 30_000 })

		// The case type FIRST: choosing one prefills the title with the type's
		// own, which would overwrite nothing typed after it.
		const combo = dialog.getByRole('combobox', { name: /Case type|Zaaktype/ })
		await combo.click()
		// By TEXT, not by accessible name: vue-select splits a label into
		// spans and the computed name gains a space the reader never sees.
		const option = page.getByRole('option').filter({ hasText: CHILD_TITLE })
		if (!(await option.isVisible().catch(() => false))) {
			await combo.pressSequentially(RUN_PREFIX, { delay: 30 })
		}
		await expect(option).toBeVisible({ timeout: 20_000 })
		await option.click()

		await dialog
			.locator('[data-cn-field="title"]')
			.getByRole('textbox')
			.fill(title)
		// The manifest names the confirm button (formConfirmLabel).
		await dialog
			.getByRole('button', { name: /^(Create case|Zaak aanmaken)$/ })
			.click()

		let filed: any = null
		await expect(async () => {
			const rows = await listObjects(api, 'case', { caseType: bezwaar.child })
			filed = rows.find((row) => String(row.title ?? '') === title) ?? null
			expect(filed, 'the case should have been filed').toBeTruthy()
		}).toPass({ timeout: 30_000 })
		// Filed through the dialog, so tracked by hand: an untracked case keeps
		// its case type from being removed at teardown.
		cases.deadline = trackCreatedObject('case', objectId(filed))

		// THEN the deadline is six weeks after the start date. Read off the
		// stored case, because the deadline is materialised at save time; the
		// parent's twelve weeks would put it at 84 days.
		const stored = await showObject(api, 'case', cases.deadline)
		const startDate = String(stored.startDate ?? '')
		expect(startDate, 'a filed case should carry a start date').toMatch(
			/^\d{4}-\d{2}-\d{2}/,
		)
		expect(String(stored.deadline ?? '').slice(0, 10)).toBe(
			addDays(startDate, 42),
		)
	})

	// @e2e case-types::a-blank-checklist-row-is-not-saved
	test('a checklist saved with one filled item and one blank row stores only the filled item', async ({
		page,
	}) => {
		const list = await openStatusesTab(page)

		const editing = await startEditing(page, list, 'Ontvangen')
		const checklist = field(editing, 'checklist')
		const addItem = checklist.getByRole('button', {
			name: /^(Add a checklist item|Checklistpunt toevoegen)$/,
		})
		const item = page
			.getByRole('dialog')
			.filter({ has: page.locator('[data-cn-field="title"]') })
			.filter({ has: page.locator('[data-cn-field="required"]') })

		// GIVEN one filled checklist item ...
		await addItem.click()
		await expect(item).toBeVisible({ timeout: 15_000 })
		await field(item, 'title').getByRole('textbox').fill('Identiteit controleren')
		await item.getByRole('button', { name: /^(Create|Aanmaken)$/ }).click()
		await expect(item).toBeHidden({ timeout: 15_000 })

		// ... and one empty row: a second item created with no title.
		await addItem.click()
		await expect(item).toBeVisible({ timeout: 15_000 })
		await expect(field(item, 'title').getByRole('textbox')).toHaveValue('')
		await item.getByRole('button', { name: /^(Create|Aanmaken)$/ }).click()
		await expect(item).toBeHidden({ timeout: 15_000 })
		await expect(checklist.getByTestId('cn-object-row')).toHaveCount(2)

		// WHEN the administrator saves
		await save(editing)

		// THEN only the filled item is stored.
		const stored = await showObject(api, 'statusType', authored.intake)
		expect(stored.checklist).toEqual([
			expect.objectContaining({ title: 'Identiteit controleren' }),
		])
		// And the row, reopened, lists the one item.
		const reopened = await startEditing(page, list, 'Ontvangen')
		const rows = field(reopened, 'checklist').getByTestId('cn-object-row')
		await expect(rows).toHaveCount(1)
		await expect(rows).toContainText('Identiteit controleren')
	})

	// @e2e case-types::an-older-status-opens-without-inventing-values
	test('a status saved before colour existed opens with no colour, and saving it writes no notification pair', async ({
		page,
	}) => {
		const list = await openStatusesTab(page)

		// The row shows no colour of its own: no swatch is painted for it.
		const row = statusRow(list, 'Aanhouden')
		await expect(row).toHaveCount(1, { timeout: 30_000 })
		await expect(row.locator('.cn-cell-renderer__swatch-dot[style*="--nl-color"]')).toHaveCount(0)

		// WHEN the administrator opens it
		const editing = await startEditing(page, list, 'Aanhouden')

		// THEN its colour is unset rather than grey: the select shows no
		// chosen option at all.
		const colour = field(editing, 'colour')
		await expect(colour).toBeVisible()
		await expect(colour).not.toContainText(/\b(Grey|Grijs|Light grey|Lichtgrijs)\b/)
		await expect(colour.locator('.vs__selected')).toHaveCount(0)

		// AND saving it does not carry back the notification pair it arrived
		// with: the write the form sends names neither property.
		const write = page.waitForRequest((request) =>
			/\/statusType\//.test(request.url())
			&& ['PUT', 'PATCH', 'POST'].includes(request.method()),
		)
		await save(editing)
		const body = (await write).postDataJSON() ?? {}
		expect(Object.keys(body)).not.toContain('notifyInitiator')
		expect(Object.keys(body)).not.toContain('notificationText')
		expect(body.colour ?? null, 'the save must not invent a colour').toBeNull()

		// And the stored status still has no colour.
		const stored = await showObject(api, 'statusType', authored.older)
		expect(stored.colour ?? null).toBeNull()
	})
})
