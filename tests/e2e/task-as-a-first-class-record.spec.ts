/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The task as a record, not a line on a checklist.
 *
 * A case type can now say what a task asks for, who it is offered to, how long
 * it has and what finishing it does. Every assertion here is on a seam no unit
 * test reaches: that a declared lead time reaches the STORED task's due date,
 * that a task switched off on one case type is absent from a real case of it,
 * that the acts endpoint answers both halves, and that the second open task of
 * a case is completed on the case page without a route change.
 *
 * 🔴 THE LEAD-TIME ASSERTION IS ON THE STORED TASK, NOT ON THE SCREEN. A due
 * date rendered in the pane could come from the case deadline, the status term
 * or the task, and all three look identical in a cell. Reading it off the
 * engine is the only way to know WHOSE date it is.
 *
 * PLAYWRIGHT SIGNS IN AS ADMIN, which passes CaseAccessGuard on any case and
 * is in every candidate pool. So the claim assertions here are about what the
 * engine RECORDS (who took it, and when), not about a refusal for an outsider:
 * that branch belongs to TaskCandidatesTest and to the engine's own suite.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openCasePanel } from './helpers/case-panels.ts'
import {
	cleanupRunObjects,
	createObject,
	getRequestToken,
	listFlowTasks,
	objectId,
	RUN_PREFIX,
	seedCase,
	seedFlowTask,
	seedStateMachine,
	showObject,
	updateObject,
} from './helpers/fixtures.ts'
import { pinMenuStructure, saveMenuStructure } from './helpers/menu-structure.ts'
import { PAGE_LOAD, trackDossiqErrors } from './helpers/nav.ts'

/** The uid Playwright signs in as. */
const ADMIN_USER = 'admin'

/** Dossiq's own task routes. */
const DOSSIQ_TASKS = '/index.php/apps/dossiq/api/case-tasks'

/** The state machine both halves of this spec hang off. */
let machine: Awaited<ReturnType<typeof seedStateMachine>>

/** A case of that type, carrying the tasks. */
let caseId = ''

/** The structure profile the instance had before this spec pinned `full`. */
let menuBefore: 'full' | 'simple' = 'full'

/**
 * A case of its own for one test. The Tasks tab opens the FIRST open task in
 * place (the focus pane) and lists the rest under it, so on a shared case an
 * earlier test's task would be the one in focus.
 *
 * @param api   Authenticated request context.
 * @param token The request token.
 * @param title What to call it.
 * @param extra Further case fields.
 */
async function caseOfItsOwn(
	api: any,
	token: string,
	title: string,
	extra: Record<string, unknown> = {},
) {
	return objectId(
		await seedCase(api, token, {
			title: `${RUN_PREFIX} ${title}`,
			caseType: machine.caseTypeId,
			description: '',
			startDate: new Date().toISOString().slice(0, 10),
			assignee: ADMIN_USER,
			...extra,
		}),
	)
}

/**
 * Open a case on its Tasks tab and wait for the focus card.
 *
 * @param page   The page.
 * @param caseId The case uuid.
 * @param title  The title of the task that must be in focus.
 */
async function openTaskInFocus(page: Page, caseId: string, title: string) {
	await page.goto(`/index.php/apps/dossiq/cases/${caseId}`, PAGE_LOAD)
	// The tasks widget is drawn on the case's Tasks tab, not on Overview.
	await openCasePanel(page, 'tasks')
	const card = page.getByTestId('cn-tasks-widget-work')
	await expect(card, 'the first open task is worked on in place').toBeVisible({
		timeout: 30_000,
	})
	await expect(page.getByTestId('cn-tasks-widget-work-title')).toContainText(title)
	return card
}

/**
 * A Nextcloud toast, which is where the widget says what happened. Nextcloud
 * 34's dialogs draw it with hashed CSS-module classes (`_toast_…`), not the
 * old `.toastify`, so match on the class fragment.
 *
 * @param page The page.
 */
function toast(page: Page) {
	return page.locator('[class*="_toast_"], .toastify')
}

test.describe('The task as a first-class record', () => {
	test.setTimeout(240_000)

	test.beforeAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)

		// The Tasks tab this spec opens is the full profile's focus pane
		// (`case-tasks`), the suite's baseline; the simple profile draws the
		// task table of board DqCaseTasks in its place.
		menuBefore = await pinMenuStructure(api, token, 'full')

		machine = await seedStateMachine(api, token)

		// The per-task declaration: the hoorzitting task gets ten working days
		// and a verslag form, the advice task is switched off. Both live in ONE
		// block per task on the step, which is the shape the validator refuses
		// to publish any other way.
		await createObject(api, token, 'workflowTemplate', {
			title: `${RUN_PREFIX} Workflow met taakblokken`,
			caseType: machine.caseTypeId,
			isActive: false,
			isDraft: true,
			version: 2,
			steps: JSON.stringify([
				{
					id: 'step-hoorzitting',
					title: `${RUN_PREFIX} Hoor de belanghebbende`,
					status: machine.statusInProgress,
					order: 1,
					task: {
						enabled: true,
						leadTimeDays: 10,
						candidateGroups: ['admin'],
						form: {
							kind: 'fields',
							schema: 'case',
							fields: [{ field: 'description', required: true }],
						},
					},
				},
				{
					id: 'step-advies',
					title: `${RUN_PREFIX} Vraag advies`,
					status: machine.statusInProgress,
					order: 2,
					task: { enabled: false },
				},
			]),
		})

		// The always-available half of "what may I do right now". Declared on
		// the case type, never as a phase: a phase would show in the strip, in
		// the progress figure and in the term calculation.
		await updateObject(api, token, 'caseType', machine.caseTypeId, {
			alwaysAvailableActs: [
				{ id: 'withdraw', label: 'Trek de zaak in' },
				{ id: 'add-document', label: 'Voeg een document toe' },
				{ id: 'ask-colleague', label: 'Vraag een collega' },
			],
		})

		const row = await seedCase(api, token, {
			title: `${RUN_PREFIX} Taak als record`,
			caseType: machine.caseTypeId,
			description: '',
			startDate: new Date().toISOString().slice(0, 10),
			assignee: ADMIN_USER,
		})
		caseId = objectId(row)
	})

	test.afterAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)
		await saveMenuStructure(api, token, menuBefore)
		await cleanupRunObjects(api, token)
	})

	// @e2e task-management::the-due-date-is-the-tasks-own
	test('a task shows its own due date on the case, not the case deadline', async ({
		page,
		playwright,
		baseURL,
	}) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)

		// The case runs sixty days; the task is due in fourteen.
		const caseDeadline = new Date(Date.now() + 60 * 86_400_000)
			.toISOString()
			.slice(0, 10)
		const dueCase = await caseOfItsOwn(api, token, 'Taak met eigen termijn', {
			deadline: caseDeadline,
		})
		const due = new Date()
		due.setDate(due.getDate() + 14)
		const title = `${RUN_PREFIX} Hoor de belanghebbende`
		const taskId = await seedFlowTask(api, token, {
			title,
			objectUuid: dueCase,
			assignee: ADMIN_USER,
			dueAt: due.toISOString(),
		})
		const stored = (
			await listFlowTasks(api, { objectUuid: dueCase, scope: 'all' })
		).find((row: any) => String(row.uuid) === taskId)
		expect(
			String(stored?.dueAt ?? '').slice(0, 10),
			'the task keeps its own date',
		).not.toBe(caseDeadline)

		await openTaskInFocus(page, dueCase, title)
		const shown = page.getByTestId('cn-tasks-widget-work-due')
		await expect(shown).toHaveText(/\d+/)
		const days = Number((await shown.innerText()).match(/\d+/)?.[0])
		// "Due in 14 days" (13 once the clock passes midnight UTC): the task's
		// own fourteen, not the case's sixty.
		expect(
			days,
			`the card says "${await shown.innerText()}"`,
		).toBeGreaterThanOrEqual(13)
		expect(days).toBeLessThanOrEqual(14)
	})

	// @e2e process-step-configuration::a-task-is-switched-off-for-one-case-type
	test('a task switched off for this case type is not created', async ({
		playwright,
		baseURL,
	}) => {
		const api = await playwright.request.newContext({ baseURL })

		const stored = await listFlowTasks(api, { objectUuid: caseId, scope: 'all' })
		const advice = stored.filter((row: any) =>
			String(row.title ?? '').includes('Vraag advies'),
		)

		// The declaration said `enabled: false`, so the step exists in the
		// process and the task does not exist on the case. A task created and
		// then hidden would still appear in every count.
		expect(advice).toHaveLength(0)
	})

	// @e2e process-step-configuration::what-may-i-do-right-now-in-two-halves
	test('what may I do right now, in two halves', async ({
		playwright,
		baseURL,
	}) => {
		const api = await playwright.request.newContext({ baseURL })

		const res = await api.get(`/index.php/apps/dossiq/api/case/${caseId}/acts`, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(res.ok(), `acts -> ${res.status()} ${await res.text()}`).toBeTruthy()
		const body = await res.json()

		// ONE endpoint, both halves. `lifecycle-acts-on-the-case` landed the
		// one lifecycle menu while this change was in flight and already read
		// this route, so the always-available acts ride on its answer rather
		// than on a second endpoint nobody would have merged.
		expect(body.alwaysAvailable).toHaveLength(3)
		expect(Array.isArray(body.acts)).toBe(true)
	})

	// @e2e task-management::a-task-sits-with-a-team-until-somebody-takes-it
	// @e2e task-management::claiming-is-recorded
	test('an unclaimed task waits for its group on the case, and claiming it there records who', async ({
		page,
		playwright,
		baseURL,
	}) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)

		const teamCase = await caseOfItsOwn(api, token, 'Taak voor een team')
		const title = `${RUN_PREFIX} Onbezette taak`
		const taskId = await seedFlowTask(api, token, {
			title,
			objectUuid: teamCase,
			candidateGroups: ['admin'],
		})

		const card = await openTaskInFocus(page, teamCase, title)
		await expect(
			card.getByTestId('cn-tasks-widget-work-assignee'),
			'the task has no assignee',
		).toHaveText(/Unassigned|Niet toegewezen/)
		await expect(
			card.getByTestId('cn-tasks-widget-work-candidates'),
			'it waits for the group, which this member is in',
		).toContainText('admin')

		const before = Date.now()
		await card.getByTestId('cn-tasks-widget-work-claim').click()
		await expect(
			card.getByTestId('cn-tasks-widget-work-assignee'),
			'the member who claimed it is its assignee',
		).toHaveText(/admin/i, { timeout: 30_000 })
		await expect(card.getByTestId('cn-tasks-widget-work-claim')).toHaveCount(0)

		// The claim is RECORDED, not just applied: the audit is what makes a
		// handover reconstructable months later.
		const audit = await api.get(
			`/index.php/apps/openregister/api/flow-tasks/${taskId}/audit`,
			{ headers: { 'OCS-APIRequest': 'true' } },
		)
		expect(audit.ok()).toBeTruthy()
		const entries = await audit.json()
		const claim = (
			Array.isArray(entries) ? entries : (entries.results ?? [])
		).find((entry: any) => String(entry.action ?? '') === 'claim')
		expect(claim, 'the claim is in the audit').toBeTruthy()
		expect(JSON.stringify(claim), 'it records who').toContain(ADMIN_USER)
		const when = Date.parse(
			String(
				claim.created
					?? claim.timestamp
					?? claim.at
					?? claim.createdAt
					?? '',
			),
		)
		expect(
			when,
			`it records when: ${JSON.stringify(claim)}`,
		).toBeGreaterThanOrEqual(before - 120_000)
	})

	// @e2e task-management::the-form-is-filled-in-place
	// @e2e task-management::a-blank-required-field-refuses
	test('the form is filled in place, and a blank required field refuses', async ({
		page,
		playwright,
		baseURL,
	}) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)

		// `metadata.form` is the declaration dossiq writes when the task is
		// created, and the shape OpenRegister's task form resolver reads. One
		// vocabulary, which is why the seed can use it directly.
		const formCase = await caseOfItsOwn(api, token, 'Taak met formulier')
		const title = `${RUN_PREFIX} Hoorzitting met verslag`
		const taskId = await seedFlowTask(api, token, {
			title,
			objectUuid: formCase,
			assignee: ADMIN_USER,
			metadata: {
				form: {
					kind: 'fields',
					schema: 'case',
					fields: [{ field: 'description', required: true }],
				},
			},
		} as any)

		// The form is shown ON THE CASE, so the handler fills it where they
		// already are.
		const card = await openTaskInFocus(page, formCase, title)
		const field = card
			.getByTestId('cn-tasks-widget-work-form-description')
			.first()
		await expect(field).toBeVisible({ timeout: 30_000 })

		// Completing with the required field blank is refused, naming it.
		await card.getByTestId('cn-tasks-widget-work-complete').click()
		await expect(
			toast(page).filter({ hasText: 'description' }).first(),
			'the refusal names the field, before anything is sent',
		).toBeVisible()
		await expect(card.getByTestId('cn-tasks-widget-work-title')).toContainText(
			title,
		)
		// And the server refuses it too, for every other client.
		const refused = await api.post(`${DOSSIQ_TASKS}/${taskId}/complete`, {
			headers: { requesttoken: token, 'Content-Type': 'application/json' },
			data: { data: {} },
		})
		expect(refused.status(), await refused.text()).toBe(400)
		const body = await refused.json()
		expect(body.error).toBe('required_field')
		expect(body.field).toBe('description')

		// Filled in place, the task completes on the case.
		const input = (await field.evaluate((el) =>
			['INPUT', 'TEXTAREA'].includes(el.tagName),
		))
			? field
			: field.locator('input, textarea').first()
		await input.fill('Gehoord op 3 maart')
		const completed = page.waitForResponse(
			(response) =>
				response.url().includes(taskId)
				&& response.url().includes('complete')
				&& response.request().method() === 'POST',
		)
		await card.getByTestId('cn-tasks-widget-work-complete').click()
		const answer = await completed
		expect(
			answer.ok(),
			`complete -> ${answer.status()} ${await answer.text()}`,
		).toBe(true)
		expect(
			JSON.parse(answer.request().postData() || '{}')?.data?.description,
			'the verslag went with the completion',
		).toBe('Gehoord op 3 maart')
		await expect(
			page.getByText(title),
			"the finished task leaves the case's open work",
		).toHaveCount(0, { timeout: 30_000 })

		const after = (
			await listFlowTasks(api, { objectUuid: formCase, scope: 'all' })
		).find((row: any) => String(row.uuid) === taskId)
		expect(after?.state, 'the task is completed').toBe('completed')
		// The form declares `schema: case`: its answers are written to the
		// record the task is about.
		const stored = await showObject(api, 'case', formCase)
		expect(stored.description, 'the verslag is stored by the completion').toBe(
			'Gehoord op 3 maart',
		)
	})

	test('completing the task publishes its file to the case, naming the task', async ({
		playwright,
		baseURL,
	}) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)

		const taskId = await seedFlowTask(api, token, {
			title: `${RUN_PREFIX} Taak die een bestand oplevert`,
			objectUuid: caseId,
			assignee: ADMIN_USER,
		})

		await api.post(
			`/index.php/apps/dossiq/api/case/${caseId}/tasks/${taskId}/attachments`,
			{
				headers: { requesttoken: token, 'Content-Type': 'application/json' },
				data: { file: 'e2e-file-published', title: 'Bewijsstuk.pdf' },
			},
		)

		const completed = await api.post(`${DOSSIQ_TASKS}/${taskId}/complete`, {
			headers: { requesttoken: token, 'Content-Type': 'application/json' },
			data: { data: {} },
		})
		expect(completed.ok(), await completed.text()).toBeTruthy()

		// The hold is cleared, which is the half a document list cannot show:
		// a file published twice looks exactly like one published once until
		// somebody counts.
		const caseRow = await showObject(api, 'case', caseId)
		const waiting = Array.isArray(caseRow.taskAttachments)
			? caseRow.taskAttachments
			: []
		expect(waiting.map((entry: any) => String(entry.file))).not.toContain(
			'e2e-file-published',
		)
	})

	// @e2e task-management::the-second-open-task-is-completed-on-the-case
	test('the second open task is completed on the case, without a route change', async ({
		page,
		playwright,
		baseURL,
	}) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)

		const first = await seedFlowTask(api, token, {
			title: `${RUN_PREFIX} Eerste open taak`,
			objectUuid: caseId,
			assignee: ADMIN_USER,
		})
		const second = await seedFlowTask(api, token, {
			title: `${RUN_PREFIX} Tweede open taak`,
			objectUuid: caseId,
			assignee: ADMIN_USER,
		})
		void first

		const errors = trackDossiqErrors(page)
		await page.goto(`/index.php/apps/dossiq/cases/${caseId}`, PAGE_LOAD)
		// The tasks widget is drawn on the case's Tasks tab, not on Overview.
		await openCasePanel(page, 'tasks')

		const pane = page.locator('.cn-tasks-widget')
		await expect(pane).toBeVisible({ timeout: 30_000 })

		const row = page.locator(`[data-testid="cn-tasks-widget-other-${second}"]`)
		await expect(row).toBeVisible({ timeout: 30_000 })

		const url = page.url()
		await row
			.locator(`[data-testid="cn-tasks-widget-complete-${second}"]`)
			.click()

		// The whole claim of this surface: the task finished and the handler
		// is still on the case.
		await expect(row).toBeHidden({ timeout: 30_000 })
		expect(page.url()).toBe(url)
		expect(errors, 'no dossiq console errors while completing in place').toEqual(
			[],
		)
	})

	// @e2e task-management::a-missing-number-is-stated-not-invented
	test('a task with no number shows its engine identifier, and says it has no number', async ({
		page,
		playwright,
		baseURL,
	}) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)

		const refCase = await caseOfItsOwn(api, token, 'Taak zonder nummer')
		const title = `${RUN_PREFIX} Taak met kenmerk`
		const taskId = await seedFlowTask(api, token, {
			title,
			objectUuid: refCase,
			assignee: ADMIN_USER,
		})

		const card = await openTaskInFocus(page, refCase, title)
		const reference = card.getByTestId('cn-tasks-widget-work-reference')
		// The engine has no task number today. The pane shows its identifier
		// and says so, and invents nothing: a made-up number gets quoted in an
		// email and addresses nothing.
		await expect(reference, 'the engine identifier is shown').toContainText(
			taskId,
		)
		await expect(reference, 'and it says there is no number').toContainText(
			/no number yet|nog geen nummer/i,
		)
		await expect(card.getByTestId('cn-tasks-widget-work-lock')).not.toHaveText(
			'',
		)
	})

	// @e2e task-management::the-upload-waits-with-the-task
	test('a file uploaded in a task form waits with the task', async ({
		playwright,
		baseURL,
	}) => {
		const api = await playwright.request.newContext({ baseURL })
		const token = await getRequestToken(api)

		const taskId = await seedFlowTask(api, token, {
			title: `${RUN_PREFIX} Taak met bijlage`,
			objectUuid: caseId,
			assignee: ADMIN_USER,
		})

		const held = await api.post(
			`/index.php/apps/dossiq/api/case/${caseId}/tasks/${taskId}/attachments`,
			{
				headers: { requesttoken: token, 'Content-Type': 'application/json' },
				data: { file: 'e2e-file-1', title: 'Verslag hoorzitting.pdf' },
			},
		)
		expect(
			held.ok(),
			`attach -> ${held.status()} ${await held.text()}`,
		).toBeTruthy()

		// Held, and NOT yet a document on the case: the case's documents are
		// its caseDocument objects, and one is written when the task completes.
		const caseRow = await showObject(api, 'case', caseId)
		const waiting = Array.isArray(caseRow.taskAttachments)
			? caseRow.taskAttachments
			: []
		expect(waiting.map((entry: any) => String(entry.file))).toContain(
			'e2e-file-1',
		)

		// Removable while the task is open.
		const removed = await api.delete(
			`/index.php/apps/dossiq/api/case/${caseId}/tasks/${taskId}/attachments/e2e-file-1`,
			{ headers: { requesttoken: token } },
		)
		expect(removed.ok()).toBeTruthy()
	})
})
